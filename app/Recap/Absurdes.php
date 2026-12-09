<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Recap;

use App\Core\Db;
use App\Oeuvres\Format;
use App\Suivi\Durees;
use App\Suivi\Suivi;

/**
 * Stats absurdes (F18, cadrage « Les absurdes ») : équivalences, plus gros binge, série la plus longue terminée, pays,
 * année de sortie et acteur les plus vus, cimetière des séries abandonnées, pile de la honte. Lues par Mes stats et le
 * récap annuel (App\Recap\Recap).
 * Règles :
 * - Durées : celles de Mes stats (App\Suivi\Durees, cahier des charges, section 8).
 * - Pays, année et acteur : seulement ce que le cache des fiches TMDB dit des titres vus (pays de production, année de
 *   sortie, premiers noms de la distribution). Un titre dont la fiche n'a pas l'information ne compte pas ; aucune donnée
 *   connue : null (la ligne est masquée), jamais une estimation.
 * - Binge : la journée (heure de Paris) au plus grand temps, d'au moins recap.binge_visionnages visionnages et
 *   recap.binge_minutes ; une journée de plus de 24 h est une coche en lot (import, Tout cocher), écartée ; un visionnage
 *   importé sans date n'a pas de jour (décision du 2026-12-09).
 * - Cimetière et pile : l'état d'aujourd'hui (statut Abandonné ou À voir), épisodes restants comptés à la durée
 *   moyenne des épisodes connus, sinon la durée annoncée, sinon la durée par défaut (même règle que les stats) ; une
 *   série dont TMDB ne donne pas le nombre d'épisodes n'est pas comptée (inconnus).
 * Période : $depuis inclus, $avant exclu (AAAA-MM-JJ HH:MM:SS), null pour ne pas borner.
 */
final class Absurdes
{
    /** Équivalences de config recap.equivalences pour $minutes, la plus grande d'abord ; vide à 0 ou sous le minimum. @return list<array{cle: string, sur: string, grand: string, phrase: string}> */
    public static function equivalences(int $minutes): array
    {
        $sortie = [];
        if ($minutes <= 0) {
            return $sortie;
        }
        foreach ((array) config('recap.equivalences', []) as $cle => $ref) {
            $une = (int) ($ref['minutes'] ?? 0);
            if ($une <= 0) {
                continue;
            }
            $r = $minutes / $une;
            if ($r < (float) ($ref['minimum'] ?? 0.1)) {
                continue;
            }
            if ($r >= 0.95) {
                $n = $r < 10 ? round($r, 1) : round($r);
                $grand = $n == 1.0 ? '1 fois' : self::nombre($n) . "\u{00A0}fois";
                $texte = $n == 1.0 ? 'environ une fois' : 'environ ' . self::nombre($n) . "\u{00A0}fois";
                $phrase = sprintf((string) $ref['fois'], $texte);
            } else {
                $pc = (int) round($r * 100);
                $grand = $pc . "\u{00A0}%";
                $phrase = sprintf((string) $ref['part'], 'environ ' . $pc . "\u{00A0}%");
            }
            $sortie[] = ['cle' => (string) $cle, 'sur' => (string) $ref['sur'], 'grand' => $grand, 'phrase' => $phrase, 'r' => $r];
        }
        // La plus parlante d'abord (le plus de fois).
        usort($sortie, static fn (array $x, array $y): int => $y['r'] <=> $x['r']);
        return array_map(static fn (array $e): array => array_diff_key($e, ['r' => true]), $sortie);
    }

    /**
     * Journée au plus grand temps (voir la règle en tête). @param list<array<string, mixed>> $vis visionnages (Durees)
     * cle : le titre le plus regardé ce jour-là (« media:tmdb_id »).
     * @return ?array{jour: string, minutes: int, episodes: int, films: int, cle: string}
     */
    public static function binge(array $vis): ?array
    {
        $jours = [];
        foreach ($vis as $v) {
            if (!empty($v['sans_date'])) {
                continue; // importé sans date : aucun jour
            }
            $j = substr((string) $v['vu_le'], 0, 10);
            $jours[$j] ??= ['jour' => $j, 'minutes' => 0, 'episodes' => 0, 'films' => 0];
            $jours[$j]['minutes'] += (int) $v['duree'];
            $cle = $v['media'] . ':' . (int) ($v['tmdb_id'] ?? 0);
            $jours[$j]['titres'][$cle] = ($jours[$j]['titres'][$cle] ?? 0) + (int) $v['duree'];
            $jours[$j][$v['media'] === 'film' ? 'films' : 'episodes']++;
        }
        $mieux = null;
        foreach ($jours as $d) {
            if ($d['minutes'] > 1440 || $d['episodes'] + $d['films'] < (int) config('recap.binge_visionnages', 2) || $d['minutes'] < (int) config('recap.binge_minutes', 120)) {
                continue;
            }
            if ($mieux === null || $d['minutes'] > $mieux['minutes']) {
                $mieux = $d;
            }
        }
        if ($mieux === null) {
            return null;
        }
        arsort($mieux['titres']);
        $mieux['cle'] = (string) array_key_first($mieux['titres']);
        unset($mieux['titres']);
        return $mieux;
    }

    /**
     * Série (ou anime) la plus longue terminée : statut Vu ou au moins un passage fini, dernier épisode coché dans la
     * période ; longueur : les épisodes distincts cochés (saisons 1 et suivantes), chacun compté une fois à sa durée.
     * @return ?array{media: string, tmdb_id: int, titre: string, type: string, oeuvre_id: ?int, affiche: ?string, episodes: int, minutes: int}
     */
    public static function plusLongueTerminee(int $membre, ?string $depuis, ?string $avant): ?array
    {
        $finies = [];
        foreach (Db::run("SELECT tmdb_id FROM suivis WHERE membre_id = ? AND media = 'serie' AND (statut = 'vu' OR fois > 0)", [$membre])->fetchAll() as $l) {
            $finies[(int) $l['tmdb_id']] = true;
        }
        if ($finies === []) {
            return null;
        }
        $series = [];
        foreach (Durees::visionnages($membre) as $v) {
            if ($v['media'] !== 'serie' || !isset($finies[$v['tmdb_id']]) || ($v['saison'] ?? 0) < 1) {
                continue;
            }
            $s = &$series[$v['tmdb_id']];
            $s ??= ['episodes' => [], 'dernier' => '', 'titre' => $v['titre'], 'type' => $v['type']];
            $s['episodes'][$v['saison'] . ':' . $v['episode']] ??= $v['duree'];
            if (!$v['sans_date']) {
                $s['dernier'] = max($s['dernier'], (string) $v['vu_le']); // fin sans date : jamais dans une période
            }
            unset($s);
        }
        $mieux = null;
        foreach ($series as $id => $s) {
            if (($depuis !== null && $s['dernier'] < $depuis) || ($avant !== null && $s['dernier'] >= $avant) || $s['titre'] === null) {
                continue;
            }
            $minutes = array_sum($s['episodes']);
            if ($mieux === null || $minutes > $mieux['minutes']) {
                $mieux = ['media' => 'serie', 'tmdb_id' => (int) $id, 'titre' => (string) $s['titre'], 'type' => (string) $s['type'], 'episodes' => count($s['episodes']), 'minutes' => $minutes];
            }
        }
        return $mieux !== null ? $mieux + self::image('serie', $mieux['tmdb_id']) : null;
    }

    /**
     * Pays de production le plus vu, en temps (un titre compte tout son temps dans chacun de ses pays, comme les genres).
     * cles : ses titres, les plus regardés d'abord.
     * @param list<array<string, mixed>> $vis @return ?array{code: string, nom: string, minutes: int, part: int, cles: list<string>}
     */
    public static function pays(array $vis): ?array
    {
        $infos = self::infos($vis, 'pays');
        $total = 0;
        $par = [];
        foreach ($vis as $v) {
            $total += (int) $v['duree'];
            $liste = json_decode((string) ($infos[$v['media'] . ':' . $v['tmdb_id']] ?? ''), true);
            foreach (is_array($liste) ? array_unique(array_filter($liste, 'is_string')) : [] as $code) {
                $par[$code] = ($par[$code] ?? 0) + (int) $v['duree'];
            }
        }
        if ($par === [] || $total === 0) {
            return null;
        }
        uksort($par, static fn (string $a, string $b): int => [$par[$b], $a] <=> [$par[$a], $b]);
        $code = (string) array_key_first($par);
        $cles = [];
        foreach ($vis as $v) {
            $cle = $v['media'] . ':' . $v['tmdb_id'];
            $liste = json_decode((string) ($infos[$cle] ?? ''), true);
            if (is_array($liste) && in_array($code, $liste, true)) {
                $cles[$cle] = ($cles[$cle] ?? 0) + (int) $v['duree'];
            }
        }
        arsort($cles);
        return ['code' => $code, 'nom' => Format::pays($code), 'minutes' => $par[$code], 'part' => (int) round(100 * $par[$code] / $total), 'cles' => array_map('strval', array_keys($cles))];
    }

    /**
     * Année de sortie aux titres les plus nombreux (à égalité, au plus grand temps). cles : ses titres, les plus regardés
     * d'abord. @param list<array<string, mixed>> $vis @return ?array{annee: int, titres: int, cles: list<string>}
     */
    public static function annee(array $vis): ?array
    {
        $infos = self::infos($vis, 'annee');
        $titres = [];
        $temps = [];
        foreach ($vis as $v) {
            $a = $infos[$v['media'] . ':' . $v['tmdb_id']] ?? null;
            if (!is_numeric($a) || (int) $a < 1880) {
                continue;
            }
            $cle = $v['media'] . ':' . $v['tmdb_id'];
            $titres[(int) $a][$cle] = ($titres[(int) $a][$cle] ?? 0) + (int) $v['duree'];
            $temps[(int) $a] = ($temps[(int) $a] ?? 0) + (int) $v['duree'];
        }
        $mieux = null;
        foreach ($titres as $a => $t) {
            if ($mieux === null || [count($t), $temps[$a]] > [$mieux['titres'], $temps[$mieux['annee']]]) {
                arsort($t);
                $mieux = ['annee' => $a, 'titres' => count($t), 'cles' => array_map('strval', array_keys($t))];
            }
        }
        return $mieux !== null && $mieux['titres'] >= (int) config('recap.annee_titres', 2) ? $mieux : null;
    }

    /**
     * Personne la plus souvent dans les premiers noms de la distribution des titres vus (à égalité, au plus grand temps).
     * cles : ses titres, les plus regardés d'abord.
     * @param list<array<string, mixed>> $vis @return ?array{nom: string, titres: int, p: int, cles: list<string>}
     */
    public static function acteur(array $vis): ?array
    {
        $infos = self::infos($vis, 'details');
        $rang = (int) config('recap.acteur_rang', 10);
        $temps = [];
        foreach ($vis as $v) {
            $cle = $v['media'] . ':' . $v['tmdb_id'];
            $temps[$cle] = ($temps[$cle] ?? 0) + (int) $v['duree'];
        }
        $titres = [];
        $minutes = [];
        $noms = [];
        foreach ($temps as $cle => $min) {
            $d = json_decode((string) ($infos[$cle] ?? ''), true);
            $distribution = is_array($d) && is_array($d['distribution'] ?? null) ? array_slice($d['distribution'], 0, $rang) : [];
            foreach ($distribution as $p) {
                if (!is_array($p) || !is_numeric($p['p'] ?? null) || !is_string($p['nom'] ?? null) || $p['nom'] === '') {
                    continue;
                }
                $id = (int) $p['p'];
                $noms[$id] = $p['nom'];
                $titres[$id][$cle] = true;
                $minutes[$id] = ($minutes[$id] ?? 0) + $min;
            }
        }
        $mieux = null;
        foreach ($titres as $id => $t) {
            if ($mieux === null || [count($t), $minutes[$id]] > [count($titres[$mieux]), $minutes[$mieux]]) {
                $mieux = $id;
            }
        }
        if ($mieux === null || count($titres[$mieux]) < (int) config('recap.acteur_titres', 2)) {
            return null;
        }
        $siens = array_intersect_key($temps, $titres[$mieux]);
        arsort($siens);
        return ['nom' => $noms[$mieux], 'titres' => count($titres[$mieux]), 'p' => $mieux, 'cles' => array_map('strval', array_keys($siens))];
    }

    /**
     * Le cimetière : séries et anime abandonnés et le temps des épisodes qui restent (passage en cours).
     * @return ?array{series: int, minutes: int, titres: list<array{cle: string, titre: string, minutes: int}>, inconnus: int}
     */
    public static function cimetiere(int $membre): ?array
    {
        $lignes = Db::run("SELECT s.tmdb_id, s.passage, o.id AS oeuvre_id, o.titre, o.type, o.duree, o.nb_episodes FROM suivis s"
            . " LEFT JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id WHERE s.membre_id = ? AND s.media = 'serie' AND s.statut = 'abandon'", [$membre])->fetchAll();
        if ($lignes === []) {
            return null;
        }
        $moyennes = self::moyennes(array_map(static fn (array $l): int => (int) $l['oeuvre_id'], array_filter($lignes, static fn (array $l): bool => $l['oeuvre_id'] !== null)));
        $titres = [];
        $inconnus = 0;
        foreach ($lignes as $l) {
            if ($l['titre'] === null || !is_numeric($l['nb_episodes']) || (int) $l['nb_episodes'] < 1) {
                $inconnus++;
                continue;
            }
            $vus = (int) Db::run('SELECT COUNT(*) FROM (SELECT DISTINCT saison, episode FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND passage = ? AND saison >= 1) t',
                [$membre, 'serie', (int) $l['tmdb_id'], (int) $l['passage']])->fetchColumn();
            $reste = max(0, (int) $l['nb_episodes'] - $vus);
            $titres[] = ['cle' => 'serie:' . (int) $l['tmdb_id'], 'titre' => (string) $l['titre'], 'minutes' => $reste * self::dureeEpisode($l, $moyennes)];
        }
        usort($titres, static fn (array $a, array $b): int => [$b['minutes'], $a['titre']] <=> [$a['minutes'], $b['titre']]);
        $minutes = array_sum(array_column($titres, 'minutes'));
        return ['series' => count($lignes), 'minutes' => $minutes, 'titres' => $titres, 'inconnus' => $inconnus];
    }

    /**
     * La pile de la honte : temps pour vider la liste À voir (films à leur durée, séries et anime en entier).
     * @return ?array{titres: int, minutes: int, inconnus: int}
     */
    public static function pile(int $membre): ?array
    {
        $lignes = Db::run("SELECT s.media, o.id AS oeuvre_id, o.type, o.duree, o.nb_episodes FROM suivis s"
            . " LEFT JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id WHERE s.membre_id = ? AND s.statut = 'a_voir'", [$membre])->fetchAll();
        if ($lignes === []) {
            return null;
        }
        $moyennes = self::moyennes(array_map(static fn (array $l): int => (int) $l['oeuvre_id'], array_filter($lignes, static fn (array $l): bool => $l['media'] === 'serie' && $l['oeuvre_id'] !== null)));
        $minutes = 0;
        $inconnus = 0;
        foreach ($lignes as $l) {
            if ($l['media'] === 'film') {
                $minutes += is_numeric($l['duree']) && (int) $l['duree'] > 0 ? (int) $l['duree'] : Suivi::DUREE_DEFAUT['film'];
            } elseif ($l['oeuvre_id'] !== null && is_numeric($l['nb_episodes']) && (int) $l['nb_episodes'] > 0) {
                $minutes += (int) $l['nb_episodes'] * self::dureeEpisode($l, $moyennes);
            } else {
                $inconnus++;
            }
        }
        return ['titres' => count($lignes), 'minutes' => $minutes, 'inconnus' => $inconnus];
    }

    /** « 2,6 », « 12 », « 1 234 » (espace fine insécable). */
    public static function nombre(float $n): string
    {
        return $n < 10 && $n != floor($n) ? str_replace('.', ',', (string) round($n, 1)) : number_format($n, 0, ',', "\u{202F}");
    }

    /** Image de la fiche en cache (identifiant de la ligne, affiche, fond, titre). @return array{oeuvre_id: ?int, affiche: ?string, fond: ?string} */
    public static function image(string $media, int $tmdb): array
    {
        $o = Db::run('SELECT id, affiche, fond FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdb])->fetch();
        return is_array($o) ? ['oeuvre_id' => (int) $o['id'], 'affiche' => $o['affiche'] !== null ? (string) $o['affiche'] : null, 'fond' => $o['fond'] !== null ? (string) $o['fond'] : null]
            : ['oeuvre_id' => null, 'affiche' => null, 'fond' => null];
    }

    /**
     * Une colonne du cache des fiches pour chaque titre de $vis. @param list<array<string, mixed>> $vis
     * @return array<string, mixed> « media:tmdb_id » => valeur (colonne en liste blanche)
     */
    private static function infos(array $vis, string $colonne): array
    {
        if (!in_array($colonne, ['pays', 'annee', 'details'], true)) {
            throw new \InvalidArgumentException($colonne);
        }
        $ids = [];
        foreach ($vis as $v) {
            $ids[(string) $v['media']][(int) $v['tmdb_id']] = true;
        }
        $sortie = [];
        foreach ($ids as $media => $liste) {
            foreach (array_chunk(array_keys($liste), 400) as $lot) {
                $lignes = Db::run('SELECT tmdb_id, ' . $colonne . ' AS v FROM oeuvres WHERE media = ? AND ' . $colonne . ' IS NOT NULL AND tmdb_id IN (' . implode(', ', array_fill(0, count($lot), '?')) . ')', [$media, ...$lot])->fetchAll();
                foreach ($lignes as $l) {
                    $sortie[$media . ':' . (int) $l['tmdb_id']] = $l['v'];
                }
            }
        }
        return $sortie;
    }

    /** @param array<string, mixed> $l ligne (oeuvre_id, type, duree) @param array<int, int> $moyennes */
    private static function dureeEpisode(array $l, array $moyennes): int
    {
        return $moyennes[(int) $l['oeuvre_id']] ?? (is_numeric($l['duree']) && (int) $l['duree'] > 0 ? (int) $l['duree'] : Suivi::DUREE_DEFAUT[$l['type'] === 'anime' ? 'anime' : 'serie']);
    }

    /** @param list<int> $oeuvres @return array<int, int> durée moyenne arrondie des épisodes connus (saisons 1 et suivantes) */
    private static function moyennes(array $oeuvres): array
    {
        $sortie = [];
        foreach (array_chunk(array_values(array_unique($oeuvres)), 400) as $lot) {
            $lignes = Db::run('SELECT s.oeuvre_id, AVG(e.duree) AS m FROM episodes e JOIN saisons s ON s.id = e.saison_id WHERE s.numero >= 1 AND e.duree > 0 AND s.oeuvre_id IN ('
                . implode(', ', array_fill(0, count($lot), '?')) . ') GROUP BY s.oeuvre_id', $lot)->fetchAll();
            foreach ($lignes as $l) {
                if (is_numeric($l['m']) && (float) $l['m'] > 0) {
                    $sortie[(int) $l['oeuvre_id']] = (int) round((float) $l['m']);
                }
            }
        }
        return $sortie;
    }
}
