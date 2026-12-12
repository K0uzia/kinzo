<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\FormGuard;
use App\Core\Mailer;
use App\Core\Outbox;
use App\Core\Request;
use App\Sauvegarde\Sauvegarde;

/**
 * Tableau de bord (/admin/ : ce qui demande une action, indicateurs, graphiques sur 30 jours, état des services,
 * activité récente ; maquette docs/maquettes/admin/maquette/),
 * Système (/admin/systeme/ : tâche planifiée, sauvegardes, données de TMDB, imports, notifications, application,
 * connexion derrière Cloudflare, SPF, DKIM et DMARC, journal PHP, tout en lecture seule) et Journal
 * (/admin/journal/ : filtres dans l'adresse, une carte par jour). Maquettes : docs/maquettes/admin/README.md.
 */
final class AdminController
{
    /** GET /admin/ */
    public static function tableau(): void
    {
        $m = Garde::page();
        $id = (int) $m['id'];
        $alertes = Alertes::lister($id);
        $_SESSION['admin_alertes'] = ['membre' => $id, 't' => time(), 'n' => count($alertes)];
        $cron = Taches::lire();
        $sauvegarde = self::sauvegardes();
        Vue::page('tableau', 'Administration', $m, [
            'alertes' => $alertes,
            'compteurs' => Outbox::compteurs(),
            'nombres' => Outbox::nombres(),
            'cron' => $cron,
            'sauvegarde' => $sauvegarde,
            'membres' => Membres::chiffres(),
            'semaine' => Indicateurs::semaine(),
            'series' => Indicateurs::series(),
            'tmdb' => Etat::tmdb(),
            'notifications' => Etat::notifications(),
            'journal' => Journal::dernieres(5),
        ]);
    }

    /** GET /admin/systeme/ */
    public static function systeme(): void
    {
        $m = Garde::page();
        Vue::page('systeme', 'Système', $m, [
            'cron' => Taches::lire(),
            'sauvegarde' => self::sauvegardes(),
            'dns' => Dns::dernier(),
            'domaine' => self::domaine(),
            'tmdb' => Etat::tmdb(),
            'imports' => Etat::imports(),
            'notifications' => Etat::notifications(),
            'application' => Etat::application(),
            'journalPhp' => Etat::journalPhp(),
            'connexion' => Request::diagnostic(),
            'alerteMinutes' => (int) config('admin.cron_alerte_minutes', 30),
        ]);
    }

    /** POST /admin/systeme/dns/ : SPF, DKIM et DMARC relus dans le DNS (trois fois par minute au plus). */
    public static function dns(): void
    {
        Garde::action();
        if (FormGuard::rateLimited('admin-dns', 3, 1)) {
            Vue::retour('/admin/systeme/#messagerie', 'Beaucoup de vérifications : attends une minute.', 'erreur');
        }
        $domaine = self::domaine();
        if ($domaine === null) {
            Vue::retour('/admin/systeme/#messagerie', 'Adresse d\'expéditeur illisible : rien à vérifier.', 'erreur');
        }
        Dns::verifier($domaine);
        Vue::retour('/admin/systeme/#messagerie', 'DNS de ' . $domaine . ' relu.');
    }

    /** GET /admin/journal/?filtre=&periode=&resultat=&objet=&page= */
    public static function journal(): void
    {
        $m = Garde::page();
        $filtre = is_string($_GET['filtre'] ?? null) && isset(Journal::FILTRES[$_GET['filtre']]) ? $_GET['filtre'] : 'tout';
        $periode = is_string($_GET['periode'] ?? null) && isset(Journal::PERIODES[$_GET['periode']]) ? $_GET['periode'] : '30';
        $resultat = is_string($_GET['resultat'] ?? null) && in_array($_GET['resultat'], ['reussi', 'echec'], true) ? $_GET['resultat'] : null;
        $objetSaisi = is_string($_GET['objet'] ?? null) ? mb_substr(trim($_GET['objet']), 0, 40) : '';
        $objet = null;
        if (preg_match('/^(message|compte|r[ée]glage|liste|d[ée]fi|avis)\s*(?:n°\s*)?([1-9][0-9]{0,9})$/iu', $objetSaisi, $o) === 1) {
            $objet = [strtr(mb_strtolower($o[1]), ['é' => 'e']), (int) $o[2]];
        }
        $page = is_string($_GET['page'] ?? null) && preg_match('/^[1-9][0-9]{0,4}$/', $_GET['page']) === 1 ? (int) $_GET['page'] : 1;
        $r = Journal::lire($filtre, $periode, $page, null, $resultat, $objet);
        $parPage = (int) config('admin.journal_par_page', 50);
        $comptes = array_map(static fn (array $l): int => (int) $l['objet'], array_filter($r['lignes'], static fn (array $l): bool => $l['sorte'] === 'compte' && $l['objet'] !== null));
        Vue::page('journal', 'Journal', $m, [
            'lignes' => $r['lignes'],
            'pseudos' => Membres::pseudos(array_values($comptes)),
            'total' => $r['total'],
            'echecs' => $resultat === 'reussi' ? 0 : Journal::lire($filtre, $periode, 1, 1, 'echec', $objet)['total'],
            'filtre' => $filtre,
            'periode' => $periode,
            'resultat' => $resultat ?? '',
            'objet' => $objetSaisi,
            'objetLu' => $objet,
            'page' => $page,
            'pages' => max(1, (int) ceil($r['total'] / max(1, $parPage))),
        ]);
    }

    /**
     * État des sauvegardes en lecture seule (seuils de config/sauvegarde.php).
     * @return array{lisible: bool, nombre?: int, derniere?: ?array<string, mixed>, verification?: ?array<string, mixed>, chiffree?: bool, retention?: int}
     */
    public static function sauvegardes(): array
    {
        try {
            $s = Sauvegarde::depuisConfig();
            $liste = $s->lister();
            return [
                'lisible' => true,
                'nombre' => count($liste),
                'derniere' => $liste[0] ?? null,
                'verification' => $s->derniereVerification(),
                'chiffree' => $s->estChiffree(),
                'retention' => (int) config('sauvegarde.retention_jours', 30),
            ];
        } catch (\Throwable) {
            return ['lisible' => false];
        }
    }

    /** Domaine de l'adresse d'expéditeur (kouzia.com), sinon null. */
    private static function domaine(): ?string
    {
        $de = Mailer::resume()['expediteur'];
        $at = strrpos($de, '@');
        return $at === false ? null : strtolower(substr($de, $at + 1));
    }
}
