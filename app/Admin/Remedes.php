<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Mailer;
use App\Core\Migrator;
use App\Core\Outbox;
use App\Import\Import;
use App\Oeuvres\Catalogue;
use App\Sauvegarde\Sauvegarde;

/**
 * Remèdes de la page Système : une action par carte en Attention ou Erreur (POST /admin/systeme/<action>/). Chacune
 * passe la garde de la zone (Garde::action : origine, jeton CSRF, rôle, code), une limite de débit, est notée au journal
 * sans aucune valeur (nombres et états seulement), puis rend son résultat dans sa carte (Vue::garder, lu par la page),
 * sans JavaScript. Les travaux longs sont bornés (lot, secondes) et le reste demeure à la tâche planifiée.
 */
final class Remedes
{
    public const ADRESSE = '/admin/systeme/';

    /** action => [carte de la page, envois permis, minutes] */
    public const LIMITES = [
        'sauvegarder' => ['sauvegardes', 3, 15],
        'verifier' => ['sauvegardes', 5, 15],
        'lancer' => ['tache', 3, 15],
        'tmdb' => ['tmdb', 3, 15],
        'imports' => ['imports', 5, 15],
        'relancer' => ['emails', 3, 5],
        'dns' => ['messagerie', 3, 1],
        'cles' => ['notifications', 3, 15],
        'mandataires' => ['connexion', 10, 15],
        'migrations' => ['serveur', 3, 15],
    ];

    /** POST /admin/systeme/sauvegarder/ : sauvegarde chiffrée, puis vérifiée. */
    public static function sauvegarder(): void
    {
        $admin = self::entree('sauvegarder');
        self::temps(120);
        try {
            $s = Sauvegarde::depuisConfig();
            $taille = is_file($s->base()) ? (int) filesize($s->base()) : 0;
            $max = (int) config('admin.sauvegarde_site_mo', 200) * 1048576;
            if ($taille > $max) {
                Journal::ecrire($admin, 'systeme.sauvegarde', null, null, false, 'base trop grosse pour le site');
                self::resultat('sauvegarder', 'erreur', 'Base de plus de ' . intdiv($max, 1048576) . ' Mo : en SSH, php scripts/sauvegarde.php creer.');
            }
            $r = $s->creer('manuelle');
            $v = $s->verifier($r['fichier']);
            $s->memoriserVerification($v);
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            error_log('Sauvegarde depuis l\'administration : ' . $e->getMessage());
            Journal::ecrire($admin, 'systeme.sauvegarde', null, null, false, 'échec de la sauvegarde');
            self::resultat('sauvegarder', 'erreur', 'Sauvegarde impossible : ' . Masque::texte($e->getMessage(), 160));
        }
        Journal::ecrire($admin, 'systeme.sauvegarde', null, null, $v['ok'], $v['ok'] ? 'faite et vérifiée' : 'faite, vérification en échec');
        self::resultat('sauvegarder', $v['ok'] ? 'succes' : 'erreur', $v['ok']
            ? 'Sauvegarde faite (' . Format::taille((int) $r['taille']) . ') et vérifiée.'
            : 'Sauvegarde faite, mais la vérification échoue : ' . Masque::texte(implode(' ; ', $v['problemes']), 160));
    }

    /** POST /admin/systeme/verifier/ : vérification complète de la plus récente. */
    public static function verifier(): void
    {
        $admin = self::entree('verifier');
        self::temps(120);
        try {
            $s = Sauvegarde::depuisConfig();
            $plus = $s->plusRecente();
            if ($plus === null) {
                Journal::ecrire($admin, 'systeme.verification', null, null, false, 'aucune sauvegarde');
                self::resultat('verifier', 'erreur', 'Aucune sauvegarde à vérifier.');
            }
            $v = $s->verifier($plus['fichier']);
            $s->memoriserVerification($v);
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            error_log('Vérification depuis l\'administration : ' . $e->getMessage());
            Journal::ecrire($admin, 'systeme.verification', null, null, false, 'échec de la lecture');
            self::resultat('verifier', 'erreur', 'Vérification impossible : ' . Masque::texte($e->getMessage(), 160));
        }
        Journal::ecrire($admin, 'systeme.verification', null, null, $v['ok'], $v['ok'] ? 'sauvegarde valide' : 'sauvegarde inutilisable');
        self::resultat('verifier', $v['ok'] ? 'succes' : 'erreur', $v['ok']
            ? 'Sauvegarde du ' . Format::moment((string) $plus['date']) . ' vérifiée : valide.'
            : 'Sauvegarde inutilisable : ' . Masque::texte(implode(' ; ', $v['problemes']), 160));
    }

    /** POST /admin/systeme/lancer/ : un passage de la tâche planifiée, sans ses tâches longues, sous son verrou. */
    public static function lancer(): void
    {
        $admin = self::entree('lancer');
        self::temps(90);
        $r = Planifiee::lancer(true, (float) config('admin.lancer_secondes', 20));
        if ($r['statut'] === 'occupe') {
            Journal::ecrire($admin, 'systeme.tache', null, null, false, 'passage déjà en cours');
            self::resultat('lancer', 'erreur', 'Un passage est déjà en cours : réessaie dans quelques minutes.');
        }
        $echecs = $r['faites'] - $r['reussies'];
        Journal::ecrire($admin, 'systeme.tache', null, null, $echecs === 0, $r['reussies'] . ' réussies, ' . $echecs . ' en échec, ' . $r['laissees'] . ' laissées');
        self::resultat('lancer', $echecs === 0 ? 'succes' : 'erreur', $r['reussies'] . ' tâches réussies' . ($echecs > 0 ? ', ' . $echecs . ' en échec' : '')
            . ($r['laissees'] > 0 ? ', ' . $r['laissees'] . ' longues laissées à la tâche planifiée.' : '.'));
    }

    /** POST /admin/systeme/tmdb/ : un lot borné de fiches relues chez TMDB, puis la purge des 180 jours. */
    public static function tmdb(): void
    {
        $admin = self::entree('tmdb');
        self::temps(90);
        try {
            $relues = Catalogue::rafraichir(max(1, (int) config('admin.tmdb_lot', 10)));
            $supprimees = Catalogue::purger();
        } catch (\Throwable $e) {
            error_log('Rafraîchissement TMDB depuis l\'administration : ' . $e->getMessage());
            Journal::ecrire($admin, 'systeme.tmdb', null, null, false, 'échec');
            self::resultat('tmdb', 'erreur', 'Rafraîchissement impossible : détail dans le journal PHP.');
        }
        Journal::ecrire($admin, 'systeme.tmdb', null, null, true, $relues . ' relues, ' . $supprimees . ' supprimées');
        self::resultat('tmdb', 'succes', $relues . ($relues > 1 ? ' fiches relues, ' : ' fiche relue, ') . $supprimees . ($supprimees > 1 ? ' supprimées.' : ' supprimée.'));
    }

    /** POST /admin/systeme/imports/ : imports bloqués (verrou trop vieux) repris, un lot borné en secondes. */
    public static function imports(): void
    {
        $admin = self::entree('imports');
        self::temps(60);
        $verrou = date('Y-m-d H:i:s', time() - 2 * max(60, (int) (Import::reglage('verrou_secondes') ?? 300)));
        $ids = Db::run('SELECT id FROM imports WHERE etat = ? AND verrou_le IS NOT NULL AND verrou_le < ? ORDER BY id', ['en_cours', $verrou])->fetchAll(\PDO::FETCH_COLUMN);
        $debut = microtime(true);
        $budget = (float) config('admin.imports_secondes', 15);
        $repris = 0;
        $lignes = 0;
        $panne = false;
        foreach ($ids as $id) {
            $reste = $budget - (microtime(true) - $debut);
            if ($reste <= 0) {
                break;
            }
            $r = Import::avancer((int) $id, ['titres' => 50, 'lignes' => 1000, 'secondes' => $reste]);
            if (!$r['occupe']) {
                $repris++;
                $lignes += $r['lignes'];
            }
            if ($r['panne']) {
                $panne = true;
                break;
            }
        }
        Journal::ecrire($admin, 'systeme.imports', null, null, $ids === [] || $repris > 0, $repris . ' repris sur ' . count($ids) . ', ' . $lignes . ' lignes');
        if ($ids === []) {
            self::resultat('imports', 'succes', 'Aucun import bloqué.');
        }
        self::resultat('imports', $repris > 0 ? 'succes' : 'erreur', $repris . ' import' . ($repris > 1 ? 's repris' : ' repris') . ', ' . $lignes . ' ligne' . ($lignes > 1 ? 's' : '') . ' importée' . ($lignes > 1 ? 's' : '')
            . ($panne ? ' ; TMDB ne répond pas, la suite au prochain passage.' : ($repris < count($ids) ? ' ; la suite au prochain passage.' : '.')));
    }

    /** POST /admin/systeme/relancer/ : e-mails abandonnés relancés, chacun une fois et seulement si son lien vaut encore. */
    public static function relancer(): void
    {
        $admin = self::entree('relancer');
        $ids = Db::run('SELECT id FROM outbox WHERE failed_at IS NOT NULL ORDER BY id LIMIT 200')->fetchAll(\PDO::FETCH_COLUMN);
        $compte = ['ok' => 0, 'perime' => 0, 'deja' => 0, 'introuvable' => 0];
        foreach ($ids as $id) {
            $r = Outbox::relancer((int) $id);
            $compte[$r] = ($compte[$r] ?? 0) + 1;
            Journal::ecrire($admin, 'emails.relance', 'message', (int) $id, $r === 'ok', match ($r) {
                'ok' => null, 'perime' => 'lien périmé', 'deja' => 'déjà relancé', default => 'message introuvable',
            });
        }
        if ($compte['ok'] > 0) {
            Outbox::flushAfterResponse();
        }
        $refus = array_filter(['lien périmé' => $compte['perime'], 'déjà relancé' => $compte['deja']]);
        self::resultat('relancer', $compte['ok'] > 0 ? 'succes' : 'erreur', ($ids === [] ? 'Aucun e-mail abandonné.' : $compte['ok'] . ' relancé' . ($compte['ok'] > 1 ? 's' : ''))
            . ($refus !== [] ? ', ' . implode(', ', array_map(static fn (string $k, int $n): string => $n . ' ' . $k, array_keys($refus), $refus)) . '.' : ($ids === [] ? '' : '.')));
    }

    /** POST /admin/systeme/dns/ : SPF, DKIM et DMARC relus dans le DNS. */
    public static function dns(): void
    {
        $admin = self::entree('dns');
        $de = Mailer::resume()['expediteur'];
        $at = strrpos($de, '@');
        $domaine = $at === false ? null : strtolower(substr($de, $at + 1));
        try {
            if ($domaine === null) {
                throw new \InvalidArgumentException('domaine absent');
            }
            $r = Dns::verifier($domaine);
        } catch (\InvalidArgumentException) {
            Journal::ecrire($admin, 'systeme.dns', null, null, false, 'adresse d\'expéditeur illisible');
            self::resultat('dns', 'erreur', 'Adresse d\'expéditeur illisible : rien à vérifier.');
        }
        $etats = ['present' => 'présent', 'absent' => 'absent', 'a-verifier' => 'à vérifier'];
        $resume = implode(', ', array_map(static fn (string $c): string => strtoupper($c) . ' ' . ($etats[$r[$c]] ?? 'à vérifier'), ['spf', 'dkim', 'dmarc']));
        $bon = $r['spf'] === 'present' && $r['dkim'] === 'present' && $r['dmarc'] === 'present';
        Journal::ecrire($admin, 'systeme.dns', null, null, true, $resume);
        self::resultat('dns', $bon ? 'succes' : 'erreur', 'Relu : ' . $resume . '.');
    }

    /** POST /admin/systeme/cles/ : paire VAPID créée et gardée en base (clé privée chiffrée), jamais réaffichée. */
    public static function cles(): void
    {
        $admin = self::entree('cles');
        $r = Reglages::creerVapid();
        Journal::ecrire($admin, 'systeme.cles', 'reglage', null, $r === 'ok', match ($r) { 'ok' => null, 'existantes' => 'clés déjà en service', default => 'création impossible' });
        self::resultat('cles', $r === 'ok' ? 'succes' : 'erreur', match ($r) {
            'ok' => 'Clés créées : les membres peuvent activer les notifications.',
            'existantes' => 'Des clés sont déjà en service : rien de changé.',
            default => 'Création impossible : extension openssl de PHP absente ou en panne (détail dans le journal PHP).',
        });
    }

    /** POST /admin/systeme/mandataires/ : Cloudflare et, ou, plages CIDR ; « effacer » revient au .env. */
    public static function mandataires(): void
    {
        $admin = self::entree('mandataires');
        if (($_POST['effacer'] ?? '') === '1') {
            $fait = Reglages::effacerMandataires();
            Journal::ecrire($admin, 'systeme.mandataires', 'reglage', null, $fait, $fait ? 'retour au .env' : 'rien à effacer');
            self::resultat('mandataires', 'succes', $fait ? 'Réglage effacé : le .env du serveur reprend la main.' : 'Rien à effacer.');
        }
        $cloudflare = ($_POST['cloudflare'] ?? '') === '1';
        $plages = is_string($_POST['plages'] ?? null) ? (string) $_POST['plages'] : '';
        $r = Reglages::enregistrerMandataires($cloudflare, $plages);
        if (!$r['ok']) {
            Journal::ecrire($admin, 'systeme.mandataires', 'reglage', null, false, 'saisie refusée');
            Vue::garder('mandataires', ['plages' => mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $plages), 0, 500), 'cloudflare' => $cloudflare, 'erreur' => (string) $r['erreur']]);
            self::resultat('mandataires', 'erreur', (string) $r['erreur']);
        }
        $mots = explode(',', $r['valeur']);
        $autres = count(array_filter($mots, static fn (string $m): bool => $m !== 'cloudflare'));
        $quoi = implode(' et ', array_filter([in_array('cloudflare', $mots, true) ? 'Cloudflare' : null, $autres > 0 ? $autres . ' plage' . ($autres > 1 ? 's' : '') : null]));
        Journal::ecrire($admin, 'systeme.mandataires', 'reglage', null, true, $quoi);
        self::resultat('mandataires', 'succes', 'Mandataires enregistrés : ' . $quoi . '.');
    }

    /** POST /admin/systeme/migrations/ : sauvegarde de sécurité, puis migrations en attente appliquées. */
    public static function migrations(): void
    {
        $admin = self::entree('migrations');
        self::temps(120);
        $attente = Etat::application()['attente'];
        if ($attente === []) {
            Journal::ecrire($admin, 'systeme.migrations', null, null, true, 'aucune en attente');
            self::resultat('migrations', 'succes', 'Aucune migration en attente.');
        }
        try {
            $s = Sauvegarde::depuisConfig()->creer('avant-migration');
        } catch (\Throwable $e) {
            error_log('Migrations depuis l\'administration : sauvegarde impossible : ' . $e->getMessage());
            Journal::ecrire($admin, 'systeme.migrations', null, null, false, 'sauvegarde de sécurité impossible');
            self::resultat('migrations', 'erreur', 'Sauvegarde de sécurité impossible : rien n\'a été appliqué.');
        }
        try {
            $faites = Migrator::run();
        } catch (\Throwable $e) {
            error_log('Migrations depuis l\'administration : ' . $e->getMessage());
            Journal::ecrire($admin, 'systeme.migrations', null, null, false, 'échec d\'une migration');
            self::resultat('migrations', 'erreur', 'Une migration échoue (détail dans le journal PHP). Sauvegarde d\'avant : ' . $s['nom'] . '.');
        }
        Journal::ecrire($admin, 'systeme.migrations', null, null, true, count($faites) . ' appliquées');
        self::resultat('migrations', 'succes', count($faites) . (count($faites) > 1 ? ' migrations appliquées' : ' migration appliquée') . ', après la sauvegarde ' . $s['nom'] . '.');
    }

    /** Garde de la zone, puis limite de débit de l'action. @return int administrateur */
    private static function entree(string $action): int
    {
        $m = Garde::action();
        [, $max, $minutes] = self::LIMITES[$action];
        if (FormGuard::rateLimited('admin-systeme-' . $action, $max, $minutes)) {
            self::resultat($action, 'erreur', 'Déjà lancé plusieurs fois : attends ' . $minutes . ($minutes > 1 ? ' minutes.' : ' minute.'));
        }
        return (int) $m['id'];
    }

    private static function temps(int $secondes): void
    {
        if (function_exists('set_time_limit')) {
            set_time_limit($secondes);
        }
    }

    /** Résultat montré dans la carte de l'action, puis retour à cette carte. */
    private static function resultat(string $action, string $ton, string $texte): never
    {
        $carte = self::LIMITES[$action][0];
        Alertes::oublier();
        Vue::garder('remede', ['carte' => $carte, 'ton' => $ton === 'succes' ? 'succes' : 'erreur', 'texte' => $texte]);
        throw HttpException::redirect(self::ADRESSE . '#' . $carte);
    }
}
