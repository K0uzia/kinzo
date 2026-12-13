<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Oeuvres;

use App\Core\Db;

/**
 * Fiches des œuvres en cache dans la base (tables oeuvres, saisons, episodes), lues chez TMDB au besoin.
 * Fiche fraîche (moins de tmdb.rafraichir_jours) : servie depuis la base. Plus ancienne : relue chez TMDB ; si TMDB ne répond
 * pas, l'ancienne est servie (elle a moins de tmdb.conservation_jours, la tâche planifiée purge au-delà).
 * Anime (V0, en attendant AniList en V2) : série TMDB du genre Animation (16) en langue d'origine japonaise.
 * Un film d'animation japonais reste un film (type film, fiche /film/:id/) ; la recherche le range sous Anime et non sous
 * Films (estFilmAnime, décision du 2026-12-13).
 */
final class Catalogue
{
    public const ANIMATION = 16;
    public const TYPES = ['tout', 'film', 'serie', 'anime'];
    /** Tris de la recherche : pertinence (ordre de TMDB), popularité, note, année (la plus récente d'abord), titre de A à Z, de Z à A. */
    public const TRIS = ['pertinence', 'popularite', 'note', 'annee', 'az', 'za'];
    /** Initiales du filtre de la recherche ; « autre » : chiffre, signe ou écriture non latine. */
    public const LETTRES = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'q', 'r', 's', 't', 'u', 'v', 'w', 'x', 'y', 'z', 'autre'];
    /** Lettres accentuées ramenées à leur base pour classer et filtrer par initiale (sans l'extension intl). */
    private const SANS_ACCENT = ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i', 'ñ' => 'n', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ø' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss'];
    /** Personnes de la distribution montrées avec leur photo, en tête de la fiche. */
    public const DISTRIBUTION_PHOTOS = 12;
    /** Distribution complète gardée dans la fiche (« Voir toute la distribution »). */
    private const DISTRIBUTION_MAX = 80;
    /**
     * Version du sens des réponses gardées de la recherche (table recherches), dans leur clé : 2 depuis le 2026-12-13 (Anime
     * avec les films d'animation japonaise, Films sans eux, catégories d'anime). Une réponse gardée sous un autre sens
     * n'est jamais resservie.
     */
    private const VERSION_RECHERCHE = 2;
    /** Tables des classements lus chez TMDB (liste blanche : leur nom entre dans le SQL). */
    private const CLASSEMENTS = ['tendances', 'connus'];

    /** Source des fiches (TMDB par défaut ; les tests posent une fausse source). */
    public static ?Source $source = null;

    public static function source(): Source
    {
        return self::$source ??= Tmdb::depuisConfig();
    }

    private static ?bool $imagesEpisodes = null;

    /** Vrai une fois la migration 545 appliquée (colonne episodes.image) ; sans elle, épisodes sans miniature. */
    public static function imagesEpisodes(): bool
    {
        if (self::$imagesEpisodes === null) {
            try {
                self::$imagesEpisodes = Db::run('SELECT 1 FROM schema_migrations WHERE name = ?', ['545_images_episodes.sql'])->fetchColumn() !== false;
            } catch (\PDOException) {
                self::$imagesEpisodes = false;
            }
        }
        return self::$imagesEpisodes;
    }

    /** Langue TMDB relue quand une saison n'a aucun résumé d'épisode en français, et son code gardé (attribut lang). */
    private const SECOURS_TMDB = 'en-US';
    public const SECOURS_LANGUE = 'en';

    private static ?bool $resumesLangue = null;

    /** Vrai une fois la migration 550 appliquée (colonne episodes.resume_langue) ; sans elle, résumés en français seulement. */
    public static function resumesLangue(): bool
    {
        if (self::$resumesLangue === null) {
            try {
                self::$resumesLangue = Db::run('SELECT 1 FROM schema_migrations WHERE name = ?', ['550_resume_langue.sql'])->fetchColumn() !== false;
            } catch (\PDOException) {
                self::$resumesLangue = false;
            }
        }
        return self::$resumesLangue;
    }

    /** @param list<int|string> $genres identifiants de genres TMDB */
    public static function estAnime(array $genres, ?string $langue): bool
    {
        return in_array(self::ANIMATION, array_map('intval', $genres), true) && $langue === 'ja';
    }

    /**
     * Film d'animation japonaise (genre Animation et langue d'origine ja, comme une série anime) : rangé sous Anime partout
     * où le site range par type, avec les étiquettes Film et Anime (décisions du 2026-12-13). $o : ligne d'œuvre décodée
     * (genres en noms), ligne brute de la table oeuvres (genres en JSON) ou ligne légère (film_anime).
     * @param array<string, mixed> $o
     */
    public static function estFilmAnime(array $o): bool
    {
        if (($o['media'] ?? null) !== 'film' || ($o['langue'] ?? null) !== 'ja') {
            return false;
        }
        if (is_bool($o['film_anime'] ?? null)) {
            return $o['film_anime'];
        }
        $genres = $o['genres'] ?? [];
        if (is_string($genres)) {
            $genres = json_decode($genres, true);
        }
        return is_array($genres) && in_array('Animation', $genres, true);
    }

    /**
     * Forme SQL de estFilmAnime sur une ligne de la table oeuvres d'alias $alias (genres en JSON de noms), pour filtrer ou
     * compter en base ; jamais NULL (NOT reste sûr) ; un test vérifie qu'elle range comme estFilmAnime.
     */
    public static function sqlFilmAnime(string $alias = 'o'): string
    {
        $a = preg_match('/^[a-z]+$/', $alias) === 1 ? $alias . '.' : '';
        return '(' . $a . "media = 'film' AND COALESCE(" . $a . "langue, '') = 'ja' AND COALESCE(" . $a . "genres, '') LIKE '%\"Animation\"%')";
    }

    /**
     * Type sous lequel une œuvre se range (onglets, compteurs, répartitions, groupes, tops, défis) : film, serie ou anime ;
     * un film anime se range en anime, son type reste film (fiche /film/:id/). Type absent (fiche sortie du cache) : film
     * pour un film, série sinon.
     * @param array<string, mixed> $o
     */
    public static function rangement(array $o): string
    {
        if (self::estFilmAnime($o)) {
            return 'anime';
        }
        $type = $o['type'] ?? null;
        return in_array($type, ['film', 'serie', 'anime'], true) ? $type : (($o['media'] ?? null) === 'film' ? 'film' : 'serie');
    }

    /** Adresse de la fiche d'une œuvre (type film, serie ou anime, identifiant TMDB). */
    public static function lien(string $type, int $tmdbId): string
    {
        return '/' . (in_array($type, ['film', 'serie', 'anime'], true) ? $type : 'film') . '/' . $tmdbId . '/';
    }

    // ---------------------------------------------------------------- recherche

    /**
     * Résultats d'une recherche (films, séries, anime), posés en base comme lignes légères pour servir leurs affiches.
     * @return array{resultats: list<array<string, mixed>>, page: int, pages: int}
     */
    public static function recherche(string $texte, string $type, int $page): array
    {
        $type = in_array($type, self::TYPES, true) ? $type : 'tout';
        $brut = self::source()->recherche($texte, self::sourceRecherche($type), $page);
        $lignes = [];
        foreach ((array) ($brut['results'] ?? []) as $r) {
            $l = self::ligneLegere($r, $type === 'film' ? 'movie' : 'tv');
            if ($l === null || !self::dansType($l, $type)) {
                continue;
            }
            $lignes[] = $l;
        }
        $resultats = Db::transaction(static function () use ($lignes): array {
            $sortie = [];
            foreach ($lignes as $l) {
                $sortie[] = self::poserLegere($l);
            }
            return $sortie;
        });
        return [
            'resultats' => $resultats,
            'page' => max(1, (int) ($brut['page'] ?? 1)),
            'pages' => min(500, max(0, (int) ($brut['total_pages'] ?? 0))),
        ];
    }

    /** Genres proposés au filtre de la recherche : slug => nom (config tmdb.genres_filtre). @return array<string, string> */
    public static function genresFiltre(): array
    {
        return self::nomsFiltre('tmdb.genres_filtre');
    }

    /** Catégories proposées quand le type est Anime : slug => nom (config tmdb.categories_anime). @return array<string, string> */
    public static function categoriesAnime(): array
    {
        return self::nomsFiltre('tmdb.categories_anime');
    }

    /** Choix de la liste Genre (Catégorie pour Anime) d'un type de la recherche : slug => nom. @return array<string, string> */
    public static function filtresGenre(string $type): array
    {
        return $type === 'anime' ? self::categoriesAnime() : self::genresFiltre();
    }

    /** @return array<string, string> slug => nom d'une table de filtres de la config ([nom, ...] par slug) */
    private static function nomsFiltre(string $cle): array
    {
        $sortie = [];
        foreach ((array) config($cle, []) as $slug => $g) {
            if (is_string($slug) && is_array($g) && is_string($g[0] ?? null)) {
                $sortie[$slug] = $g[0];
            }
        }
        return $sortie;
    }

    /**
     * Ce que demande un choix de la liste Genre ou Catégorie pour un média : genres TMDB (genres) et mots-clés TMDB (mots,
     * l'un ou l'autre). Deux listes vides : rien pour ce média, qui est alors écarté (slug inconnu du type compris).
     * @return array{genres: list<int>, mots: list<int>}
     */
    public static function definitionGenre(string $genre, string $type, string $media): array
    {
        if ($type !== 'anime') {
            return ['genres' => self::idsGenre($genre, $media), 'mots' => []];
        }
        $c = ((array) config('tmdb.categories_anime', []))[$genre] ?? null;
        $d = is_array($c) ? ($c[$media === 'film' ? 1 : 2] ?? null) : null;
        $ids = static fn (mixed $l): array => array_values(array_filter(is_array($l) ? $l : [], static fn (mixed $v): bool => is_int($v) && $v > 0));
        return ['genres' => $ids(is_array($d) ? ($d['genres'] ?? null) : null), 'mots' => $ids(is_array($d) ? ($d['mots'] ?? null) : null)];
    }

    /**
     * Vrai si ce choix passe par des mots-clés de TMDB pour l'un des médias : avec un titre tapé, TMDB ne renvoie pas les
     * mots-clés d'un résultat, la catégorie ne s'applique alors pas (la page le dit).
     */
    public static function categorieAMotsCles(?string $genre, string $type): bool
    {
        return $genre !== null && $type === 'anime'
            && (self::definitionGenre($genre, $type, 'film')['mots'] !== [] || self::definitionGenre($genre, $type, 'serie')['mots'] !== []);
    }

    /** Type demandé à la recherche par titre de TMDB : Anime cherche films et séries (/search/multi), triés ensuite. */
    private static function sourceRecherche(string $type): string
    {
        return match ($type) {
            'film' => 'film',
            'serie' => 'serie',
            default => 'tout',
        };
    }

    /**
     * Une ligne légère est-elle du type demandé ? Films : sans les films d'animation japonaise ; Séries : sans les séries
     * anime ; Anime : séries anime et films d'animation japonaise ; Tout : tout (décision du 2026-12-13).
     * @param array<string, mixed> $l
     */
    private static function dansType(array $l, string $type): bool
    {
        return match ($type) {
            'film' => $l['media'] === 'film' && !self::estFilmAnime($l),
            'serie' => $l['type'] === 'serie',
            'anime' => $l['type'] === 'anime' || self::estFilmAnime($l),
            default => true,
        };
    }

    /**
     * Recherche de la page et de la fenêtre (F4) : texte tapé (TMDB /search), sinon découverte (TMDB /discover),
     * filtrée par type et par genre, triée. Réponse gardée tmdb.recherche_minutes (table recherches) : la même demande ne
     * rappelle pas TMDB. Paramètres déjà validés par l'appelant (TYPES, genresFiltre, TRIS, LETTRES, années).
     * Années de sortie ($de, $a, bornes comprises) : demandées à TMDB en découverte ; avec un texte, TMDB n'en filtre
     * qu'une à la fois et pas en recherche multiple, elles s'appliquent donc à la page reçue, comme le genre. Initiale
     * ($lettre) : TMDB ne cherche jamais par première lettre, elle s'applique toujours à la page reçue.
     * @return array{resultats: list<array<string, mixed>>, page: int, pages: int, total: int}
     */
    public static function chercher(string $texte, string $type, ?string $genre, string $tri, int $page, ?int $de = null, ?int $a = null, ?string $lettre = null): array
    {
        $cle = self::cleRecherche($texte, $type, $genre, $tri, $page, $de, $a, $lettre);
        $gardee = self::rechercheGardee($cle);
        if ($gardee !== null) {
            return $gardee;
        }
        $r = $texte !== '' ? self::rechercheFiltree($texte, $type, $genre, $tri, $page, $de, $a, $lettre) : self::decouverte($type, $genre, $tri, $page, $de, $a, $lettre);
        $ids = array_map(static fn (array $o): int => (int) $o['id'], $r['resultats']);
        $reponse = json_encode(['ids' => $ids, 'page' => $r['page'], 'pages' => $r['pages'], 'total' => $r['total']], JSON_THROW_ON_ERROR);
        Db::transaction(static function () use ($cle, $reponse): void {
            Db::run('DELETE FROM recherches WHERE cle = ?', [$cle]);
            Db::run('INSERT INTO recherches (cle, reponse, cree_le) VALUES (?, ?, ?)', [$cle, $reponse, now()]);
        });
        return $r;
    }

    /** Vrai si cette demande a une réponse gardée : aucun appel à TMDB à faire. */
    public static function rechercheEnCache(string $texte, string $type, ?string $genre, string $tri, int $page, ?int $de = null, ?int $a = null, ?string $lettre = null): bool
    {
        return self::rechercheGardee(self::cleRecherche($texte, $type, $genre, $tri, $page, $de, $a, $lettre)) !== null;
    }

    private static function cleRecherche(string $texte, string $type, ?string $genre, string $tri, int $page, ?int $de, ?int $a, ?string $lettre): string
    {
        return hash('sha256', json_encode([self::VERSION_RECHERCHE, mb_strtolower($texte), $type, $genre, $tri, $page, $de, $a, $lettre], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Clé de classement d'un titre : minuscules sans accents, signes ramenés à une espace (« Star Wars, épisode I » et
     * « Star Wars : Andor » rangés par leurs mots), signes de tête retirés (« ...Et » sous E).
     */
    public static function cleTitre(string $titre): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', strtr(mb_strtolower($titre), self::SANS_ACCENT)));
    }

    /** Initiale d'un titre parmi LETTRES : a à z, sinon « autre » (chiffre, écriture non latine). */
    public static function initiale(string $titre): string
    {
        $c = substr(self::cleTitre($titre), 0, 1);
        return $c !== '' && $c >= 'a' && $c <= 'z' ? $c : 'autre';
    }

    /**
     * Lignes légères gardées si elles passent les années (bornes comprises, titre sans année écarté dès qu'une borne est
     * posée) et l'initiale, puis classées par titre affiché si le tri est alphabétique (tri stable).
     * @param list<array<string, mixed>> $lignes @return list<array<string, mixed>>
     */
    private static function filtrerPage(array $lignes, string $tri, ?int $de, ?int $a, ?string $lettre): array
    {
        $lignes = array_values(array_filter($lignes, static fn (array $l): bool => ($de === null || ($l['annee'] !== null && $l['annee'] >= $de))
            && ($a === null || ($l['annee'] !== null && $l['annee'] <= $a))
            && ($lettre === null || self::initiale((string) $l['titre']) === $lettre)));
        if ($tri === 'az' || $tri === 'za') {
            $rangs = array_keys($lignes);
            $cles = array_map(static fn (array $l): string => self::cleTitre((string) $l['titre']), $lignes);
            usort($rangs, static fn (int $x, int $y): int => ($tri === 'za' ? strcmp($cles[$y], $cles[$x]) : strcmp($cles[$x], $cles[$y])) ?: $x <=> $y);
            $lignes = array_map(static fn (int $i): array => $lignes[$i], $rangs);
        }
        return $lignes;
    }

    /** @return ?array{resultats: list<array<string, mixed>>, page: int, pages: int, total: int} */
    private static function rechercheGardee(string $cle): ?array
    {
        $ligne = Db::run('SELECT reponse FROM recherches WHERE cle = ? AND cree_le >= ?', [$cle, self::avantSecondes(60 * (int) config('tmdb.recherche_minutes', 60))])->fetchColumn();
        $r = is_string($ligne) ? json_decode($ligne, true) : null;
        if (!is_array($r) || !is_array($r['ids'] ?? null)) {
            return null;
        }
        $ids = array_values(array_filter($r['ids'], 'is_int'));
        $lignes = $ids === [] ? [] : Db::run('SELECT * FROM oeuvres WHERE id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids)->fetchAll();
        $parId = array_column($lignes, null, 'id');
        // Une œuvre purgée entre-temps manque : la réponse est relue chez TMDB plutôt que servie incomplète.
        if (count($parId) !== count($ids)) {
            return null;
        }
        return [
            'resultats' => array_map(static fn (int $id): array => self::decoder($parId[$id]), $ids),
            'page' => (int) ($r['page'] ?? 1), 'pages' => (int) ($r['pages'] ?? 0), 'total' => (int) ($r['total'] ?? 0),
        ];
    }

    /**
     * Texte tapé : une page de TMDB, filtrée par type, genre, années et initiale, triée sur la page (TMDB ne trie ni ne
     * filtre /search). Anime : films et séries (/search/multi), ceux d'animation japonaise gardés. Catégorie d'anime à
     * mots-clés : pas appliquée (TMDB ne renvoie pas les mots-clés d'un résultat de recherche ; la page le dit).
     * @return array{resultats: list<array<string, mixed>>, page: int, pages: int, total: int}
     */
    private static function rechercheFiltree(string $texte, string $type, ?string $genre, string $tri, int $page, ?int $de, ?int $a, ?string $lettre): array
    {
        $brut = self::source()->recherche($texte, self::sourceRecherche($type), $page);
        $genre = self::categorieAMotsCles($genre, $type) ? null : $genre;
        $lignes = [];
        foreach (self::trier(array_values(array_filter((array) ($brut['results'] ?? []), 'is_array')), $tri) as $r) {
            $l = self::ligneLegere($r, $type === 'film' ? 'movie' : 'tv');
            if ($l === null || !self::dansType($l, $type) || !self::dansGenre($r, $l['media'], $genre, $type)) {
                continue;
            }
            $lignes[] = $l;
        }
        $lignes = self::filtrerPage($lignes, $tri, $de, $a, $lettre);
        $surPage = $genre !== null || $type !== 'tout' || $de !== null || $a !== null || $lettre !== null;
        return [
            'resultats' => self::poserLegeres($lignes),
            'page' => max(1, (int) ($brut['page'] ?? 1)),
            'pages' => min(500, max(0, (int) ($brut['total_pages'] ?? 0))),
            'total' => $surPage ? count($lignes) : max(count($lignes), (int) ($brut['total_results'] ?? 0)),
        ];
    }

    /**
     * Sans texte : découverte par type et genre (TMDB /discover), films et séries en alternance pour « Tout » et « Anime ».
     * Anime : séries et films d'animation en japonais, catégorie par genres ou mots-clés de TMDB (exacte sur toutes les
     * pages). Films et Séries : les anime de la page reçue écartés (TMDB ne sait pas exclure « animation et japonais »).
     * Un genre sans équivalent chez les films ou chez les séries écarte ce média.
     * Années : dates de sortie bornées chez TMDB (exact sur toutes les pages). A à Z : tri par titre de TMDB, titres assez
     * votés seulement (sinon des milliers de titres obscurs ouvrent la liste), puis chaque page classée par le titre affiché.
     * Initiale : appliquée à la page reçue.
     * @return array{resultats: list<array<string, mixed>>, page: int, pages: int, total: int}
     */
    private static function decouverte(string $type, ?string $genre, string $tri, int $page, ?int $de, ?int $a, ?string $lettre): array
    {
        $listes = [];
        $pages = 0;
        $total = 0;
        foreach (in_array($type, ['tout', 'anime'], true) ? ['film', 'serie'] : [$type === 'film' ? 'film' : 'serie'] as $media) {
            ['genres' => $ids, 'mots' => $mots] = $genre !== null ? self::definitionGenre($genre, $type, $media) : ['genres' => [], 'mots' => []];
            if ($genre !== null && $ids === [] && $mots === []) {
                continue;
            }
            $date = $media === 'film' ? 'primary_release_date' : 'first_air_date';
            $nom = $media === 'film' ? 'title' : 'name';
            $filtres = ['page' => $page, 'sort_by' => match ($tri) {
                'note' => 'vote_average.desc',
                'annee' => $date . '.desc',
                'az' => $nom . '.asc',
                'za' => $nom . '.desc',
                default => 'popularity.desc',
            }];
            if (in_array($tri, ['note', 'az', 'za'], true)) {
                $filtres['vote_count.gte'] = self::votesMin($media);
            }
            if ($de !== null) {
                $filtres[$date . '.gte'] = $de . '-01-01';
            }
            $fin = $a !== null ? $a . '-12-31' : null;
            if ($tri === 'annee') {
                $fin = min($fin ?? date('Y-m-d'), date('Y-m-d'));
            }
            if ($fin !== null) {
                $filtres[$date . '.lte'] = $fin;
            }
            if ($type === 'anime') {
                $filtres['with_original_language'] = 'ja';
                $filtres['with_genres'] = self::ANIMATION . ($ids !== [] ? ',' . implode('|', $ids) : '');
            } elseif ($ids !== []) {
                $filtres['with_genres'] = implode('|', $ids);
            }
            if ($mots !== []) {
                $filtres['with_keywords'] = implode('|', $mots);
            }
            $brut = self::source()->decouvrir($media, $filtres);
            $lignes = [];
            foreach ((array) ($brut['results'] ?? []) as $r) {
                $l = self::ligneLegere($r, $media === 'film' ? 'movie' : 'tv');
                if ($l !== null && $l['media'] === $media && self::dansType($l, $type)) {
                    $lignes[] = $l;
                }
            }
            $listes[] = $lignes;
            $pages = max($pages, min(500, max(0, (int) ($brut['total_pages'] ?? 0))));
            $total += max(count($lignes), (int) ($brut['total_results'] ?? 0));
        }
        $melees = [];
        $long = $listes === [] ? 0 : max(array_map('count', $listes));
        for ($i = 0; $i < $long; $i++) {
            foreach ($listes as $l) {
                if (isset($l[$i])) {
                    $melees[] = $l[$i];
                }
            }
        }
        // Années déjà bornées chez TMDB : seuls l'initiale et le classement par titre restent à faire sur la page.
        $melees = self::filtrerPage($melees, $tri, null, null, $lettre);
        return ['resultats' => self::poserLegeres($melees), 'page' => $page, 'pages' => $pages, 'total' => $lettre !== null ? count($melees) : $total];
    }

    /**
     * Une page de découverte de TMDB (/discover) avec des filtres choisis par l'appelant (listes par genre, F14), dans
     * l'ordre de TMDB, posée en base comme lignes légères. $type : film, serie ou anime ; un résultat d'un autre type
     * (anime parmi des séries, série non japonaise parmi des anime) est écarté.
     * @param array<string, string|int> $filtres paramètres de Source::decouvrir
     * @return array{resultats: list<array<string, mixed>>, pages: int}
     */
    public static function decouvrirListe(string $type, array $filtres): array
    {
        $media = $type === 'film' ? 'film' : 'serie';
        $brut = self::source()->decouvrir($media, $filtres);
        $lignes = [];
        foreach ((array) ($brut['results'] ?? []) as $r) {
            $l = self::ligneLegere($r, $media === 'film' ? 'movie' : 'tv');
            if ($l !== null && $l['media'] === $media && $l['type'] === $type) {
                $lignes[] = $l;
            }
        }
        return ['resultats' => self::poserLegeres($lignes), 'pages' => min(500, max(0, (int) ($brut['total_pages'] ?? 0)))];
    }

    /** Identifiants TMDB d'un genre du filtre pour un média (config tmdb.genres_filtre : [nom, films, séries]). @return list<int> */
    private static function idsGenre(string $genre, string $media): array
    {
        $g = ((array) config('tmdb.genres_filtre', []))[$genre] ?? null;
        return is_array($g) ? array_values(array_filter((array) ($g[$media === 'film' ? 1 : 2] ?? []), 'is_int')) : [];
    }

    /**
     * Genre (ou catégorie d'anime par genres) appliqué à un résultat brut de TMDB, d'après ses genre_ids ; catégorie par
     * mots-clés pour ce média : résultat écarté (l'appelant ne la passe qu'en découverte, sinon il passe null).
     * @param array<string, mixed> $r résultat brut de TMDB
     */
    private static function dansGenre(array $r, string $media, ?string $genre, string $type = 'tout'): bool
    {
        return $genre === null || array_intersect(self::definitionGenre($genre, $type, $media)['genres'], array_filter((array) ($r['genre_ids'] ?? []), 'is_int')) !== [];
    }

    /**
     * Nombre minimal de votes TMDB pour figurer dans le tri « Note » (config tmdb.note_votes_min, par média) : sans lui,
     * un titre noté 10 par trois personnes passe devant les classiques.
     */
    public static function votesMin(string $media): int
    {
        $seuils = (array) config('tmdb.note_votes_min', []);
        $n = $seuils[$media === 'film' ? 'film' : 'serie'] ?? 200;
        return is_int($n) && $n > 0 ? $n : 200;
    }

    /**
     * Langue (attribut lang) d'un titre écrit dans une écriture non latine (coréen, japonais, devanagari, cyrillique...) :
     * la langue d'origine donnée par TMDB, pour que le lecteur d'écran le prononce dans sa langue. Titre en alphabet
     * latin, langue absente ou inconnue (xx) : null, le titre reste dans la langue de la page.
     */
    public static function langueTitre(mixed $titre, mixed $langue): ?string
    {
        if (!is_string($titre) || !is_string($langue) || preg_match('/(?!\p{Latin})\p{L}/u', $titre) !== 1) {
            return null;
        }
        $langue = strtolower($langue);
        if ($langue === 'cn') {
            return 'yue'; // TMDB note le cantonais « cn », qui n'est pas un code de langue
        }
        return preg_match('/^[a-z]{2,3}$/', $langue) === 1 && $langue !== 'xx' ? $langue : null;
    }

    /**
     * Résultats bruts triés, tri stable (à égalité, l'ordre de TMDB). Note : moins de votesMin() votes après les autres ;
     * année : la plus récente d'abord, sans date en dernier.
     * @param list<array<string, mixed>> $bruts @return list<array<string, mixed>>
     */
    private static function trier(array $bruts, string $tri): array
    {
        if (!in_array($tri, ['popularite', 'note', 'annee'], true)) {
            return $bruts;
        }
        $nombre = static fn (mixed $v): float => is_int($v) || is_float($v) ? (float) $v : 0.0;
        $date = static fn (array $r): string => self::date($r['release_date'] ?? $r['first_air_date'] ?? null) ?? '';
        $rare = static fn (array $r): bool => (int) ($r['vote_count'] ?? 0)
            < self::votesMin(($r['media_type'] ?? (isset($r['title']) ? 'movie' : 'tv')) === 'movie' ? 'film' : 'serie');
        $rangs = array_keys($bruts);
        usort($rangs, static function (int $a, int $b) use ($bruts, $tri, $nombre, $date, $rare): int {
            [$x, $y] = [$bruts[$a], $bruts[$b]];
            $ordre = match ($tri) {
                'popularite' => $nombre($y['popularity'] ?? null) <=> $nombre($x['popularity'] ?? null),
                'note' => [$rare($x), $nombre($y['vote_average'] ?? null)] <=> [$rare($y), $nombre($x['vote_average'] ?? null)],
                default => [$date($x) === '', $date($y)] <=> [$date($y) === '', $date($x)],
            };
            return $ordre !== 0 ? $ordre : $a <=> $b;
        });
        return array_map(static fn (int $i): array => $bruts[$i], $rangs);
    }

    /** @param list<array<string, mixed>> $lignes @return list<array<string, mixed>> */
    private static function poserLegeres(array $lignes): array
    {
        return Db::transaction(static function () use ($lignes): array {
            $sortie = [];
            foreach ($lignes as $l) {
                $sortie[] = self::poserLegere($l);
            }
            return $sortie;
        });
    }

    // ---------------------------------------------------------------- tendances

    /**
     * Tendances de la semaine chez TMDB ($media : film ou serie), dans leur ordre, posées en base comme lignes légères.
     * Relues une fois par jour au plus (tmdb.tendances_heures) ; après un échec, pas de nouvel essai avant
     * tmdb.tendances_essai_minutes. Une liste lue il y a plus de tmdb.tendances_garde_jours n'est plus montrée :
     * TMDB muet et rien de récent, liste vide (la section se masque). Les fiches purgées à 6 mois l'emportent (cascade).
     * @return list<array<string, mixed>>
     */
    public static function tendances(string $media, int $nombre = 20): array
    {
        return self::classement('tendances', $media, $nombre, (int) config('tmdb.tendances_heures', 24));
    }

    /**
     * Titres les plus connus chez TMDB (les plus notés de tous les temps), pour Bienvenue (F21) : mêmes règles que les
     * tendances, relus une fois par semaine au plus (tmdb.connus_heures).
     * @return list<array<string, mixed>>
     */
    public static function connus(string $media, int $nombre = 20): array
    {
        return self::classement('connus', $media, $nombre, (int) config('tmdb.connus_heures', 168));
    }

    /**
     * Classement lu chez TMDB et gardé en base. $table : nom de table en liste blanche (CLASSEMENTS), jamais une saisie.
     * @return list<array<string, mixed>>
     */
    private static function classement(string $table, string $media, int $nombre, int $heures): array
    {
        if (!in_array($table, self::CLASSEMENTS, true) || !in_array($media, ['film', 'serie'], true) || $nombre < 1) {
            return [];
        }
        $lectures = $table . '_lectures';
        $etat = Db::run("SELECT essaye_le, reussi_le FROM $lectures WHERE media = ?", [$media])->fetch();
        $aJour = $etat && $etat['reussi_le'] !== null && $etat['reussi_le'] >= self::avantSecondes(3600 * $heures);
        $essaiRecent = $etat && $etat['essaye_le'] >= self::avantSecondes(60 * (int) config('tmdb.tendances_essai_minutes', 60));
        if (!$aJour && !$essaiRecent) {
            try {
                self::relireClassement($table, $media);
            } catch (SourceIndisponible $e) {
                error_log("Classement TMDB ($table) : " . $e->getMessage());
                Db::transaction(static function () use ($lectures, $media, $etat): void {
                    Db::run("DELETE FROM $lectures WHERE media = ?", [$media]);
                    Db::run("INSERT INTO $lectures (media, essaye_le, reussi_le) VALUES (?, ?, ?)", [$media, now(), $etat['reussi_le'] ?? null]);
                });
            }
        }
        // Liste gardée tendances_garde_jours après sa dernière lecture réussie, plus son propre délai de relecture.
        $garde = self::avant((int) config('tmdb.tendances_garde_jours', 7) + ($heures > 24 ? intdiv($heures, 24) : 0));
        $lignes = Db::run("SELECT o.* FROM $table t JOIN oeuvres o ON o.id = t.oeuvre_id JOIN $lectures l ON l.media = t.media"
            . ' WHERE t.media = ? AND l.reussi_le >= ? ORDER BY t.rang LIMIT ' . $nombre, [$media, $garde])->fetchAll();
        return array_map(self::decoder(...), $lignes);
    }

    private static function relireClassement(string $table, string $media): void
    {
        $brut = $table === 'connus' ? self::source()->connus($media) : self::source()->tendances($media);
        $lignes = [];
        foreach ((array) ($brut['results'] ?? []) as $r) {
            $l = self::ligneLegere($r, $media === 'film' ? 'movie' : 'tv');
            if ($l !== null && $l['media'] === $media && count($lignes) < 20) {
                $lignes[] = $l;
            }
        }
        $lectures = $table . '_lectures';
        Db::transaction(static function () use ($table, $lectures, $media, $lignes): void {
            Db::run("DELETE FROM $table WHERE media = ?", [$media]);
            foreach ($lignes as $rang => $l) {
                Db::run("INSERT INTO $table (media, rang, oeuvre_id) VALUES (?, ?, ?)", [$media, $rang + 1, self::poserLegere($l)['id']]);
            }
            Db::run("DELETE FROM $lectures WHERE media = ?", [$media]);
            Db::run("INSERT INTO $lectures (media, essaye_le, reussi_le) VALUES (?, ?, ?)", [$media, now(), now()]);
        });
    }

    /**
     * Tendances de la semaine pour un haut de page : films et séries en alternance, seulement ceux qui ont une image de
     * fond, sans les œuvres de $exclure (clés « media:tmdb_id »). Vide si TMDB ne répond pas et que rien n'est en base.
     * @param array<string, true> $exclure
     * @return list<array<string, mixed>>
     */
    public static function tendancesMelees(int $nombre = 5, array $exclure = []): array
    {
        $films = self::tendances('film');
        $series = self::tendances('serie');
        $sortie = [];
        for ($i = 0; $i < max(count($films), count($series)) && count($sortie) < $nombre; $i++) {
            foreach ([$films[$i] ?? null, $series[$i] ?? null] as $o) {
                if ($o !== null && is_string($o['fond']) && !isset($exclure[$o['media'] . ':' . $o['tmdb_id']]) && count($sortie) < $nombre) {
                    $sortie[] = $o;
                }
            }
        }
        return $sortie;
    }

    // ---------------------------------------------------------------- recommandations

    /**
     * Titres que TMDB recommande pour une œuvre en cache ($source : ligne de la table oeuvres), dans leur ordre, en
     * lignes légères. Relus au plus une fois par jour et par œuvre (tmdb.recommandations_heures) ; après un échec, pas
     * de nouvel essai avant tmdb.tendances_essai_minutes. $relire = false : aucun appel à TMDB, la copie en base seule
     * (l'accueil limite les appels par page). Lecture réussie plus vieille que tmdb.conservation_jours : rien.
     * @param array<string, mixed> $source
     * @return list<array<string, mixed>>
     */
    public static function recommandations(array $source, bool $relire = true): array
    {
        $id = (int) ($source['id'] ?? 0);
        $media = (string) ($source['media'] ?? '');
        if ($id < 1 || !in_array($media, ['film', 'serie'], true)) {
            return [];
        }
        if ($relire && self::recommandationsARelire($id)) {
            try {
                self::relireRecommandations($id, $media, (int) $source['tmdb_id']);
            } catch (SourceIndisponible $e) {
                error_log('Recommandations TMDB : ' . $e->getMessage());
                Db::transaction(static function () use ($id): void {
                    $reussi = Db::run('SELECT reussi_le FROM recommandations_lectures WHERE source_id = ?', [$id])->fetchColumn();
                    Db::run('DELETE FROM recommandations_lectures WHERE source_id = ?', [$id]);
                    Db::run('INSERT INTO recommandations_lectures (source_id, essaye_le, reussi_le) VALUES (?, ?, ?)', [$id, now(), is_string($reussi) ? $reussi : null]);
                });
            }
        }
        $lignes = Db::run('SELECT o.* FROM recommandations r JOIN oeuvres o ON o.id = r.oeuvre_id JOIN recommandations_lectures l ON l.source_id = r.source_id'
            . ' WHERE r.source_id = ? AND l.reussi_le >= ? ORDER BY r.rang', [$id, self::avant((int) config('tmdb.conservation_jours', 180))])->fetchAll();
        return array_map(self::decoder(...), $lignes);
    }

    /** Vrai si les recommandations de cette œuvre sont à relire chez TMDB (aucune lecture du jour, aucun essai récent). */
    public static function recommandationsARelire(int $sourceId): bool
    {
        $etat = Db::run('SELECT essaye_le, reussi_le FROM recommandations_lectures WHERE source_id = ?', [$sourceId])->fetch();
        $aJour = $etat && $etat['reussi_le'] !== null && $etat['reussi_le'] >= self::avantSecondes(3600 * (int) config('tmdb.recommandations_heures', 24));
        $essaiRecent = $etat && $etat['essaye_le'] >= self::avantSecondes(60 * (int) config('tmdb.tendances_essai_minutes', 60));
        return !$aJour && !$essaiRecent;
    }

    private static function relireRecommandations(int $id, string $media, int $tmdbId): void
    {
        $brut = self::source()->recommandations($media, $tmdbId);
        $lignes = [];
        foreach ((array) ($brut['results'] ?? []) as $r) {
            $l = self::ligneLegere($r, $media === 'film' ? 'movie' : 'tv');
            if ($l !== null && !($l['media'] === $media && $l['tmdb_id'] === $tmdbId) && count($lignes) < 20) {
                $lignes[] = $l;
            }
        }
        Db::transaction(static function () use ($id, $lignes): void {
            Db::run('DELETE FROM recommandations WHERE source_id = ?', [$id]);
            foreach ($lignes as $rang => $l) {
                Db::run('INSERT INTO recommandations (source_id, rang, oeuvre_id) VALUES (?, ?, ?)', [$id, $rang + 1, self::poserLegere($l)['id']]);
            }
            Db::run('DELETE FROM recommandations_lectures WHERE source_id = ?', [$id]);
            Db::run('INSERT INTO recommandations_lectures (source_id, essaye_le, reussi_le) VALUES (?, ?, ?)', [$id, now(), now()]);
        });
    }

    // ---------------------------------------------------------------- fiches

    /**
     * Fiche d'un film, ou null s'il n'existe pas chez TMDB. $page : fiche montrée en page (voir fiche()).
     * @return ?array<string, mixed>
     */
    public static function film(int $tmdbId, bool $page = false): ?array
    {
        return self::fiche('film', $tmdbId, null, null, $page);
    }

    /**
     * Fiche d'une série ou d'un anime avec la liste de ses saisons, ou null.
     * $jours : fraîcheur voulue (calendrier : dates de diffusion relues plus souvent), sinon tmdb.rafraichir_jours.
     * $saison : saison que la page va montrer ; fiche à relire, ses épisodes viennent dans le même appel à TMDB.
     * $page : fiche montrée en page (voir fiche()).
     * @return ?array<string, mixed>
     */
    public static function serie(int $tmdbId, ?int $jours = null, ?int $saison = null, bool $page = false): ?array
    {
        $oeuvre = self::fiche('serie', $tmdbId, $jours, $saison, $page);
        if ($oeuvre === null) {
            return null;
        }
        $oeuvre['saisons'] = Db::run('SELECT * FROM saisons WHERE oeuvre_id = ? ORDER BY numero', [$oeuvre['id']])->fetchAll();
        return $oeuvre;
    }

    /**
     * Saison $numero d'une série déjà lue, avec ses épisodes, ou null si la série ne l'a pas.
     * $jours : fraîcheur voulue des épisodes, sinon tmdb.rafraichir_jours.
     * @param array<string, mixed> $oeuvre
     * @return ?array<string, mixed>
     */
    public static function saison(array $oeuvre, int $numero, ?int $jours = null): ?array
    {
        $saison = Db::run('SELECT * FROM saisons WHERE oeuvre_id = ? AND numero = ?', [$oeuvre['id'], $numero])->fetch();
        if (!$saison) {
            return null;
        }
        if (self::saisonARelire($saison, $jours ?? (int) config('tmdb.rafraichir_jours', 7))) {
            try {
                $brut = self::source()->saison((int) $oeuvre['tmdb_id'], $numero);
                if ($brut === null) {
                    self::supprimerMiniatures((int) $saison['id']);
                    Db::run('DELETE FROM saisons WHERE id = ?', [$saison['id']]);
                    return null;
                }
                self::poserSaison((int) $saison['id'], $brut);
                $saison = Db::run('SELECT * FROM saisons WHERE id = ?', [$saison['id']])->fetch();
            } catch (SourceIndisponible $e) {
                if ($saison['episodes_le'] === null) {
                    throw $e;
                }
                error_log('Saison servie depuis la base, TMDB indisponible : ' . $e->getMessage());
            }
        }
        $saison['episodes'] = Db::run('SELECT * FROM episodes WHERE saison_id = ? ORDER BY numero', [$saison['id']])->fetchAll();
        return $saison;
    }

    /**
     * Épisodes de $saison jamais lus, ou lus il y a plus de $jours. Saison lue sans aucune image ni aucun résumé
     * d'épisode (TMDB encore incomplet, ou lecture d'avant la migration 545) : relue après tmdb.rafraichir_vides_jours.
     * @param array<string, mixed> $saison
     */
    private static function saisonARelire(array $saison, int $jours): bool
    {
        if ($saison['episodes_le'] === null || $saison['episodes_le'] < self::avant($jours)) {
            return true;
        }
        $vides = (int) config('tmdb.rafraichir_vides_jours', 1);
        if ($vides >= $jours || $saison['episodes_le'] >= self::avant($vides)) {
            return false;
        }
        $rempli = 'resume IS NOT NULL' . (self::imagesEpisodes() ? ' OR image IS NOT NULL' : '');
        return Db::run('SELECT 1 FROM episodes WHERE saison_id = ? LIMIT 1', [$saison['id']])->fetchColumn() !== false
            && Db::run("SELECT 1 FROM episodes WHERE saison_id = ? AND ($rempli) LIMIT 1", [$saison['id']])->fetchColumn() === false;
    }

    /**
     * $page : fiche montrée en page ; lue avant « Dans le même esprit » par découverte (details sans la clé esprit), elle
     * est relue une fois pour avoir la nouvelle liste. Les autres lectures (liste, calendrier, coches) attendent sa date.
     * @return ?array<string, mixed>
     */
    private static function fiche(string $media, int $tmdbId, ?int $jours = null, ?int $saison = null, bool $page = false): ?array
    {
        $ligne = Db::run('SELECT * FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdbId])->fetch() ?: null;
        // Fiche entière lue avant les fiches riches (details vide) : relue une fois pour avoir distribution, équipe, images.
        $fraiche = $ligne !== null && (int) $ligne['complet'] === 1 && $ligne['details'] !== null
            && $ligne['recupere_le'] >= self::avant($jours ?? (int) config('tmdb.rafraichir_jours', 7))
            && (!$page || self::avecEsprit($ligne['details']));
        if (!$fraiche) {
            try {
                if (self::relire($media, $tmdbId, $saison) === null) {
                    return null;
                }
                $ligne = Db::run('SELECT * FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdbId])->fetch() ?: null;
            } catch (SourceIndisponible $e) {
                if ($ligne === null || (int) $ligne['complet'] !== 1) {
                    throw $e;
                }
                error_log('Fiche servie depuis la base, TMDB indisponible : ' . $e->getMessage());
            }
        }
        return $ligne !== null ? self::decoder($ligne) : null;
    }

    /**
     * Lit la fiche chez TMDB et l'écrit en base ; null (et ligne supprimée) si TMDB ne la connaît pas.
     * Un seul appel bloque la page : fiche, et pour une série la saison $saison jointe (SourceGroupee). Le fond d'un film
     * est choisi tout de suite, ses candidats lus en parallèle ; la saga, second appel facultatif, est lue une fois la
     * page partie (differer), sauf en ligne de commande.
     * @return ?int identifiant de la ligne
     */
    private static function relire(string $media, int $tmdbId, ?int $saison = null): ?int
    {
        $source = self::source();
        $joindre = $media === 'serie' && $saison !== null && $source instanceof SourceGroupee;
        $brut = match (true) {
            $media === 'film' => $source->film($tmdbId),
            $joindre => $source->serieAvecSaisons($tmdbId, [$saison]),
            default => $source->serie($tmdbId),
        };
        if ($brut === null || !is_int($brut['id'] ?? null)) {
            self::supprimer('SELECT id FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdbId]);
            return null;
        }
        $l = $media === 'film' ? self::ligneFilm($brut) : self::ligneSerie($brut);
        if (is_string($l['fonds'] ?? null)) {
            [$l['fond'], $l['fonds']] = self::choisirFond($media, $tmdbId, $l['fond'], $l['fonds']);
        }
        $collection = $media === 'film' && is_int($brut['belongs_to_collection']['id'] ?? null) ? $brut['belongs_to_collection']['id'] : null;
        $extraits = self::extraire($media, $brut, $collection === null ? [] : null);
        $l['details'] = $extraits['details'];
        $id = Db::transaction(static function () use ($media, $tmdbId, $l, $brut, $extraits): int {
            $avant = Db::run('SELECT id, affiche, fond, fonds, details FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdbId])->fetch();
            // fonds : NULL rien à choisir, liste en attente du choix, « [] » choix fait (Affiches::choisirFond).
            // Fond déjà choisi et toujours proposé par TMDB : gardé, pas de nouveau choix.
            $enAttente = is_string($l['fonds'] ?? null);
            if ($avant && $avant['fonds'] === '[]' && is_string($avant['fond']) && $enAttente
                && in_array($avant['fond'], (array) json_decode($l['fonds'], true), true)) {
                $l['fond'] = $avant['fond'];
                $l['fonds'] = '[]';
                $enAttente = false;
            }
            $colonnes = array_keys($l);
            if ($avant) {
                $id = (int) $avant['id'];
                Db::run('UPDATE oeuvres SET ' . implode(', ', array_map(static fn (string $c): string => "$c = ?", $colonnes)) . ', complet = 1, recupere_le = ? WHERE id = ?', [...array_values($l), now(), $id]);
                // Image changée, ou fond en attente de choix : copies effacées, le choix se fera à la prochaine copie.
                if ($avant['affiche'] !== $l['affiche'] || $avant['fond'] !== $l['fond'] || ($enAttente && $avant['fonds'] !== $l['fonds'])) {
                    Affiches::supprimer('oeuvre', $id);
                }
            } else {
                $id = Db::insert('INSERT INTO oeuvres (media, tmdb_id, ' . implode(', ', $colonnes) . ', complet, recupere_le) VALUES (?, ?, ' . implode(', ', array_fill(0, count($colonnes), '?')) . ', 1, ?)', [$media, $tmdbId, ...array_values($l), now()]);
            }
            if ($media === 'serie') {
                self::poserSaisons($id, (array) ($brut['seasons'] ?? []));
            }
            // « Dans le même esprit » : liste d'avant la découverte (similar de TMDB), ou œuvre sans mot-clé : retirée ;
            // sinon gardée jusqu'à la nouvelle lecture (lireEsprit, après la page).
            if (!$avant || !self::avecEsprit($avant['details']) || $extraits['esprit'] === null) {
                Db::run('DELETE FROM oeuvres_liees WHERE source_id = ? AND sorte = ?', [$id, 'similaire']);
            }
            self::poserExtraits($id, $extraits);
            return $id;
        });
        // Saison jointe sans liste d'épisodes (TMDB l'a omise ou en erreur) : rien n'est posé, saison() la relira seule.
        if ($joindre && is_array($brut['season/' . $saison]['episodes'] ?? null)) {
            $saisonId = Db::run('SELECT id FROM saisons WHERE oeuvre_id = ? AND numero = ?', [$id, $saison])->fetchColumn();
            if ($saisonId !== false) {
                self::poserSaison((int) $saisonId, $brut['season/' . $saison]);
            }
        }
        if ($collection !== null) {
            self::differer(static fn () => self::lireSaga($id, $tmdbId, $collection));
        }
        // Après la saga (lectures différées faites dans l'ordre) : ses films sont exclus de « Dans le même esprit ».
        if ($extraits['esprit'] !== null) {
            $recommandes = array_values(array_filter(array_map(static fn ($r): ?int => is_array($r) && is_int($r['id'] ?? null) ? $r['id'] : null,
                (array) ($brut['recommendations']['results'] ?? [])), 'is_int'));
            $requete = $extraits['esprit'];
            self::differer(static fn () => self::lireEsprit($id, $media, $tmdbId, $requete, $recommandes));
        }
        return $id;
    }

    /**
     * Autres films de la saga $collection du film $id (TMDB $tmdbId), réécrits en base. TMDB muet : la saga déjà en base
     * reste, la fiche s'affiche sans elle si elle n'a jamais été lue.
     */
    private static function lireSaga(int $id, int $tmdbId, int $collection): void
    {
        try {
            $brut = self::source()->collection($collection);
        } catch (SourceIndisponible $e) {
            error_log('Saga TMDB : ' . $e->getMessage());
            return;
        }
        $lignes = self::sagaLegere($brut ?? [], $tmdbId);
        Db::transaction(static function () use ($id, $lignes): void {
            if (Db::run('SELECT id FROM oeuvres WHERE id = ?', [$id])->fetchColumn() === false) {
                return; // fiche supprimée entre-temps
            }
            Db::run('DELETE FROM oeuvres_liees WHERE source_id = ? AND sorte = ?', [$id, 'saga']);
            foreach ($lignes as $rang => $l) {
                Db::run('INSERT INTO oeuvres_liees (source_id, sorte, rang, oeuvre_id) VALUES (?, ?, ?, ?)', [$id, 'saga', $rang + 1, self::poserLegere($l)['id']]);
            }
        });
    }

    /**
     * Fond d'un film choisi dès la lecture de la fiche parmi ses candidats ($fonds, JSON), la plus lisible (mesure
     * d'Affiches::luminance sur la taille w300), candidats lus en parallèle : l'image du haut de page n'attend plus cinq
     * lectures l'une après l'autre. Fond déjà choisi et toujours proposé, source sans lecture groupée, GD absent ou TMDB
     * muet : rien ne change ici (choix gardé, ou fait à la première copie par Affiches::choisirFond).
     * @return array{0: ?string, 1: ?string} fond et fonds (« [] » : choix fait)
     */
    private static function choisirFond(string $media, int $tmdbId, ?string $fond, string $fonds): array
    {
        $candidats = array_values(array_filter((array) json_decode($fonds, true), 'is_string'));
        $avant = Db::run('SELECT fond, fonds FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdbId])->fetch();
        $source = self::source();
        if (($avant && $avant['fonds'] === '[]' && in_array($avant['fond'], $candidats, true))
            || !$source instanceof SourceGroupee || !function_exists('imagecreatefromstring')) {
            return [$fond, $fonds];
        }
        try {
            $images = $source->images($candidats, 'w300');
        } catch (SourceIndisponible $e) {
            error_log('Choix du fond, TMDB indisponible : ' . $e->getMessage());
            return [$fond, $fonds];
        }
        $meilleur = $fond ?? ($candidats[0] ?? null);
        $score = -1.0;
        foreach ($candidats as $c) {
            $lum = is_string($images[$c] ?? null) ? Affiches::luminance($images[$c]) : null;
            if ($lum !== null && Affiches::lisibilite($lum) > $score) {
                $score = Affiches::lisibilite($lum);
                $meilleur = $c;
            }
        }
        return [$meilleur, '[]'];
    }

    // ---------------------------------------------------------------- travail après l'envoi de la page

    /** @var list<\Closure(): void> */
    private static array $differes = [];
    /**
     * Lectures secondaires remises après l'envoi de la page : seulement sous un serveur qui sait clore la réponse avant la
     * fin du script (PHP-FPM, LiteSpeed). Ailleurs (ligne de commande, serveur de développement d'un seul processus, où
     * la suite bloquerait les fichiers de la page), tout de suite. Null : décidé au premier besoin ; les tests le posent.
     */
    public static ?bool $apresEnvoi = null;

    /**
     * Lecture secondaire faite une fois la page envoyée (OeuvresController::page, sinon à la fin de la requête), ou tout
     * de suite ($apresEnvoi).
     * @param \Closure(): void $travail
     */
    private static function differer(\Closure $travail): void
    {
        self::$apresEnvoi ??= PHP_SAPI !== 'cli' && (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'));
        if (!self::$apresEnvoi) {
            $travail();
            return;
        }
        if (self::$differes === []) {
            register_shutdown_function(self::finirDifferes(...));
        }
        self::$differes[] = $travail;
    }

    /** Vrai si une lecture attend l'envoi de la page. */
    public static function aFaireApresEnvoi(): bool
    {
        return self::$differes !== [];
    }

    /** Lectures en attente faites maintenant, chacune à part (une erreur n'arrête pas les autres). */
    public static function finirDifferes(): void
    {
        while (($travail = array_shift(self::$differes)) !== null) {
            try {
                $travail();
            } catch (\Throwable $e) {
                error_log('Lecture différée TMDB : ' . $e->getMessage());
            }
        }
    }

    // ---------------------------------------------------------------- fiche entière : détails, personnes, images, liées

    /**
     * Informations de la fiche entière lues dans la réponse de TMDB (F5) : details (JSON de la colonne), personnes à
     * photo, images supplémentaires, titres recommandés et autres films de la saga, en lignes légères, et la requête de
     * « Dans le même esprit » (lue à part, lireEsprit).
     * @param array<string, mixed> $t réponse de TMDB
     * @param ?array<string, mixed> $collection saga lue à part (films) ; [] : pas de saga ; null : saga pas lue ici (gardée)
     * @return array{details: string, personnes: list<array{tmdb_id: int, nom: string, affiche: ?string}>, images: list<array{0: ?string, 1: ?string}>, esprit: ?array<string, string|int>, recommandations: ?list<array<string, mixed>>, saga: ?list<array<string, mixed>>}
     */
    private static function extraire(string $media, array $t, ?array $collection): array
    {
        $tmdbId = (int) $t['id'];
        $credits = is_array($t['credits'] ?? null) ? $t['credits'] : [];
        $distribution = [];
        $personnes = [];
        $vues = [];
        // Série : distribution de toutes les saisons (aggregate_credits) ; credits ne donne que la saison en cours.
        $agregee = is_array($t['aggregate_credits']['cast'] ?? null) ? $t['aggregate_credits']['cast'] : null;
        foreach ($agregee ?? (array) ($credits['cast'] ?? []) as $c) {
            if (!is_array($c) || !is_int($c['id'] ?? null) || $c['id'] < 1 || isset($vues[$c['id']]) || count($distribution) >= self::DISTRIBUTION_MAX) {
                continue;
            }
            $nom = self::texte($c['name'] ?? null, 120);
            if ($nom === null) {
                continue;
            }
            $vues[$c['id']] = true;
            $role = $c['character'] ?? (is_array($c['roles'][0] ?? null) ? ($c['roles'][0]['character'] ?? null) : null);
            $distribution[] = ['p' => $c['id'], 'nom' => $nom, 'role' => self::texte($role, 120)];
            if (count($personnes) < self::DISTRIBUTION_PHOTOS) {
                $personnes[] = ['tmdb_id' => $c['id'], 'nom' => $nom, 'affiche' => self::cheminImage($c['profile_path'] ?? null)];
            }
        }
        // Équipe : métiers de TMDB ramenés à un libellé français, dans l'ordre d'affichage.
        $metiers = [
            'Director' => 'Réalisation', 'Screenplay' => 'Scénario', 'Writer' => 'Scénario', 'Novel' => 'D\'après l\'œuvre de',
            'Original Music Composer' => 'Musique', 'Music' => 'Musique', 'Director of Photography' => 'Image',
        ];
        $equipe = [];
        if ($media === 'serie') {
            foreach ((array) ($t['created_by'] ?? []) as $c) {
                if (is_array($c) && ($nom = self::texte($c['name'] ?? null, 120)) !== null) {
                    $equipe['Création'][] = $nom;
                }
            }
        }
        foreach ((array) ($credits['crew'] ?? []) as $c) {
            $libelle = is_array($c) && is_string($c['job'] ?? null) ? ($metiers[$c['job']] ?? null) : null;
            if ($libelle !== null && ($nom = self::texte($c['name'] ?? null, 120)) !== null && !in_array($nom, $equipe[$libelle] ?? [], true) && count($equipe[$libelle] ?? []) < 4) {
                $equipe[$libelle][] = $nom;
            }
        }
        $ordre = array_flip(['Création', 'Réalisation', 'Scénario', 'D\'après l\'œuvre de', 'Musique', 'Image']);
        uksort($equipe, static fn (string $a, string $b): int => ($ordre[$a] ?? 99) <=> ($ordre[$b] ?? 99));
        // Bande-annonce : YouTube seulement (lien, jamais de lecteur intégré), française d'abord, officielle d'abord.
        $video = null;
        $meilleur = -1;
        foreach ((array) ($t['videos']['results'] ?? []) as $v) {
            if (!is_array($v) || ($v['site'] ?? null) !== 'YouTube' || !is_string($v['key'] ?? null) || preg_match('/^[A-Za-z0-9_-]{6,20}$/', $v['key']) !== 1
                || !in_array($v['type'] ?? null, ['Trailer', 'Teaser'], true)) {
                continue;
            }
            $score = (($v['iso_639_1'] ?? null) === 'fr' ? 4 : 0) + (($v['type'] ?? null) === 'Trailer' ? 2 : 0) + (!empty($v['official']) ? 1 : 0);
            if ($score > $meilleur) {
                $meilleur = $score;
                $video = ['cle' => $v['key'], 'nom' => self::texte($v['name'] ?? null, 200)];
            }
        }
        $classification = null;
        if ($media === 'film') {
            foreach ((array) ($t['release_dates']['results'] ?? []) as $pays) {
                if (is_array($pays) && ($pays['iso_3166_1'] ?? null) === 'FR') {
                    foreach ((array) ($pays['release_dates'] ?? []) as $d) {
                        $classification ??= is_array($d) ? self::texte($d['certification'] ?? null, 10) : null;
                    }
                }
            }
        } else {
            foreach ((array) ($t['content_ratings']['results'] ?? []) as $pays) {
                if (is_array($pays) && ($pays['iso_3166_1'] ?? null) === 'FR') {
                    $classification ??= self::texte($pays['rating'] ?? null, 10);
                }
            }
        }
        $noms = static fn (mixed $liste, int $max): array => array_slice(self::noms($liste), 0, $max);
        $argent = static fn (mixed $v): ?int => is_int($v) && $v > 0 ? $v : null;
        $saga = is_array($t['belongs_to_collection'] ?? null) ? self::texte($t['belongs_to_collection']['name'] ?? null, 200) : null;
        $details = [
            'distribution' => $distribution,
            'equipe' => $equipe,
            'societes' => $noms($t['production_companies'] ?? [], 6),
            'chaines' => $media === 'serie' ? $noms($t['networks'] ?? [], 4) : [],
            'budget' => $media === 'film' ? $argent($t['budget'] ?? null) : null,
            'recettes' => $media === 'film' ? $argent($t['revenue'] ?? null) : null,
            'saga' => $saga,
            'classification' => $classification,
            'video' => $video,
            // Requête de « Dans le même esprit » (null : aucun mot-clé parlant, pas de liste) ; sa présence marque une
            // fiche lue depuis l'abandon de similar (avecEsprit).
            'esprit' => self::requeteEsprit($media, $t),
        ];
        // Images supplémentaires : fonds sans texte puis affiches, hors de celles déjà montrées en haut de fiche.
        $images = [];
        $deja = [self::cheminImage($t['backdrop_path'] ?? null), self::cheminImage($t['poster_path'] ?? null)];
        foreach ([['backdrops', 1, 8], ['posters', 0, 6]] as [$cle, $colonne, $max]) {
            $n = 0;
            foreach ((array) ($t['images'][$cle] ?? []) as $i) {
                $chemin = is_array($i) ? self::cheminImage($i['file_path'] ?? null) : null;
                if ($chemin === null || in_array($chemin, $deja, true) || $n >= $max || ($cle === 'backdrops' && ($i['iso_639_1'] ?? null) !== null)) {
                    continue;
                }
                $deja[] = $chemin;
                $images[] = $colonne === 0 ? [$chemin, null] : [null, $chemin];
                $n++;
            }
        }
        $legeres = static function (mixed $liste, string $defaut) use ($tmdbId, $media): array {
            $sortie = [];
            foreach ((array) $liste as $r) {
                $l = self::ligneLegere($r, $defaut);
                if ($l !== null && !($l['media'] === $media && $l['tmdb_id'] === $tmdbId) && count($sortie) < 20) {
                    $sortie[] = $l;
                }
            }
            return $sortie;
        };
        $defaut = $media === 'film' ? 'movie' : 'tv';
        return [
            'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'personnes' => $personnes,
            'images' => $images,
            'esprit' => $details['esprit'],
            'recommandations' => is_array($t['recommendations'] ?? null) ? $legeres($t['recommendations']['results'] ?? [], $defaut) : null,
            'saga' => $collection !== null ? self::sagaLegere($collection, $tmdbId) : null,
        ];
    }

    // ---------------------------------------------------------------- « Dans le même esprit »

    /** Vrai si details (JSON de la colonne) vient d'une lecture qui prépare « Dans le même esprit » par découverte. */
    private static function avecEsprit(mixed $details): bool
    {
        $d = is_string($details) ? json_decode($details, true) : null;
        return is_array($d) && array_key_exists('esprit', $d);
    }

    /**
     * Requête de découverte (Source::decouvrir) de « Dans le même esprit », tirée de la fiche brute de TMDB $t (avec
     * keywords, jamais affichés) : même média ; l'un ou l'autre des premiers mots-clés parlants (tmdb.esprit_mots_cles,
     * sans tmdb.esprit_mots_exclus) ; genre principal (le premier de TMDB) et pas d'animation pour une œuvre en prises de
     * vue réelles ; animation obligatoire pour une œuvre animée (les mots-clés font le reste), en japonais pour un anime ;
     * titres les plus connus d'abord, au moins tmdb.esprit_votes_min votes. Aucun mot-clé parlant : null (ni liste ni appel).
     * @param array<string, mixed> $t @return ?array<string, string|int>
     */
    public static function requeteEsprit(string $media, array $t): ?array
    {
        // Film : keywords.keywords ; série : keywords.results.
        $bruts = $t['keywords'][$media === 'film' ? 'keywords' : 'results'] ?? [];
        $exclus = array_map(static fn ($m): string => mb_strtolower((string) $m), (array) config('tmdb.esprit_mots_exclus', []));
        $mots = [];
        foreach ((array) $bruts as $k) {
            if (is_array($k) && is_int($k['id'] ?? null) && $k['id'] > 0 && is_string($k['name'] ?? null)
                && !in_array(mb_strtolower(trim($k['name'])), $exclus, true) && !in_array($k['id'], $mots, true)) {
                $mots[] = $k['id'];
            }
        }
        $mots = array_slice($mots, 0, max(1, (int) config('tmdb.esprit_mots_cles', 5)));
        if ($mots === []) {
            return null;
        }
        $genres = [];
        foreach ((array) ($t['genres'] ?? []) as $g) {
            if (is_array($g) && is_int($g['id'] ?? null) && $g['id'] > 0) {
                $genres[] = $g['id'];
            }
        }
        $seuils = (array) config('tmdb.esprit_votes_min', []);
        $votes = $seuils[$media === 'film' ? 'film' : 'serie'] ?? 100;
        $requete = ['with_keywords' => implode('|', $mots), 'sort_by' => 'vote_count.desc', 'vote_count.gte' => is_int($votes) && $votes > 0 ? $votes : 100, 'page' => 1];
        if (in_array(self::ANIMATION, $genres, true)) {
            $requete['with_genres'] = (string) self::ANIMATION;
            if ($media === 'serie' && self::estAnime($genres, self::texte($t['original_language'] ?? null, 10))) {
                $requete['with_original_language'] = 'ja';
            }
        } else {
            if ($genres !== []) {
                $requete['with_genres'] = (string) $genres[0];
            }
            $requete['without_genres'] = (string) self::ANIMATION;
        }
        return $requete;
    }

    /**
     * Titres de « Dans le même esprit » tirés d'une page de découverte $brut, dans l'ordre de TMDB : même média, sans
     * l'œuvre elle-même ni les titres de $exclus (identifiants TMDB : recommandés, saga), 20 au plus ; moins de
     * tmdb.esprit_min titres : aucun (la liste ne se montre pas, jamais complétée par autre chose).
     * @param array<string, mixed> $brut @param list<int> $exclus @return list<array<string, mixed>> lignes légères
     */
    public static function titresEsprit(string $media, int $tmdbId, array $brut, array $exclus): array
    {
        $sortie = [];
        $vus = [$tmdbId => true] + array_fill_keys(array_values(array_filter($exclus, 'is_int')), true);
        foreach ((array) ($brut['results'] ?? []) as $r) {
            $l = self::ligneLegere($r, $media === 'film' ? 'movie' : 'tv');
            if ($l === null || $l['media'] !== $media || isset($vus[$l['tmdb_id']]) || count($sortie) >= 20) {
                continue;
            }
            $vus[$l['tmdb_id']] = true;
            $sortie[] = $l;
        }
        return count($sortie) >= max(1, (int) config('tmdb.esprit_min', 3)) ? $sortie : [];
    }

    /**
     * Lit « Dans le même esprit » de l'œuvre $id (TMDB $tmdbId) chez TMDB ($requete de requeteEsprit) et le réécrit en
     * base, sans les recommandés ($recommandes) ni les films de la saga en base. TMDB muet : la liste en base reste.
     * @param array<string, string|int> $requete @param list<int> $recommandes
     */
    private static function lireEsprit(int $id, string $media, int $tmdbId, array $requete, array $recommandes): void
    {
        try {
            $brut = self::source()->decouvrir($media, $requete);
        } catch (SourceIndisponible $e) {
            error_log('Dans le même esprit, TMDB : ' . $e->getMessage());
            return;
        }
        Db::transaction(static function () use ($id, $media, $tmdbId, $brut, $recommandes): void {
            if (Db::run('SELECT id FROM oeuvres WHERE id = ?', [$id])->fetchColumn() === false) {
                return; // fiche supprimée entre-temps
            }
            $saga = array_map('intval', Db::run('SELECT o.tmdb_id FROM oeuvres_liees l JOIN oeuvres o ON o.id = l.oeuvre_id WHERE l.source_id = ? AND l.sorte = ?', [$id, 'saga'])->fetchAll(\PDO::FETCH_COLUMN));
            Db::run('DELETE FROM oeuvres_liees WHERE source_id = ? AND sorte = ?', [$id, 'similaire']);
            foreach (self::titresEsprit($media, $tmdbId, $brut, [...$recommandes, ...$saga]) as $rang => $l) {
                Db::run('INSERT INTO oeuvres_liees (source_id, sorte, rang, oeuvre_id) VALUES (?, ?, ?, ?)', [$id, 'similaire', $rang + 1, self::poserLegere($l)['id']]);
            }
        });
    }

    /**
     * Autres films d'une saga (réponse « collection » de TMDB) en lignes légères, dans l'ordre de sortie, films sans date
     * en dernier, sans le film $tmdbId lui-même, 20 au plus.
     * @param array<string, mixed> $collection @return list<array<string, mixed>>
     */
    private static function sagaLegere(array $collection, int $tmdbId): array
    {
        $parts = is_array($collection['parts'] ?? null) ? $collection['parts'] : [];
        usort($parts, static fn ($a, $b): int => [!is_string($a['release_date'] ?? null) || $a['release_date'] === '', (string) ($a['release_date'] ?? '')] <=> [!is_string($b['release_date'] ?? null) || $b['release_date'] === '', (string) ($b['release_date'] ?? '')]);
        $sortie = [];
        foreach ($parts as $r) {
            $l = self::ligneLegere($r, 'movie');
            if ($l !== null && !($l['media'] === 'film' && $l['tmdb_id'] === $tmdbId) && count($sortie) < 20) {
                $sortie[] = $l;
            }
        }
        return $sortie;
    }

    /**
     * Écrit en base ce que extraire() a lu, pour l'œuvre $id, dans la transaction de relire().
     * @param array<string, mixed> $x
     */
    private static function poserExtraits(int $id, array $x): void
    {
        foreach ($x['personnes'] as $p) {
            $avant = Db::run('SELECT id, affiche FROM personnes WHERE tmdb_id = ?', [$p['tmdb_id']])->fetch();
            if ($avant) {
                Db::run('UPDATE personnes SET nom = ?, affiche = ?, recupere_le = ? WHERE id = ?', [$p['nom'], $p['affiche'], now(), $avant['id']]);
                if ($avant['affiche'] !== $p['affiche']) {
                    Affiches::supprimer('personne', (int) $avant['id']);
                }
            } else {
                Db::insert('INSERT INTO personnes (tmdb_id, nom, affiche, recupere_le) VALUES (?, ?, ?, ?)', [$p['tmdb_id'], $p['nom'], $p['affiche'], now()]);
            }
        }
        // Images : réécrites seulement si la liste a changé (les copies déjà faites restent valables).
        $avant = Db::run('SELECT id, affiche, fond FROM images_oeuvres WHERE oeuvre_id = ? ORDER BY rang', [$id])->fetchAll();
        if (array_map(static fn (array $l): array => [$l['affiche'], $l['fond']], $avant) !== $x['images']) {
            foreach ($avant as $l) {
                Affiches::supprimer('image', (int) $l['id']);
            }
            Db::run('DELETE FROM images_oeuvres WHERE oeuvre_id = ?', [$id]);
            foreach ($x['images'] as $rang => [$affiche, $fond]) {
                Db::insert('INSERT INTO images_oeuvres (oeuvre_id, rang, affiche, fond) VALUES (?, ?, ?, ?)', [$id, $rang + 1, $affiche, $fond]);
            }
        }
        if ($x['saga'] !== null) {
            Db::run('DELETE FROM oeuvres_liees WHERE source_id = ? AND sorte = ?', [$id, 'saga']);
            foreach ($x['saga'] as $rang => $l) {
                Db::run('INSERT INTO oeuvres_liees (source_id, sorte, rang, oeuvre_id) VALUES (?, ?, ?, ?)', [$id, 'saga', $rang + 1, self::poserLegere($l)['id']]);
            }
        }
        // Recommandations lues avec la fiche : celles de l'accueil « Pour toi », comptées comme une lecture réussie.
        if ($x['recommandations'] !== null) {
            Db::run('DELETE FROM recommandations WHERE source_id = ?', [$id]);
            foreach ($x['recommandations'] as $rang => $l) {
                Db::run('INSERT INTO recommandations (source_id, rang, oeuvre_id) VALUES (?, ?, ?)', [$id, $rang + 1, self::poserLegere($l)['id']]);
            }
            Db::run('DELETE FROM recommandations_lectures WHERE source_id = ?', [$id]);
            Db::run('INSERT INTO recommandations_lectures (source_id, essaye_le, reussi_le) VALUES (?, ?, ?)', [$id, now(), now()]);
        }
    }

    /**
     * Titres liés à une œuvre en cache, dans leur ordre : similaire (« Dans le même esprit », lireEsprit) ou saga (autres
     * films de la collection). Similaire d'une fiche lue avant la découverte (similar de TMDB, peu pertinent) : aucun.
     * @param array<string, mixed> $oeuvre @return list<array<string, mixed>>
     */
    public static function liees(array $oeuvre, string $sorte): array
    {
        if (!in_array($sorte, ['similaire', 'saga'], true)
            || ($sorte === 'similaire' && !array_key_exists('esprit', is_array($oeuvre['details'] ?? null) ? $oeuvre['details'] : []))) {
            return [];
        }
        $lignes = Db::run('SELECT o.* FROM oeuvres_liees l JOIN oeuvres o ON o.id = l.oeuvre_id WHERE l.source_id = ? AND l.sorte = ? ORDER BY l.rang', [(int) $oeuvre['id'], $sorte])->fetchAll();
        return array_map(self::decoder(...), $lignes);
    }

    /** Fonds et affiches supplémentaires d'une œuvre. @param array<string, mixed> $oeuvre @return list<array<string, mixed>> */
    public static function images(array $oeuvre): array
    {
        return Db::run('SELECT id, affiche, fond FROM images_oeuvres WHERE oeuvre_id = ? ORDER BY rang', [(int) $oeuvre['id']])->fetchAll();
    }

    /**
     * Personnes en cache par identifiant TMDB (photo servie par Kinzo). @param list<int> $tmdbIds
     * @return array<int, array<string, mixed>>
     */
    public static function personnes(array $tmdbIds): array
    {
        $ids = array_values(array_unique(array_filter($tmdbIds, static fn ($i): bool => is_int($i) && $i > 0)));
        if ($ids === []) {
            return [];
        }
        $lignes = Db::run('SELECT id, tmdb_id, nom, affiche FROM personnes WHERE tmdb_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids)->fetchAll();
        return array_column($lignes, null, 'tmdb_id');
    }

    // ---------------------------------------------------------------- tâche planifiée

    /** Fiches et saisons proches de la limite de conservation relues chez TMDB, par lot. Renvoie le nombre relu. */
    public static function rafraichir(?int $lot = null): int
    {
        $lot = max(1, $lot ?? (int) config('tmdb.cron_lot', 40));
        $limite = self::avant((int) config('tmdb.cron_rafraichir_jours', 150));
        $relues = 0;
        $fiches = Db::run('SELECT media, tmdb_id FROM oeuvres WHERE complet = 1 AND recupere_le < ? ORDER BY recupere_le LIMIT ' . $lot, [$limite])->fetchAll();
        foreach ($fiches as $f) {
            try {
                self::relire((string) $f['media'], (int) $f['tmdb_id']);
                $relues++;
            } catch (SourceIndisponible $e) {
                error_log('Rafraîchissement d\'une fiche TMDB : ' . $e->getMessage());
            }
        }
        $saisons = Db::run('SELECT s.id, s.numero, o.tmdb_id FROM saisons s JOIN oeuvres o ON o.id = s.oeuvre_id WHERE s.episodes_le IS NOT NULL AND s.episodes_le < ? ORDER BY s.episodes_le LIMIT ' . $lot, [$limite])->fetchAll();
        foreach ($saisons as $s) {
            try {
                $brut = self::source()->saison((int) $s['tmdb_id'], (int) $s['numero']);
                if ($brut === null) {
                    self::supprimerMiniatures((int) $s['id']);
                    Db::run('DELETE FROM saisons WHERE id = ?', [$s['id']]);
                } else {
                    self::poserSaison((int) $s['id'], $brut);
                }
                $relues++;
            } catch (SourceIndisponible $e) {
                error_log('Rafraîchissement d\'une saison TMDB : ' . $e->getMessage());
            }
        }
        return $relues;
    }

    /** Tout contenu de TMDB plus vieux que tmdb.conservation_jours supprimé : fiches, épisodes, images. Renvoie le nombre de lignes. */
    public static function purger(): int
    {
        $jours = (int) config('tmdb.conservation_jours', 180);
        $limite = self::avant($jours);
        $n = self::supprimer('SELECT id FROM oeuvres WHERE recupere_le < ?', [$limite]);
        // Recommandations lues il y a plus de 6 mois : supprimées (les œuvres légères qu'elles citent suivent leur propre date).
        $n += Db::run('DELETE FROM recommandations WHERE source_id IN (SELECT source_id FROM recommandations_lectures WHERE essaye_le < ?)', [$limite])->rowCount();
        Db::run('DELETE FROM recommandations_lectures WHERE essaye_le < ?', [$limite]);
        $vieilles = Db::run('SELECT id FROM saisons WHERE recupere_le < ?', [$limite])->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($vieilles as $id) {
            self::supprimerMiniatures((int) $id);
            Affiches::supprimer('saison', (int) $id);
            Db::run('DELETE FROM saisons WHERE id = ?', [$id]);
            $n++;
        }
        $episodes = Db::run('SELECT id FROM saisons WHERE episodes_le IS NOT NULL AND episodes_le < ?', [$limite])->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($episodes as $id) {
            self::supprimerMiniatures((int) $id);
            $n += Db::run('DELETE FROM episodes WHERE saison_id = ?', [$id])->rowCount();
            Db::run('UPDATE saisons SET episodes_le = NULL WHERE id = ?', [$id]);
        }
        // Personnes (photos de la distribution) qu'aucune fiche relue n'a citées depuis 6 mois.
        foreach (Db::run('SELECT id FROM personnes WHERE recupere_le < ?', [$limite])->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            Affiches::supprimer('personne', (int) $id);
            $n += Db::run('DELETE FROM personnes WHERE id = ?', [$id])->rowCount();
        }
        $n += Db::run('DELETE FROM recherches WHERE cree_le < ?', [self::avantSecondes(60 * (int) config('tmdb.recherche_minutes', 60))])->rowCount();
        return $n + Affiches::purger($jours);
    }

    // ---------------------------------------------------------------- écriture

    /** @param array<string, mixed> $l @return array<string, mixed> ligne en base (fiche complète gardée telle quelle) */
    private static function poserLegere(array $l): array
    {
        $avant = Db::run('SELECT * FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$l['media'], $l['tmdb_id']])->fetch();
        if ($avant && (int) $avant['complet'] === 1) {
            return self::decoder($avant);
        }
        if ($avant) {
            Db::run('UPDATE oeuvres SET type = ?, titre = ?, titre_original = ?, annee = ?, affiche = ?, fond = ?, langue = ?, resume = ?, genres = ?, note_tmdb = ?, votes_tmdb = ?, recupere_le = ? WHERE id = ?',
                [$l['type'], $l['titre'], $l['titre_original'], $l['annee'], $l['affiche'], $l['fond'], $l['langue'], $l['resume'], $l['genres'], $l['note_tmdb'], $l['votes_tmdb'], now(), $avant['id']]);
            if ($avant['affiche'] !== $l['affiche'] || $avant['fond'] !== $l['fond']) {
                Affiches::supprimer('oeuvre', (int) $avant['id']);
            }
            $id = (int) $avant['id'];
        } else {
            $id = Db::insert('INSERT INTO oeuvres (media, tmdb_id, type, titre, titre_original, annee, affiche, fond, langue, resume, genres, note_tmdb, votes_tmdb, complet, recupere_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)',
                [$l['media'], $l['tmdb_id'], $l['type'], $l['titre'], $l['titre_original'], $l['annee'], $l['affiche'], $l['fond'], $l['langue'], $l['resume'], $l['genres'], $l['note_tmdb'], $l['votes_tmdb'], now()]);
        }
        return self::decoder((array) Db::run('SELECT * FROM oeuvres WHERE id = ?', [$id])->fetch());
    }

    /** @param list<mixed> $saisons liste « seasons » d'une série TMDB */
    private static function poserSaisons(int $oeuvreId, array $saisons): void
    {
        $gardees = [];
        foreach ($saisons as $s) {
            if (!is_array($s) || !is_int($s['season_number'] ?? null) || $s['season_number'] < 0 || $s['season_number'] > 999) {
                continue;
            }
            $n = $s['season_number'];
            $gardees[] = $n;
            $valeurs = [
                self::texte($s['name'] ?? null, 300),
                self::texte($s['overview'] ?? null, 5000),
                self::cheminImage($s['poster_path'] ?? null),
                self::date($s['air_date'] ?? null),
                is_int($s['episode_count'] ?? null) ? $s['episode_count'] : null,
            ];
            $avant = Db::run('SELECT id, affiche FROM saisons WHERE oeuvre_id = ? AND numero = ?', [$oeuvreId, $n])->fetch();
            if ($avant) {
                Db::run('UPDATE saisons SET titre = ?, resume = ?, affiche = ?, date_diffusion = ?, nb_episodes = ?, recupere_le = ? WHERE id = ?', [...$valeurs, now(), $avant['id']]);
                if ($avant['affiche'] !== $valeurs[2]) {
                    Affiches::supprimer('saison', (int) $avant['id']);
                }
            } else {
                Db::insert('INSERT INTO saisons (oeuvre_id, numero, titre, resume, affiche, date_diffusion, nb_episodes, recupere_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$oeuvreId, $n, ...$valeurs, now()]);
            }
        }
        foreach (Db::run('SELECT id, numero FROM saisons WHERE oeuvre_id = ?', [$oeuvreId])->fetchAll() as $s) {
            if (!in_array((int) $s['numero'], $gardees, true)) {
                self::supprimerMiniatures((int) $s['id']);
                Affiches::supprimer('saison', (int) $s['id']);
                Db::run('DELETE FROM saisons WHERE id = ?', [$s['id']]);
            }
        }
    }

    /**
     * Épisodes de la saison réécrits, saison datée du jour. Réponse sans liste d'épisodes : SourceIndisponible, rien
     * n'est écrit (la saison n'est marquée à jour que si TMDB a vraiment répondu).
     * @param array<string, mixed> $brut réponse « season » de TMDB
     */
    private static function poserSaison(int $saisonId, array $brut): void
    {
        if (!is_array($brut['episodes'] ?? null)) {
            throw new SourceIndisponible('Saison TMDB sans liste d\'épisodes.');
        }
        $images = self::imagesEpisodes();
        $langues = self::resumesLangue();
        $secours = $langues ? self::resumesDeSecours($saisonId, $brut) : [];
        Db::transaction(static function () use ($saisonId, $brut, $images, $langues, $secours): void {
            // Un épisode relu garde sa ligne (même identifiant) et la copie de sa miniature (Affiches, genre episode) ;
            // image changée chez TMDB ou épisode retiré : la copie part. Migration 545 absente : ni image ni copie.
            $avant = [];
            foreach (Db::run('SELECT id, numero, ' . ($images ? 'image' : 'NULL AS image') . ' FROM episodes WHERE saison_id = ?', [$saisonId])->fetchAll() as $l) {
                $avant[(int) $l['numero']] = $l;
            }
            $vus = [];
            foreach ((array) ($brut['episodes'] ?? []) as $ep) {
                if (!is_array($ep) || !is_int($ep['episode_number'] ?? null) || $ep['episode_number'] < 0 || isset($vus[$ep['episode_number']])) {
                    continue;
                }
                $n = $ep['episode_number'];
                $vus[$n] = true;
                $resume = self::texte($ep['overview'] ?? null, 5000);
                $v = [
                    'titre' => self::texte($ep['name'] ?? null, 300),
                    'resume' => $resume ?? ($secours[$n] ?? null),
                    'duree' => self::minutes($ep['runtime'] ?? null),
                    'date_diffusion' => self::date($ep['air_date'] ?? null),
                ];
                if ($images) {
                    $v['image'] = self::cheminImage($ep['still_path'] ?? null);
                }
                if ($langues) {
                    $v['resume_langue'] = $resume === null && isset($secours[$n]) ? self::SECOURS_LANGUE : null;
                }
                $colonnes = array_keys($v);
                $ancien = $avant[$n] ?? null;
                unset($avant[$n]);
                if ($ancien === null) {
                    Db::run('INSERT INTO episodes (saison_id, numero, ' . implode(', ', $colonnes) . ') VALUES (?, ?' . str_repeat(', ?', count($colonnes)) . ')', [$saisonId, $n, ...array_values($v)]);
                    continue;
                }
                Db::run('UPDATE episodes SET ' . implode(', ', array_map(static fn (string $c): string => "$c = ?", $colonnes)) . ' WHERE id = ?', [...array_values($v), $ancien['id']]);
                if ($images && $ancien['image'] !== $v['image']) {
                    Affiches::supprimer('episode', (int) $ancien['id']);
                }
            }
            foreach ($avant as $l) {
                Affiches::supprimer('episode', (int) $l['id']);
                Db::run('DELETE FROM episodes WHERE id = ?', [$l['id']]);
            }
            Db::run('UPDATE saisons SET titre = COALESCE(?, titre), resume = COALESCE(?, resume), nb_episodes = ?, episodes_le = ?, recupere_le = ? WHERE id = ?', [
                self::texte($brut['name'] ?? null, 300),
                self::texte($brut['overview'] ?? null, 5000),
                count($vus),
                now(),
                now(),
                $saisonId,
            ]);
        });
    }

    /**
     * Saison sans aucun résumé d'épisode en français : un seul appel de plus, la même saison en anglais (même délai que
     * les autres appels). Rend les résumés anglais non vides par numéro d'épisode ; titres jamais repris (ils restent ceux
     * du français). Résumé français présent, source sans SourceGroupee ou TMDB muet : rien (la saison s'écrit sans).
     * @param array<string, mixed> $brut réponse « season » de TMDB en français
     * @return array<int, string>
     */
    private static function resumesDeSecours(int $saisonId, array $brut): array
    {
        $source = self::source();
        $episodes = array_filter((array) $brut['episodes'], 'is_array');
        if (!$source instanceof SourceGroupee || $episodes === []) {
            return [];
        }
        foreach ($episodes as $ep) {
            if (self::texte($ep['overview'] ?? null, 5000) !== null) {
                return [];
            }
        }
        $s = Db::run('SELECT s.numero, o.tmdb_id FROM saisons s JOIN oeuvres o ON o.id = s.oeuvre_id WHERE s.id = ?', [$saisonId])->fetch();
        if (!$s) {
            return [];
        }
        try {
            $autre = $source->saisonEnLangue((int) $s['tmdb_id'], (int) $s['numero'], self::SECOURS_TMDB);
        } catch (SourceIndisponible $e) {
            error_log('Résumés de secours d\'une saison TMDB : ' . $e->getMessage());
            return [];
        }
        $resumes = [];
        foreach ((array) ($autre['episodes'] ?? []) as $ep) {
            if (is_array($ep) && is_int($ep['episode_number'] ?? null) && !isset($resumes[$ep['episode_number']])) {
                $texte = self::texte($ep['overview'] ?? null, 5000);
                if ($texte !== null) {
                    $resumes[$ep['episode_number']] = $texte;
                }
            }
        }
        return $resumes;
    }

    /** Lignes trouvées par $sql supprimées avec leurs images (saisons et épisodes en cascade). @param list<mixed> $params */
    private static function supprimer(string $sql, array $params): int
    {
        $n = 0;
        foreach (Db::run($sql, $params)->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            foreach (Db::run('SELECT id FROM saisons WHERE oeuvre_id = ?', [$id])->fetchAll(\PDO::FETCH_COLUMN) as $s) {
                self::supprimerMiniatures((int) $s);
                Affiches::supprimer('saison', (int) $s);
            }
            foreach (Db::run('SELECT id FROM images_oeuvres WHERE oeuvre_id = ?', [$id])->fetchAll(\PDO::FETCH_COLUMN) as $i) {
                Affiches::supprimer('image', (int) $i);
            }
            Affiches::supprimer('oeuvre', (int) $id);
            $n += Db::run('DELETE FROM oeuvres WHERE id = ?', [$id])->rowCount();
        }
        return $n;
    }

    /** Copies des miniatures des épisodes d'une saison supprimées (avant que la saison ou ses épisodes partent). */
    private static function supprimerMiniatures(int $saisonId): void
    {
        if (!self::imagesEpisodes()) {
            return;
        }
        foreach (Db::run('SELECT id FROM episodes WHERE saison_id = ? AND image IS NOT NULL', [$saisonId])->fetchAll(\PDO::FETCH_COLUMN) as $e) {
            Affiches::supprimer('episode', (int) $e);
        }
    }

    // ---------------------------------------------------------------- lecture des réponses de TMDB

    /**
     * Ligne légère d'un résultat de liste (recherche, tendances), ou null : identifiant non entier ou nul,
     * personne ou collection, titre absent. $defaut : media_type supposé quand TMDB ne le donne pas.
     * @return ?array<string, mixed>
     */
    private static function ligneLegere(mixed $r, string $defaut): ?array
    {
        if (!is_array($r) || !is_int($r['id'] ?? null) || $r['id'] < 1) {
            return null;
        }
        $media = match ($r['media_type'] ?? $defaut) {
            'movie' => 'film',
            'tv' => 'serie',
            default => null,
        };
        if ($media === null) {
            return null; // personnes et collections : hors de Kinzo
        }
        $titre = self::texte($r[$media === 'film' ? 'title' : 'name'] ?? null, 300);
        if ($titre === null) {
            return null;
        }
        $langue = self::texte($r['original_language'] ?? null, 10);
        $genres = array_values(array_filter((array) ($r['genre_ids'] ?? []), 'is_int'));
        return [
            'media' => $media,
            'tmdb_id' => $r['id'],
            'type' => $media === 'film' ? 'film' : (self::estAnime($genres, $langue) ? 'anime' : 'serie'),
            // Film d'animation japonaise : type film gardé (fiche /film/:id/), rangé sous Anime par la recherche ; non écrit en base.
            'film_anime' => $media === 'film' && self::estAnime($genres, $langue),
            'titre' => $titre,
            'titre_original' => self::texte($r[$media === 'film' ? 'original_title' : 'original_name'] ?? null, 300),
            'annee' => self::annee($r[$media === 'film' ? 'release_date' : 'first_air_date'] ?? null),
            'affiche' => self::cheminImage($r['poster_path'] ?? null),
            'fond' => self::cheminImage($r['backdrop_path'] ?? null),
            'langue' => $langue,
            // Résumé, genres et note de la liste : la phrase et la note des titres en tendance ou recommandés.
            'resume' => self::texte($r['overview'] ?? null, 5000),
            'genres' => self::liste(self::genresDesIds($genres)),
            ...self::notesTmdb($r),
        ];
    }

    /**
     * Moyenne et nombre de votes de TMDB (vote_average sur 10, vote_count), la moyenne en dixièmes ; nulles sans vote.
     * @param array<string, mixed> $t @return array{note_tmdb: ?int, votes_tmdb: ?int}
     */
    private static function notesTmdb(array $t): array
    {
        $votes = is_int($t['vote_count'] ?? null) && $t['vote_count'] > 0 ? $t['vote_count'] : null;
        $moyenne = is_int($t['vote_average'] ?? null) || is_float($t['vote_average'] ?? null) ? (float) $t['vote_average'] : null;
        $ok = $votes !== null && $moyenne !== null && $moyenne >= 0 && $moyenne <= 10;
        return ['note_tmdb' => $ok ? (int) round($moyenne * 10) : null, 'votes_tmdb' => $ok ? $votes : null];
    }

    /**
     * Noms des genres d'un résultat de liste (genre_ids) d'après la table config tmdb.genres_ids ; identifiant inconnu laissé de côté.
     * @param list<int> $ids @return list<string>
     */
    private static function genresDesIds(array $ids): array
    {
        $table = (array) config('tmdb.genres_ids', []);
        $noms = array_map(static fn (int $id): ?string => is_string($table[$id] ?? null) ? $table[$id] : null, $ids);
        return array_values(array_unique(array_filter($noms, 'is_string')));
    }

    /** @param array<string, mixed> $t @return array<string, mixed> */
    private static function ligneFilm(array $t): array
    {
        $realisation = [];
        foreach ((array) ($t['credits']['crew'] ?? []) as $c) {
            if (is_array($c) && ($c['job'] ?? null) === 'Director' && ($nom = self::texte($c['name'] ?? null, 120)) !== null) {
                $realisation[] = $nom;
            }
        }
        $pays = [];
        foreach ((array) ($t['production_countries'] ?? []) as $p) {
            if (is_array($p) && is_string($p['iso_3166_1'] ?? null)) {
                $pays[] = $p['iso_3166_1'];
            }
        }
        return [
            'type' => 'film',
            'titre' => self::texte($t['title'] ?? null, 300) ?? self::texte($t['original_title'] ?? null, 300) ?? 'Sans titre',
            'titre_original' => self::texte($t['original_title'] ?? null, 300),
            'annee' => self::annee($t['release_date'] ?? null),
            'annee_fin' => null,
            'date_sortie' => self::date($t['release_date'] ?? null),
            'resume' => self::texte($t['overview'] ?? null, 5000),
            'duree' => self::minutes($t['runtime'] ?? null),
            'genres' => self::liste(self::noms($t['genres'] ?? [])),
            'affiche' => self::cheminImage($t['poster_path'] ?? null),
            'fond' => self::cheminImage($t['backdrop_path'] ?? null),
            'fonds' => self::fondsProposes($t),
            'langue' => self::texte($t['original_language'] ?? null, 10),
            'pays' => self::liste(array_slice(array_values(array_unique($pays)), 0, 6)),
            'realisation' => self::liste(array_slice(array_values(array_unique($realisation)), 0, 4)),
            'statut' => self::texte($t['status'] ?? null, 40),
            'nb_saisons' => null,
            'nb_episodes' => null,
            ...self::notesTmdb($t),
        ];
    }

    /**
     * Images de fond candidates d'un film (JSON), ou null s'il n'y a pas de choix : l'image par défaut de TMDB puis les
     * mieux notées sans texte incrusté, 5 au plus. Le choix (la plus lisible) se fait à la première copie de l'image.
     * @param array<string, mixed> $t
     */
    private static function fondsProposes(array $t): ?string
    {
        $chemins = [self::cheminImage($t['backdrop_path'] ?? null)];
        foreach ((array) ($t['images']['backdrops'] ?? []) as $b) {
            // Fond de la fiche : image sans texte incrusté seulement (langue nulle).
            $chemins[] = is_array($b) && ($b['iso_639_1'] ?? null) === null ? self::cheminImage($b['file_path'] ?? null) : null;
        }
        $chemins = array_slice(array_values(array_unique(array_filter($chemins, 'is_string'))), 0, 5);
        return count($chemins) > 1 ? json_encode($chemins, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) : null;
    }

    /** @param array<string, mixed> $t @return array<string, mixed> */
    private static function ligneSerie(array $t): array
    {
        $genres = [];
        foreach ((array) ($t['genres'] ?? []) as $g) {
            if (is_array($g) && is_int($g['id'] ?? null)) {
                $genres[] = $g['id'];
            }
        }
        $langue = self::texte($t['original_language'] ?? null, 10);
        $statut = self::texte($t['status'] ?? null, 40);
        $durees = array_values(array_filter((array) ($t['episode_run_time'] ?? []), static fn ($d): bool => is_int($d) && $d > 0));
        $createurs = array_values(array_filter(array_map(static fn ($c): ?string => is_array($c) ? self::texte($c['name'] ?? null, 120) : null, (array) ($t['created_by'] ?? []))));
        return [
            'type' => self::estAnime($genres, $langue) ? 'anime' : 'serie',
            'titre' => self::texte($t['name'] ?? null, 300) ?? self::texte($t['original_name'] ?? null, 300) ?? 'Sans titre',
            'titre_original' => self::texte($t['original_name'] ?? null, 300),
            'annee' => self::annee($t['first_air_date'] ?? null),
            'annee_fin' => in_array($statut, ['Ended', 'Canceled'], true) ? self::annee($t['last_air_date'] ?? null) : null,
            'date_sortie' => self::date($t['first_air_date'] ?? null),
            'resume' => self::texte($t['overview'] ?? null, 5000),
            'duree' => $durees !== [] ? (int) round(array_sum($durees) / count($durees)) : null,
            'genres' => self::liste(self::noms($t['genres'] ?? [])),
            'affiche' => self::cheminImage($t['poster_path'] ?? null),
            'fond' => self::cheminImage($t['backdrop_path'] ?? null),
            'langue' => $langue,
            'pays' => self::liste(array_slice(array_values(array_filter((array) ($t['origin_country'] ?? []), 'is_string')), 0, 6)),
            'realisation' => self::liste(array_slice($createurs, 0, 4)),
            'statut' => $statut,
            'nb_saisons' => is_int($t['number_of_seasons'] ?? null) ? $t['number_of_seasons'] : null,
            'nb_episodes' => is_int($t['number_of_episodes'] ?? null) ? $t['number_of_episodes'] : null,
            ...self::notesTmdb($t),
        ];
    }

    /** @param array<string, mixed> $l @return array<string, mixed> listes JSON décodées */
    private static function decoder(array $l): array
    {
        foreach (['genres', 'pays', 'realisation'] as $c) {
            $v = is_string($l[$c] ?? null) ? json_decode($l[$c], true) : null;
            $l[$c] = is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
        }
        $l['genres'] = Format::genres($l['genres']);
        $details = is_string($l['details'] ?? null) ? json_decode($l['details'], true) : null;
        $l['details'] = is_array($details) ? $details : [];
        return $l;
    }

    /** @return list<string> */
    private static function noms(mixed $liste): array
    {
        $noms = [];
        foreach ((array) $liste as $g) {
            if (is_array($g) && ($nom = self::texte($g['name'] ?? null, 60)) !== null) {
                $noms[] = $nom;
            }
        }
        return $noms;
    }

    /** @param list<string> $liste */
    private static function liste(array $liste): ?string
    {
        return $liste === [] ? null : json_encode($liste, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function texte(mixed $v, int $max): ?string
    {
        if (!is_string($v)) {
            return null;
        }
        $v = trim((string) preg_replace('/[[:cntrl:]]+/u', ' ', $v));
        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private static function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : null;
    }

    private static function annee(mixed $v): ?int
    {
        $d = self::date($v);
        return $d !== null ? (int) substr($d, 0, 4) : null;
    }

    private static function minutes(mixed $v): ?int
    {
        return is_int($v) && $v > 0 && $v < 2000 ? $v : null;
    }

    /** Chemin d'image TMDB accepté (« /abc123.jpg ») : seul ce format entre dans une adresse ou un fichier. */
    private static function cheminImage(mixed $v): ?string
    {
        return is_string($v) && preg_match('#^/[A-Za-z0-9_-]{1,80}\.(jpe?g|png|webp)$#', $v) === 1 ? $v : null;
    }

    private static function avant(int $jours): string
    {
        return self::avantSecondes($jours * 86400);
    }

    private static function avantSecondes(int $secondes): string
    {
        return date('Y-m-d H:i:s', time() - $secondes);
    }
}
