<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Communaute\Blocs;
use App\Core\Db;
use App\Core\Mailer;
use App\Core\Outbox;
use App\Core\Session;
use App\Sauvegarde\Sauvegarde;

/**
 * Ce qui demande une action, la plus grave d'abord (bloc « À faire » du tableau de bord, nombre du menu du compte,
 * résumé par e-mail) : tâche planifiée absente ou en échec, e-mails abandonnés, aucun envoi réglé, plafond atteint,
 * sauvegarde trop vieille ou mal vérifiée, signalements ouverts, fiches TMDB au-delà de 180 jours, second facteur à
 * activer. Une source illisible devient elle-même une alerte, jamais un bloc vide.
 */
final class Alertes
{
    /**
     * @param ?int $admin compte administrateur (second facteur à activer), null pour la tâche planifiée
     * @return list<array{niveau: 'erreur'|'attention', texte: string, lien: string, action: string}>
     */
    public static function lister(?int $admin = null): array
    {
        $a = [];
        $ajouter = static function (string $niveau, string $texte, string $lien, string $action) use (&$a): void {
            $a[] = ['niveau' => $niveau, 'texte' => $texte, 'lien' => $lien, 'action' => $action];
        };

        if ($admin !== null && !DeuxFacteurs::active($admin)) {
            $ajouter('erreur', 'Le second facteur n\'est pas activé : l\'administration reste fermée.', Garde::SECURITE, 'Activer');
        }

        // Tâche planifiée.
        $cron = Taches::lire();
        $minutes = (int) config('admin.cron_alerte_minutes', 30);
        if ($cron === null || $cron['planifiee'] === null) {
            $ajouter('attention', 'La tâche planifiée n\'est jamais passée sur ce serveur.', '/admin/systeme/#tache', 'Voir');
        }
        if ($cron !== null) {
            $age = time() - (int) strtotime((string) ($cron['planifiee'] ?? $cron['fin']));
            if ($cron['planifiee'] !== null && $age > $minutes * 60) {
                $ajouter('erreur', 'La tâche planifiée n\'est pas passée depuis ' . Format::duree($age) . '.', '/admin/systeme/#tache', 'Voir');
            }
            foreach ($cron['taches'] as $nom => $t) {
                if (empty($t['ok'])) {
                    $ajouter('erreur', 'Tâche « ' . $nom . ' » en échec au dernier passage.', '/admin/systeme/#taches', 'Voir');
                }
            }
        }

        // E-mails.
        $mode = Mailer::mode();
        if ($mode === 'aucun') {
            $ajouter('erreur', 'Aucun envoi d\'e-mail réglé : rien ne part.', '/admin/e-mails/', 'Voir');
        }
        $n = Outbox::nombres();
        if ($n['abandonnes'] > 0) {
            $ajouter('attention', $n['abandonnes'] > 1 ? $n['abandonnes'] . ' e-mails abandonnés.' : 'Un e-mail abandonné.', '/admin/e-mails/#abandonnes', 'Traiter');
        }
        if ($n['attente'] > 0 && Outbox::resteHeure() === 0) {
            $ajouter('attention', 'Plafond d\'envoi de l\'heure atteint : ' . $n['attente'] . ' e-mail(s) attendent l\'heure suivante.', '/admin/e-mails/#envois', 'Voir');
        }

        // Sauvegardes (seuils de config/sauvegarde.php).
        try {
            $s = Sauvegarde::depuisConfig();
            $plus = $s->plusRecente();
            $jours = (int) config('sauvegarde.alerte_sauvegarde_jours', 2);
            if ($plus === null) {
                $ajouter('erreur', 'Aucune sauvegarde de la base.', '/admin/systeme/#sauvegardes', 'Voir');
            } elseif (time() - (int) strtotime($plus['date']) > $jours * 86400) {
                $ajouter('erreur', 'Dernière sauvegarde de plus de ' . $jours . ' jours.', '/admin/systeme/#sauvegardes', 'Voir');
            }
            $v = $s->derniereVerification();
            $jv = (int) config('sauvegarde.alerte_verification_jours', 8);
            if ($v !== null && !$v['ok']) {
                $ajouter('erreur', 'La dernière vérification d\'une sauvegarde a échoué.', '/admin/systeme/#sauvegardes', 'Voir');
            } elseif ($plus !== null && ($v === null || time() - (int) strtotime($v['date']) > $jv * 86400)) {
                $ajouter('attention', 'Aucune sauvegarde vérifiée depuis plus de ' . $jv . ' jours.', '/admin/systeme/#sauvegardes', 'Voir');
            }
        } catch (\Throwable) {
            $ajouter('erreur', 'État des sauvegardes illisible.', '/admin/systeme/#sauvegardes', 'Voir');
        }

        // Signalements ouverts.
        if (Blocs::actif()) {
            $ouverts = (int) Db::run('SELECT COUNT(*) FROM (SELECT DISTINCT sorte, objet_id FROM signalements WHERE etat = ?) o', ['ouvert'])->fetchColumn();
            $s = ['premier' => (string) Db::run('SELECT MIN(cree_le) FROM signalements WHERE etat = ?', ['ouvert'])->fetchColumn()];
            if ($ouverts > 0) {
                $ajouter('attention', ($ouverts > 1 ? $ouverts . ' contenus signalés attendent' : 'Un contenu signalé attend') . ' ta décision, le plus ancien depuis le ' . Format::jour((string) $s['premier']) . '.', '/admin/signalements/', 'Décider');
            }
        }

        // TMDB API Terms §1.C : rien au-delà de 180 jours.
        $limite = date('Y-m-d H:i:s', time() - (int) config('tmdb.conservation_jours', 180) * 86400);
        $vieilles = (int) Db::run('SELECT COUNT(*) FROM oeuvres WHERE recupere_le < ?', [$limite])->fetchColumn();
        if ($vieilles > 0) {
            $ajouter('erreur', $vieilles . ' fiche(s) TMDB de plus de 180 jours : la purge de la tâche planifiée ne passe pas.', '/admin/systeme/#taches', 'Voir');
        }

        usort($a, static fn (array $x, array $y): int => ($x['niveau'] === 'erreur' ? 0 : 1) <=> ($y['niveau'] === 'erreur' ? 0 : 1));
        return $a;
    }

    /** Nombre d'alertes pour le menu du compte, gardé une minute dans la session (chaque page n'en relit pas les sources). */
    public static function nombre(int $admin): int
    {
        $c = $_SESSION['admin_alertes'] ?? null;
        if (is_array($c) && ($c['membre'] ?? null) === $admin && time() - (int) ($c['t'] ?? 0) < 60) {
            return (int) $c['n'];
        }
        $n = count(self::lister($admin));
        if (session_status() === PHP_SESSION_ACTIVE && !Session::anticipee()) {
            $_SESSION['admin_alertes'] = ['membre' => $admin, 't' => time(), 'n' => $n];
        }
        return $n;
    }

    /**
     * Compteurs de la barre latérale de l'administration, chacun doublé d'un texte lu (« 2 abandonnés ») : alertes de
     * Système, e-mails abandonnés, contenus signalés à décider. Gardés une minute dans la session, comme nombre().
     * @return array<string, array{0: int, 1: string}> rubrique => [nombre, texte], rubriques à zéro absentes
     */
    public static function rubriques(int $admin): array
    {
        $c = $_SESSION['admin_rubriques'] ?? null;
        if (is_array($c) && ($c['membre'] ?? null) === $admin && time() - (int) ($c['t'] ?? 0) < 60 && is_array($c['r'] ?? null)) {
            return $c['r'];
        }
        $systeme = count(array_filter(self::lister($admin), static fn (array $a): bool => str_starts_with($a['lien'], '/admin/systeme/')));
        $abandonnes = Outbox::nombres()['abandonnes'];
        $signales = Blocs::actif() ? (int) Db::run('SELECT COUNT(*) FROM (SELECT DISTINCT sorte, objet_id FROM signalements WHERE etat = ?) o', ['ouvert'])->fetchColumn() : 0;
        $r = array_filter([
            'systeme' => [$systeme, $systeme . ($systeme > 1 ? ' alertes' : ' alerte')],
            'emails' => [$abandonnes, $abandonnes . ($abandonnes > 1 ? ' abandonnés' : ' abandonné')],
            'signalements' => [$signales, $signales . ' à décider'],
        ], static fn (array $x): bool => $x[0] > 0);
        if (session_status() === PHP_SESSION_ACTIVE && !Session::anticipee()) {
            $_SESSION['admin_rubriques'] = ['membre' => $admin, 't' => time(), 'r' => $r];
        }
        return $r;
    }

    /** Après une action qui change les alertes (relance, retrait, enrôlement) : le nombre du menu est recalculé. */
    public static function oublier(): void
    {
        unset($_SESSION['admin_alertes'], $_SESSION['admin_rubriques']);
    }
}
