<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Communaute\Blocs;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\Mailer;
use App\Core\Outbox;
use App\Core\Request;
use App\Sauvegarde\Sauvegarde;

/**
 * Tableau de bord (/admin/ : ce qui demande une action, puis l'état de chaque domaine, puis les dernières actions),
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
        $signalements = Blocs::actif() ? (int) Db::run('SELECT COUNT(*) FROM (SELECT DISTINCT sorte, objet_id FROM signalements WHERE etat = ?) o', ['ouvert'])->fetchColumn() : 0;
        Vue::page('tableau', 'Administration', $m, [
            'alertes' => $alertes,
            'mode' => Mailer::mode(),
            'compteurs' => Outbox::compteurs(),
            'nombres' => Outbox::nombres(),
            'cron' => $cron,
            'sauvegarde' => $sauvegarde,
            'signalements' => $signalements,
            'membres' => Membres::chiffres(),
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

    /** GET /admin/journal/?filtre=&periode=&page= */
    public static function journal(): void
    {
        $m = Garde::page();
        $filtre = is_string($_GET['filtre'] ?? null) && isset(Journal::FILTRES[$_GET['filtre']]) ? $_GET['filtre'] : 'tout';
        $periode = is_string($_GET['periode'] ?? null) && isset(Journal::PERIODES[$_GET['periode']]) ? $_GET['periode'] : '30';
        $page = is_string($_GET['page'] ?? null) && preg_match('/^[1-9][0-9]{0,4}$/', $_GET['page']) === 1 ? (int) $_GET['page'] : 1;
        $r = Journal::lire($filtre, $periode, $page);
        $parPage = (int) config('admin.journal_par_page', 50);
        $comptes = array_map(static fn (array $l): int => (int) $l['objet'], array_filter($r['lignes'], static fn (array $l): bool => $l['sorte'] === 'compte' && $l['objet'] !== null));
        Vue::page('journal', 'Journal', $m, [
            'lignes' => $r['lignes'],
            'pseudos' => Membres::pseudos(array_values($comptes)),
            'total' => $r['total'],
            'filtre' => $filtre,
            'periode' => $periode,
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
