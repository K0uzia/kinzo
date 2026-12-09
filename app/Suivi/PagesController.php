<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Core\Db;
use App\Core\Export;
use App\Core\HttpException;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

/**
 * Pages du membre connecté : Ma liste (F9, F33), Mes stats (F10), Bienvenue (F21) et historique en CSV (F3).
 * Réservées aux comptes (visiteur renvoyé vers la connexion), noindex et jamais en cache (security.private_prefixes).
 * Paramètres d'adresse en liste blanche : une valeur inconnue revient à la valeur par défaut.
 */
final class PagesController
{
    // ---------------------------------------------------------------- Ma liste

    /** GET /liste/?statut=&type=&tri=&vue=&tout=1 */
    public static function liste(): void
    {
        $membre = self::membre();
        $statut = self::choix('statut', array_keys(Suivi::STATUTS), null);
        $type = (string) self::choix('type', array_keys(Liste::TYPES), 'tout');
        $tri = self::choix('tri', array_keys(Liste::TRIS), null);
        $vue = (string) self::choix('vue', array_keys(Liste::VUES), 'grille');
        $tout = ($_GET['tout'] ?? null) === '1';
        $donnees = Liste::lire((int) $membre['id'], $statut, $type, $tri, $tout);
        // Sans oeuvres.css : aucune de ses règles ne sert à Ma liste (8 Ko gzip de moins, page sous 100 Ko hors affiches).
        self::page('suivi/liste', 'Ma liste', ['/assets/css/liste.css', '/assets/css/suivi.css'], $donnees + [
            'types' => self::nombresParType((int) $membre['id'], $donnees['statut']),
            'statuts' => $type === 'tout' ? $donnees['compteurs'] : self::nombresParStatut((int) $membre['id']),
            'type' => $type,
            'vue' => $vue,
            'tout' => $tout,
            'retour' => SuiviController::retourCourant(),
        ], false);
    }

    /**
     * Nombre de titres du statut par type (filtre « Type » de Ma liste), avec le même repli de type que Liste::lire
     * (fiche absente du cache : film pour un film, série sinon). @return array<string, int> clés de Liste::TYPES
     */
    public static function nombresParType(int $membre, string $statut): array
    {
        $nombres = array_fill_keys(array_keys(Liste::TYPES), 0);
        $lignes = Db::run("SELECT CASE WHEN o.type IN ('film', 'serie', 'anime') THEN o.type WHEN s.media = 'film' THEN 'film' ELSE 'serie' END AS sorte, COUNT(*) AS n"
            . ' FROM suivis s LEFT JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id WHERE s.membre_id = ? AND s.statut = ? GROUP BY sorte', [$membre, $statut])->fetchAll();
        foreach ($lignes as $l) {
            $nombres[(string) $l['sorte']] = (int) $l['n'];
            $nombres['tout'] += (int) $l['n'];
        }
        return $nombres;
    }

    /** Nombre de titres par statut, tous types confondus (onglets de Ma liste). @return array<string, int> */
    public static function nombresParStatut(int $membre): array
    {
        $nombres = array_fill_keys(array_keys(Suivi::STATUTS), 0);
        foreach (Db::run('SELECT statut, COUNT(*) AS n FROM suivis WHERE membre_id = ? GROUP BY statut', [$membre])->fetchAll() as $l) {
            $nombres[(string) $l['statut']] = (int) $l['n'];
        }
        return $nombres;
    }

    /**
     * Adresse de Ma liste avec ses filtres ; les valeurs par défaut sont omises.
     * @param array<string, string|null> $filtres
     */
    public static function adresseListe(array $filtres): string
    {
        // Tri sans objet pour le statut (« Presque fini » sur Vu) : retiré ; tri par défaut du statut : omis.
        $statut = (string) ($filtres['statut'] ?? 'en_cours');
        if (isset($filtres['tri']) && !isset(Liste::tris($statut)[$filtres['tri']])) {
            $filtres['tri'] = null;
        }
        $defauts = ['type' => 'tout', 'tri' => Liste::triParDefaut($statut), 'vue' => 'grille', 'tout' => null];
        $q = array_filter($filtres, static fn (?string $v, string $k): bool => $v !== null && $v !== ($defauts[$k] ?? null), ARRAY_FILTER_USE_BOTH);
        return '/liste/' . ($q !== [] ? '?' . http_build_query($q) : '');
    }

    // ---------------------------------------------------------------- Mes stats

    /** GET /stats/?periode=tout|annee|mois */
    public static function stats(): void
    {
        $membre = self::membre();
        $periode = (string) self::choix('periode', array_keys(Stats::PERIODES), 'tout');
        // Bandeau compact et onglets de la famille du profil (profil-onglets.css) : l'onglet Mes stats y reste.
        self::page('suivi/stats', 'Mes stats', ['/assets/css/stats.css', '/assets/css/social.css', '/assets/css/profil-onglets.css'], [
            'profil' => $membre,
            'periode' => $periode,
            'stats' => Stats::calculer((int) $membre['id'], $periode),
            'jamais' => Db::run('SELECT 1 FROM visionnages WHERE membre_id = ? LIMIT 1', [(int) $membre['id']])->fetchColumn() === false,
        ], false);
    }

    // ---------------------------------------------------------------- Bienvenue

    /**
     * GET /bienvenue/?n=12 : les titres les plus connus un par un (F21, P7), « Vu » ou « Pas vu ».
     * Un titre déjà dans la liste du membre est sauté. ?fin=1 ou plus rien à proposer : écran de fin.
     */
    public static function bienvenue(): void
    {
        $membre = self::membre();
        $id = (int) $membre['id'];
        $titres = self::titresConnus();
        $total = count($titres);
        $n = is_string($_GET['n'] ?? null) && preg_match('/^[1-9][0-9]{0,2}$/', $_GET['n']) === 1 ? (int) $_GET['n'] : 1;
        $suivis = Suivi::lignes($id, $titres);
        $rang = null;
        if (($_GET['fin'] ?? null) !== '1') {
            for ($i = $n; $i <= $total; $i++) {
                $t = $titres[$i - 1];
                if (!isset($suivis[$t['media'] . ':' . (int) $t['tmdb_id']])) {
                    $rang = $i;
                    break;
                }
            }
        }
        self::page('suivi/bienvenue', 'Remplir ma liste', ['/assets/css/liste.css', '/assets/css/suivi.css'], [
            'titre' => $rang !== null ? $titres[$rang - 1] : null,
            'rang' => $rang,
            'total' => $total,
            'dansListe' => (int) Db::run('SELECT COUNT(*) FROM suivis WHERE membre_id = ?', [$id])->fetchColumn(),
            'sansOnglets' => true,
            'scripts' => ['/assets/js/bienvenue.js'],
        ], false);
    }

    /**
     * Les plus connus chez TMDB, films et séries en alternance (40 au plus), depuis le cache des classements.
     * @return list<array<string, mixed>>
     */
    public static function titresConnus(): array
    {
        $films = Catalogue::connus('film');
        $series = Catalogue::connus('serie');
        $titres = [];
        for ($i = 0; $i < max(count($films), count($series)); $i++) {
            foreach ([$films[$i] ?? null, $series[$i] ?? null] as $t) {
                if ($t !== null) {
                    $titres[] = $t;
                }
            }
        }
        return $titres;
    }

    // ---------------------------------------------------------------- historique en CSV

    /** GET /compte/mes-donnees.csv : compte, titres suivis et chaque visionnage, pour un tableur (F3, RGPD art. 20). */
    public static function csv(): void
    {
        $membre = self::membre();
        Export::telecharger('mes-donnees-kinzo-' . date('Y-m-d'), 'csv', self::lignesCsv((int) $membre['id']));
        exit;
    }

    /**
     * Lignes du CSV : en-tête, compte, un titre par ligne, puis un visionnage par ligne (du plus ancien au plus récent).
     * Les cellules qui commencent par =, +, -, @, tabulation ou retour sont neutralisées par Export (apostrophe).
     * « Sans date » : oui pour un visionnage importé sans date (sa date est alors celle de l'import).
     * @return \Generator<int, list<string|int|float|null>>
     */
    public static function lignesCsv(int $membre): \Generator
    {
        yield ['Rubrique', 'Titre', 'Type', 'Identifiant TMDB', 'Saison', 'Épisode', 'Passage', 'Statut', 'Fois vu', 'Note sur 5', 'Date', 'Valeur', 'Sans date'];
        $compte = MembreAuth::exporter($membre)['compte'] ?? [];
        foreach (['pseudo' => 'Pseudo', 'email' => 'Adresse e-mail', 'avatar' => 'Avatar', 'visibilite' => 'Visibilité du profil', 'cree_le' => 'Compte créé le'] as $cle => $libelle) {
            yield ['Compte', $libelle, null, null, null, null, null, null, null, null, null, isset($compte[$cle]) ? (string) $compte[$cle] : null, null];
        }
        $titres = Db::run('SELECT s.media, s.tmdb_id, s.statut, s.fois, s.note, COALESCE(s.ajoute_le, s.maj_le) AS ajoute_le, o.titre, o.type'
            . ' FROM suivis s LEFT JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id WHERE s.membre_id = ? ORDER BY ajoute_le, s.id', [$membre]);
        foreach ($titres as $t) {
            yield ['Ma liste', $t['titre'] ?? null, Format::type((string) ($t['type'] ?? $t['media'])), (int) $t['tmdb_id'], null, null, null,
                Suivi::STATUTS[$t['statut']] ?? (string) $t['statut'], (int) $t['fois'], $t['note'] !== null ? (int) $t['note'] / 2 : null, (string) $t['ajoute_le'], null, null];
        }
        foreach (Durees::visionnages($membre) as $v) {
            yield ['Visionnage', $v['titre'], Format::type($v['type']), $v['tmdb_id'], $v['saison'], $v['episode'], $v['passage'], null, null, null, $v['vu_le'], $v['duree'] . ' min', $v['sans_date'] ? 'oui' : 'non'];
        }
    }

    // ---------------------------------------------------------------- outils

    /** @return array<string, mixed> membre connecté, sinon redirection vers la connexion (retour sur cette page) */
    private static function membre(): array
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        $membre = MembreAuth::current();
        if ($membre !== null) {
            return $membre;
        }
        $retour = MembreController::retour($_SERVER['REQUEST_URI'] ?? null);
        throw HttpException::redirect(MembreMails::chemin('connexion/') . ($retour !== null ? '?retour=' . rawurlencode($retour) : ''));
    }

    /** Valeur d'un paramètre d'adresse en liste blanche, sinon $defaut. @param list<string> $permis */
    private static function choix(string $nom, array $permis, ?string $defaut): ?string
    {
        $v = $_GET[$nom] ?? null;
        return is_string($v) && in_array($v, $permis, true) ? $v : $defaut;
    }

    /** @param list<string> $styles @param array<string, mixed> $donnees @param bool $oeuvres avec la feuille des fiches */
    private static function page(string $gabarit, string $titre, array $styles, array $donnees, bool $oeuvres = true): void
    {
        View::render($gabarit, $donnees + [
            'title' => $titre . ' · Kinzo',
            'noindex' => true,
            'styles' => [...($oeuvres ? ['/assets/css/oeuvres.css'] : []), ...$styles],
        ], (string) config('app.layout', 'layout'));
    }
}
