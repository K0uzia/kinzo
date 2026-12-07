<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

/**
 * Exports reconnus (F16), identifiés par leur en-tête, jamais par leur nom seul. Formats relevés le 2026-12-06 :
 *
 * Letterboxd (Réglages, Données, Exporter : archive ZIP de CSV, dates AAAA-MM-JJ, notes de 0,5 à 5 par demi-points,
 * aucun identifiant TMDB ni IMDb, seulement « Letterboxd URI ») :
 *   diary.csv      Date,Name,Year,Letterboxd URI,Rating,Rewatch,Tags,Watched Date   (un visionnage par ligne)
 *   watched.csv    Date,Name,Year,Letterboxd URI                                    (film vu, sans date de visionnage)
 *   ratings.csv    Date,Name,Year,Letterboxd URI,Rating
 *   watchlist.csv  Date,Name,Year,Letterboxd URI                                    (même en-tête que watched.csv)
 *
 * TV Time (export RGPD, archive ZIP protégée par un mot de passe : le membre l'ouvre et envoie les CSV ; dates
 * AAAA-MM-JJ HH:MM:SS lues en UTC ; s_id : identifiant TheTVDB de la série ; films sans identifiant) :
 *   tracking-prod-records-v2.csv  key, s_id, series_name, season_number|s_no, episode_number|ep_no, created_at
 *                                 (lignes « watch-episode-… » et « rewatch-episode-… » seules)
 *   tracking-prod-records.csv     entity_type, type, movie_name, release_date, created_at, updated_at, watch_date
 *                                 (lignes entity_type = movie, type watch, rewatch ou towatch)
 *   seen_episode.csv              tv_show_name, episode_season_number, episode_number, updated_at (exports anciens)
 *
 * Non lus : critiques, listes, likes (hors F16), notes de séries de TV Time (échelle non établie), et tout autre fichier
 * (jetons, adresses IP… de l'export RGPD).
 *
 * MyAnimeList (F17, fichier .xml.gz ou .xml, lu par MyAnimeList) : un titre par entrée de la liste (identifiant
 * MyAnimeList, rapproché de TMDB par la table AnimeAPI). Lignes tirées du statut :
 *   Completed            un « vu » par épisode de l'entrée (partie 1 à N), daté de my_finish_date si elle est complète,
 *                        sans date sinon (daté alors du jour de l'import par Import) ; film : un « vu ».
 *   Watching, On-Hold,   un « vu » sans date par épisode vu (my_watched_episodes premiers épisodes de l'entrée), puis
 *   Dropped              le statut (en_cours, pause, abandon).
 *   Plan to Watch        « à voir ».
 *   my_score 1 à 10      note en demi-points (même échelle : 7 sur 10 = 3,5 sur 5).
 * my_times_watched (revisionnages, sans aucune date) et my_start_date ne sont pas repris.
 *
 * Une entrée : media (film, serie), titre, annee, ext_source et ext_id (tvdb, mal), sorte (vu, a_voir, note, en_cours,
 * pause, abandon), saison, episode, partie (rang de l'épisode dans l'entrée MyAnimeList), date (AAAA-MM-JJ), note
 * (demi-points 1 à 10), revu, mal_type et nb_episodes (MyAnimeList), empreinte (stable d'un envoi à l'autre), ordre.
 */
final class Formats
{
    public const SOURCES = ['letterboxd' => 'Letterboxd', 'tvtime' => 'TV Time', 'mal' => 'MyAnimeList'];

    /** Fichiers lus dans une archive, par source ; ordre d'application : visionnages, puis vus, notes, à voir. */
    public const ATTENDUS = [
        'letterboxd' => ['diary.csv', 'watched.csv', 'ratings.csv', 'watchlist.csv'],
        'tvtime' => ['tracking-prod-records-v2.csv', 'tracking-prod-records.csv', 'seen_episode.csv'],
    ];

    private const ORDRE = ['lb_journal' => 1, 'lb_vus' => 2, 'lb_notes' => 3, 'lb_a_voir' => 4, 'tt_episodes' => 1, 'tt_episodes_ancien' => 1, 'tt_films' => 2];
    /** MyAnimeList : visionnages, puis statuts, puis notes. */
    private const ORDRE_MAL = ['vu' => 1, 'a_voir' => 2, 'en_cours' => 2, 'pause' => 2, 'abandon' => 2, 'note' => 3];
    /** Épisodes d'une entrée MyAnimeList au plus (One Piece en compte un peu plus de 1 100). */
    private const EPISODES_MAX = 5000;

    /**
     * @param list<array{nom: string, octets: string}> $fichiers fichiers envoyés (ZIP ou CSV)
     * @param array<string, mixed> $limites config import (archive, csv, mal)
     * @return array{source: string, fichiers: list<string>, entrees: list<array<string, mixed>>}
     */
    public static function lire(array $fichiers, array $limites): array
    {
        $csv = []; // [nom affiché, octets]
        $mal = [];
        foreach ($fichiers as $f) {
            if (MyAnimeList::reconnu($f['octets'])) {
                $mal[] = $f;
                continue;
            }
            if (str_starts_with($f['octets'], "PK\x03\x04")) {
                $tous = array_merge(...array_values(self::ATTENDUS));
                foreach (Archive::lire($f['octets'], $tous, $limites['archive']) as $nom => $contenu) {
                    $csv[] = [$nom, $contenu];
                }
                continue;
            }
            $csv[] = [$f['nom'], $f['octets']];
        }
        if ($mal !== []) {
            if ($csv !== []) {
                throw new ErreurImport('Envoie les fichiers d\'un seul service à la fois : MyAnimeList d\'abord, TV Time ou Letterboxd ensuite (ou l\'inverse).');
            }
            if (count($mal) > 1) {
                throw new ErreurImport('Envoie un seul export de MyAnimeList à la fois.');
            }
            $lus = MyAnimeList::lire($mal[0]['octets'], (array) ($limites['mal'] ?? []));
            return ['source' => 'mal', 'fichiers' => [self::nomAffiche($mal[0]['nom'])], 'entrees' => self::empreintes('mal', self::entreesMal($lus))];
        }
        if ($csv === []) {
            throw new ErreurImport('Aucun fichier d\'historique reconnu dans cet envoi. Vérifie que c\'est bien l\'export de TV Time, de Letterboxd ou de MyAnimeList.');
        }
        $source = null;
        $sortes = [];
        $entrees = [];
        foreach ($csv as [$nom, $octets]) {
            $table = Csv::lire($octets, $limites['csv']);
            $sorte = self::sorte($table['entetes'], $nom);
            if ($sorte === null) {
                throw new ErreurImport('Le fichier « ' . self::nomAffiche($nom) . ' » n\'est pas un export reconnu de TV Time, de Letterboxd ou de MyAnimeList.');
            }
            $s = str_starts_with($sorte, 'lb_') ? 'letterboxd' : 'tvtime';
            if ($source !== null && $source !== $s) {
                throw new ErreurImport('Envoie les fichiers d\'un seul service à la fois : TV Time d\'abord, Letterboxd ensuite (ou l\'inverse).');
            }
            if (isset($sortes[$sorte])) {
                throw new ErreurImport('Le même fichier d\'export est envoyé deux fois (« ' . self::nomAffiche($nom) . ' ») : garde un seul exemplaire.');
            }
            $source = $s;
            $sortes[$sorte] = self::nomAffiche($nom);
            array_push($entrees, ...self::entrees($sorte, $table['lignes']));
        }
        return ['source' => (string) $source, 'fichiers' => array_values($sortes), 'entrees' => self::empreintes((string) $source, $entrees)];
    }

    /** Nom affiché au membre : dernier segment, caractères sûrs, 80 au plus (jamais un chemin). */
    public static function nomAffiche(string $nom): string
    {
        $court = basename(str_replace('\\', '/', $nom));
        $court = (string) preg_replace('/[^\p{L}\p{N} ._()-]/u', '', $court);
        return mb_substr($court !== '' ? $court : 'fichier', 0, 80);
    }

    /** Sorte du fichier d'après ses colonnes ; le nom ne départage que watched et watchlist (même en-tête). @param list<string> $e */
    private static function sorte(array $e, string $nom): ?string
    {
        $a = static fn (string ...$cols): bool => array_diff($cols, $e) === [];
        if ($a('Name', 'Year', 'Letterboxd URI', 'Watched Date')) {
            return 'lb_journal';
        }
        if ($a('Name', 'Year', 'Letterboxd URI', 'Rating')) {
            return 'lb_notes';
        }
        if ($a('Date', 'Name', 'Year', 'Letterboxd URI') && count($e) === 4) {
            $n = strtolower(self::nomAffiche($nom));
            return str_contains($n, 'watchlist') ? 'lb_a_voir' : (str_contains($n, 'watched') ? 'lb_vus' : null);
        }
        if ($a('key', 's_id', 'series_name', 'created_at') && ($a('season_number') || $a('s_no')) && ($a('episode_number') || $a('ep_no'))) {
            return 'tt_episodes';
        }
        if ($a('entity_type', 'type', 'movie_name', 'release_date', 'created_at')) {
            return 'tt_films';
        }
        if ($a('tv_show_name', 'episode_season_number', 'episode_number', 'updated_at')) {
            return 'tt_episodes_ancien';
        }
        return null;
    }

    /**
     * @param list<array<string, string>> $lignes
     * @return list<array<string, mixed>>
     */
    private static function entrees(string $sorte, array $lignes): array
    {
        $sortie = [];
        foreach ($lignes as $i => $l) {
            $e = match ($sorte) {
                'lb_journal' => self::film($l, 'vu', self::date($l['Watched Date'] ?? '') ?? self::date($l['Date'] ?? ''), in_array(strtolower($l['Rewatch'] ?? ''), ['yes', 'true', 'oui'], true)),
                'lb_vus' => self::film($l, 'vu', self::date($l['Date'] ?? ''), false),
                'lb_notes' => self::film($l, 'note', null, false),
                'lb_a_voir' => self::film($l, 'a_voir', null, false),
                'tt_episodes' => self::episodeV2($l),
                'tt_films' => self::filmTvTime($l),
                'tt_episodes_ancien' => self::episodeAncien($l),
                default => null,
            };
            if ($e === null) {
                continue;
            }
            $e['ordre'] = self::ORDRE[$sorte] * 1000000 + $i;
            $e['fichier'] = $sorte;
            $sortie[] = $e;
        }
        return $sortie;
    }

    /** @param array<string, string> $l @return ?array<string, mixed> */
    private static function film(array $l, string $sorte, ?string $date, bool $revu): ?array
    {
        $titre = $l['Name'] ?? '';
        if ($titre === '') {
            return null;
        }
        $note = null;
        if ($sorte === 'note') {
            $note = self::note($l['Rating'] ?? '');
            if ($note === null) {
                return null; // film sans note : rien à importer
            }
        }
        return self::entree('film', $titre, self::annee($l['Year'] ?? ''), null, null, $sorte, null, null, $date, $note, $revu,
            [$l['Letterboxd URI'] ?? '', $l['Watched Date'] ?? '', $l['Date'] ?? '']);
    }

    /** @param array<string, string> $l @return ?array<string, mixed> */
    private static function episodeV2(array $l): ?array
    {
        $cle = $l['key'] ?? '';
        $revu = str_starts_with($cle, 'rewatch-episode-');
        if (!$revu && !str_starts_with($cle, 'watch-episode-')) {
            return null; // état de série, compteurs : pas un visionnage
        }
        $saison = self::entier(($l['season_number'] ?? '') !== '' ? $l['season_number'] : ($l['s_no'] ?? ''));
        $episode = self::entier(($l['episode_number'] ?? '') !== '' ? $l['episode_number'] : ($l['ep_no'] ?? ''));
        $titre = $l['series_name'] ?? '';
        $tvdb = preg_match('/^[1-9][0-9]{0,9}$/', $l['s_id'] ?? '') === 1 ? $l['s_id'] : null;
        if ($saison === null || $episode === null || ($titre === '' && $tvdb === null)) {
            return null;
        }
        return self::entree('serie', $titre !== '' ? $titre : 'Série ' . $tvdb, null, $tvdb !== null ? 'tvdb' : null, $tvdb, 'vu', $saison, $episode,
            self::dateUtc($l['created_at'] ?? ''), null, $revu, [$cle, $l['created_at'] ?? '']);
    }

    /** @param array<string, string> $l @return ?array<string, mixed> */
    private static function filmTvTime(array $l): ?array
    {
        $type = $l['type'] ?? '';
        if (($l['entity_type'] ?? '') !== 'movie' || !in_array($type, ['watch', 'rewatch', 'towatch'], true) || ($l['movie_name'] ?? '') === '') {
            return null;
        }
        $sortie = $l['release_date'] ?? '';
        $annee = preg_match('/^(\d{4})-/', $sortie, $m) === 1 && (int) $m[1] >= 1870 ? (int) $m[1] : null;
        $date = $type === 'towatch' ? null : (self::dateUtc($l['watch_date'] ?? '') ?? self::dateUtc($l['created_at'] ?? '') ?? self::dateUtc($l['updated_at'] ?? ''));
        return self::entree('film', $l['movie_name'], $annee, null, null, $type === 'towatch' ? 'a_voir' : 'vu', null, null, $date, null, $type === 'rewatch',
            [$type, $l['created_at'] ?? '', $l['watch_date'] ?? '']);
    }

    /** @param array<string, string> $l @return ?array<string, mixed> */
    private static function episodeAncien(array $l): ?array
    {
        $saison = self::entier($l['episode_season_number'] ?? '');
        $episode = self::entier($l['episode_number'] ?? '');
        $titre = $l['tv_show_name'] ?? '';
        if ($saison === null || $episode === null || $titre === '') {
            return null;
        }
        return self::entree('serie', $titre, null, null, null, 'vu', $saison, $episode, self::dateUtc($l['updated_at'] ?? ''), null, false,
            [$l['episode_id'] ?? '', $l['updated_at'] ?? '']);
    }

    /**
     * @param list<string> $naturel champs qui distinguent la ligne dans son fichier (pour l'empreinte)
     * @return array<string, mixed>
     */
    private static function entree(string $media, string $titre, ?int $annee, ?string $extSource, ?string $extId, string $sorte, ?int $saison, ?int $episode, ?string $date, ?int $note, bool $revu, array $naturel): array
    {
        return [
            'media' => $media, 'titre' => mb_substr($titre, 0, 300), 'annee' => $annee, 'ext_source' => $extSource, 'ext_id' => $extId,
            'sorte' => $sorte, 'saison' => $saison, 'episode' => $episode, 'partie' => null, 'date' => $date, 'note' => $note, 'revu' => $revu,
            'mal_type' => null, 'nb_episodes' => null,
            'naturel' => [$media, $titre, $annee, $extId, $sorte, $saison, $episode, $date, $note, $revu, ...$naturel],
        ];
    }

    /**
     * Lignes tirées des entrées de l'export de MyAnimeList (voir l'en-tête). Empreinte : identifiant MyAnimeList, sorte,
     * rang de l'épisode et note, jamais la date ni le statut : un export plus récent (date de fin ajoutée, Watching
     * devenu Completed) ne redonne pas les épisodes déjà importés.
     * @param list<array<string, string>> $anime @return list<array<string, mixed>>
     */
    private static function entreesMal(array $anime): array
    {
        $sortie = [];
        $i = 0;
        foreach ($anime as $a) {
            $mal = preg_match('/^[1-9][0-9]{0,9}$/', $a['series_animedb_id']) === 1 ? $a['series_animedb_id'] : null;
            $statut = $a['my_status'];
            if ($mal === null || $statut === '') {
                continue;
            }
            $type = mb_substr((string) preg_replace('/[^\p{L}\p{N} ]/u', '', $a['series_type']), 0, 12);
            $media = strtolower($type) === 'movie' ? 'film' : 'serie';
            $titre = $a['series_title'] !== '' ? $a['series_title'] : 'Anime ' . $mal;
            $nb = self::entier($a['series_episodes']) ?? 0;
            $vus = self::entier($a['my_watched_episodes']) ?? 0;
            $etat = match ($statut) { 'watching' => 'en_cours', 'onhold' => 'pause', default => 'abandon' };
            $lignes = []; // [sorte, partie, date, note]
            if ($statut === 'plantowatch') {
                $lignes[] = ['a_voir', null, null, null];
            } elseif ($media === 'film') {
                $lignes[] = $statut === 'completed' ? ['vu', null, self::date($a['my_finish_date']), null] : [$etat, null, null, null];
            } else {
                $date = $statut === 'completed' ? self::date($a['my_finish_date']) : null;
                $combien = min(self::EPISODES_MAX, $statut === 'completed' ? ($nb > 0 ? $nb : $vus) : ($nb > 0 ? min($vus, $nb) : $vus));
                for ($k = 1; $k <= $combien; $k++) {
                    $lignes[] = ['vu', $k, $date, null];
                }
                if ($statut !== 'completed') {
                    $lignes[] = [$etat, null, null, null];
                }
            }
            $score = self::entier($a['my_score']);
            if ($score !== null && $score >= 1 && $score <= 10) {
                $lignes[] = ['note', null, null, $score];
            }
            foreach ($lignes as [$sorte, $partie, $date, $note]) {
                $sortie[] = [
                    'media' => $media, 'titre' => mb_substr($titre, 0, 300), 'annee' => null, 'ext_source' => 'mal', 'ext_id' => $mal,
                    'sorte' => $sorte, 'saison' => null, 'episode' => null, 'partie' => $partie, 'date' => $date, 'note' => $note, 'revu' => false,
                    'mal_type' => $type !== '' ? $type : null, 'nb_episodes' => $nb,
                    'ordre' => self::ORDRE_MAL[$sorte] * 1000000 + $i++, 'fichier' => 'mal',
                    'naturel' => ['mal', $mal, $sorte, $partie, $note],
                ];
            }
        }
        return $sortie;
    }

    /**
     * Empreinte de chaque entrée : source, fichier, champs de la ligne et rang parmi les lignes identiques (deux lignes
     * identiques restent deux visionnages, un nouvel envoi du même fichier redonne les mêmes empreintes).
     * @param list<array<string, mixed>> $entrees @return list<array<string, mixed>>
     */
    private static function empreintes(string $source, array $entrees): array
    {
        $vus = [];
        foreach ($entrees as $i => $e) {
            $base = json_encode([$source, $e['fichier'], $e['naturel']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $n = $vus[$base] = ($vus[$base] ?? 0) + 1;
            $entrees[$i]['empreinte'] = hash('sha256', $base . '#' . $n);
            unset($entrees[$i]['naturel']);
        }
        return $entrees;
    }

    private static function date(string $v): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1900) {
            return null;
        }
        $d = $m[1] . '-' . $m[2] . '-' . $m[3];
        return $d <= date('Y-m-d') ? $d : null;
    }

    /** Date et heure sans fuseau lues en UTC (supposé, comme les autres outils d'import), jour rendu à l'heure de Paris. */
    private static function dateUtc(string $v): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?/', $v, $m) === 1) {
            try {
                $t = new \DateTimeImmutable(str_replace('T', ' ', $m[0]), new \DateTimeZone('UTC'));
                return self::date($t->setTimezone(new \DateTimeZone((string) config('app.timezone', 'Europe/Paris')))->format('Y-m-d'));
            } catch (\Exception) {
                return null;
            }
        }
        return self::date($v);
    }

    private static function annee(string $v): ?int
    {
        return preg_match('/^\d{4}$/', $v) === 1 && (int) $v >= 1870 && (int) $v <= (int) date('Y') + 5 ? (int) $v : null;
    }

    private static function entier(string $v): ?int
    {
        return preg_match('/^(0|[1-9][0-9]{0,3})$/', $v) === 1 ? (int) $v : null;
    }

    /** « 3.5 » ou « 3,5 » sur 5 => 7 demi-points ; autre chose (vide, 0, 7, abc) => null. */
    private static function note(string $v): ?int
    {
        if (preg_match('/^([0-5])(?:[.,](0|5))?$/', $v, $m) !== 1) {
            return null;
        }
        $n = (int) $m[1] * 2 + (($m[2] ?? '0') === '5' ? 1 : 0);
        return $n >= 1 && $n <= 10 ? $n : null;
    }
}
