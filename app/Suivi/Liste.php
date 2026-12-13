<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Core\Db;
use App\Oeuvres\Catalogue;
use App\Oeuvres\SourceIndisponible;

/**
 * Ma liste (F9, F33, F35) : titres suivis par le membre, par statut et par type, triés, en grille ou en liste. Type :
 * celui du rangement (Catalogue::rangement), un film d'animation japonaise est sous Anime avec les étiquettes Film et Anime.
 * Lit les fiches dans le cache (aucun appel à TMDB pour un titre déjà en base) ; une fiche absente du cache est relue,
 * pour les seuls titres affichés. Toutes les requêtes portent le membre connecté.
 * Tri « Presque fini » : séries en cours au moins de temps restant d'abord, puis le reste du plus récent au plus ancien ;
 * proposé seulement là où il reste quelque chose à voir (En cours, En pause), sinon « Ajouté récemment » par défaut.
 */
final class Liste
{
    public const TYPES = ['tout' => 'Tout', 'film' => 'Films', 'serie' => 'Séries', 'anime' => 'Anime'];
    public const TRIS = ['presque' => 'Presque fini', 'recent' => 'Ajouté récemment', 'titre' => 'Titre'];
    public const VUES = ['grille' => 'Grille', 'liste' => 'Liste'];
    /** Statuts où le tri « Presque fini » a un sens (temps restant). */
    private const STATUTS_PRESQUE = ['en_cours', 'pause'];
    /** Ordre des onglets de statut (maquette) : ce qu'on regarde d'abord. */
    public const ORDRE_STATUTS = ['en_cours', 'a_voir', 'vu', 'pause', 'abandon'];
    /** Titres montrés avant « Tout afficher ». */
    public const PAR_PAGE = 60;

    /**
     * $statut null : le premier statut qui a des titres (En cours, À voir, Vu, En pause, Abandonné).
     * $tri null ou sans objet pour ce statut : le tri par défaut du statut.
     * @return array{total: int, compteurs: array<string, int>, statut: string, tri: string, titres: list<array<string, mixed>>, nombre: int}
     */
    public static function lire(int $membre, ?string $statut, string $type, ?string $tri, bool $tout): array
    {
        $lignes = Db::run('SELECT s.media, s.tmdb_id, s.statut, s.passage, s.fois, s.note, s.maj_le, COALESCE(s.ajoute_le, s.maj_le) AS ajoute_le,'
            . ' o.id AS oeuvre_id, o.type, o.titre, o.affiche, o.annee, o.duree, o.nb_episodes, o.langue, o.genres'
            . ' FROM suivis s LEFT JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id'
            . ' WHERE s.membre_id = ?', [$membre])->fetchAll();
        $compteurs = array_fill_keys(array_keys(Suivi::STATUTS), 0);
        $retenues = [];
        foreach ($lignes as $l) {
            // Type de la fiche (adresse) et type de rangement (filtre Type : un film anime va en Anime, décision du 2026-12-13).
            $l['film_anime'] = Catalogue::estFilmAnime($l);
            $l['rang'] = Catalogue::rangement($l);
            $l['type'] = in_array($l['type'], ['film', 'serie', 'anime'], true) ? $l['type'] : ($l['media'] === 'film' ? 'film' : 'serie');
            if ($type !== 'tout' && $l['rang'] !== $type) {
                continue;
            }
            $compteurs[$l['statut']]++;
            $retenues[] = $l;
        }
        if ($statut === null) {
            $statut = 'en_cours';
            foreach (self::ORDRE_STATUTS as $s) {
                if ($compteurs[$s] > 0) {
                    $statut = $s;
                    break;
                }
            }
        }
        $tri = $tri !== null && isset(self::tris($statut)[$tri]) ? $tri : self::triParDefaut($statut);
        $retenues = array_values(array_filter($retenues, static fn (array $l): bool => $l['statut'] === $statut));
        // Progression des séries lue dans le cache, sans appel à TMDB (épisodes déjà en base).
        $series = self::series(array_values(array_filter(array_map(static fn (array $l): ?int => $l['media'] === 'serie' && $l['oeuvre_id'] !== null ? (int) $l['oeuvre_id'] : null, $retenues))));
        $titres = [];
        foreach ($retenues as $l) {
            $titres[] = self::titre($membre, $l, $l['oeuvre_id'] !== null ? ($series[(int) $l['oeuvre_id']] ?? null) : null);
        }
        usort($titres, match ($tri) {
            'titre' => static fn (array $a, array $b): int => [self::cle((string) $a['titre']), $a['tmdb']] <=> [self::cle((string) $b['titre']), $b['tmdb']],
            'recent' => static fn (array $a, array $b): int => [$b['ajoute_le'], $b['tmdb']] <=> [$a['ajoute_le'], $a['tmdb']],
            default => static fn (array $a, array $b): int => [$a['reste'] > 0 ? 0 : 1, $a['reste'], $b['ajoute_le']] <=> [$b['reste'] > 0 ? 0 : 1, $b['reste'], $a['ajoute_le']],
        });
        $nombre = count($titres);
        if (!$tout) {
            $titres = array_slice($titres, 0, self::PAR_PAGE);
        }
        // Fiche absente du cache (purgée, jamais lue) : relue pour les seuls titres affichés.
        foreach ($titres as $i => $t) {
            if ($t['titre'] === null) {
                $titres[$i] = self::relire($membre, $t);
            }
        }
        return ['total' => count($lignes), 'compteurs' => $compteurs, 'statut' => $statut, 'tri' => $tri, 'titres' => $titres, 'nombre' => $nombre];
    }

    /**
     * @param array<string, mixed> $l ligne suivis + oeuvres
     * @param ?array<string, mixed> $oeuvre fiche de série avec ses saisons (cache)
     * @return array<string, mixed>
     */
    private static function titre(int $membre, array $l, ?array $oeuvre): array
    {
        $ligne = ['statut' => (string) $l['statut'], 'passage' => (int) $l['passage'], 'fois' => (int) $l['fois']];
        $t = [
            'media' => (string) $l['media'],
            'tmdb' => (int) $l['tmdb_id'],
            'type' => (string) $l['type'],
            'filmAnime' => (bool) $l['film_anime'],
            'titre' => is_string($l['titre']) ? $l['titre'] : null,
            'oeuvre_id' => $l['oeuvre_id'] !== null ? (int) $l['oeuvre_id'] : null,
            'affiche' => is_string($l['affiche']) ? $l['affiche'] : null,
            'annee' => $l['annee'] !== null ? (int) $l['annee'] : null,
            'statut' => (string) $l['statut'],
            'libelle' => Suivi::libelle($ligne),
            'note' => $l['note'] !== null ? (int) $l['note'] : null,
            'ajoute_le' => (string) $l['ajoute_le'],
            'vus' => 0,
            'total' => 0,
            'reste' => 0,
            'suivant' => null,
        ];
        if ($oeuvre !== null) {
            $e = Suivi::etatSerie($membre, $oeuvre, false);
            $t['vus'] = (int) $e['vus'];
            $t['total'] = (int) $e['total'];
            $t['reste'] = $e['complet'] ? 0 : (int) $e['reste'];
            $t['suivant'] = $e['suivant'];
        }
        return $t;
    }

    /** @param array<string, mixed> $t @return array<string, mixed> */
    private static function relire(int $membre, array $t): array
    {
        try {
            $o = $t['media'] === 'film' ? Catalogue::film($t['tmdb']) : Catalogue::serie($t['tmdb']);
        } catch (SourceIndisponible $e) {
            error_log('Ma liste, fiche TMDB : ' . $e->getMessage());
            $o = null;
        }
        if ($o === null) {
            return $t;
        }
        $t['titre'] = (string) $o['titre'];
        $t['type'] = (string) $o['type'];
        $t['filmAnime'] = Catalogue::estFilmAnime($o);
        $t['oeuvre_id'] = (int) $o['id'];
        $t['affiche'] = is_string($o['affiche']) ? $o['affiche'] : null;
        $t['annee'] = $o['annee'] !== null ? (int) $o['annee'] : null;
        if ($t['media'] === 'serie') {
            $e = Suivi::etatSerie($membre, $o, false);
            $t['vus'] = (int) $e['vus'];
            $t['total'] = (int) $e['total'];
            $t['reste'] = $e['complet'] ? 0 : (int) $e['reste'];
            $t['suivant'] = $e['suivant'];
        }
        return $t;
    }

    /** Fiches de séries du cache avec leurs saisons, indexées par identifiant. @param list<int> $ids @return array<int, array<string, mixed>> */
    private static function series(array $ids): array
    {
        $sortie = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $lot) {
            $marques = implode(', ', array_fill(0, count($lot), '?'));
            foreach (Db::run("SELECT id, tmdb_id, type, titre, duree FROM oeuvres WHERE id IN ($marques)", $lot)->fetchAll() as $o) {
                $sortie[(int) $o['id']] = $o + ['saisons' => []];
            }
            foreach (Db::run("SELECT * FROM saisons WHERE oeuvre_id IN ($marques) ORDER BY numero", $lot)->fetchAll() as $s) {
                $sortie[(int) $s['oeuvre_id']]['saisons'][] = $s;
            }
        }
        return $sortie;
    }

    /** Tris proposés pour un statut : « Presque fini » seulement s'il reste quelque chose à voir. @return array<string, string> */
    public static function tris(string $statut): array
    {
        return in_array($statut, self::STATUTS_PRESQUE, true) ? self::TRIS : array_diff_key(self::TRIS, ['presque' => true]);
    }

    public static function triParDefaut(string $statut): string
    {
        return in_array($statut, self::STATUTS_PRESQUE, true) ? 'presque' : 'recent';
    }

    /** Clé de tri d'un titre : minuscules sans accents (« Élite » se range avec les E). */
    private static function cle(string $titre): string
    {
        return strtr(mb_strtolower($titre), [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ø' => 'o', 'œ' => 'oe',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n',
        ]);
    }
}
