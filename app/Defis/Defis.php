<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Defis;

use App\Avis\Avis;
use App\Communaute\ListesPerso;
use App\Communaute\Moderation;
use App\Communaute\Objets;
use App\Core\Db;
use App\Listes\Listes;
use App\Membre\Profil;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Social\Amis;

/**
 * Défis (F24, décision du 2026-12-07) : un thème, une période, un objectif. Deux origines, une seule forme de défi :
 * - kinzo : calendrier de config/defis.php, un défi par mois revenu chaque année, adresse /defis/<slug>-<année>/ ;
 * - membre : défi créé par un membre (table defis), privé, entre amis ou public, montré ou non sur son profil, voté,
 *   mis en favori et signalé comme une liste perso (App\Communaute : Objets, Votes, Favoris, Moderation).
 * Un défi invisible répond exactement comme un défi qui n'existe pas (visible() : null, même 404).
 * Règle : mesure (titres, episodes, heures), objectif, type, genre, et une source facultative (Incontournable ou liste
 * perso) ; progression calculée depuis les visionnages datés (Progression), jamais saisie, à partir du jour où le membre
 * a rejoint le défi (rejointLe).
 * Forme commune d'un défi : origine, id (null pour kinzo), slug, adresse, nom, description, debut, fin (AAAA-MM-JJ, fin
 * comprise), mesure, objectif, type, genre, source, incontournable, liste_id, membre_id, pseudo, avatar,
 * profil_visibilite, visibilite (public pour kinzo), sur_profil, masque_le, masque_raison, maj_le.
 */
final class Defis
{
    public const MESURES = ['titres' => ['titre', 'titres'], 'episodes' => ['épisode', 'épisodes'], 'heures' => ['heure', 'heures']];
    public const TYPES = ['film' => ['film', 'films'], 'serie' => ['série', 'séries'], 'anime' => ['anime', 'anime']];
    public const VISIBILITES_LECTEUR = ['prive' => 'Défi privé', 'amis' => 'Défi entre amis', 'public' => 'Défi public'];
    public const NOM_MAX = 80;
    public const DESCRIPTION_MAX = 300;
    public const OBJECTIF_MAX = 1000;
    public const SLUG = '/^[a-z0-9]+(-[a-z0-9]+)*$/';
    public const INTROUVABLE = 'Ce défi n\'existe pas, ou il ne t\'est pas ouvert.';
    private const RANG_VISIBILITE = ['prive' => 0, 'amis' => 1, 'public' => 2];
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** @var ?array<int, array<string, mixed>> */
    private static ?array $calendrier = null;
    private static ?bool $actif = null;
    /**
     * Lectures d'idees() gardées le temps d'une requête (/defis/ en demande une par défi) : titres en cache d'un type avec
     * leurs genres simples (« o|type »), titres vus d'un membre (« v|id »). Vidées par oublierLectures() après une coche.
     * @var array<string, array<mixed>>
     */
    private static array $lectures = [];

    /** Vrai si la migration des défis est appliquée (sinon pages en 404, menu et badges absents). */
    public static function actif(): bool
    {
        if (self::$actif === null) {
            try {
                self::$actif = Db::run('SELECT 1 FROM schema_migrations WHERE name = ?', ['510_defis.sql'])->fetchColumn() !== false;
            } catch (\PDOException) {
                self::$actif = false;
            }
        }
        return self::$actif;
    }

    // ---------------------------------------------------------------- réglages

    /** @return mixed réglage de config/defis.php */
    public static function reglage(string $cle, mixed $defaut = null): mixed
    {
        return config('defis.' . $cle, $defaut);
    }

    private static function entier(string $cle, int $defaut): int
    {
        $v = self::reglage($cle, $defaut);
        return is_int($v) && $v > 0 ? $v : $defaut;
    }

    /** Remise à zéro (tests). */
    public static function oublier(): void
    {
        self::$calendrier = null;
        self::$actif = null;
        self::oublierLectures();
    }

    /** Lectures d'idees() oubliées (Progression::oublier : après une coche, rejoindre, quitter). */
    public static function oublierLectures(): void
    {
        self::$lectures = [];
    }

    /**
     * Calendrier valide : mois (1 à 12) => définition ; une entrée mal formée est écartée et journalisée.
     * @return array<int, array{slug: string, nom: string, phrase: string, mesure: string, objectif: int, type: ?string, genre: ?string, incontournable: ?string}>
     */
    public static function calendrier(): array
    {
        if (self::$calendrier !== null) {
            return self::$calendrier;
        }
        self::$calendrier = [];
        foreach ((array) self::reglage('calendrier', []) as $mois => $d) {
            $ok = is_int($mois) && $mois >= 1 && $mois <= 12 && is_array($d)
                && is_string($d['slug'] ?? null) && strlen($d['slug']) <= 60 && preg_match(self::SLUG, $d['slug']) === 1 && preg_match('/-\d{4}$/', $d['slug']) !== 1
                && is_string($d['nom'] ?? null) && $d['nom'] !== '' && is_string($d['phrase'] ?? null)
                && isset(self::MESURES[$d['mesure'] ?? '']) && is_int($d['objectif'] ?? null) && $d['objectif'] >= 1 && $d['objectif'] <= self::OBJECTIF_MAX
                && (!isset($d['type']) || isset(self::TYPES[$d['type']]))
                && (!isset($d['genre']) || isset(((array) config('tmdb.genres_filtre', []))[$d['genre']]))
                && (!isset($d['incontournable']) || Listes::definition((string) $d['incontournable']) !== null)
                && !(($d['mesure'] ?? '') === 'episodes' && ($d['type'] ?? null) === 'film');
            $slugs = array_column(self::$calendrier, 'slug');
            if (!$ok || in_array($d['slug'], $slugs, true)) {
                error_log('Défis : mois « ' . (is_scalar($mois) ? (string) $mois : '?') . ' » de config/defis.php ignoré (mal formé).');
                continue;
            }
            self::$calendrier[$mois] = [
                'slug' => $d['slug'], 'nom' => $d['nom'], 'phrase' => $d['phrase'], 'mesure' => $d['mesure'], 'objectif' => $d['objectif'],
                'type' => $d['type'] ?? null, 'genre' => $d['genre'] ?? null, 'incontournable' => $d['incontournable'] ?? null,
            ];
        }
        ksort(self::$calendrier);
        return self::$calendrier;
    }

    // ---------------------------------------------------------------- défis de Kinzo

    /** Défi de Kinzo de ce mois, null si le mois n'a pas de défi. @return ?array<string, mixed> */
    public static function kinzoDuMois(int $annee, int $mois): ?array
    {
        $d = self::calendrier()[$mois] ?? null;
        if ($d === null) {
            return null;
        }
        $debut = sprintf('%04d-%02d-01', $annee, $mois);
        return [
            'origine' => 'kinzo', 'id' => null, 'slug' => $d['slug'] . '-' . $annee, 'adresse' => '/defis/' . $d['slug'] . '-' . $annee . '/',
            'nom' => $d['nom'], 'description' => $d['phrase'], 'debut' => $debut, 'fin' => date('Y-m-t', (int) strtotime($debut . ' 12:00:00')),
            'mesure' => $d['mesure'], 'objectif' => $d['objectif'], 'type' => $d['type'], 'genre' => $d['genre'],
            'source' => $d['incontournable'] !== null ? 'incontournable' : 'genre', 'incontournable' => $d['incontournable'], 'liste_id' => null,
            'membre_id' => null, 'pseudo' => null, 'avatar' => null, 'profil_visibilite' => null, 'visibilite' => 'public', 'sur_profil' => false,
            'masque_le' => null, 'masque_raison' => null, 'maj_le' => null, 'mois' => $mois, 'annee' => $annee,
        ];
    }

    /** Défi de Kinzo d'après son adresse (« octobre-horreur-2027 »), des années ouvertes seulement. @return ?array<string, mixed> */
    public static function kinzo(string $slug): ?array
    {
        if (strlen($slug) > 70 || preg_match('/^([a-z0-9]+(?:-[a-z0-9]+)*)-(\d{4})$/', $slug, $m) !== 1) {
            return null;
        }
        $annee = (int) $m[2];
        $premier = (int) self::reglage('premiere_annee', 2026);
        if ($annee < $premier || $annee > (int) date('Y') + 1) {
            return null;
        }
        foreach (self::calendrier() as $mois => $d) {
            if ($d['slug'] === $m[1]) {
                return self::kinzoDuMois($annee, $mois);
            }
        }
        return null;
    }

    /** Mois du calendrier à partir du mois en cours (config mois_montres). @return list<array<string, mixed>> */
    public static function prochains(): array
    {
        $sortie = [];
        $annee = (int) date('Y');
        $mois = (int) date('n');
        for ($i = 0; $i < self::entier('mois_montres', 12); $i++) {
            $d = self::kinzoDuMois($annee, $mois);
            if ($d !== null) {
                $sortie[] = $d;
            }
            if (++$mois > 12) {
                $mois = 1;
                $annee++;
            }
        }
        return $sortie;
    }

    // ---------------------------------------------------------------- défis des membres : lecture

    private const CHAMPS = 'SELECT d.*, m.pseudo, m.avatar, m.visibilite AS profil_visibilite FROM defis d JOIN membres m ON m.id = d.membre_id';

    /** @return ?array<string, mixed> défi d'un membre par son identifiant, sans contrôle d'accès */
    public static function parId(int $id): ?array
    {
        $d = Db::run(self::CHAMPS . ' WHERE d.id = ? AND m.confirme_le IS NOT NULL', [$id])->fetch();
        return $d ? self::ligne($d) : null;
    }

    /** @return ?array<string, mixed> défi (de Kinzo ou d'un membre) de cette adresse que $lecteur peut voir, sinon null */
    public static function visible(int $lecteur, string $slug): ?array
    {
        if (strlen($slug) > 70 || preg_match(self::SLUG, $slug) !== 1) {
            return null;
        }
        $k = self::kinzo($slug);
        if ($k !== null) {
            return $k;
        }
        $d = Db::run(self::CHAMPS . ' WHERE d.slug = ? AND m.confirme_le IS NOT NULL', [$slug])->fetch();
        if (!$d) {
            return null;
        }
        $d = self::ligne($d);
        return self::peutVoir($lecteur, $d) ? $d : null;
    }

    /** @param array<string, mixed> $d */
    public static function peutVoir(int $lecteur, array $d): bool
    {
        if ($d['origine'] === 'kinzo' || $lecteur === $d['membre_id']) {
            return true;
        }
        if ($d['masque_le'] !== null) {
            return $d['visibilite'] === 'public' && Moderation::estAdmin($lecteur);
        }
        if (Amis::bloque($lecteur, (int) $d['membre_id'])) {
            return false;
        }
        return match ($d['visibilite']) {
            'public' => true,
            'amis' => Amis::sontAmis($lecteur, (int) $d['membre_id']),
            default => false,
        };
    }

    /** Description pour les favoris, votes et signalements (Objets, sorte « defi »). @return ?array<string, mixed> */
    public static function decrire(int $id, int $lecteur): ?array
    {
        $d = self::parId($id);
        if ($d === null || !self::peutVoir($lecteur, $d)) {
            return null;
        }
        return [
            'sorte' => 'defi', 'id' => $d['id'], 'nom' => $d['nom'], 'type' => 'defi', 'adresse' => $d['adresse'],
            'auteur' => $d['membre_id'], 'auteur_pseudo' => $d['pseudo'], 'public' => $d['visibilite'] === 'public', 'masque' => $d['masque_le'] !== null,
            'raison' => $d['masque_raison'], 'texte' => $d['description'], 'defi' => $d,
        ];
    }

    /**
     * Défis de $proprietaire que $lecteur peut voir, les plus récemment modifiés d'abord. Pour un autre que l'auteur :
     * seulement ceux montrés sur le profil.
     * @return list<array<string, mixed>>
     */
    public static function duMembre(int $proprietaire, int $lecteur): array
    {
        $sortie = [];
        foreach (Db::run(self::CHAMPS . ' WHERE d.membre_id = ? AND m.confirme_le IS NOT NULL ORDER BY d.maj_le DESC, d.id DESC', [$proprietaire])->fetchAll() as $l) {
            $d = self::ligne($l);
            if ($lecteur === $proprietaire || ($d['sur_profil'] && self::peutVoir($lecteur, $d))) {
                $sortie[] = $d;
            }
        }
        return $sortie;
    }

    /**
     * Défis publics des membres, non masqués, pas encore finis, sans blocage entre l'auteur et le lecteur ; classés par
     * score des votes, puis le plus récent. @return list<array<string, mixed>> chacun avec son score
     */
    public static function publics(int $lecteur, int $nombre): array
    {
        $lignes = Db::run(str_replace(' FROM defis d', ', COALESCE(v.score, 0) AS score FROM defis d', self::CHAMPS) . ' LEFT JOIN (SELECT objet_id, SUM(valeur) AS score FROM votes WHERE sorte = ? GROUP BY objet_id) v ON v.objet_id = d.id'
            . ' WHERE m.confirme_le IS NOT NULL AND d.visibilite = ? AND d.masque_le IS NULL AND d.fin >= ?'
            . ' AND NOT EXISTS (SELECT 1 FROM blocages b WHERE (b.membre_id = ? AND b.bloque_id = d.membre_id) OR (b.membre_id = d.membre_id AND b.bloque_id = ?))'
            . ' ORDER BY COALESCE(v.score, 0) DESC, d.cree_le DESC, d.id DESC LIMIT ' . max(1, $nombre), ['defi', 'public', date('Y-m-d'), $lecteur, $lecteur])->fetchAll();
        return array_map(static fn (array $l): array => self::ligne($l) + ['score' => (int) ($l['score'] ?? 0)], $lignes);
    }

    // ---------------------------------------------------------------- participations

    /** Vrai si $membre a rejoint ce défi. @param array<string, mixed> $d */
    public static function participe(int $membre, array $d): bool
    {
        return $d['origine'] === 'kinzo'
            ? Db::run('SELECT 1 FROM defis_participations WHERE membre_id = ? AND kinzo = ?', [$membre, $d['slug']])->fetchColumn() !== false
            : Db::run('SELECT 1 FROM defis_participations WHERE membre_id = ? AND defi_id = ?', [$membre, $d['id']])->fetchColumn() !== false;
    }

    /**
     * Jour (AAAA-MM-JJ, heure de Paris) à partir duquel les visionnages de $membre comptent pour ce défi (décision du
     * 2026-12-08) : le jour où il l'a rejoint, le jour du lancement pour l'auteur d'un défi de membre ; null s'il n'y
     * participe pas. Le premier jour du défi reste la borne basse (Progression).
     * @param array<string, mixed> $d
     */
    public static function rejointLe(int $membre, array $d): ?string
    {
        $le = $d['origine'] === 'kinzo'
            ? Db::run('SELECT rejoint_le FROM defis_participations WHERE membre_id = ? AND kinzo = ?', [$membre, $d['slug']])->fetchColumn()
            : Db::run('SELECT rejoint_le FROM defis_participations WHERE membre_id = ? AND defi_id = ?', [$membre, $d['id']])->fetchColumn();
        if (!is_string($le)) {
            return null;
        }
        if ($d['origine'] === 'membre' && $d['membre_id'] === $membre && is_string($d['cree_le'] ?? null)) {
            $le = $d['cree_le'];
        }
        return substr($le, 0, 10);
    }

    /**
     * Rejoindre : défi visible (l'appelant l'a lu par visible()), pas fini, pas masqué. Deux envois : une seule ligne.
     * @param array<string, mixed> $d @return array{etat: string, message: string}
     */
    public static function rejoindre(int $membre, array $d): array
    {
        if ($d['masque_le'] !== null) {
            return ['etat' => 'refuse', 'message' => 'Ce défi est masqué par la modération : on ne peut plus le rejoindre.'];
        }
        if (self::etat($d) === 'fini') {
            return ['etat' => 'refuse', 'message' => 'Ce défi est fini. Il en revient un autre bientôt.'];
        }
        if (self::participe($membre, $d)) {
            return ['etat' => 'ok', 'message' => 'Tu fais déjà partie de ce défi.'];
        }
        try {
            Db::insert('INSERT INTO defis_participations (membre_id, defi_id, kinzo, rejoint_le) VALUES (?, ?, ?, ?)',
                [$membre, $d['origine'] === 'kinzo' ? null : $d['id'], $d['origine'] === 'kinzo' ? $d['slug'] : null, now()]);
        } catch (\PDOException) {
            // Deux envois simultanés : la contrainte d'unicité a gardé le premier.
        }
        Progression::oublier();
        return ['etat' => 'ok', 'message' => self::etat($d) === 'a_venir' ? 'C\'est noté : tu es dans le défi. Il commence le ' . self::jour($d['debut']) . '.' : 'Tu es dans le défi : ce que tu coches à partir d\'aujourd\'hui compte.'];
    }

    /** Quitter : la participation part, les badges gagnés restent (rejoint à nouveau, un membre autre que l'auteur repart du jour de son retour). @param array<string, mixed> $d */
    public static function quitter(int $membre, array $d): bool
    {
        $n = ($d['origine'] === 'kinzo'
            ? Db::run('DELETE FROM defis_participations WHERE membre_id = ? AND kinzo = ?', [$membre, $d['slug']])
            : Db::run('DELETE FROM defis_participations WHERE membre_id = ? AND defi_id = ?', [$membre, $d['id']]))->rowCount();
        Progression::oublier();
        return $n === 1;
    }

    /**
     * Défis rejoints par $membre qu'il voit encore : en cours et à venir d'abord (le plus proche de sa fin en tête), puis
     * les finis, du plus récent au plus ancien. @return list<array<string, mixed>>
     */
    public static function rejoints(int $membre): array
    {
        $sortie = [];
        foreach (Db::run('SELECT defi_id, kinzo FROM defis_participations WHERE membre_id = ? ORDER BY rejoint_le DESC, id DESC', [$membre])->fetchAll() as $p) {
            $d = $p['kinzo'] !== null ? self::kinzo((string) $p['kinzo']) : self::parId((int) $p['defi_id']);
            if ($d !== null && self::peutVoir($membre, $d)) {
                $sortie[] = $d;
            }
        }
        usort($sortie, static function (array $a, array $b): int {
            $fa = self::etat($a) === 'fini';
            $fb = self::etat($b) === 'fini';
            return $fa !== $fb ? ($fa ? 1 : -1) : ($fa ? strcmp($b['fin'], $a['fin']) : strcmp($a['fin'], $b['fin']));
        });
        return $sortie;
    }

    /**
     * Membres du classement d'un défi (F24, P9) : $membre et ceux de ses amis au profil visible (Profils::peutVoir) qui
     * l'ont rejoint ; jamais un non-ami. @param array<string, mixed> $d @return list<array{id: int, pseudo: string, avatar: string, moi: bool}>
     */
    public static function participants(int $membre, array $d): array
    {
        $amis = array_values(array_filter(Amis::liste($membre), static fn (array $a): bool => \App\Social\Profils::peutVoir($membre, $a['id'], $a['visibilite'])));
        $moi = Db::run('SELECT pseudo, avatar FROM membres WHERE id = ?', [$membre])->fetch();
        $gens = [...($moi ? [['id' => $membre, 'pseudo' => (string) $moi['pseudo'], 'avatar' => Profil::avatar($moi['avatar'] ?? null, $membre)]] : []), ...$amis];
        $sortie = [];
        foreach ($gens as $g) {
            if (self::participe((int) $g['id'], $d) && ($g['id'] === $membre || self::peutVoir((int) $g['id'], $d))) {
                $sortie[] = ['id' => (int) $g['id'], 'pseudo' => (string) $g['pseudo'], 'avatar' => (string) $g['avatar'], 'moi' => $g['id'] === $membre];
            }
        }
        return $sortie;
    }

    /**
     * Idées de titres pour un défi, absents du suivi de $membre (ni vus, ni commencés, ni à voir) : titres de sa source
     * (Incontournable, liste perso visible), sinon titres du type et du genre déjà en cache (fiches lues chez TMDB), les
     * plus votés sur TMDB d'abord. Rien n'est inventé : pas de cache, pas d'idée. @param array<string, mixed> $d
     * @return list<array{id: int, media: string, tmdb_id: int, type: string, titre: string, affiche: ?string, annee: ?int, langue: ?string}>
     */
    public static function idees(array $d, int $membre, int $nombre): array
    {
        $titres = [];
        if ($d['source'] === 'incontournable' && Listes::definition((string) $d['incontournable']) !== null) {
            $titres = Listes::titres((string) $d['incontournable'], false);
        } elseif ($d['source'] === 'liste' && $d['liste_id'] !== null) {
            $l = ListesPerso::parId((int) $d['liste_id']);
            if ($l !== null && ListesPerso::peutVoir($membre, $l)) {
                $titres = array_values(array_filter(array_column(ListesPerso::titres($l['id']), 'oeuvre')));
            }
        } elseif ($d['source'] === 'genre') {
            $genre = $d['genre'] !== null ? (string) (((array) config('tmdb.genres_filtre', []))[$d['genre']][0] ?? '') : null;
            $cle = 'o|' . ($d['type'] ?? '');
            if (!isset(self::$lectures[$cle])) {
                self::$lectures[$cle] = [];
                // Type du rangement (Catalogue::rangement) : un film d'animation japonaise parmi les anime, pas parmi les films.
                $filmAnime = Catalogue::sqlFilmAnime('');
                $parType = match ($d['type']) {
                    'film' => " AND type = 'film' AND NOT " . $filmAnime,
                    'serie' => " AND type = 'serie'",
                    'anime' => " AND (type = 'anime' OR " . $filmAnime . ')',
                    default => '',
                };
                $lignes = Db::run('SELECT id, media, tmdb_id, type, titre, affiche, annee, langue, genres FROM oeuvres WHERE affiche IS NOT NULL'
                    . $parType . ' ORDER BY COALESCE(votes_tmdb, 0) DESC, id LIMIT 400')->fetchAll();
                foreach ($lignes as $l) {
                    $noms = is_string($l['genres']) ? json_decode($l['genres'], true) : null;
                    self::$lectures[$cle][] = [
                        'titre' => ['id' => (int) $l['id'], 'media' => (string) $l['media'], 'tmdb_id' => (int) $l['tmdb_id'], 'type' => (string) $l['type'], 'titre' => (string) $l['titre'],
                            'affiche' => (string) $l['affiche'], 'annee' => $l['annee'] !== null ? (int) $l['annee'] : null, 'langue' => $l['langue'],
                            'film_anime' => Catalogue::estFilmAnime($l)],
                        'genres' => is_array($noms) ? Format::genres(array_values(array_filter($noms, 'is_string'))) : null,
                    ];
                }
            }
            foreach (self::$lectures[$cle] as $l) {
                if ($genre === null || ($l['genres'] !== null && in_array($genre, $l['genres'], true))) {
                    $titres[] = $l['titre'];
                }
            }
        }
        $titres = array_values(array_filter($titres, static fn (array $t): bool => self::dansType($d, Catalogue::rangement($t))));
        if ($titres === []) {
            return [];
        }
        // Un visionnage sans ligne de suivi (import ancien) compte aussi comme vu.
        if (!isset(self::$lectures['v|' . $membre])) {
            self::$lectures['v|' . $membre] = [];
            foreach (Db::run('SELECT DISTINCT media, tmdb_id FROM visionnages WHERE membre_id = ?', [$membre])->fetchAll() as $v) {
                self::$lectures['v|' . $membre][$v['media'] . ':' . $v['tmdb_id']] = true;
            }
        }
        $vus = self::$lectures['v|' . $membre];
        $titres = array_values(array_filter($titres, static fn (array $t): bool => !isset($vus[$t['media'] . ':' . $t['tmdb_id']])));
        $sortie = [];
        // Suivi lu par paquets, dans l'ordre : les premiers titres suffisent presque toujours (jusqu'à 400 sinon).
        foreach (array_chunk($titres, max(16, 2 * $nombre)) as $paquet) {
            $etats = ListesPerso::etats($membre, $paquet);
            foreach ($paquet as $t) {
                // Ni vu ni commencé : une idée est un titre que le membre n'a pas encore dans sa liste.
                if (($etats[$t['media'] . ':' . $t['tmdb_id']]['statut'] ?? null) === null) {
                    $sortie[] = ['id' => (int) $t['id'], 'media' => (string) $t['media'], 'tmdb_id' => (int) $t['tmdb_id'], 'type' => (string) $t['type'], 'titre' => (string) $t['titre'],
                        'affiche' => is_string($t['affiche'] ?? null) ? $t['affiche'] : null, 'annee' => isset($t['annee']) ? (int) $t['annee'] : null, 'langue' => $t['langue'] ?? null];
                    if (count($sortie) >= $nombre) {
                        return $sortie;
                    }
                }
            }
        }
        return $sortie;
    }

    /**
     * Quatre affiches d'un défi, les mêmes sur /defis/ et sur sa page : des idées prises après celles que la page montre
     * déjà (six idées, ou les 24 premiers titres à cocher d'une liste), sinon les premières idées, sinon les titres comptés.
     * Chaque affiche mène à la fiche de son titre (décision du 2026-12-08) : nom et adresse fournis.
     * @param array<string, mixed> $d @return list<array{id: int, type: string, tmdb_id: int, titre: string, langue: ?string, affiche: ?string}>
     */
    public static function apercu(array $d, int $membre, int $nombre = 4): array
    {
        $decalage = $d['source'] === 'genre' ? 6 : 24;
        $idees = array_values(array_filter(self::idees($d, $membre, $decalage + $nombre), static fn (array $t): bool => $t['affiche'] !== null));
        $choix = count($idees) >= $decalage + $nombre ? array_slice($idees, $decalage, $nombre) : array_slice($idees, 0, $nombre);
        $sortie = array_map(static fn (array $t): array => ['id' => $t['id'], 'type' => $t['type'], 'tmdb_id' => $t['tmdb_id'], 'titre' => $t['titre'], 'langue' => $t['langue'], 'affiche' => $t['affiche']], $choix);
        if (count($sortie) < $nombre && self::participe($membre, $d)) {
            foreach (Progression::calculer($membre, $d)['titres'] as $t) {
                if ($t['oeuvre'] !== null && $t['oeuvre']['affiche'] !== null && count($sortie) < $nombre) {
                    $sortie[] = ['id' => $t['oeuvre']['id'], 'type' => $t['oeuvre']['type'], 'tmdb_id' => (int) $t['tmdb_id'], 'titre' => $t['oeuvre']['titre'], 'langue' => $t['oeuvre']['langue'], 'affiche' => $t['oeuvre']['affiche']];
                }
            }
        }
        return $sortie;
    }

    // ---------------------------------------------------------------- défis des membres : écriture

    /**
     * Saisie d'un défi en liste blanche. $complet : création (règle et période) ; sinon nom, description, visibilité et
     * case du profil seulement (la règle d'un défi ne change plus une fois lancé). La visibilité d'un défi tiré d'une liste
     * perso ne dépasse pas celle de la liste.
     * @param array<string, mixed> $saisie @param ?array<string, mixed> $existant
     * @return array{valeurs: array<string, mixed>, erreurs: array<string, string>}
     */
    public static function valider(int $membre, array $saisie, bool $complet, ?array $existant = null): array
    {
        $erreurs = [];
        $nom = Avis::nettoyer($saisie['nom'] ?? '', self::NOM_MAX, true);
        if ($nom['erreur'] !== null) {
            $erreurs['nom'] = $nom['erreur'];
        } elseif ($nom['texte'] === null) {
            $erreurs['nom'] = 'Donne un nom à ton défi.';
        }
        $description = Avis::nettoyer($saisie['description'] ?? '', self::DESCRIPTION_MAX, false);
        if ($description['erreur'] !== null) {
            $erreurs['description'] = $description['erreur'];
        }
        $visibilite = $saisie['visibilite'] ?? 'prive';
        if (!is_string($visibilite) || !isset(ListesPerso::VISIBILITES[$visibilite])) {
            $erreurs['visibilite'] = 'Choisis qui voit ton défi.';
            $visibilite = 'prive';
        }
        $v = ['nom' => (string) ($nom['texte'] ?? ''), 'description' => $description['texte'], 'visibilite' => $visibilite, 'sur_profil' => ($saisie['sur_profil'] ?? '') === '1' ? 1 : 0];
        $listeId = $existant['liste_id'] ?? null;
        if ($complet) {
            $aujourdhui = date('Y-m-d');
            $debut = self::dateSaisie($saisie['debut'] ?? null);
            $fin = self::dateSaisie($saisie['fin'] ?? null);
            if ($debut === null) {
                $erreurs['debut'] = 'Choisis le premier jour du défi.';
            } elseif ($debut < $aujourdhui) {
                $erreurs['debut'] = 'Le défi commence aujourd\'hui au plus tôt.';
            } elseif ($debut > date('Y-m-d', strtotime('+' . self::entier('debut_max_jours', 366) . ' days'))) {
                $erreurs['debut'] = 'Le défi commence dans un an au plus tard.';
            }
            if ($fin === null) {
                $erreurs['fin'] = 'Choisis le dernier jour du défi.';
            } elseif ($debut !== null && $fin < $debut) {
                $erreurs['fin'] = 'Le dernier jour vient après le premier.';
            } elseif ($debut !== null && (strtotime($fin) - strtotime($debut)) / 86400 + 1 > self::entier('duree_max_jours', 366)) {
                $erreurs['fin'] = 'Un défi dure ' . self::entier('duree_max_jours', 366) . ' jours au plus.';
            }
            $mesure = $saisie['mesure'] ?? 'titres';
            if (!is_string($mesure) || !isset(self::MESURES[$mesure])) {
                $erreurs['mesure'] = 'Choisis ce qui se compte.';
                $mesure = 'titres';
            }
            $objectif = $saisie['objectif'] ?? '';
            if (!is_string($objectif) || preg_match('/^[1-9][0-9]{0,3}$/', trim($objectif)) !== 1 || (int) $objectif > self::OBJECTIF_MAX) {
                $erreurs['objectif'] = 'Un nombre entier de 1 à ' . self::OBJECTIF_MAX . '.';
            }
            $type = $saisie['type'] ?? '';
            if (!is_string($type) || ($type !== '' && !isset(self::TYPES[$type]))) {
                $erreurs['type'] = 'Choisis un type de la liste.';
                $type = '';
            }
            $genre = $saisie['genre'] ?? '';
            if (!is_string($genre) || ($genre !== '' && !isset(((array) config('tmdb.genres_filtre', []))[$genre]))) {
                $erreurs['genre'] = 'Choisis un genre de la liste.';
                $genre = '';
            }
            $base = $saisie['base'] ?? '';
            $source = 'genre';
            $incontournable = null;
            $listeId = null;
            if (is_string($base) && str_starts_with($base, 'inc:') && Listes::definition(substr($base, 4)) !== null) {
                $source = 'incontournable';
                $incontournable = substr($base, 4);
            } elseif (is_string($base) && preg_match('/^liste:([1-9][0-9]{0,9})$/', $base, $m) === 1) {
                $l = ListesPerso::parId((int) $m[1]);
                if ($l === null || $l['membre_id'] !== $membre) {
                    $erreurs['base'] = 'Choisis une de tes listes.';
                } else {
                    $source = 'liste';
                    $listeId = $l['id'];
                }
            } elseif ($base !== '') {
                $erreurs['base'] = 'Choisis une base de la liste.';
            }
            $typeListe = $incontournable !== null ? (string) (Listes::definition($incontournable)['type'] ?? '') : '';
            if ($mesure === 'episodes' && ($type === 'film' || $typeListe === 'film') && !isset($erreurs['mesure'])) {
                $erreurs['mesure'] = 'Un film n\'a pas d\'épisodes : compte des titres ou des heures.';
            }
            $v += ['debut' => $debut, 'fin' => $fin, 'mesure' => $mesure, 'objectif' => (int) $objectif, 'type' => $type !== '' ? $type : null,
                'genre' => $genre !== '' ? $genre : null, 'source' => $source, 'incontournable' => $incontournable, 'liste_id' => $listeId];
        }
        if ($listeId !== null && !isset($erreurs['visibilite'])) {
            $l = ListesPerso::parId((int) $listeId);
            if ($l !== null && self::RANG_VISIBILITE[$visibilite] > self::RANG_VISIBILITE[$l['visibilite']]) {
                $erreurs['visibilite'] = 'Ta liste « ' . $l['nom'] . ' » est moins ouverte : ton défi ne peut pas être vu par plus de monde qu\'elle.';
            }
        }
        return ['valeurs' => $v, 'erreurs' => $erreurs];
    }

    /**
     * Nouveau défi. Plafonds : defis_max par compte, creations_par_heure.
     * @param array<string, mixed> $saisie @return array{etat: string, message: string, erreurs: array<string, string>, defi: ?array<string, mixed>}
     */
    public static function creer(int $membre, array $saisie): array
    {
        ['valeurs' => $v, 'erreurs' => $erreurs] = self::valider($membre, $saisie, true);
        if ($erreurs !== []) {
            return ['etat' => 'erreur', 'message' => 'Ton défi n\'est pas encore lancé : vérifie ce qui est signalé.', 'erreurs' => $erreurs, 'defi' => null];
        }
        if ((int) Db::run('SELECT COUNT(*) FROM defis WHERE membre_id = ?', [$membre])->fetchColumn() >= self::entier('defis_max', 50)) {
            return ['etat' => 'erreur', 'message' => 'Tu as déjà ' . self::entier('defis_max', 50) . ' défis : supprimes-en un avant d\'en lancer un autre.', 'erreurs' => [], 'defi' => null];
        }
        if ((int) Db::run('SELECT COUNT(*) FROM defis WHERE membre_id = ? AND cree_le >= ?', [$membre, date('Y-m-d H:i:s', time() - 3600)])->fetchColumn() >= self::entier('creations_par_heure', 10)) {
            return ['etat' => 'erreur', 'message' => 'Beaucoup de défis lancés d\'un coup : réessaie dans une heure.', 'erreurs' => [], 'defi' => null];
        }
        $id = Db::transaction(static function () use ($membre, $v): int {
            $id = Db::insert('INSERT INTO defis (membre_id, slug, nom, description, debut, fin, mesure, objectif, type, genre, source, incontournable, liste_id, visibilite, sur_profil, cree_le, maj_le)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$membre, self::slugLibre($v['nom']), $v['nom'], $v['description'], $v['debut'], $v['fin'], $v['mesure'], $v['objectif'], $v['type'], $v['genre'],
                    $v['source'], $v['incontournable'], $v['liste_id'], $v['visibilite'], $v['sur_profil'], now(), now()]);
            // L'auteur fait partie de son défi.
            Db::insert('INSERT INTO defis_participations (membre_id, defi_id, kinzo, rejoint_le) VALUES (?, ?, NULL, ?)', [$membre, $id, now()]);
            return $id;
        });
        return ['etat' => 'ok', 'message' => 'Défi « ' . $v['nom'] . ' » lancé. Tu en fais partie.', 'erreurs' => [], 'defi' => self::parId($id)];
    }

    /** @param array<string, mixed> $saisie @return array{etat: string, message: string, erreurs: array<string, string>} */
    public static function modifier(int $membre, int $id, array $saisie): array
    {
        $d = self::parId($id);
        if ($d === null || $d['membre_id'] !== $membre) {
            return ['etat' => 'introuvable', 'message' => self::INTROUVABLE, 'erreurs' => []];
        }
        ['valeurs' => $v, 'erreurs' => $erreurs] = self::valider($membre, $saisie, false, $d);
        if ($erreurs !== []) {
            return ['etat' => 'erreur', 'message' => 'Rien n\'est changé : vérifie ce qui est signalé.', 'erreurs' => $erreurs];
        }
        Db::run('UPDATE defis SET nom = ?, description = ?, visibilite = ?, sur_profil = ?, maj_le = ? WHERE id = ? AND membre_id = ?',
            [$v['nom'], $v['description'], $v['visibilite'], $v['sur_profil'], now(), $id, $membre]);
        if ($v['visibilite'] !== 'public') {
            Db::run('DELETE FROM votes WHERE sorte = ? AND objet_id = ?', ['defi', $id]);
        }
        return ['etat' => 'ok', 'message' => 'Défi enregistré.', 'erreurs' => []];
    }

    /** Suppression d'un défi de $membre, avec ses participations, favoris, votes et signalements (badges gagnés gardés). */
    public static function supprimer(int $membre, int $id): bool
    {
        return Db::transaction(static function () use ($membre, $id): bool {
            $n = Db::run('DELETE FROM defis WHERE id = ? AND membre_id = ?', [$id, $membre])->rowCount();
            if ($n === 1) {
                Objets::oublier('defi', $id);
            }
            return $n === 1;
        });
    }

    // ---------------------------------------------------------------- modération

    public static function masquer(int $id, string $raison): bool
    {
        return Db::run('UPDATE defis SET masque_le = ?, masque_raison = ? WHERE id = ? AND masque_le IS NULL', [now(), $raison, $id])->rowCount() === 1;
    }

    public static function retablir(int $id): bool
    {
        return Db::run('UPDATE defis SET masque_le = NULL, masque_raison = NULL WHERE id = ? AND masque_le IS NOT NULL', [$id])->rowCount() === 1;
    }

    /** @return list<int> */
    public static function masques(): array
    {
        return array_map('intval', Db::run('SELECT id FROM defis WHERE masque_le IS NOT NULL ORDER BY masque_le DESC, id DESC')->fetchAll(\PDO::FETCH_COLUMN));
    }

    // ---------------------------------------------------------------- compte

    /** Export du compte (RGPD art. 15 et 20) : ses défis et ses participations. @return array{crees: list<array<string, mixed>>, rejoints: list<array<string, mixed>>} */
    public static function exporter(int $membre): array
    {
        $crees = array_map(static fn (array $d): array => [
            'nom' => (string) $d['nom'], 'adresse' => '/defis/' . $d['slug'] . '/', 'description' => $d['description'], 'debut' => (string) $d['debut'], 'fin' => (string) $d['fin'],
            'mesure' => (string) $d['mesure'], 'objectif' => (int) $d['objectif'], 'type' => $d['type'], 'genre' => $d['genre'], 'source' => (string) $d['source'],
            'incontournable' => $d['incontournable'], 'liste_id' => $d['liste_id'] !== null ? (int) $d['liste_id'] : null, 'visibilite' => (string) $d['visibilite'],
            'sur_profil' => (int) $d['sur_profil'] === 1, 'masque_le' => $d['masque_le'], 'masque_raison' => $d['masque_raison'], 'cree_le' => (string) $d['cree_le'], 'maj_le' => (string) $d['maj_le'],
        ], Db::run('SELECT * FROM defis WHERE membre_id = ? ORDER BY id', [$membre])->fetchAll());
        $rejoints = array_map(static fn (array $p): array => ['defi' => $p['kinzo'] !== null ? '/defis/' . $p['kinzo'] . '/' : ($p['slug'] !== null ? '/defis/' . $p['slug'] . '/' : null), 'rejoint_le' => (string) $p['rejoint_le']],
            Db::run('SELECT p.kinzo, p.rejoint_le, d.slug FROM defis_participations p LEFT JOIN defis d ON d.id = p.defi_id WHERE p.membre_id = ? ORDER BY p.rejoint_le', [$membre])->fetchAll());
        return ['crees' => $crees, 'rejoints' => $rejoints];
    }

    /** Avant la suppression du compte : favoris, votes et signalements des autres sur ses défis (sans clé étrangère). */
    public static function avantSuppression(int $membre): void
    {
        foreach (Db::run('SELECT id FROM defis WHERE membre_id = ?', [$membre])->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            Objets::oublier('defi', (int) $id);
        }
    }

    // ---------------------------------------------------------------- textes

    /** a_venir, en_cours ou fini (heure de Paris). @param array<string, mixed> $d */
    public static function etat(array $d): string
    {
        $jour = date('Y-m-d');
        return $jour < $d['debut'] ? 'a_venir' : ($jour > $d['fin'] ? 'fini' : 'en_cours');
    }

    /** « 1er décembre », « 31 décembre 2027 » (année écrite si ce n'est pas l'année en cours ou si $annee). */
    public static function jour(string $jour, bool $annee = false): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $jour, $m) !== 1) {
            return '';
        }
        $j = (int) $m[3];
        return ($j === 1 ? '1er' : (string) $j) . ' ' . self::MOIS[(int) $m[2] - 1] . ($annee || (int) $m[1] !== (int) date('Y') ? ' ' . $m[1] : '');
    }

    /** Nom du mois et année d'un défi de Kinzo (« Décembre 2026 »). @param array<string, mixed> $d */
    public static function mois(array $d): string
    {
        return ucfirst(self::MOIS[(int) substr((string) $d['debut'], 5, 2) - 1]) . ' ' . substr((string) $d['debut'], 0, 4);
    }

    /** Mois court et année d'un défi de Kinzo (« déc. 2026 »). @param array<string, mixed> $d */
    public static function moisCourt(array $d): string
    {
        return (string) preg_replace('/^\d+ /', '', Format::date((string) $d['debut']));
    }

    /** « Du 1er au 31 décembre », « Du 3 mars au 2 avril 2027 ». @param array<string, mixed> $d */
    public static function periode(array $d): string
    {
        $memeMois = substr((string) $d['debut'], 0, 7) === substr((string) $d['fin'], 0, 7);
        $debut = self::jour((string) $d['debut']);
        if ($memeMois) {
            $debut = (string) preg_replace('/ .*$/', '', $debut);
        } elseif (substr((string) $d['debut'], 0, 4) === substr((string) $d['fin'], 0, 4)) {
            $debut = (string) preg_replace('/ \d{4}$/', '', $debut);
        }
        return $d['debut'] === $d['fin'] ? 'Le ' . self::jour((string) $d['debut']) : 'Du ' . $debut . ' au ' . self::jour((string) $d['fin']);
    }

    /** Où en est le temps : « Encore 24 jours », « Dernier jour », « Commence dans 3 jours », « Fini le 31 octobre ». @param array<string, mixed> $d */
    public static function temps(array $d): string
    {
        $aujourdhui = new \DateTimeImmutable(date('Y-m-d'));
        return match (self::etat($d)) {
            'a_venir' => (static function () use ($aujourdhui, $d): string {
                $n = (int) $aujourdhui->diff(new \DateTimeImmutable((string) $d['debut']))->days;
                return $n === 1 ? 'Commence demain' : 'Commence dans ' . $n . ' jours';
            })(),
            'fini' => 'Fini le ' . self::jour((string) $d['fin']),
            default => (static function () use ($aujourdhui, $d): string {
                $n = (int) $aujourdhui->diff(new \DateTimeImmutable((string) $d['fin']))->days + 1;
                return $n === 1 ? 'Dernier jour' : 'Encore ' . $n . ' jours';
            })(),
        };
    }

    /**
     * Un titre du type de rangement $rang (Catalogue::rangement : un film d'animation japonaise est un anime) entre-t-il
     * dans le type du défi ? Défi sur un Incontournable du même type que lui : la liste décide seule, son contenu ne change
     * pas (« Mai des classiques animés » compte Le Voyage de Chihiro, décision du 2026-12-13). @param array<string, mixed> $d
     */
    public static function dansType(array $d, string $rang): bool
    {
        return $d['type'] === null || $rang === $d['type']
            || ($d['source'] === 'incontournable' && (Listes::definition((string) $d['incontournable'])['type'] ?? null) === $d['type']);
    }

    /** Ce qui compte, en une phrase (« Chaque film d'horreur vu pendant le défi. »). @param array<string, mixed> $d */
    public static function regle(array $d): string
    {
        $genre = $d['genre'] !== null ? mb_strtolower((string) (((array) config('tmdb.genres_filtre', []))[$d['genre']][0] ?? '')) : null;
        $quoi = match ($d['type']) {
            'film' => 'film',
            'serie' => 'série',
            'anime' => 'anime',
            default => 'titre',
        };
        $source = match ($d['source']) {
            'incontournable' => " des «\u{00A0}" . (string) (Listes::definition((string) $d['incontournable'])['nom'] ?? 'Incontournables') . "\u{00A0}»",
            'liste' => $d['liste_id'] !== null ? " de la liste «\u{00A0}" . (string) (ListesPerso::parId((int) $d['liste_id'])['nom'] ?? '') . "\u{00A0}»" : ' de sa liste (supprimée depuis : plus rien ne compte)',
            default => '',
        };
        $avecGenre = $genre !== null && $genre !== '' ? ' (' . $genre . ')' : '';
        return match ($d['mesure']) {
            'episodes' => 'Chaque épisode' . ($d['type'] === 'anime' ? ' d\'anime' : ($d['type'] === 'serie' ? ' de série' : '')) . $avecGenre . $source . ' vu pendant le défi, revisionnages compris.',
            'heures' => 'Le temps passé devant ' . ($d['type'] === null ? 'films, séries et anime' : 'chaque ' . $quoi) . $avecGenre . $source . ' pendant le défi.',
            default => 'Chaque ' . $quoi . $avecGenre . $source . ' vu pendant le défi' . ($d['type'] !== 'film' ? ' (une série ou un anime compte dès un épisode vu)' : '') . ', une fois.',
        };
    }

    /** « 31 films », « 50 épisodes », « 40 heures ». @param array<string, mixed> $d */
    public static function objectifTexte(array $d, ?int $n = null): string
    {
        $n ??= (int) $d['objectif'];
        if ($d['mesure'] === 'titres' && $d['type'] !== null) {
            $mots = self::TYPES[$d['type']];
        } else {
            $mots = self::MESURES[$d['mesure']];
        }
        return $n . "\u{00A0}" . ($n > 1 ? $mots[1] : $mots[0]);
    }

    // ---------------------------------------------------------------- outils

    /** Jour AAAA-MM-JJ valide, sinon null. */
    private static function dateSaisie(mixed $v): ?string
    {
        if (!is_string($v) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        return $v;
    }

    /** Slug : nom (sans accent, 50 caractères) et 5 caractères tirés au hasard, jamais terminé par 4 chiffres seuls. */
    private static function slugLibre(string $nom): string
    {
        $base = ListesPerso::slug($nom);
        // Repli de ListesPerso::slug pour un nom sans lettre ni chiffre : « defi » ici.
        $base = $base === 'liste' && !str_contains(mb_strtolower($nom), 'liste') ? 'defi' : $base;
        $alphabet = 'abcdefghijkmnpqrstuvwxyz23456789';
        do {
            $suffixe = '';
            for ($i = 0; $i < 5; $i++) {
                $suffixe .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $slug = $base . '-' . $suffixe;
        } while (Db::run('SELECT 1 FROM defis WHERE slug = ?', [$slug])->fetchColumn() !== false);
        return $slug;
    }

    /** @param array<string, mixed> $l @return array<string, mixed> */
    private static function ligne(array $l): array
    {
        return [
            'origine' => 'membre', 'id' => (int) $l['id'], 'slug' => (string) $l['slug'], 'adresse' => '/defis/' . $l['slug'] . '/',
            'nom' => (string) $l['nom'], 'description' => is_string($l['description']) ? $l['description'] : null,
            'debut' => (string) $l['debut'], 'fin' => (string) $l['fin'], 'mesure' => (string) $l['mesure'], 'objectif' => (int) $l['objectif'],
            'type' => is_string($l['type']) ? $l['type'] : null, 'genre' => is_string($l['genre']) ? $l['genre'] : null, 'source' => (string) $l['source'],
            'incontournable' => is_string($l['incontournable']) ? $l['incontournable'] : null, 'liste_id' => $l['liste_id'] !== null ? (int) $l['liste_id'] : null,
            'membre_id' => (int) $l['membre_id'], 'pseudo' => (string) $l['pseudo'], 'avatar' => Profil::avatar($l['avatar'] ?? null, (int) $l['membre_id']),
            'profil_visibilite' => Profil::visibilite($l['profil_visibilite'] ?? null), 'visibilite' => (string) $l['visibilite'], 'sur_profil' => (int) $l['sur_profil'] === 1,
            'masque_le' => is_string($l['masque_le']) ? $l['masque_le'] : null, 'masque_raison' => is_string($l['masque_raison']) ? $l['masque_raison'] : null,
            'cree_le' => (string) $l['cree_le'], 'maj_le' => (string) $l['maj_le'],
        ];
    }

    /** Genre de config tmdb.genres_filtre, en minuscules pour une phrase. */
    public static function genreTexte(?string $genre): string
    {
        return $genre === null ? '' : mb_strtolower((string) (((array) config('tmdb.genres_filtre', []))[$genre][0] ?? ''));
    }

    /** Format::date d'une date-heure. */
    public static function date(string $dateHeure): string
    {
        return Format::date(substr($dateHeure, 0, 10));
    }
}
