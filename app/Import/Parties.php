<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

/**
 * Place des entrées MyAnimeList dans une série TMDB (F17). MyAnimeList découpe une série par partie de diffusion
 * (« Saison 3 », « Saison 3 partie 2 ») ; TMDB, par saison. Rien n'est deviné : une entrée n'est placée que si une seule
 * place est possible, sinon elle ne l'est pas et la raison est écrite pour le membre.
 *
 * Données : les épisodes des saisons 1 et suivantes de TMDB, mis bout à bout (rang 0, 1, 2…), avec leurs dates de
 * diffusion ; pour chaque entrée, son nombre d'épisodes selon MyAnimeList, son type, et la saison TMDB que donne la
 * table AnimeAPI (un indice, pas une preuve : elle se trompe parfois, par exemple L'Attaque des Titans saison 3
 * partie 2 rangée en saison 4).
 *
 * Places possibles (segments) : chaque partie de diffusion d'une saison (épisodes séparés de plus de
 * import.mal.ecart_cours_jours de leur voisin : une coupure de plusieurs mois entre deux cours), chaque saison entière,
 * la série entière. Une entrée va sur un segment de même nombre d'épisodes ; s'il en existe un dans la saison donnée par
 * AnimeAPI, seuls ceux-là comptent. Une entrée plus longue que sa saison (One Piece : une seule entrée de plus de
 * 1 100 épisodes) se lit en numérotation absolue depuis la première saison si AnimeAPI la place en première saison (ou
 * si c'est la seule entrée de la série) et si elle se termine pile à la fin d'une saison ; nombre d'épisodes inconnu
 * (série en cours) : depuis le début de sa saison, pour les épisodes vus seulement. OVA, épisodes spéciaux, clips :
 * seulement dans la saison donnée par AnimeAPI, à taille égale. Une entrée qui compte un ou deux épisodes de plus que la
 * saison donnée par AnimeAPI (épisode récapitulatif ou spécial que MyAnimeList compte dans la partie) prend la saison
 * entière si aucune autre entrée ne la partage ; l'écart est rendu (ecart) pour être écrit au membre.
 *
 * Exclusion : deux entrées ne partagent jamais un épisode. Tour après tour, chaque entrée qui n'a plus qu'une place
 * possible la prend, et cette place est retirée aux autres ; deux entrées qui réclament la même place au même tour ne
 * sont placées ni l'une ni l'autre. Ce qui reste à plusieurs places est ambigu.
 */
final class Parties
{
    private const REGULIERS = ['tv', 'ona'];

    /**
     * @param list<array{numero: int, episodes: list<array{numero: int, date: ?string}>}> $saisons saisons 1 et suivantes, dans l'ordre
     * @param list<array{id: int, type: ?string, n: int, vus: int, saison: ?int, place: ?array{0: int, 1: int}}> $entrees
     *        n : épisodes selon MyAnimeList (0 inconnu) ; vus : épisodes à cocher ; saison : numéro de saison TMDB donné
     *        par AnimeAPI ; place : [début, longueur] d'une entrée déjà placée (occupée, jamais remise en cause)
     * @return array<int, array{debut: int, longueur: int, ecart?: int}|array{raison: string}> par identifiant d'entrée à placer
     */
    public static function placer(array $saisons, array $entrees, int $ecartJours = 42): array
    {
        $base = [];
        $taille = [];
        $total = 0;
        foreach ($saisons as $s) {
            $base[$s['numero']] = $total;
            $taille[$s['numero']] = count($s['episodes']);
            $total += count($s['episodes']);
        }
        $premiere = $saisons !== [] ? $saisons[0]['numero'] : null;
        $segments = self::segments($saisons, $ecartJours);
        $occupe = [];
        $aPlacer = [];
        foreach ($entrees as $e) {
            if ($e['place'] !== null) {
                $occupe[] = $e['place'];
            } else {
                $aPlacer[] = $e;
            }
        }
        $seule = count($entrees) === 1;
        $sortie = [];
        $candidats = [];
        $ecarts = [];
        foreach ($aPlacer as $e) {
            if ($total === 0) {
                $sortie[$e['id']] = ['raison' => 'Aucun épisode connu chez TMDB pour cette série.'];
                continue;
            }
            $regulier = in_array(strtolower((string) $e['type']), self::REGULIERS, true);
            $declaree = $e['saison'] !== null && isset($base[$e['saison']]) ? $e['saison'] : null;
            $c = [];
            if ($e['n'] > 0) {
                $c = array_values(array_filter($segments, static fn (array $g): bool => $g[1] === $e['n']));
                if ($declaree !== null) {
                    $dedans = array_values(array_filter($c, static fn (array $g): bool => $g[0] >= $base[$declaree] && $g[0] + $g[1] <= $base[$declaree] + $taille[$declaree]));
                    $c = $dedans !== [] || !$regulier ? $dedans : $c;
                } elseif (!$regulier) {
                    $c = [];
                }
                // Plus longue que sa saison : numérotation absolue depuis la première saison, fin pile en fin de saison.
                if ($c === [] && $regulier && $premiere !== null && ($declaree === $premiere || ($declaree === null && $seule))
                    && $e['n'] > $taille[$premiere] && in_array($e['n'], self::finsDeSaison($base, $taille), true)) {
                    $c = [[0, $e['n']]];
                }
                // Un ou deux épisodes de plus que sa saison (épisode récapitulatif ou spécial compté par MyAnimeList,
                // Clannad : 23 et 24 contre 22 et 22) : la saison entière, l'écart noté ; jamais pour une saison
                // partagée avec une autre entrée (décalage).
                $s = $declaree ?? ($seule && count($taille) === 1 ? $premiere : null);
                if ($c === [] && $regulier && $s !== null && in_array($e['n'] - $taille[$s], [1, 2], true) && !self::partagee($s, $e['id'], $entrees, $base, $taille)) {
                    $c = [[$base[$s], $taille[$s]]];
                    $ecarts[$e['id']] = $e['n'] - $taille[$s];
                }
            } elseif ($regulier && $e['vus'] > 0 && ($declaree !== null || ($seule && $premiere !== null))) {
                // Nombre d'épisodes inconnu (série en cours) : depuis le début de sa saison, épisodes vus seulement.
                $debut = $base[$declaree ?? $premiere];
                $c = $debut + $e['vus'] <= $total ? [[$debut, $e['vus']]] : [];
            } elseif ($e['vus'] > 0) {
                $sortie[$e['id']] = ['raison' => 'Nombre d\'épisodes inconnu sur MyAnimeList : impossible de savoir où cette partie se place chez TMDB.'];
                continue;
            }
            if ($c === []) {
                $sortie[$e['id']] = ['raison' => $regulier
                    ? 'Impossible de savoir où cette partie commence chez TMDB : aucune de ses saisons ni de ses parties n\'a le même nombre d\'épisodes.'
                    : 'Épisodes spéciaux : TMDB ne les range pas comme MyAnimeList, impossible de savoir lesquels cocher.'];
                continue;
            }
            $candidats[$e['id']] = $c;
        }
        // Propagation : une seule place possible => prise ; deux prises au même tour sur les mêmes épisodes => aucune.
        do {
            $tour = [];
            foreach ($candidats as $id => $c) {
                $c = array_values(array_filter($c, static fn (array $g): bool => !self::chevauche($g, $occupe)));
                $candidats[$id] = $c;
                if ($c === []) {
                    $sortie[$id] = ['raison' => 'Impossible de savoir où cette partie commence chez TMDB : ses épisodes sont déjà pris par une autre partie de ta liste.'];
                    unset($candidats[$id]);
                } elseif (count($c) === 1) {
                    $tour[$id] = $c[0];
                }
            }
            foreach ($tour as $id => $g) {
                $autres = array_values(array_diff_key($tour, [$id => true]));
                if (self::chevauche($g, $autres)) {
                    $sortie[$id] = ['raison' => 'Impossible de savoir où cette partie commence chez TMDB : une autre partie de ta liste réclame les mêmes épisodes.'];
                } else {
                    $sortie[$id] = ['debut' => $g[0], 'longueur' => $g[1]] + (isset($ecarts[$id]) ? ['ecart' => $ecarts[$id]] : []);
                    $occupe[] = $g;
                }
                unset($candidats[$id]);
            }
        } while ($tour !== []);
        foreach ($candidats as $id => $c) {
            $lieux = array_map(static fn (array $g): string => self::lieu($g[0], $base), array_slice($c, 0, 3));
            $raison = 'Impossible de savoir où cette partie commence chez TMDB : elle peut commencer ' . implode(', ', array_slice($lieux, 0, -1)) . ' ou ' . end($lieux) . '.';
            $sortie[$id] = ['raison' => mb_substr($raison, 0, 160)];
        }
        return $sortie;
    }

    /**
     * Saison et épisode TMDB du rang $rang (épisodes des saisons 1 et suivantes bout à bout), ou null au-delà.
     * @param list<array{numero: int, episodes: list<array{numero: int, date: ?string}>}> $saisons
     * @return ?array{0: int, 1: int}
     */
    public static function episode(array $saisons, int $rang): ?array
    {
        if ($rang < 0) {
            return null;
        }
        foreach ($saisons as $s) {
            if ($rang < count($s['episodes'])) {
                return [$s['numero'], $s['episodes'][$rang]['numero']];
            }
            $rang -= count($s['episodes']);
        }
        return null;
    }

    /**
     * Places possibles : parties de diffusion de chaque saison, saisons entières, série entière ; [début, longueur].
     * @param list<array{numero: int, episodes: list<array{numero: int, date: ?string}>}> $saisons
     * @return list<array{0: int, 1: int}>
     */
    public static function segments(array $saisons, int $ecartJours): array
    {
        $segments = [];
        $debut = 0;
        foreach ($saisons as $s) {
            $n = count($s['episodes']);
            if ($n === 0) {
                continue;
            }
            $bloc = $debut;
            $avant = null;
            foreach ($s['episodes'] as $i => $ep) {
                $date = is_string($ep['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ep['date']) === 1 ? strtotime($ep['date'] . ' 12:00:00 UTC') : null;
                if ($i > 0 && $date !== null && $avant !== null && $date - $avant > $ecartJours * 86400) {
                    $segments[] = [$bloc, $debut + $i - $bloc];
                    $bloc = $debut + $i;
                }
                $avant = $date ?? $avant;
            }
            $segments[] = [$bloc, $debut + $n - $bloc];
            $segments[] = [$debut, $n];
            $debut += $n;
        }
        $segments[] = [0, $debut];
        $uniques = [];
        foreach ($segments as $g) {
            $uniques[$g[0] . ':' . $g[1]] = $g;
        }
        return array_values($uniques);
    }

    /**
     * La saison $s est-elle aussi celle d'une autre entrée (donnée par AnimeAPI, ou place déjà établie) ?
     * @param list<array<string, mixed>> $entrees @param array<int, int> $base @param array<int, int> $taille
     */
    private static function partagee(int $s, int $id, array $entrees, array $base, array $taille): bool
    {
        foreach ($entrees as $x) {
            if ($x['id'] === $id) {
                continue;
            }
            if ($x['saison'] === $s || ($x['place'] !== null && self::chevauche($x['place'], [[$base[$s], $taille[$s]]]))) {
                return true;
            }
        }
        return false;
    }

    /** @param array{0: int, 1: int} $g @param list<array{0: int, 1: int}> $autres */
    private static function chevauche(array $g, array $autres): bool
    {
        foreach ($autres as $a) {
            if ($g[0] < $a[0] + $a[1] && $a[0] < $g[0] + $g[1]) {
                return true;
            }
        }
        return false;
    }

    /** Longueurs qui finissent pile en fin de saison depuis le début de la série. @param array<int, int> $base @param array<int, int> $taille @return list<int> */
    private static function finsDeSaison(array $base, array $taille): array
    {
        $fins = [];
        foreach ($base as $n => $b) {
            $fins[] = $b + $taille[$n];
        }
        return $fins;
    }

    /** « la saison 3 » ou « la saison 3, épisode 13 ». @param array<int, int> $base */
    private static function lieu(int $debut, array $base): string
    {
        $saison = null;
        foreach ($base as $n => $b) {
            if ($b <= $debut) {
                $saison = $n;
            }
        }
        return $saison === null ? 'au début' : ($base[$saison] === $debut ? 'à la saison ' . $saison : 'à la saison ' . $saison . ', épisode ' . ($debut - $base[$saison] + 1));
    }
}
