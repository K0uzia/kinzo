<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Listes;

use App\Core\Db;
use App\Membre\Profil;
use App\Oeuvres\Catalogue;
use App\Oeuvres\SourceIndisponible;
use App\Social\Amis;
use App\Social\Profils;
use App\Suivi\Suivi;

/**
 * Listes par genre (F14) : listes toutes faites, définies dans config/listes.php, titres lus chez TMDB (découverte :
 * type et genres de la liste, au moins votes_min votes, les mieux notés d'abord) et gardés en base comme les tendances.
 * Relue à la visite après listes.relire_jours ; après un échec, pas de nouvel essai avant listes.essai_minutes ; une
 * lecture réussie plus vieille que tmdb.conservation_jours n'est plus montrée (TMDB API Terms §1.C), purger() l'efface.
 *
 * Progression (cahier des charges, section 8) : chaque titre compte une seule fois, quel que soit le nombre de passages.
 * Un titre est vu quand son suivi est au statut Vu ou qu'il a au moins un passage terminé (film vu, série vue en entier).
 * Une série en cours ne compte pas encore. Rien n'est rangé par membre : tout se calcule depuis ses suivis.
 */
final class Listes
{
    public const TYPES = ['film', 'serie', 'anime'];
    /** Filtres de la page d'une liste : valeur de l'adresse (?filtre=) => libellé. */
    public const FILTRES = ['tous' => 'Tous', 'pas-vus' => 'Pas vus', 'vus' => 'Vus'];
    /** Paliers de progression marqués sur la barre, en pourcentage. */
    public const PALIERS = [25, 50, 100];
    private const SLUG = '/^[a-z0-9]+(-[a-z0-9]+)*$/';
    /** Une page de découverte de TMDB : 20 résultats. */
    private const PAR_PAGE_TMDB = 20;

    /** @var ?array<string, mixed> */
    private static ?array $reglages = null;

    /** @return array<string, mixed> config/listes.php (ou config('listes') si config/app.php l'inclut) */
    public static function reglages(): array
    {
        if (self::$reglages === null) {
            $r = config('listes');
            self::$reglages = is_array($r) ? $r : (array) require ROOT . '/config/listes.php';
        }
        return self::$reglages;
    }

    /** Réglages remplacés (tests). @param ?array<string, mixed> $reglages */
    public static function poserReglages(?array $reglages): void
    {
        self::$reglages = $reglages;
    }

    private static function entier(string $cle, int $defaut): int
    {
        $v = self::reglages()[$cle] ?? $defaut;
        return is_int($v) && $v > 0 ? $v : $defaut;
    }

    /**
     * Listes valides de la configuration, dans leur ordre ; une entrée mal formée est écartée (et journalisée).
     * @return array<string, array{slug: string, nom: string, phrase: string, type: string, genres: list<int>, sans_genres: list<int>, langue: ?string, taille: int, votes_min: int}>
     */
    public static function definitions(): array
    {
        $sortie = [];
        foreach ((array) (self::reglages()['listes'] ?? []) as $slug => $l) {
            $genres = is_array($l) ? array_values(array_filter((array) ($l['genres'] ?? []), static fn (mixed $g): bool => is_int($g) && $g > 0)) : [];
            $sans = is_array($l) ? ($l['sans_genres'] ?? []) : [];
            $ok = is_string($slug) && strlen($slug) <= 60 && preg_match(self::SLUG, $slug) === 1 && is_array($l)
                && is_string($l['nom'] ?? null) && $l['nom'] !== '' && is_string($l['phrase'] ?? null)
                && in_array($l['type'] ?? null, self::TYPES, true) && $genres !== []
                && is_int($l['taille'] ?? null) && $l['taille'] >= 1 && $l['taille'] <= 200
                && is_int($l['votes_min'] ?? null) && $l['votes_min'] >= 0
                && is_array($sans) && array_is_list($sans) && array_filter($sans, static fn (mixed $g): bool => !is_int($g) || $g < 1) === []
                && array_intersect($sans, $genres) === []
                && (!isset($l['langue']) || (is_string($l['langue']) && preg_match('/^[a-z]{2}$/', $l['langue']) === 1));
            if (!$ok) {
                error_log('Listes par genre : entrée « ' . (is_string($slug) ? $slug : '?') . ' » de config/listes.php ignorée (mal formée).');
                continue;
            }
            $sortie[$slug] = [
                'slug' => $slug, 'nom' => $l['nom'], 'phrase' => $l['phrase'], 'type' => $l['type'], 'genres' => $genres, 'sans_genres' => $sans,
                // Anime : toujours en japonais (règle de Kinzo en attendant AniList).
                'langue' => $l['type'] === 'anime' ? 'ja' : ($l['langue'] ?? null),
                'taille' => $l['taille'], 'votes_min' => $l['votes_min'],
            ];
        }
        return $sortie;
    }

    /**
     * Type écrit sur une liste : « Films », « Séries », « Anime », ou « Films · Anime » pour une liste de films d'animation
     * japonaise (genre Animation et japonais, Catalogue::estAnime), rangée comme ses titres ; son contenu ne change pas
     * (décision du 2026-12-13). @param array{type: string, genres: list<int>, langue: ?string} $def
     */
    public static function libelleType(array $def): string
    {
        $noms = ['film' => 'Films', 'serie' => 'Séries', 'anime' => 'Anime'];
        return ($noms[$def['type']] ?? 'Films') . ($def['type'] === 'film' && Catalogue::estAnime($def['genres'], $def['langue']) ? ' · Anime' : '');
    }

    /** @return ?array{slug: string, nom: string, phrase: string, type: string, genres: list<int>, sans_genres: list<int>, langue: ?string, taille: int, votes_min: int} */
    public static function definition(string $slug): ?array
    {
        return self::definitions()[$slug] ?? null;
    }

    // ---------------------------------------------------------------- titres

    /**
     * Titres d'une liste dans leur ordre (lignes du cache oeuvres, avec « rang »). Relus chez TMDB si la copie est trop
     * vieille ou absente ($relire = false : aucun appel, la copie en base seule). TMDB muet : la copie encore valide.
     * @return list<array<string, mixed>>
     */
    public static function titres(string $slug, bool $relire = true): array
    {
        $def = self::definition($slug);
        if ($def === null) {
            return [];
        }
        if ($relire && self::aRelire($slug)) {
            self::relire($def);
        }
        $lignes = Db::run('SELECT lt.rang, o.* FROM listes_titres lt JOIN oeuvres o ON o.id = lt.oeuvre_id'
            . ' JOIN listes_lectures l ON l.liste = lt.liste WHERE lt.liste = ? AND l.reussi_le >= ? ORDER BY lt.rang', [$slug, self::limiteConservation()])->fetchAll();
        return array_map(static fn (array $l): array => ['rang' => (int) $l['rang'], 'id' => (int) $l['id'], 'media' => (string) $l['media'], 'tmdb_id' => (int) $l['tmdb_id'],
            'type' => (string) $l['type'], 'titre' => (string) $l['titre'], 'titre_original' => $l['titre_original'], 'langue' => $l['langue'],
            'annee' => $l['annee'] !== null ? (int) $l['annee'] : null, 'affiche' => is_string($l['affiche']) ? $l['affiche'] : null,
            'film_anime' => Catalogue::estFilmAnime($l)], $lignes);
    }

    /** Vrai si la liste doit être relue chez TMDB : jamais lue, ou lue il y a plus de relire_jours, et aucun essai récent. */
    public static function aRelire(string $slug): bool
    {
        $etat = Db::run('SELECT essaye_le, reussi_le FROM listes_lectures WHERE liste = ?', [$slug])->fetch();
        if (!$etat) {
            return true;
        }
        $aJour = $etat['reussi_le'] !== null && $etat['reussi_le'] >= self::avant(86400 * self::entier('relire_jours', 30));
        $essaiRecent = $etat['essaye_le'] >= self::avant(60 * self::entier('essai_minutes', 60));
        return !$aJour && !$essaiRecent;
    }

    /**
     * Lecture chez TMDB : pages de découverte jusqu'à la taille voulue, sans les titres d'un genre exclu (sans_genres),
     * puis remplacement de la liste en une transaction. Les résultats d'un autre type sont écartés ici : jusqu'à quatre
     * fois les pages nécessaires (séries animées : plus de la moitié des résultats sont des anime, 8 pages pour 50
     * titres, mesuré le 2026-12-06). Échec : l'essai est noté, l'ancienne copie reste. Vrai si la lecture a réussi.
     * @param array{slug: string, type: string, genres: list<int>, sans_genres: list<int>, langue: ?string, taille: int, votes_min: int} $def
     */
    public static function relire(array $def): bool
    {
        $filtres = ['sort_by' => 'vote_average.desc', 'vote_count.gte' => $def['votes_min'], 'with_genres' => implode(',', $def['genres']),
            ($def['type'] === 'film' ? 'primary_release_date.lte' : 'first_air_date.lte') => self::sortiAvant()];
        if ($def['langue'] !== null) {
            $filtres['with_original_language'] = $def['langue'];
        }
        if ($def['sans_genres'] !== []) {
            $filtres['without_genres'] = implode('|', $def['sans_genres']); // | : un seul de ces genres suffit à écarter
        }
        $ids = [];
        $pages = (int) ceil($def['taille'] / self::PAR_PAGE_TMDB);
        $max = max($pages + 2, 4 * $pages);
        try {
            for ($page = 1; $page <= $max && count($ids) < $def['taille']; $page++) {
                $r = Catalogue::decouvrirListe($def['type'], $filtres + ['page' => $page]);
                foreach ($r['resultats'] as $o) {
                    if (count($ids) < $def['taille']) {
                        $ids[(int) $o['id']] = true; // un titre répété d'une page à l'autre ne compte qu'une fois
                    }
                }
                if ($page >= $r['pages']) {
                    break;
                }
            }
        } catch (SourceIndisponible $e) {
            error_log('Liste par genre « ' . $def['slug'] . ' » : ' . $e->getMessage());
            Db::transaction(static function () use ($def): void {
                $avant = Db::run('SELECT reussi_le FROM listes_lectures WHERE liste = ?', [$def['slug']])->fetchColumn();
                Db::run('DELETE FROM listes_lectures WHERE liste = ?', [$def['slug']]);
                Db::run('INSERT INTO listes_lectures (liste, essaye_le, reussi_le) VALUES (?, ?, ?)', [$def['slug'], now(), is_string($avant) ? $avant : null]);
            });
            return false;
        }
        Db::transaction(static function () use ($def, $ids): void {
            Db::run('DELETE FROM listes_titres WHERE liste = ?', [$def['slug']]);
            $rang = 0;
            foreach (array_keys($ids) as $id) {
                Db::run('INSERT INTO listes_titres (liste, rang, oeuvre_id) VALUES (?, ?, ?)', [$def['slug'], ++$rang, $id]);
            }
            Db::run('DELETE FROM listes_lectures WHERE liste = ?', [$def['slug']]);
            Db::run('INSERT INTO listes_lectures (liste, essaye_le, reussi_le) VALUES (?, ?, ?)', [$def['slug'], now(), now()]);
        });
        return true;
    }

    /**
     * Page /listes/ : toute liste sans copie à montrer est lue chez TMDB dès cet affichage (sinon sa carte n'aurait
     * aucune affiche tant que la liste n'a pas été ouverte), dans la limite de listes.lecture_max_secondes ; une liste
     * dont la copie est seulement à rafraîchir attend son tour, au plus listes.relectures_par_vue par affichage.
     * TMDB muet : plus aucune lecture pour cet affichage. Renvoie le nombre de listes lues avec succès.
     */
    public static function relirePourLaPage(): int
    {
        return self::relireSelon(self::entier('lecture_max_secondes', 15), self::entier('relectures_par_vue', 1));
    }

    /**
     * Listes sans copie à montrer lues d'abord (au moins une, puis tant que $secondes ne sont pas écoulées), puis au plus
     * $rafraichir listes dont la copie est seulement à rafraîchir. TMDB muet : on s'arrête. Nombre de listes lues.
     */
    private static function relireSelon(int $secondes, int $rafraichir): int
    {
        $aRelire = array_values(array_filter(self::definitions(), static fn (array $d): bool => self::aRelire($d['slug'])));
        $montrables = array_column(Db::run('SELECT liste FROM listes_lectures WHERE reussi_le >= ?', [self::limiteConservation()])->fetchAll(), 'liste');
        $sansCopie = static fn (array $d): bool => !in_array($d['slug'], $montrables, true);
        usort($aRelire, static fn (array $a, array $b): int => (int) !$sansCopie($a) <=> (int) !$sansCopie($b));
        $debut = microtime(true);
        $rafraichies = 0;
        $n = 0;
        foreach ($aRelire as $def) {
            if ($sansCopie($def)) {
                if ($n > 0 && microtime(true) - $debut >= $secondes) {
                    break;
                }
            } elseif (++$rafraichies > $rafraichir) {
                break;
            }
            if (!self::relire($def)) {
                break;
            }
            $n++;
        }
        return $n;
    }

    /**
     * Affiches de la mosaïque de chaque liste en base, dans l'ordre de la configuration : les premiers titres avec une
     * affiche, sans reprendre un titre déjà montré par une liste précédente (deux listes voisines ne se ressemblent pas) ;
     * une liste qui n'a plus assez de titres neufs complète avec les siens.
     * @return array<string, list<array<string, mixed>>>
     */
    public static function apercus(int $nombre = 4): array
    {
        $lignes = Db::run('SELECT lt.liste, lt.rang, o.id, o.type, o.affiche FROM listes_titres lt JOIN oeuvres o ON o.id = lt.oeuvre_id'
            . ' JOIN listes_lectures l ON l.liste = lt.liste WHERE l.reussi_le >= ? AND o.affiche IS NOT NULL ORDER BY lt.liste, lt.rang', [self::limiteConservation()])->fetchAll();
        $parListe = [];
        foreach ($lignes as $l) {
            $parListe[(string) $l['liste']][] = ['id' => (int) $l['id'], 'type' => (string) $l['type'], 'affiche' => (string) $l['affiche']];
        }
        $montres = [];
        $sortie = [];
        foreach (array_keys(self::definitions()) as $slug) {
            $titres = $parListe[$slug] ?? [];
            $neufs = array_values(array_filter($titres, static fn (array $t): bool => !isset($montres[$t['id']])));
            $choix = array_slice($neufs, 0, $nombre);
            foreach ($titres as $t) {
                if (count($choix) >= $nombre) {
                    break;
                }
                if (!in_array($t, $choix, true)) {
                    $choix[] = $t;
                }
            }
            foreach ($choix as $t) {
                $montres[$t['id']] = true;
            }
            if ($choix !== []) {
                $sortie[$slug] = $choix;
            }
        }
        return $sortie;
    }

    // ---------------------------------------------------------------- progression

    /** Vrai si la ligne de suivi dit « vu » pour une liste : statut Vu ou au moins un passage terminé. @param ?array<string, mixed> $ligne */
    public static function estVu(?array $ligne): bool
    {
        return $ligne !== null && ($ligne['statut'] === 'vu' || (int) $ligne['fois'] > 0);
    }

    /**
     * Progression du membre sur chaque liste en base : slug => [vus, total]. Seulement ses suivis.
     * @return array<string, array{vus: int, total: int}>
     */
    public static function progressions(int $membre): array
    {
        $lignes = Db::run('SELECT lt.liste, COUNT(*) AS total, SUM(CASE WHEN s.statut = ? OR s.fois > 0 THEN 1 ELSE 0 END) AS vus'
            . ' FROM listes_titres lt JOIN listes_lectures l ON l.liste = lt.liste JOIN oeuvres o ON o.id = lt.oeuvre_id'
            . ' LEFT JOIN suivis s ON s.membre_id = ? AND s.media = o.media AND s.tmdb_id = o.tmdb_id'
            . ' WHERE l.reussi_le >= ? GROUP BY lt.liste', ['vu', $membre, self::limiteConservation()])->fetchAll();
        $sortie = [];
        foreach ($lignes as $l) {
            $sortie[(string) $l['liste']] = ['vus' => (int) $l['vus'], 'total' => (int) $l['total']];
        }
        return $sortie;
    }

    /**
     * Nombre de titres vus d'une liste par membre (classement des amis, F15 : l'appelant choisit les membres qu'il a le
     * droit de comparer). Un membre sans titre vu vaut 0.
     * @param list<int> $membres
     * @return array<int, int> membre => titres vus
     */
    public static function vusParMembres(string $slug, array $membres): array
    {
        $membres = array_values(array_unique(array_filter($membres, static fn (mixed $m): bool => is_int($m) && $m > 0)));
        if ($membres === [] || self::definition($slug) === null) {
            return [];
        }
        $sortie = array_fill_keys($membres, 0);
        $lignes = Db::run('SELECT s.membre_id, COUNT(*) AS vus FROM listes_titres lt JOIN listes_lectures l ON l.liste = lt.liste'
            . ' JOIN oeuvres o ON o.id = lt.oeuvre_id JOIN suivis s ON s.media = o.media AND s.tmdb_id = o.tmdb_id'
            . ' WHERE lt.liste = ? AND l.reussi_le >= ? AND (s.statut = ? OR s.fois > 0) AND s.membre_id IN (' . implode(', ', array_fill(0, count($membres), '?')) . ')'
            . ' GROUP BY s.membre_id', [$slug, self::limiteConservation(), 'vu', ...$membres])->fetchAll();
        foreach ($lignes as $l) {
            $sortie[(int) $l['membre_id']] = (int) $l['vus'];
        }
        return $sortie;
    }

    /**
     * Classement des amis sur une liste (F15 ; la liste est celle d'un genre, c'est aussi le classement par genre) : le
     * membre et ceux de ses amis dont le profil lui est visible (Profils::peutVoir : un profil privé ou un blocage, dans
     * un sens ou dans l'autre, en sort ; un non-ami n'y entre jamais). Rangés par titres vus, puis par pseudo ; des
     * ex aequo partagent le même rang (1, 1, 3). Vide quand aucun ami n'y figure : la section est masquée.
     * @return list<array{rang: int, pseudo: string, avatar: string, vus: int, moi: bool}>
     */
    public static function classement(string $slug, int $membre): array
    {
        if (self::definition($slug) === null) {
            return [];
        }
        $amis = array_values(array_filter(Amis::liste($membre), static fn (array $a): bool => Profils::peutVoir($membre, $a['id'], $a['visibilite'])));
        if ($amis === []) {
            return [];
        }
        $moi = Db::run('SELECT pseudo, avatar FROM membres WHERE id = ?', [$membre])->fetch();
        if (!$moi) {
            return [];
        }
        $gens = [['id' => $membre, 'pseudo' => (string) $moi['pseudo'], 'avatar' => Profil::avatar($moi['avatar'] ?? null, $membre)], ...$amis];
        $vus = self::vusParMembres($slug, array_column($gens, 'id'));
        $lignes = array_map(static fn (array $g): array => ['pseudo' => $g['pseudo'], 'avatar' => $g['avatar'], 'vus' => $vus[$g['id']] ?? 0, 'moi' => $g['id'] === $membre], $gens);
        usort($lignes, static fn (array $a, array $b): int => [$b['vus'], $a['pseudo']] <=> [$a['vus'], $b['pseudo']]);
        $sortie = [];
        foreach ($lignes as $i => $l) {
            $rang = $i > 0 && $l['vus'] === $lignes[$i - 1]['vus'] ? $sortie[$i - 1]['rang'] : $i + 1;
            $sortie[] = ['rang' => $rang] + $l;
        }
        return $sortie;
    }

    /**
     * Suivi du membre pour chaque titre de la liste : « media:tmdb_id » => [vu, libelle, statut].
     * @param list<array<string, mixed>> $titres
     * @return array<string, array{vu: bool, libelle: string, statut: ?string}>
     */
    public static function etats(int $membre, array $titres): array
    {
        $lignes = Suivi::lignes($membre, $titres);
        $sortie = [];
        foreach ($titres as $t) {
            $cle = $t['media'] . ':' . $t['tmdb_id'];
            $l = $lignes[$cle] ?? null;
            $sortie[$cle] = ['vu' => self::estVu($l), 'libelle' => Suivi::libelle($l), 'statut' => $l['statut'] ?? null];
        }
        return $sortie;
    }

    /**
     * Part vue en pourcentage (arrondie vers le bas : 100 seulement quand tout est vu), dernier palier atteint, prochain
     * palier et titres qu'il reste à voir pour l'atteindre.
     * @return array{part: int, atteint: ?int, prochain: ?int, reste: int}
     */
    public static function palier(int $vus, int $total): array
    {
        $part = $total > 0 ? (int) floor(100 * min($vus, $total) / $total) : 0;
        $atteint = null;
        $prochain = null;
        foreach (self::PALIERS as $p) {
            if ($part >= $p) {
                $atteint = $p;
            } elseif ($prochain === null) {
                $prochain = $p;
            }
        }
        $reste = $prochain !== null ? max(0, (int) ceil($total * $prochain / 100) - $vus) : 0;
        return ['part' => $part, 'atteint' => $atteint, 'prochain' => $prochain, 'reste' => $reste];
    }

    // ---------------------------------------------------------------- tâche planifiée

    /**
     * Listes dont la dernière lecture réussie a plus de tmdb.conservation_jours, ou qui ne sont plus dans la
     * configuration : titres et lectures supprimés. Renvoie le nombre de lignes supprimées.
     */
    public static function purger(): int
    {
        $limite = self::limiteConservation();
        $connues = array_keys(self::definitions());
        $n = 0;
        foreach (Db::run('SELECT liste, reussi_le FROM listes_lectures')->fetchAll() as $l) {
            $slug = (string) $l['liste'];
            if (!in_array($slug, $connues, true) || $l['reussi_le'] === null || $l['reussi_le'] < $limite) {
                $n += Db::run('DELETE FROM listes_titres WHERE liste = ?', [$slug])->rowCount();
                if (!in_array($slug, $connues, true)) {
                    Db::run('DELETE FROM listes_lectures WHERE liste = ?', [$slug]);
                }
            }
        }
        // Titres sans lecture connue (lecture effacée à la main) : sans date, ils ne se gardent pas.
        return $n + Db::run('DELETE FROM listes_titres WHERE liste NOT IN (SELECT liste FROM listes_lectures)')->rowCount();
    }

    /**
     * Tâche planifiée : les listes sans copie à montrer lues (une installation neuve les a toutes dès le premier passage,
     * en 2 minutes au plus), puis une seule liste à rafraîchir, puis purge. Compte rendu court.
     */
    public static function entretenir(): string
    {
        return self::relireSelon(120, 1) . ' relue(s), ' . self::purger() . ' titre(s) purgé(s)';
    }

    /** Âge minimal d'un titre de liste, en années (listes.age_min_ans). */
    public static function ageMin(): int
    {
        $v = self::reglages()['age_min_ans'] ?? 2;
        return is_int($v) && $v >= 0 ? $v : 2;
    }

    /** Date de sortie la plus récente admise dans une liste (AAAA-MM-JJ). */
    public static function sortiAvant(): string
    {
        return date('Y-m-d', (int) strtotime('-' . self::ageMin() . ' years'));
    }

    private static function limiteConservation(): string
    {
        return self::avant(86400 * max(1, (int) config('tmdb.conservation_jours', 180)));
    }

    private static function avant(int $secondes): string
    {
        return date('Y-m-d H:i:s', time() - $secondes);
    }
}
