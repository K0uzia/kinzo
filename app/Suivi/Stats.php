<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

/**
 * Mes stats (F10) : temps total, nombre de films, de séries, d'épisodes, répartition par type et par genre.
 * Règles de calcul retenues (cahier des charges, section 8) :
 * - Temps total = somme des durées de chaque visionnage (chaque passage compte), durée lue par Durees.
 * - Films vus : films distincts vus au moins une fois dans la période ; séries regardées : séries et anime distincts
 *   dont au moins un épisode est coché dans la période (un titre compte une fois, même revu).
 * - Épisodes vus : chaque épisode coché, passages compris.
 * - Par type : chaque visionnage dans le type de son rangement (Catalogue::rangement) ; un film d'animation japonaise
 *   compte sa durée de film dans Anime (décision du 2026-12-13). Films vus, séries regardées et épisodes vus restent
 *   comptés par format (un film anime est un film vu).
 * - Par genre : un titre compte tout son temps dans chacun de ses genres (la somme des genres dépasse donc le total).
 * - Période : depuis toujours, depuis le 1er janvier, depuis le 1er du mois (date du visionnage, heure de Paris).
 * - Rythme (refonte du 2026-12-06) : temps par jour de la semaine (lundi = 1) ; chronologie mois par mois (« Ce mois » :
 *   semaine par semaine ; « Cette année » : de janvier à ce mois ; « Depuis toujours » : 12 mois au plus, depuis le premier
 *   visionnage) ; moyenne par semaine depuis le premier visionnage de la période, seulement à partir de deux semaines.
 * - Revisionnages (section 8, « Nouvelles stats ») : un visionnage est un revisionnage quand le même film ou le même
 *   épisode a déjà été vu avant, toutes périodes confondues (passages après le premier, revoir un seul épisode compris) ;
 *   heures passées à revoir et part du temps de la période ; titre le plus revu = le plus de temps passé à le revoir.
 * - Visionnages importés sans date (décision du 2026-12-09) : dans les totaux « Depuis toujours », jamais dans « Cette
 *   année », « Ce mois », le rythme ni la moyenne par semaine ; sansDate : leur nombre, pour la phrase de la page.
 */
final class Stats
{
    public const PERIODES = ['tout' => 'Depuis toujours', 'annee' => 'Cette année', 'mois' => 'Ce mois'];
    /** Genres montrés en barres ; les suivants sont regroupés dans « Autres genres ». */
    public const GENRES_MAX = 10;
    /** Mois montrés au plus dans la chronologie « Depuis toujours ». */
    public const MOIS_MAX = 12;
    public const MOIS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    public const MOIS_COURTS = [1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    public const JOURS = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    public const JOURS_COURTS = [1 => 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];

    /**
     * $maintenant : horodatage de référence (tests), l'heure courante sinon.
     * @return array{minutes: int, films: int, series: int, episodes: int, types: array<string, int>, genres: array<string, int>,
     *   semaine: array<int, int>, chrono: array{pas: string, points: list<array{cle: string, court: string, long: string, minutes: int}>},
     *   premier: ?string, parSemaine: ?int, revus: ?array{minutes: int, part: int, titre: ?array{media: string, tmdb_id: int, type: string, titre: string, minutes: int, fois: int}}, sansDate: int}
     */
    public static function calculer(int $membre, string $periode, ?int $maintenant = null): array
    {
        $t = $maintenant ?? time();
        $depuis = match ($periode) {
            'annee' => date('Y-01-01 00:00:00', $t),
            'mois' => date('Y-m-01 00:00:00', $t),
            default => null,
        };
        $semaine = array_fill(1, 7, 0);
        $parCle = [];
        $premier = null;
        $minutes = 0;
        $episodes = 0;
        $films = [];
        $series = [];
        $types = ['film' => 0, 'serie' => 0, 'anime' => 0];
        $genres = [];
        // Tout l'historique est lu : un film vu l'an dernier et revu cette année est un revisionnage de cette année.
        $dejaVus = [];
        $revus = 0;
        $parTitre = [];
        $dates = 0;
        foreach (Durees::visionnages($membre) as $v) {
            $unite = $v['media'] . ':' . $v['tmdb_id'] . ':' . $v['saison'] . ':' . $v['episode'];
            $revu = isset($dejaVus[$unite]);
            $dejaVus[$unite] = true;
            if ($depuis !== null && ($v['sans_date'] || $v['vu_le'] < $depuis)) {
                continue;
            }
            if ($revu) {
                $revus += $v['duree'];
                $oeuvre = $v['media'] . ':' . $v['tmdb_id'];
                $parTitre[$oeuvre] ??= ['media' => $v['media'], 'tmdb_id' => $v['tmdb_id'], 'type' => $v['type'], 'titre' => $v['titre'], 'minutes' => 0, 'fois' => 0];
                $parTitre[$oeuvre]['minutes'] += $v['duree'];
                $parTitre[$oeuvre]['fois']++;
            }
            $minutes += $v['duree'];
            if (!$v['sans_date']) {
                // Rythme et moyenne : visionnages datés seulement (un import sans date n'a ni jour ni mois).
                $dates += $v['duree'];
                $quand = strtotime($v['vu_le']) ?: $t;
                $premier ??= substr($v['vu_le'], 0, 10);
                $semaine[(int) date('N', $quand)] += $v['duree'];
                $cle = $periode === 'mois' ? date('Y-m-', $quand) . 'S' . (intdiv((int) date('j', $quand) - 1, 7) + 1) : date('Y-m', $quand);
                $parCle[$cle] = ($parCle[$cle] ?? 0) + $v['duree'];
            }
            $types[$v['rang']] += $v['duree'];
            if ($v['media'] === 'film') {
                $films[$v['tmdb_id']] = true;
            } else {
                $series[$v['tmdb_id']] = true;
                $episodes++;
            }
            foreach (array_unique($v['genres']) as $g) {
                $genres[$g] = ($genres[$g] ?? 0) + $v['duree'];
            }
        }
        uksort($genres, static fn (string $a, string $b): int => [$genres[$b], $a] <=> [$genres[$a], $b]);
        if (count($genres) > self::GENRES_MAX) {
            $autres = array_sum(array_slice($genres, self::GENRES_MAX - 1));
            $genres = array_slice($genres, 0, self::GENRES_MAX - 1, true) + ['Autres genres' => $autres];
        }
        $semaines = $premier !== null ? ($t - (int) strtotime($premier . ' 00:00:00')) / (7 * 86400) : 0;
        return ['minutes' => $minutes, 'films' => count($films), 'series' => count($series), 'episodes' => $episodes, 'types' => $types, 'genres' => $genres,
            'semaine' => $semaine, 'chrono' => self::chrono($periode, $parCle, $premier, $t), 'premier' => $premier,
            'parSemaine' => $semaines >= 2 ? (int) round($dates / $semaines) : null, 'revus' => self::revus($revus, $minutes, $parTitre),
            'sansDate' => Durees::nombreSansDate($membre)];
    }

    /**
     * Revisionnages de la période, ou null sans aucun. Titre le plus revu : le plus de temps passé à le revoir (à égalité,
     * le plus de revisionnages, puis l'ordre alphabétique) ; un titre absent du cache (sans nom) n'est jamais montré.
     * fois : revisionnages du titre dans la période (films revus, ou épisodes revus d'une série).
     * @param array<string, array{media: string, tmdb_id: int, type: string, titre: ?string, minutes: int, fois: int}> $parTitre
     * @return ?array{minutes: int, part: int, titre: ?array{media: string, tmdb_id: int, type: string, titre: string, minutes: int, fois: int}}
     */
    private static function revus(int $revus, int $minutes, array $parTitre): ?array
    {
        if ($revus === 0 || $minutes === 0) {
            return null;
        }
        $connus = array_values(array_filter($parTitre, static fn (array $t): bool => $t['titre'] !== null && $t['titre'] !== ''));
        usort($connus, static fn (array $a, array $b): int => [$b['minutes'], $b['fois'], $a['titre']] <=> [$a['minutes'], $a['fois'], $b['titre']]);
        return ['minutes' => $revus, 'part' => (int) round(100 * $revus / $minutes), 'titre' => $connus[0] ?? null];
    }

    /**
     * Points de la chronologie, vides compris (un mois sans visionnage compte 0), du plus ancien au plus récent.
     * @param array<string, int> $parCle minutes par « AAAA-MM » (ou « AAAA-MM-S1 » à « S5 », semaines de « Ce mois »)
     * @return array{pas: string, points: list<array{cle: string, court: string, long: string, minutes: int}>}
     */
    private static function chrono(string $periode, array $parCle, ?string $premier, int $t): array
    {
        $points = [];
        if ($premier === null) {
            return ['pas' => $periode === 'mois' ? 'semaine' : 'mois', 'points' => []];
        }
        if ($periode === 'mois') {
            // Semaines du mois : du 1er au 7, du 8 au 14… jusqu'à aujourd'hui (5 colonnes au plus, valeurs lisibles).
            $mois = self::MOIS[(int) date('n', $t)];
            $dernier = (int) date('t', $t);
            for ($s = 1; $s <= intdiv((int) date('j', $t) - 1, 7) + 1; $s++) {
                $de = ($s - 1) * 7 + 1;
                $a = min($s * 7, $dernier);
                $cle = date('Y-m-', $t) . 'S' . $s;
                $points[] = ['cle' => $cle, 'court' => $de . ' au ' . $a, 'long' => 'du ' . ($de === 1 ? '1er' : (string) $de) . ' au ' . $a . ' ' . $mois, 'minutes' => $parCle[$cle] ?? 0];
            }
            return ['pas' => 'semaine', 'points' => $points];
        }
        $fin = (int) date('Y', $t) * 12 + (int) date('n', $t) - 1;
        $debut = $periode === 'annee' ? (int) date('Y', $t) * 12 : max($fin - self::MOIS_MAX + 1, (int) substr($premier, 0, 4) * 12 + (int) substr($premier, 5, 2) - 1);
        for ($i = $debut; $i <= $fin; $i++) {
            $annee = intdiv($i, 12);
            $mois = $i % 12 + 1;
            $cle = sprintf('%04d-%02d', $annee, $mois);
            $points[] = ['cle' => $cle, 'court' => self::MOIS_COURTS[$mois], 'long' => self::MOIS[$mois] . ' ' . $annee, 'minutes' => $parCle[$cle] ?? 0];
        }
        return ['pas' => 'mois', 'points' => $points];
    }

    /** Valeur courte d'une colonne, en heures : 0, 0,4, 2,4, 12, 62 (une décimale sous 10 h). */
    public static function heuresCourtes(int $minutes): string
    {
        $h = $minutes / 60;
        return $minutes === 0 ? '0' : ($h < 10 ? str_replace('.', ',', rtrim(rtrim(number_format(max(0.1, $h), 1, '.', ''), '0'), '.')) : (string) (int) round($h));
    }

    /** « 14 avril 2026 » depuis « 2026-04-14 », « 1er mai 2026 » le premier du mois. */
    public static function dateLongue(string $jour): string
    {
        $j = (int) substr($jour, 8, 2);
        return ($j === 1 ? '1er' : (string) $j) . ' ' . self::MOIS[(int) substr($jour, 5, 2)] . ' ' . substr($jour, 0, 4);
    }

    /** Jours devant l'écran, une décimale : 3 450 min => « 2,4 ». */
    public static function jours(int $minutes): string
    {
        return number_format($minutes / 1440, 1, ',', "\u{202F}");
    }

    /** Heures entières pour une barre : 95 min => « 1 h 35 », 600 min => « 10 h ». */
    public static function heures(int $minutes): string
    {
        return $minutes > 0 ? \App\Oeuvres\Format::duree($minutes) : "0\u{00A0}h";
    }
}
