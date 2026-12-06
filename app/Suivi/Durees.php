<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Core\Db;
use App\Oeuvres\Format;

/**
 * Durée de chaque visionnage, lue à la demande dans le cache des fiches (règle du projet : un contenu de TMDB, durée
 * comprise, n'est gardé que 6 mois et rafraîchi avant ; l'historique du membre n'en garde aucune copie).
 * Règle de calcul (cahier des charges, section 8) : film, durée de la fiche, sinon 100 min ; épisode, sa durée, sinon la
 * moyenne des épisodes connus de la série, sinon la durée annoncée par TMDB, sinon 45 min (série) ou 24 min (anime).
 * Une fiche absente du cache (TMDB injoignable depuis 6 mois) compte la durée par défaut, le visionnage reste.
 */
final class Durees
{
    /**
     * Visionnages du membre, du plus ancien au plus récent, avec leur durée et ce qu'en dit le cache.
     * $depuis et $avant : bornes de vu_le (AAAA-MM-JJ HH:MM:SS), incluse et exclue.
     * @return list<array{media: string, tmdb_id: int, saison: ?int, episode: ?int, passage: int, vu_le: string, type: string, titre: ?string, genres: list<string>, duree: int}>
     */
    public static function visionnages(int $membre, ?string $depuis = null, ?string $avant = null): array
    {
        $sql = 'SELECT v.media, v.tmdb_id, v.saison, v.episode, v.passage, v.vu_le, o.id AS oeuvre_id, o.type, o.titre, o.genres,'
            . ' o.duree AS duree_oeuvre, e.duree AS duree_episode'
            . ' FROM visionnages v'
            . ' LEFT JOIN oeuvres o ON o.media = v.media AND o.tmdb_id = v.tmdb_id'
            . ' LEFT JOIN saisons s ON s.oeuvre_id = o.id AND s.numero = v.saison'
            . ' LEFT JOIN episodes e ON e.saison_id = s.id AND e.numero = v.episode'
            . ' WHERE v.membre_id = ?';
        $params = [$membre];
        if ($depuis !== null) {
            $sql .= ' AND v.vu_le >= ?';
            $params[] = $depuis;
        }
        if ($avant !== null) {
            $sql .= ' AND v.vu_le < ?';
            $params[] = $avant;
        }
        $lignes = Db::run($sql . ' ORDER BY v.vu_le, v.id', $params)->fetchAll();
        $moyennes = self::moyennes(array_values(array_unique(array_filter(array_map(
            static fn (array $l): ?int => $l['media'] === 'serie' && $l['oeuvre_id'] !== null ? (int) $l['oeuvre_id'] : null,
            $lignes,
        )))));
        $sortie = [];
        foreach ($lignes as $l) {
            $type = in_array($l['type'], ['film', 'serie', 'anime'], true) ? (string) $l['type'] : ($l['media'] === 'film' ? 'film' : 'serie');
            $genres = is_string($l['genres']) ? json_decode($l['genres'], true) : null;
            $sortie[] = [
                'media' => (string) $l['media'],
                'tmdb_id' => (int) $l['tmdb_id'],
                'saison' => $l['saison'] !== null ? (int) $l['saison'] : null,
                'episode' => $l['episode'] !== null ? (int) $l['episode'] : null,
                'passage' => (int) $l['passage'],
                'vu_le' => (string) $l['vu_le'],
                'type' => $type,
                'titre' => is_string($l['titre']) ? $l['titre'] : null,
                'genres' => Format::genres(is_array($genres) ? array_values(array_filter($genres, 'is_string')) : []),
                'duree' => self::duree($l, $type, $moyennes),
            ];
        }
        return $sortie;
    }

    /**
     * @param array<string, mixed> $l ligne de la requête
     * @param array<int, int> $moyennes durée moyenne des épisodes connus, par œuvre
     */
    private static function duree(array $l, string $type, array $moyennes): int
    {
        $positif = static fn (mixed $v): ?int => is_numeric($v) && (int) $v > 0 ? (int) $v : null;
        if ($l['media'] === 'film') {
            return $positif($l['duree_oeuvre']) ?? Suivi::DUREE_DEFAUT['film'];
        }
        return $positif($l['duree_episode'])
            ?? ($l['oeuvre_id'] !== null ? $moyennes[(int) $l['oeuvre_id']] ?? null : null)
            ?? $positif($l['duree_oeuvre'])
            ?? Suivi::DUREE_DEFAUT[$type === 'anime' ? 'anime' : 'serie'];
    }

    /** @param list<int> $oeuvres @return array<int, int> moyenne arrondie des épisodes à durée connue (saisons 1 et suivantes) */
    private static function moyennes(array $oeuvres): array
    {
        $sortie = [];
        foreach (array_chunk($oeuvres, 500) as $lot) {
            $lignes = Db::run('SELECT s.oeuvre_id, AVG(e.duree) AS m FROM episodes e JOIN saisons s ON s.id = e.saison_id'
                . ' WHERE s.numero >= 1 AND e.duree IS NOT NULL AND e.duree > 0 AND s.oeuvre_id IN (' . implode(', ', array_fill(0, count($lot), '?')) . ')'
                . ' GROUP BY s.oeuvre_id', $lot)->fetchAll();
            foreach ($lignes as $l) {
                if (is_numeric($l['m']) && (float) $l['m'] > 0) {
                    $sortie[(int) $l['oeuvre_id']] = (int) round((float) $l['m']);
                }
            }
        }
        return $sortie;
    }
}
