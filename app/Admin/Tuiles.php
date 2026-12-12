<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Mailer;
use App\Core\Outbox;

/**
 * Tuiles d'état des services (tableau de bord et Système, maquette docs/maquettes/admin/maquette/) : un ton (succes,
 * attention, erreur, neutre), le texte de la pastille, une valeur en grand et une phrase. Mêmes seuils que les alertes
 * (App\Admin\Alertes) : une tuile n'est jamais verte quand une alerte dit le contraire.
 * @phpstan-type Tuile array{ton: string, etat: string, valeur: string, phrase: string}
 */
final class Tuiles
{
    private const ETATS = ['succes' => 'OK', 'attention' => 'Attention', 'erreur' => 'Erreur', 'neutre' => 'Non vérifié'];

    /** @return array{ton: string, etat: string, valeur: string, phrase: string} */
    private static function tuile(string $ton, string $valeur, string $phrase, ?string $etat = null): array
    {
        return ['ton' => $ton, 'etat' => $etat ?? self::ETATS[$ton], 'valeur' => $valeur, 'phrase' => $phrase];
    }

    /** @param ?array<string, mixed> $cron @return array{ton: string, etat: string, valeur: string, phrase: string} */
    public static function tache(?array $cron): array
    {
        if ($cron === null) {
            return self::tuile('attention', 'Jamais passée', 'Aucun passage sur ce serveur.');
        }
        $taches = (array) $cron['taches'];
        $ok = count(array_filter($taches, static fn (array $t): bool => !empty($t['ok'])));
        $duree = str_replace('.', ',', (string) round((float) $cron['duree'], 1));
        $phrase = $ok . ' tâches sur ' . count($taches) . ' réussies, en ' . $duree . "\u{00A0}s.";
        $main = !empty($cron['a_la_main']) ? 'Lancée à la main ' . Format::ilYa((string) $cron['fin']) . ' : ' : '';
        if (($cron['planifiee'] ?? null) === null) {
            return self::tuile('attention', 'Jamais passée', $main . $phrase);
        }
        $age = time() - (int) strtotime((string) $cron['planifiee']);
        $ton = $age > (int) config('admin.cron_alerte_minutes', 30) * 60 || $ok < count($taches) ? 'erreur' : 'succes';
        return self::tuile($ton, ucfirst(Format::ilYa((string) $cron['planifiee'])), $main . $phrase);
    }

    /** @param array<string, mixed> $s état de AdminController::sauvegardes() @return array{ton: string, etat: string, valeur: string, phrase: string} */
    public static function sauvegardes(array $s): array
    {
        if (!$s['lisible']) {
            return self::tuile('erreur', 'Illisible', 'Base ou clé de sauvegarde illisible.');
        }
        $d = $s['derniere'];
        $v = $s['verification'];
        if ($d === null) {
            return self::tuile('erreur', 'Aucune', 'Aucune sauvegarde de la base.');
        }
        $jours = (int) config('sauvegarde.alerte_sauvegarde_jours', 2);
        $jv = (int) config('sauvegarde.alerte_verification_jours', 8);
        $derniere = 'Dernière ' . Format::ilYa((string) $d['date']) . ', ' . Format::taille((int) $d['taille']) . '.';
        if (time() - (int) strtotime((string) $d['date']) > $jours * 86400) {
            return self::tuile('erreur', 'Trop vieille', 'Seuil : ' . $jours . ' jours. ' . $derniere);
        }
        if ($v !== null && !$v['ok']) {
            return self::tuile('erreur', 'Vérification en échec', 'Vérifiée ' . Format::ilYa((string) $v['date']) . '. ' . $derniere);
        }
        if ($v === null || time() - (int) strtotime((string) $v['date']) > $jv * 86400) {
            return self::tuile('attention', $v === null ? 'Jamais vérifiée' : 'Vérifiée ' . Format::ilYa((string) $v['date']), 'Seuil de vérification : ' . $jv . ' jours. ' . $derniere);
        }
        return self::tuile('succes', 'Vérifiée ' . Format::ilYa((string) $v['date']), $derniere);
    }

    /** @param array<string, mixed> $t Etat::tmdb() @return array{ton: string, etat: string, valeur: string, phrase: string} */
    public static function tmdb(array $t): array
    {
        if (!$t['lisible']) {
            return self::tuile('erreur', 'Illisible', 'Les données de TMDB ne se lisent pas dans la base.');
        }
        $fiches = number_format((int) $t['fiches'], 0, ',', "\u{202F}") . ((int) $t['fiches'] > 1 ? ' fiches' : ' fiche');
        $ancienne = $t['ancienne'] !== null ? 'Plus ancienne : ' . (int) $t['ancienne'] . ' jours. ' : '';
        if ((int) $t['auDela'] > 0) {
            return self::tuile('erreur', $fiches, $ancienne . (int) $t['auDela'] . ' au-delà de ' . (int) $t['conservationJours'] . ' jours : la purge ne passe pas.');
        }
        return self::tuile('succes', $fiches, $ancienne . 'Aucune au-delà de ' . (int) $t['conservationJours'] . ' jours.');
    }

    /** @return array{ton: string, etat: string, valeur: string, phrase: string} */
    public static function emails(): array
    {
        $mode = Mailer::mode();
        $n = Outbox::nombres();
        $c = Outbox::compteurs();
        $libelle = ['smtp' => 'SMTP réel', 'capteur' => 'E-mails capturés', 'fichier' => 'Fichier local', 'aucun' => 'Aucun envoi'][$mode] ?? $mode;
        $phrase = $libelle . ', ' . (int) $c['aujourdhui'] . ' envoyé' . ($c['aujourdhui'] > 1 ? 's' : '') . ' aujourd\'hui, ' . (int) $n['attente'] . ' en attente.';
        if ($mode === 'aucun') {
            return self::tuile('erreur', 'Aucun envoi', 'Aucun serveur d\'envoi réglé : rien ne part.');
        }
        if ($n['abandonnes'] > 0) {
            return self::tuile('attention', $n['abandonnes'] . ($n['abandonnes'] > 1 ? ' abandonnés' : ' abandonné'), $phrase);
        }
        return self::tuile($mode === 'smtp' ? 'succes' : 'neutre', $libelle, $phrase, $mode === 'smtp' ? null : ($mode === 'capteur' ? 'Capturés' : 'Local'));
    }

    /** @param array<string, mixed> $n Etat::notifications() @return array{ton: string, etat: string, valeur: string, phrase: string} */
    public static function notifications(array $n): array
    {
        if (!$n['lisible']) {
            return self::tuile('erreur', 'Illisible', 'Les abonnements ne se lisent pas dans la base.');
        }
        $appareils = (int) $n['appareils'] . ((int) $n['appareils'] > 1 ? ' appareils abonnés' : ' appareil abonné');
        if (!$n['cles']) {
            return self::tuile('attention', 'Coupées', 'Aucune clé d\'envoi, ' . $appareils . '.', 'Coupées');
        }
        if ((int) $n['echecs'] > 0) {
            return self::tuile('attention', (int) $n['echecs'] . ' en échec', ucfirst($appareils) . '.');
        }
        return self::tuile('succes', ucfirst($appareils), 'Aucun envoi en échec.');
    }

    /** @param array<string, mixed> $i Etat::imports() @return array{ton: string, etat: string, valeur: string, phrase: string} */
    public static function imports(array $i): array
    {
        if (!$i['lisible']) {
            return self::tuile('erreur', 'Illisible', 'Les imports ne se lisent pas dans la base.');
        }
        $phrase = ((int) $i['bloques'] > 0 ? (int) $i['bloques'] . ' bloqué(s)' : 'Aucun bloqué') . ', ' . (int) $i['arretes'] . ' arrêté(s) en 7 jours.';
        return self::tuile((int) $i['bloques'] > 0 ? 'attention' : 'succes', (int) $i['enCours'] . ' en cours', $phrase);
    }

    /** @param array<string, mixed> $a Etat::application() @return array{ton: string, etat: string, valeur: string, phrase: string} */
    public static function serveur(array $a): array
    {
        $attente = count((array) $a['attente']);
        $phrase = 'Migrations : ' . (int) $a['migrations'] . ' appliquées, ' . ($attente > 0 ? $attente . ' en attente.' : 'aucune en attente.');
        return self::tuile($attente > 0 ? 'attention' : 'succes', 'PHP ' . implode('.', array_slice(explode('.', (string) $a['php']), 0, 2)), $phrase);
    }

    /** @param ?array<string, mixed> $dns Dns::dernier() @return array{ton: string, etat: string, valeur: string, phrase: string} */
    public static function messagerie(?array $dns): array
    {
        if ($dns === null) {
            return self::tuile('neutre', 'SPF, DKIM, DMARC', 'Pas encore vérifiés.');
        }
        $etats = [$dns['spf'], $dns['dkim'], $dns['dmarc']];
        $ton = in_array('absent', $etats, true) ? 'erreur' : (in_array('a-verifier', $etats, true) ? 'attention' : 'succes');
        return self::tuile($ton, 'SPF, DKIM, DMARC', 'Lus dans le DNS ' . Format::ilYa((string) $dns['date']) . '.');
    }

    /** @param array<string, mixed> $c Request::diagnostic() @return array{ton: string, etat: string, valeur: string, phrase: string} */
    public static function connexion(array $c): array
    {
        if ($c['cloudflare'] && !$c['cloudflareDeclare']) {
            return self::tuile('erreur', 'Cloudflare non déclaré', 'Tous les visiteurs ont l\'adresse de Cloudflare.');
        }
        if ($c['cloudflare']) {
            return self::tuile('succes', 'Derrière Cloudflare', 'Adresse du visiteur retenue : ' . Masque::ip((string) $c['ip']) . '.');
        }
        return self::tuile('neutre', 'Connexion directe', 'Sans Cloudflare.', 'Direct');
    }
}
