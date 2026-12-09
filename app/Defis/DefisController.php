<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Defis;

use App\Communaute\Acces;
use App\Communaute\Blocs;
use App\Communaute\ListesPerso;
use App\Communaute\Moderation;
use App\Communaute\Votes;
use App\Core\HttpException;
use App\Core\Session;
use App\Listes\Listes;
use App\Social\Profils;
use App\Suivi\SuiviController;

/**
 * Pages et envois des défis (F24 ; maquettes docs/maquettes/defis.md et defis-fiche.md).
 * /defis/ : défi du mois, mes défis, calendrier de Kinzo, défis publics des membres classés par votes, lancer un défi,
 * mes badges. /defis/{slug}/ : un défi (règle, progression, badges à gagner, classement entre amis, titres qui comptent,
 * titres à cocher d'une source ; cœur, vote et signalement d'un défi public d'un autre ; chez son auteur : modifier,
 * supprimer). Pages réservées aux comptes, noindex, jamais en cache (Acces) ; un défi invisible répond la même 404 qu'un
 * défi inconnu. Envois sous /suivi/defis/ (POST, CSRF, redirection 303) ; avec JavaScript, sans rechargement (zones.js).
 */
final class DefisController
{
    private const FORM_NOUVEAU = 'defi-nouveau';
    private const FORM_MODIFIER = 'defi-modifier';
    /** Titres à cocher montrés sur la page d'un défi tiré d'une liste. */
    public const A_COCHER = 24;

    /** GET /defis/?lancer=1 (volet « Lancer un défi » ouvert) */
    public static function index(): void
    {
        self::actif();
        $membre = Acces::membre();
        $id = (int) $membre['id'];
        Badges::actualiser($id);
        $rejoints = Defis::rejoints($id);
        $moisCourant = Defis::kinzoDuMois((int) date('Y'), (int) date('n'));
        // Défis publics des autres, sans ceux déjà rejoints (ils sont dans « Mes défis »).
        $publics = array_values(array_filter(Defis::publics($id, (int) config('defis.publics_montres', 12) + 12), static fn (array $d): bool => !Defis::participe($id, $d)));
        $publics = array_slice($publics, 0, (int) config('defis.publics_montres', 12));
        $suivis = [];
        $apercus = [];
        foreach ([...$rejoints, ...($moisCourant !== null ? [$moisCourant] : [])] as $d) {
            // Défi du mois déjà rejoint : une seule lecture.
            if (!isset($suivis[self::cle($d)])) {
                $suivis[self::cle($d)] = self::resume($id, $d);
                $apercus[self::cle($d)] = Defis::apercu($d, $id);
            }
        }
        foreach ($publics as $d) {
            $apercus[self::cle($d)] ??= Defis::apercu($d, $id);
        }
        Acces::page('defis/index', 'Défis', [
            'moisCourant' => $moisCourant,
            'rejoints' => $rejoints,
            'suivis' => $suivis,
            'apercus' => $apercus,
            'lancer' => ($_GET['lancer'] ?? null) === '1',
            'kinzoRejoints' => array_column(array_filter($rejoints, static fn (array $d): bool => $d['origine'] === 'kinzo'), 'slug'),
            'calendrier' => Defis::prochains(),
            'publics' => $publics,
            'participants' => self::nombres($publics),
            'moi' => $id,
            'pseudo' => (string) $membre['pseudo'],
            'saisie' => Session::old(self::FORM_NOUVEAU),
            'listes' => ListesPerso::duMembre($id, $id),
            'message' => Blocs::message('defi-' . ($moisCourant['slug'] ?? '')),
            'badges' => Badges::duMembre($id, $id),
        ], ['/assets/css/listes.css', '/assets/css/espace-membre.css', '/assets/css/defis.css'], ['/assets/js/zones.js']);
    }

    /** GET /defis/{slug}/?tout=1 */
    public static function defi(string $slug): void
    {
        self::actif();
        $membre = Acces::membre();
        $id = (int) $membre['id'];
        $d = Defis::visible($id, $slug);
        if ($d === null) {
            throw HttpException::notFound(Defis::INTROUVABLE);
        }
        Badges::actualiser($id);
        $moi = $d['origine'] === 'membre' && $d['membre_id'] === $id;
        $participe = Defis::participe($id, $d);
        $public = $d['origine'] === 'membre' && $d['visibilite'] === 'public' && $d['masque_le'] === null;
        $retour = SuiviController::retourCourant();
        $p = Progression::calculer($id, $d);
        $aCocher = self::aCocher($id, $d);
        $tout = ($_GET['tout'] ?? null) === '1';
        $idees = $aCocher === [] && Defis::etat($d) !== 'fini' && $d['masque_le'] === null ? Defis::idees($d, $id, 6) : [];
        Acces::page('defis/defi', $d['nom'], [
            'defi' => $d,
            'moi' => $moi,
            'participe' => $participe,
            'depuis' => Defis::rejointLe($id, $d),
            'progression' => $p,
            'classement' => Progression::classement($id, $d),
            'aCocher' => $tout ? $aCocher : array_slice($aCocher, 0, self::A_COCHER),
            'nombreACocher' => count($aCocher),
            'tout' => $tout,
            'apercu' => Defis::apercu($d, $id),
            'idees' => $idees,
            'etats' => $aCocher !== [] ? ListesPerso::etats($id, $aCocher) : [],
            'badges' => self::paliers($id, $d),
            'auteurVisible' => $d['origine'] === 'membre' && Profils::peutVoir($id, (int) $d['membre_id'], (string) $d['profil_visibilite']),
            'retour' => $retour,
            'coeur' => $d['origine'] === 'membre' && !$moi ? Blocs::coeur($id, 'defi', (int) $d['id'], (string) $d['nom'], $retour) : '',
            'vote' => $public && !$moi ? ['mien' => Votes::mien($id, 'defi', (int) $d['id']), 'score' => Votes::score('defi', (int) $d['id']), 'message' => Blocs::refus('vote-defi-' . $d['id'])] : null,
            'score' => $public ? Votes::score('defi', (int) $d['id']) : null,
            'signaler' => $public && !$moi ? ['deja' => Moderation::dejaSignale($id, 'defi', (int) $d['id']), 'message' => Blocs::message('signaler-defi-' . $d['id'])] : null,
            'message' => Blocs::message('defi-' . $d['slug']),
            'saisie' => $moi ? Session::old(self::FORM_MODIFIER) : [],
        ], ['/assets/css/listes.css', '/assets/css/suivi.css', ...($moi ? ['/assets/css/espace-membre.css'] : []), '/assets/css/defis.css'], ['/assets/js/zones.js', ...($aCocher !== [] ? ['/assets/js/suivi.js'] : [])]);
    }

    // ---------------------------------------------------------------- envois

    /** POST /suivi/defis/rejoindre/ : defi (adresse), retour */
    public static function rejoindre(): void
    {
        $m = Acces::membrePost();
        $d = self::poste($m);
        $r = Defis::rejoindre((int) $m['id'], $d);
        Blocs::poser($r['message'], $r['etat'] === 'ok' ? 'succes' : 'erreur', 'defi-' . $d['slug']);
        throw HttpException::redirect(Acces::retour($d['adresse']));
    }

    /** POST /suivi/defis/quitter/ : defi (adresse), retour */
    public static function quitter(): void
    {
        $m = Acces::membrePost();
        $d = self::poste($m);
        $ok = Defis::quitter((int) $m['id'], $d);
        Blocs::poser($ok ? 'Tu as quitté le défi. Tes badges restent à toi.' : 'Tu ne faisais pas partie de ce défi.', $ok ? 'succes' : 'info', 'defi-' . $d['slug']);
        throw HttpException::redirect(Acces::retour($d['adresse']));
    }

    /** POST /suivi/defis/creer/ */
    public static function creer(): void
    {
        $m = Acces::membrePost();
        $r = Defis::creer((int) $m['id'], $_POST);
        if ($r['etat'] !== 'ok' || $r['defi'] === null) {
            Session::old(self::FORM_NOUVEAU, ['valeurs' => self::saisie(), 'erreurs' => $r['erreurs'], 'message' => $r['message']]);
            throw HttpException::redirect('/defis/#lancer');
        }
        Session::flash($r['message'] . ' Invite tes amis en leur donnant l\'adresse de cette page.', 'succes');
        throw HttpException::redirect($r['defi']['adresse']);
    }

    /** POST /suivi/defis/modifier/ : defi (id), nom, description, visibilite, sur_profil */
    public static function modifier(): void
    {
        $m = Acces::membrePost();
        $d = self::sien($m, Acces::entier('defi'));
        $r = Defis::modifier((int) $m['id'], (int) $d['id'], $_POST);
        if ($r['etat'] === 'erreur') {
            Session::old(self::FORM_MODIFIER, ['valeurs' => self::saisie(), 'erreurs' => $r['erreurs'], 'message' => $r['message']]);
            throw HttpException::redirect($d['adresse'] . '#modifier');
        }
        Session::flash($r['message'], 'succes');
        throw HttpException::redirect($d['adresse']);
    }

    /** POST /suivi/defis/supprimer/ : defi (id) */
    public static function supprimer(): void
    {
        $m = Acces::membrePost();
        $d = self::sien($m, Acces::entier('defi'));
        Defis::supprimer((int) $m['id'], (int) $d['id']);
        Session::flash('Défi « ' . $d['nom'] . ' » supprimé. Les badges déjà gagnés restent à ceux qui les ont.', 'succes');
        throw HttpException::redirect('/defis/');
    }

    // ---------------------------------------------------------------- outils

    /** Migration 510 absente (serveur pas encore migré) : les pages n'existent pas encore. */
    private static function actif(): void
    {
        if (!Defis::actif()) {
            throw HttpException::notFound();
        }
    }

    /** Progression et rang de $membre sur un défi, pour une carte. @param array<string, mixed> $d @return array<string, mixed> */
    public static function resume(int $membre, array $d): array
    {
        $participe = Defis::participe($membre, $d);
        $classement = $participe ? Progression::classement($membre, $d) : [];
        $rang = null;
        foreach ($classement as $c) {
            if ($c['moi']) {
                $rang = $c['rang'];
            }
        }
        // Un rang n'a de sens qu'une fois quelqu'un parti : à zéro partout, pas de « 1er sur 3 ».
        $partis = array_filter($classement, static fn (array $c): bool => $c['valeur'] > 0) !== [];
        return ['participe' => $participe, 'progression' => Progression::calculer($membre, $d), 'rang' => count($classement) > 1 && $partis ? $rang : null, 'sur' => count($classement)];
    }

    /** @param array<string, mixed> $d */
    public static function cle(array $d): string
    {
        return $d['origine'] === 'kinzo' ? 'k:' . $d['slug'] : 'd:' . $d['id'];
    }

    /** Nombre de participants de chaque défi public (aussi pour Explorer). @param list<array<string, mixed>> $defis @return array<int, int> */
    public static function nombres(array $defis): array
    {
        $ids = array_map(static fn (array $d): int => (int) $d['id'], $defis);
        if ($ids === []) {
            return [];
        }
        $sortie = array_fill_keys($ids, 0);
        foreach (\App\Core\Db::run('SELECT defi_id, COUNT(*) AS n FROM defis_participations WHERE defi_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ') GROUP BY defi_id', $ids)->fetchAll() as $l) {
            $sortie[(int) $l['defi_id']] = (int) $l['n'];
        }
        return $sortie;
    }

    /**
     * Titres à cocher d'un défi tiré d'une source que le lecteur peut voir (Incontournable, liste perso visible), pas
     * encore vus, filtrés par type : forme des titres des Incontournables (cache des fiches). Vide sinon.
     * @param array<string, mixed> $d @return list<array<string, mixed>>
     */
    private static function aCocher(int $membre, array $d): array
    {
        if (Defis::etat($d) === 'fini' || $d['masque_le'] !== null) {
            return [];
        }
        $titres = [];
        if ($d['source'] === 'incontournable' && Listes::definition((string) $d['incontournable']) !== null) {
            $titres = Listes::titres((string) $d['incontournable'], false);
        } elseif ($d['source'] === 'liste' && $d['liste_id'] !== null) {
            $l = ListesPerso::parId((int) $d['liste_id']);
            if ($l !== null && ListesPerso::peutVoir($membre, $l)) {
                foreach (ListesPerso::titres($l['id']) as $t) {
                    if ($t['oeuvre'] !== null) {
                        $titres[] = $t['oeuvre'] + ['rang' => $t['rang']];
                    }
                }
            }
        }
        $titres = array_values(array_filter($titres, static fn (array $t): bool => $d['type'] === null || $t['type'] === $d['type']));
        if ($titres === []) {
            return [];
        }
        $etats = ListesPerso::etats($membre, $titres);
        return array_values(array_filter($titres, static fn (array $t): bool => !($etats[$t['media'] . ':' . $t['tmdb_id']]['vu'] ?? false)));
    }

    /** Badges 25, 50 et 100 % de ce défi : gagnés ou non, et combien il en faut. @param array<string, mixed> $d @return list<array{palier: int, gagne: bool, seuil: int}> */
    private static function paliers(int $membre, array $d): array
    {
        $sorte = $d['origine'] === 'kinzo' ? 'defi_kinzo' : 'defi';
        $cle = $d['origine'] === 'kinzo' ? $d['slug'] : (string) $d['id'];
        $gagnes = array_map('intval', \App\Core\Db::run('SELECT palier FROM badges WHERE membre_id = ? AND sorte = ? AND cle = ?', [$membre, $sorte, $cle])->fetchAll(\PDO::FETCH_COLUMN));
        return array_map(static fn (int $p): array => ['palier' => $p, 'gagne' => in_array($p, $gagnes, true), 'seuil' => (int) ceil((int) $d['objectif'] * $p / 100)], Listes::PALIERS);
    }

    /** Défi posté (adresse) que ce membre voit, sinon 404 identique. @param array<string, mixed> $m @return array<string, mixed> */
    private static function poste(array $m): array
    {
        $slug = $_POST['defi'] ?? null;
        $d = is_string($slug) ? Defis::visible((int) $m['id'], $slug) : null;
        if ($d === null) {
            throw HttpException::notFound(Defis::INTROUVABLE);
        }
        return $d;
    }

    /** @param array<string, mixed> $m @return array<string, mixed> défi du membre connecté, sinon 404 */
    private static function sien(array $m, int $id): array
    {
        $d = Defis::parId($id);
        if ($d === null || $d['membre_id'] !== (int) $m['id']) {
            throw HttpException::notFound(Defis::INTROUVABLE);
        }
        return $d;
    }

    /** Saisie rendue au formulaire (textes seuls, bornés). @return array<string, string> */
    private static function saisie(): array
    {
        $s = [];
        foreach (['nom' => Defis::NOM_MAX, 'description' => Defis::DESCRIPTION_MAX, 'visibilite' => 10, 'sur_profil' => 1, 'debut' => 10, 'fin' => 10, 'mesure' => 10, 'objectif' => 4, 'type' => 10, 'genre' => 30, 'base' => 80] as $champ => $max) {
            $s[$champ] = is_string($_POST[$champ] ?? null) ? mb_substr($_POST[$champ], 0, 2 * $max) : '';
        }
        return $s;
    }
}
