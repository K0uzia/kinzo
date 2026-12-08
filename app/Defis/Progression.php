<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Defis;

use App\Communaute\ListesPerso;
use App\Core\Db;
use App\Listes\Listes;
use App\Suivi\Durees;

/**
 * Progression d'un membre sur un défi, calculée à la lecture depuis ses visionnages datés (table visionnages : une ligne
 * par film ou épisode vu, revisionnages compris), jamais saisie. Seuls comptent les visionnages du jour où il a rejoint le
 * défi (Defis::rejointLe : jour du lancement pour son auteur), ou de son premier jour s'il l'a rejoint d'avance, jusqu'au
 * dernier jour (heure de Paris) ; rien pour qui n'y participe pas (décision du 2026-12-08).
 * - titres : titres distincts vus pendant le défi (un film vu ; une série ou un anime dont au moins un épisode est vu) ;
 * - episodes : épisodes vus (lignes avec un numéro d'épisode) ;
 * - heures : durée comptée de chaque visionnage (règle des stats), en heures entières vers le bas.
 * Règle : type et genres simples d'après la fiche en cache, durée selon la règle des stats (App\Suivi\Durees : sans
 * fiche, un film reste un film et une série une série), source (titres d'un Incontournable ou d'une liste perso).
 */
final class Progression
{
    /** @var array<string, array<string, mixed>> */
    private static array $cache = [];

    /**
     * @param array<string, mixed> $d défi (forme de Defis)
     * @return array{valeur: int, minutes: int, objectif: int, part: int, titres: list<array<string, mixed>>}
     *   titres : ceux qui comptent, du plus récemment vu au plus ancien (oeuvre : cache des fiches, null si absente)
     */
    public static function calculer(int $membre, array $d): array
    {
        $cle = $membre . '|' . ($d['origine'] === 'kinzo' ? 'k:' . $d['slug'] : 'd:' . $d['id']);
        if (isset(self::$cache[$cle])) {
            return self::$cache[$cle];
        }
        $vide = ['valeur' => 0, 'minutes' => 0, 'objectif' => (int) $d['objectif'], 'part' => 0, 'titres' => []];
        $rejoint = Defis::rejointLe($membre, $d);
        if (Defis::etat($d) === 'a_venir' || $rejoint === null) {
            return self::$cache[$cle] = $vide;
        }
        $permis = self::permis($d);
        if ($permis === []) {
            return self::$cache[$cle] = $vide;
        }
        $depuis = max((string) $d['debut'], $rejoint);
        $fin = date('Y-m-d', (int) strtotime($d['fin'] . ' 12:00:00 +1 day'));
        $genre = $d['genre'] !== null ? (string) (((array) config('tmdb.genres_filtre', []))[$d['genre']][0] ?? '') : null;
        $minutes = 0;
        $parTitre = [];
        // Visionnages du défi avec leur durée et ce qu'en dit le cache (règle des stats : Durees), du plus ancien au plus récent.
        foreach (Durees::visionnages($membre, $depuis . ' 00:00:00', $fin . ' 00:00:00') as $v) {
            if (($d['type'] !== null && $v['type'] !== $d['type'])
                || ($permis !== null && !isset($permis[$v['media'] . ':' . $v['tmdb_id']]))
                || ($genre !== null && !in_array($genre, $v['genres'], true))) {
                continue;
            }
            $minutes += $v['duree'];
            $t = $v['media'] . ':' . $v['tmdb_id'];
            $parTitre[$t] ??= ['media' => $v['media'], 'tmdb_id' => $v['tmdb_id'], 'vus' => 0, 'episodes' => 0, 'dernier' => $v['vu_le']];
            $parTitre[$t]['vus']++;
            $parTitre[$t]['episodes'] += $v['episode'] !== null ? 1 : 0;
            $parTitre[$t]['dernier'] = $v['vu_le'];
        }
        $parTitre = array_filter($parTitre, static fn (array $t): bool => $d['mesure'] !== 'episodes' || $t['episodes'] > 0);
        $valeur = match ($d['mesure']) {
            'episodes' => array_sum(array_column($parTitre, 'episodes')),
            'heures' => 0,
            default => count($parTitre),
        };
        uasort($parTitre, static fn (array $a, array $b): int => strcmp($b['dernier'], $a['dernier']));
        $titres = [];
        foreach ($parTitre as $t) {
            $o = Db::run('SELECT id, type, titre, affiche, annee, langue FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$t['media'], $t['tmdb_id']])->fetch();
            $titres[] = $t + ['oeuvre' => $o ? ['id' => (int) $o['id'], 'type' => (string) $o['type'], 'titre' => (string) $o['titre'],
                'affiche' => is_string($o['affiche']) ? $o['affiche'] : null, 'annee' => $o['annee'] !== null ? (int) $o['annee'] : null, 'langue' => $o['langue']] : null];
        }
        if ($d['mesure'] === 'heures') {
            $valeur = intdiv($minutes, 60);
        }
        $objectif = (int) $d['objectif'];
        return self::$cache[$cle] = ['valeur' => $valeur, 'minutes' => $minutes, 'objectif' => $objectif, 'part' => (int) floor(100 * min($valeur, $objectif) / max(1, $objectif)), 'titres' => $titres];
    }

    /**
     * Titres permis par la source : null (aucune source, tout titre du type et du genre), « media:tmdb » => true, ou []
     * quand la source a disparu (liste supprimée, Incontournable retiré : rien ne compte).
     * @param array<string, mixed> $d @return ?array<string, true>
     */
    public static function permis(array $d): ?array
    {
        $titres = match ($d['source']) {
            'incontournable' => Listes::definition((string) $d['incontournable']) !== null ? Listes::titres((string) $d['incontournable'], false) : [],
            'liste' => $d['liste_id'] !== null ? ListesPerso::titres((int) $d['liste_id']) : [],
            default => null,
        };
        if ($titres === null) {
            return null;
        }
        $sortie = [];
        foreach ($titres as $t) {
            $sortie[$t['media'] . ':' . $t['tmdb_id']] = true;
        }
        return $sortie;
    }

    /**
     * Classement entre amis (P9) : participants (Defis::participants) rangés par valeur, puis par pseudo ; ex aequo au même
     * rang (1, 1, 3). @param array<string, mixed> $d @return list<array{rang: int, pseudo: string, avatar: string, valeur: int, moi: bool}>
     */
    public static function classement(int $membre, array $d): array
    {
        $lignes = array_map(static fn (array $p): array => ['pseudo' => $p['pseudo'], 'avatar' => $p['avatar'], 'valeur' => self::calculer($p['id'], $d)['valeur'], 'moi' => $p['moi']],
            Defis::participants($membre, $d));
        usort($lignes, static fn (array $a, array $b): int => [$b['valeur'], $a['pseudo']] <=> [$a['valeur'], $b['pseudo']]);
        $sortie = [];
        foreach ($lignes as $i => $l) {
            $sortie[] = ['rang' => $i > 0 && $l['valeur'] === $lignes[$i - 1]['valeur'] ? $sortie[$i - 1]['rang'] : $i + 1] + $l;
        }
        return $sortie;
    }

    /** Remise à zéro entre deux calculs (tests, après une coche). */
    public static function oublier(): void
    {
        self::$cache = [];
    }
}
