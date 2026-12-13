<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Avis;

use App\Core\Db;
use App\Oeuvres\Catalogue;

/**
 * Top 10 d'un membre (F37) : quatre listes (films, séries, anime, mixte), dix titres au plus chacune, rangs 1 à 10 sans
 * trou, une phrase facultative par titre. Un titre entre seulement s'il est dans la liste du membre (suivis) et si son
 * genre convient (un anime ne va pas dans le top des séries ; tout va dans le mixte). Genre : celui du rangement
 * (Catalogue::rangement) ; un film d'animation japonaise va dans le top anime, plus dans celui des films.
 * Toutes les écritures portent le membre connecté : un titre est désigné par sa clé « media:tmdb_id » dans SA liste,
 * jamais par un identifiant de ligne. Un changement d'ordre réécrit la liste entière dans une transaction.
 * Qui voit un top : les mêmes règles que le profil (App\Social\Profils::peutVoir), vérifiées par le contrôleur.
 */
final class Top
{
    public const LISTES = ['film' => 'Films', 'serie' => 'Séries', 'anime' => 'Anime', 'mixte' => 'Mixte'];
    public const TAILLE = 10;
    public const PHRASE_MAX = 140;
    public const CLE = '/^(film|serie):[1-9][0-9]{0,9}$/';
    /** Écritures par heure et par compte (ajout, ordre, phrase, retrait). */
    public const ECRITURES_PAR_HEURE = 300;

    /**
     * Titres d'une liste, dans l'ordre, avec ce que le cache des fiches en dit (oeuvre null : fiche purgée du cache).
     * @return list<array{cle: string, media: string, tmdb_id: int, rang: int, phrase: ?string, oeuvre: ?array{id: int, type: string, filmAnime: bool, titre: string, affiche: ?string, annee: ?int}}>
     */
    public static function lire(int $membre, string $liste): array
    {
        if (!isset(self::LISTES[$liste])) {
            return [];
        }
        $lignes = Db::run('SELECT t.media, t.tmdb_id, t.rang, t.phrase, o.id, o.type, o.titre, o.affiche, o.annee, o.langue, o.genres FROM tops t'
            . ' LEFT JOIN oeuvres o ON o.media = t.media AND o.tmdb_id = t.tmdb_id WHERE t.membre_id = ? AND t.liste = ? ORDER BY t.rang', [$membre, $liste])->fetchAll();
        return array_map(static fn (array $l): array => [
            'cle' => $l['media'] . ':' . $l['tmdb_id'],
            'media' => (string) $l['media'],
            'tmdb_id' => (int) $l['tmdb_id'],
            'rang' => (int) $l['rang'],
            'phrase' => is_string($l['phrase']) ? $l['phrase'] : null,
            'oeuvre' => $l['id'] !== null ? [
                'id' => (int) $l['id'],
                'type' => (string) $l['type'],
                'filmAnime' => Catalogue::estFilmAnime($l),
                'titre' => (string) $l['titre'],
                'affiche' => is_string($l['affiche']) ? $l['affiche'] : null,
                'annee' => $l['annee'] !== null ? (int) $l['annee'] : null,
            ] : null,
        ], $lignes);
    }

    /** @return array<string, int> nombre de titres par liste, dans l'ordre de LISTES */
    public static function comptes(int $membre): array
    {
        $sortie = array_fill_keys(array_keys(self::LISTES), 0);
        foreach (Db::run('SELECT liste, COUNT(*) AS n FROM tops WHERE membre_id = ? GROUP BY liste', [$membre])->fetchAll() as $l) {
            if (isset($sortie[$l['liste']])) {
                $sortie[$l['liste']] = (int) $l['n'];
            }
        }
        return $sortie;
    }

    /** Liste montrée sans choix : la première qui a un titre (films, séries, anime, mixte), sinon films. @param array<string, int> $comptes */
    public static function parDefaut(array $comptes): string
    {
        foreach ($comptes as $liste => $n) {
            if ($n > 0) {
                return (string) $liste;
            }
        }
        return 'film';
    }

    /** Listes où ce genre d'œuvre (type de rangement, Catalogue::rangement) peut entrer. @return list<string> */
    public static function listesPour(string $type): array
    {
        return isset(self::LISTES[$type]) && $type !== 'mixte' ? [$type, 'mixte'] : [];
    }

    /** @return array<string, int> liste => rang du titre dans les listes du membre */
    public static function positions(int $membre, string $media, int $tmdb): array
    {
        $sortie = [];
        foreach (Db::run('SELECT liste, rang FROM tops WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb])->fetchAll() as $l) {
            $sortie[(string) $l['liste']] = (int) $l['rang'];
        }
        return $sortie;
    }

    /** @return array{etat: string, message: string} etat : ok, refuse */
    public static function ajouter(int $membre, string $liste, string $media, int $tmdb): array
    {
        if (!isset(self::LISTES[$liste]) || !in_array($media, ['film', 'serie'], true) || $tmdb < 1) {
            return ['etat' => 'refuse', 'message' => 'Demande invalide. Recharge la page et recommence.'];
        }
        if (Db::run('SELECT 1 FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb])->fetchColumn() === false) {
            return ['etat' => 'refuse', 'message' => 'Ajoute d\'abord ce titre à ta liste pour le mettre dans ton top.'];
        }
        $o = Db::run('SELECT media, type, langue, genres FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdb])->fetch();
        $type = $o ? Catalogue::rangement($o) : null;
        if (!is_string($type) || !in_array($liste, self::listesPour($type), true)) {
            return ['etat' => 'refuse', 'message' => 'Ce titre ne va pas dans ce top : choisis ' . (is_string($type) && isset(self::LISTES[$type]) ? 'le top ' . mb_strtolower(self::LISTES[$type]) . ' ou le mixte.' : 'un autre top.')];
        }
        if (self::trop($membre)) {
            return ['etat' => 'refuse', 'message' => Avis::TROP];
        }
        try {
            return Db::transaction(static function () use ($membre, $liste, $media, $tmdb): array {
                $titres = self::cles($membre, $liste);
                $nom = mb_strtolower(self::LISTES[$liste]);
                if (in_array($media . ':' . $tmdb, $titres, true)) {
                    return ['etat' => 'ok', 'message' => 'Déjà dans ton top ' . $nom . '.'];
                }
                if (count($titres) >= self::TAILLE) {
                    return ['etat' => 'refuse', 'message' => 'Ton top ' . $nom . ' a déjà dix titres : retires-en un d\'abord.'];
                }
                Db::run('INSERT INTO tops (membre_id, liste, rang, media, tmdb_id, cree_le) VALUES (?, ?, ?, ?, ?, ?)', [$membre, $liste, count($titres) + 1, $media, $tmdb, now()]);
                return ['etat' => 'ok', 'message' => 'Ajouté à ton top ' . $nom . ', en ' . (count($titres) + 1) . ($titres === [] ? 're' : 'e') . ' place.'];
            });
        } catch (\PDOException) {
            // Deux ajouts simultanés : les contraintes gardent une liste juste, l'un des deux est refusé.
            return ['etat' => 'refuse', 'message' => 'Ton top vient de changer. Recharge la page et recommence.'];
        }
    }

    /** Monter ou descendre d'une place. @return bool faux si le titre n'y est pas ou est déjà au bout */
    public static function deplacer(int $membre, string $liste, string $cle, string $sens): bool
    {
        if (!in_array($sens, ['haut', 'bas'], true)) {
            return false;
        }
        return self::modifier($membre, $liste, static function (array $lignes) use ($cle, $sens): ?array {
            $i = array_search($cle, array_column($lignes, 'cle'), true);
            $j = $i === false ? false : ($sens === 'haut' ? $i - 1 : $i + 1);
            if ($i === false || $j < 0 || $j >= count($lignes)) {
                return null;
            }
            [$lignes[$i], $lignes[$j]] = [$lignes[$j], $lignes[$i]];
            return $lignes;
        });
    }

    /**
     * Nouvel ordre complet (glisser-déposer) : exactement les titres de la liste, chacun une fois ; sinon refusé (une
     * liste changée ailleurs entre l'affichage et la pose).
     * @param list<string> $cles
     */
    public static function ordonner(int $membre, string $liste, array $cles): bool
    {
        return self::modifier($membre, $liste, static function (array $lignes) use ($cles): ?array {
            $parCle = array_column($lignes, null, 'cle');
            if (count($cles) !== count($parCle) || count(array_unique($cles)) !== count($cles) || array_diff($cles, array_keys($parCle)) !== []) {
                return null;
            }
            return array_map(static fn (string $c): array => $parCle[$c], $cles);
        });
    }

    /** @return array{etat: string, message: string} etat : ok, refuse, erreur (saisie rendue) */
    public static function phrase(int $membre, string $liste, string $cle, mixed $brut): array
    {
        $n = Avis::nettoyer($brut, self::PHRASE_MAX, true);
        if ($n['erreur'] !== null) {
            return ['etat' => 'erreur', 'message' => $n['erreur']];
        }
        if (!isset(self::LISTES[$liste]) || preg_match(self::CLE, $cle) !== 1) {
            return ['etat' => 'refuse', 'message' => 'Demande invalide. Recharge la page et recommence.'];
        }
        [$media, $tmdb] = explode(':', $cle);
        if (self::trop($membre)) {
            return ['etat' => 'refuse', 'message' => Avis::TROP];
        }
        $ok = Db::run('UPDATE tops SET phrase = ? WHERE membre_id = ? AND liste = ? AND media = ? AND tmdb_id = ?', [$n['texte'], $membre, $liste, $media, (int) $tmdb])->rowCount() === 1;
        if (!$ok) {
            return ['etat' => 'refuse', 'message' => 'Ce titre n\'est plus dans ton top. Recharge la page.'];
        }
        return ['etat' => 'ok', 'message' => $n['texte'] === null ? 'Phrase retirée.' : 'Phrase enregistrée.'];
    }

    /** @return bool faux si le titre n'y était pas */
    public static function retirer(int $membre, string $liste, string $cle): bool
    {
        return self::modifier($membre, $liste, static function (array $lignes) use ($cle): ?array {
            $reste = array_values(array_filter($lignes, static fn (array $l): bool => $l['cle'] !== $cle));
            return count($reste) === count($lignes) ? null : $reste;
        });
    }

    /** @return list<array{liste: string, rang: int, media: string, tmdb_id: int, phrase: ?string}> */
    public static function exporter(int $membre): array
    {
        return array_map(static fn (array $l): array => ['liste' => (string) $l['liste'], 'rang' => (int) $l['rang'], 'media' => (string) $l['media'], 'tmdb_id' => (int) $l['tmdb_id'], 'phrase' => $l['phrase']],
            Db::run('SELECT liste, rang, media, tmdb_id, phrase FROM tops WHERE membre_id = ? ORDER BY liste, rang', [$membre])->fetchAll());
    }

    // ---------------------------------------------------------------- outils

    /** @return list<string> clés de la liste, dans l'ordre */
    private static function cles(int $membre, string $liste): array
    {
        return array_map(static fn (array $l): string => $l['media'] . ':' . $l['tmdb_id'],
            Db::run('SELECT media, tmdb_id FROM tops WHERE membre_id = ? AND liste = ? ORDER BY rang', [$membre, $liste])->fetchAll());
    }

    /**
     * Lit la liste, applique $changer (null : rien à faire), réécrit tout dans l'ordre rendu, rangs 1 à n.
     * @param callable(list<array{cle: string, media: string, tmdb_id: int, phrase: ?string, cree_le: string}>): ?list<array{cle: string, media: string, tmdb_id: int, phrase: ?string, cree_le: string}> $changer
     */
    private static function modifier(int $membre, string $liste, callable $changer): bool
    {
        if (!isset(self::LISTES[$liste]) || self::trop($membre)) {
            return false;
        }
        return Db::transaction(static function () use ($membre, $liste, $changer): bool {
            $lignes = array_map(static fn (array $l): array => ['cle' => $l['media'] . ':' . $l['tmdb_id'], 'media' => (string) $l['media'], 'tmdb_id' => (int) $l['tmdb_id'],
                'phrase' => is_string($l['phrase']) ? $l['phrase'] : null, 'cree_le' => (string) $l['cree_le']],
                Db::run('SELECT media, tmdb_id, phrase, cree_le FROM tops WHERE membre_id = ? AND liste = ? ORDER BY rang', [$membre, $liste])->fetchAll());
            $nouvelles = $changer($lignes);
            if ($nouvelles === null) {
                return false;
            }
            Db::run('DELETE FROM tops WHERE membre_id = ? AND liste = ?', [$membre, $liste]);
            foreach (array_values($nouvelles) as $i => $l) {
                Db::run('INSERT INTO tops (membre_id, liste, rang, media, tmdb_id, phrase, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$membre, $liste, $i + 1, $l['media'], $l['tmdb_id'], $l['phrase'], $l['cree_le']]);
            }
            return true;
        });
    }

    private static function trop(int $membre): bool
    {
        return Avis::trop('top', $membre, self::ECRITURES_PAR_HEURE);
    }
}
