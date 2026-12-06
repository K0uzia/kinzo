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
 * - Par genre : un titre compte tout son temps dans chacun de ses genres (la somme des genres dépasse donc le total).
 * - Période : depuis toujours, depuis le 1er janvier, depuis le 1er du mois (date du visionnage, heure de Paris).
 */
final class Stats
{
    public const PERIODES = ['tout' => 'Depuis toujours', 'annee' => 'Cette année', 'mois' => 'Ce mois'];
    /** Genres montrés en barres ; les suivants sont regroupés dans « Autres genres ». */
    public const GENRES_MAX = 10;

    /**
     * @return array{minutes: int, films: int, series: int, episodes: int, types: array<string, int>, genres: array<string, int>}
     */
    public static function calculer(int $membre, string $periode): array
    {
        $depuis = match ($periode) {
            'annee' => date('Y-01-01 00:00:00'),
            'mois' => date('Y-m-01 00:00:00'),
            default => null,
        };
        $minutes = 0;
        $episodes = 0;
        $films = [];
        $series = [];
        $types = ['film' => 0, 'serie' => 0, 'anime' => 0];
        $genres = [];
        foreach (Durees::visionnages($membre, $depuis) as $v) {
            $minutes += $v['duree'];
            $types[$v['type']] += $v['duree'];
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
        return ['minutes' => $minutes, 'films' => count($films), 'series' => count($series), 'episodes' => $episodes, 'types' => $types, 'genres' => $genres];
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
