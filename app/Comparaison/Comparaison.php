<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Comparaison;

use App\Core\Db;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Social\Amis;
use App\Social\Profils;

/**
 * Comparaison avec un ami, /@pseudo/vs/ (F12, F13, F30).
 * Accès : seulement entre amis, et seulement si le profil de l'ami est visible du lecteur (Profils::visible : un profil
 * privé ou un blocage, dans un sens ou dans l'autre, ne livre rien). Tout refus répond comme un pseudo inconnu.
 * Le pourcentage vient d'une seule source, Amis::compatibilite (celle de la page Amis et des profils) ; les nombres de
 * titres viennent de Amis::titresVus, la même liste de titres.
 */
final class Comparaison
{
    /** Genres montrés dans le duel, les plus vus d'abord. */
    public const GENRES = 8;
    /** Affiches des galeries « Vus tous les deux » et « À regarder ensemble ». */
    public const GALERIE = 6;

    /**
     * Ami dont la comparaison est visible par $lecteur, sinon null (inexistant, non confirmé, profil invisible, pas
     * ami, soi-même).
     * @return ?array{id: int, pseudo: string, avatar: string, visibilite: string}
     */
    public static function ami(int $lecteur, string $brut): ?array
    {
        // Le segment arrive décodé : seule la forme exacte d'un pseudo est cherchée.
        if (preg_match(Amis::PSEUDO, $brut) !== 1) {
            return null;
        }
        $p = Profils::visible($lecteur, $brut);
        if ($p === null || $p['id'] === $lecteur || !Amis::sontAmis($lecteur, $p['id'])) {
            return null;
        }
        return $p;
    }

    /**
     * Les trois nombres et le pourcentage (règle du cahier des charges, section 8 : vus par les deux ÷ vus par au moins
     * l'un). Un titre compte une fois, revu ou non ; une série dès un épisode coché.
     * @return array{pourcent: ?int, toi: int, communs: int, lui: int, union: int}
     */
    public static function chiffres(int $moi, int $ami): array
    {
        $a = Amis::titresVus($moi);
        $b = Amis::titresVus($ami);
        $communs = count(array_intersect_key($a, $b));
        return [
            'pourcent' => Amis::compatibilite($moi, $ami),
            'toi' => count($a) - $communs,
            'communs' => $communs,
            'lui' => count($b) - $communs,
            'union' => count($a + $b),
        ];
    }

    /**
     * Duel par genre : nombre de titres vus par chacun dans chaque genre (un titre compte dans chacun de ses genres,
     * une fois), d'après le cache des fiches. Les genres les plus vus à deux d'abord, GENRES au plus.
     * @return list<array{genre: string, toi: int, lui: int}>
     */
    public static function genres(int $moi, int $ami): array
    {
        $a = Amis::titresVus($moi);
        $b = Amis::titresVus($ami);
        $genres = self::genresDesTitres(array_keys($a + $b));
        $compte = [];
        foreach ([['toi', $a], ['lui', $b]] as [$qui, $titres]) {
            foreach (array_keys($titres) as $cle) {
                foreach ($genres[$cle] ?? [] as $g) {
                    $compte[$g] ??= ['genre' => $g, 'toi' => 0, 'lui' => 0];
                    $compte[$g][$qui]++;
                }
            }
        }
        $liste = array_values($compte);
        usort($liste, static fn (array $x, array $y): int => [$y['toi'] + $y['lui'], $x['genre']] <=> [$x['toi'] + $x['lui'], $y['genre']]);
        return array_slice($liste, 0, self::GENRES);
    }

    /**
     * Titres vus par les deux, du plus récemment vu par $moi au plus ancien, avec le nombre de passages de chacun
     * (« toi 3×, lea 1× », cahier des charges, règles des revisionnages).
     * @return list<array{id: int, type: string, tmdb_id: int, titre: string, affiche: ?string, toi: int, lui: int}>
     */
    public static function vusEnsemble(int $moi, int $ami, int $nombre = self::GALERIE): array
    {
        $sortie = [];
        foreach (Amis::enCommun($moi, $ami, $nombre) as $t) {
            $media = $t['type'] === 'film' ? 'film' : 'serie';
            $sortie[] = $t + ['toi' => self::passages($moi, $media, $t['tmdb_id']), 'lui' => self::passages($ami, $media, $t['tmdb_id'])];
        }
        return $sortie;
    }

    /**
     * « À regarder ensemble » (F13) : titres présents dans les deux listes À voir, les derniers ajoutés par $moi d'abord.
     * Un titre sorti du cache des fiches est passé.
     * @return array{titres: list<array{id: int, type: string, filmAnime: bool, tmdb_id: int, titre: string, affiche: ?string}>, total: int}
     */
    public static function aRegarder(int $moi, int $ami, int $nombre = self::GALERIE): array
    {
        $lignes = Db::run('SELECT o.id, o.media, o.type, o.tmdb_id, o.titre, o.affiche, o.langue, o.genres FROM suivis s'
            . ' JOIN suivis t ON t.media = s.media AND t.tmdb_id = s.tmdb_id AND t.membre_id = ? AND t.statut = ?'
            . ' JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id'
            . ' WHERE s.membre_id = ? AND s.statut = ? ORDER BY s.maj_le DESC, s.id DESC', [$ami, 'a_voir', $moi, 'a_voir'])->fetchAll();
        $titres = array_map(static fn (array $o): array => [
            'id' => (int) $o['id'],
            'type' => (string) $o['type'],
            'filmAnime' => Catalogue::estFilmAnime($o),
            'tmdb_id' => (int) $o['tmdb_id'],
            'titre' => (string) $o['titre'],
            'affiche' => is_string($o['affiche']) ? $o['affiche'] : null,
        ], $lignes);
        return ['titres' => array_slice($titres, 0, $nombre), 'total' => count($titres)];
    }

    /** Passages d'un titre par un membre : chaque visionnage complet ou épisode d'un nouveau passage en ouvre un. */
    public static function passages(int $membre, string $media, int $tmdb): int
    {
        return (int) Db::run('SELECT COUNT(DISTINCT passage) FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb])->fetchColumn();
    }

    /**
     * Genres simples en français de chaque titre (clés « media:tmdb_id »), lus dans le cache des fiches.
     * @param list<string> $cles
     * @return array<string, list<string>>
     */
    private static function genresDesTitres(array $cles): array
    {
        $parMedia = [];
        foreach ($cles as $cle) {
            [$media, $id] = explode(':', $cle, 2);
            $parMedia[$media][] = (int) $id;
        }
        $sortie = [];
        foreach ($parMedia as $media => $ids) {
            foreach (array_chunk($ids, 500) as $lot) {
                $lignes = Db::run('SELECT tmdb_id, genres FROM oeuvres WHERE media = ? AND tmdb_id IN (' . implode(', ', array_fill(0, count($lot), '?')) . ')', [$media, ...$lot])->fetchAll();
                foreach ($lignes as $l) {
                    $noms = is_string($l['genres']) ? json_decode($l['genres'], true) : null;
                    $sortie[$media . ':' . (int) $l['tmdb_id']] = Format::genres(is_array($noms) ? array_values(array_filter($noms, 'is_string')) : []);
                }
            }
        }
        return $sortie;
    }
}
