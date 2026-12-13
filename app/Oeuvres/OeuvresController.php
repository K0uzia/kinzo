<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Oeuvres;

use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Suivi\Suivi;
use App\Suivi\SuiviController;

/**
 * Recherche et fiches des œuvres (F4, F5, F26) : lisibles sans compte, toujours en noindex et jamais en cache
 * (security.private_prefixes). Visiteur : aucune donnée d'un membre (état de suivi vide, membre 0 n'existe pas), pas de
 * formulaire ni de session ; « Vu », « Ajouter », « Noter » mènent à la création de compte avec retour sur la page.
 * Identifiants de l'adresse validés en entiers avant toute requête ; inconnu chez TMDB : 404 du site ;
 * TMDB injoignable sans copie en base : 503 du site, jamais de trace.
 */
final class OeuvresController
{
    private const ID = '/^[1-9][0-9]{0,9}$/';
    private const SAISON = '/^(0|[1-9][0-9]{0,2})$/';
    private const MAX_TEXTE = 100;
    /** Dernière page de résultats : la limite de TMDB (/discover et /search s'arrêtent à 500 pages). */
    private const MAX_PAGE = 500;
    /** Années proposées au filtre de la recherche : de la première projection à cinq ans devant. */
    public const ANNEE_MIN = 1874;
    /** Affichages des résultats : cartes (affiche, texte, boutons), affiches seules, liste (une ligne par titre). */
    public const VUES = ['cartes', 'affiches', 'liste'];
    /** Nombre de titres par ligne proposé sur grand écran (au plus : la largeur minimale d'une carte l'emporte). */
    public const PAR_LIGNE = [2, 3, 4, 5];
    /**
     * Formats des affiches des résultats : un seul srcset pour les trois affichages (recherche.js ne change que sizes), de
     * la petite affiche de la liste à la plus large colonne d'affiches (30 rem) en densité 2.
     */
    public const AFFICHES_RESULTATS = ['a92', 'a1140'];
    /** Décennies proposées d'un clic dans la liste « Sortie » de la recherche, de la plus récente à la plus ancienne. */
    private const DECENNIES = [2020, 2010, 2000, 1990, 1980, 1970, 1960, 1950];
    /** Identifiant de suivi d'un visiteur : aucun membre ne le porte, son état de suivi est toujours vide. */
    private const VISITEUR = 0;
    /** Épisodes par page sur la page d'une saison (deux ou trois cartes par rangée : 24 remplit les rangées). */
    public const EPISODES_PAR_PAGE = 24;

    public static function recherche(): void
    {
        $membre = self::membre();
        $d = self::demandeRecherche();
        $donnees = $d + [
            'resultats' => [], 'pages' => 0, 'total' => 0, 'erreur' => false, 'limite' => false, 'suivis' => [],
            'retour' => SuiviController::retourCourant(), 'genres' => Catalogue::genresFiltre(), 'categories' => Catalogue::categoriesAnime(),
            // « Période précise » choisie dans le menu Sortie : champs De et À montrés, même vides.
            'periodePrecise' => ($_GET['sortie'] ?? null) === 'precis',
            // zones.js (membre) : « Annuler » d'un geste remet la ligne du titre sans recharger la page.
            'scripts' => ['/assets/js/recherche.js', ...($membre !== null ? ['/assets/js/zones.js'] : [])], 'anneeMax' => self::anneeMax(),
        ];
        try {
            $r = self::resultatsLimites($d);
            if ($r === null) {
                http_response_code(429);
                header('Retry-After: 60');
                $donnees['limite'] = true;
            } else {
                $donnees = array_merge($donnees, $r);
                $donnees['pages'] = min($r['pages'], self::MAX_PAGE);
                $donnees['suivis'] = $membre !== null ? Suivi::lignes((int) $membre['id'], $r['resultats']) : [];
            }
        } catch (SourceIndisponible $e) {
            error_log('Recherche TMDB : ' . $e->getMessage());
            http_response_code(503);
            $donnees['erreur'] = true;
        }
        $donnees += self::textesRecherche($d, count($donnees['resultats']), (int) $donnees['pages'], $donnees['erreur'], $donnees['limite']);
        self::page('oeuvres/recherche', $d['texte'] !== '' ? 'Recherche : ' . $d['texte'] : 'Recherche', $donnees);
    }

    /**
     * Titre de la zone des résultats, phrase d'état et aide sur ce que TMDB filtre ou non (page et JSON : une seule source).
     * @param array{texte: string, type: string, genre: ?string, tri: string, page: int, de: ?int, a: ?int, lettre: ?string} $d
     * @return array{titre: string, statut: string, aide: string}
     */
    private static function textesRecherche(array $d, int $nb, int $pages, bool $erreur, bool $limite): array
    {
        ['texte' => $texte, 'tri' => $tri, 'page' => $page, 'de' => $de, 'a' => $a, 'lettre' => $lettre] = $d;
        $vide = $nb === 0 && !$erreur && !$limite;
        // Page au-delà de la dernière (adresse modifiée à la main, liste raccourcie chez TMDB) : la page le dit.
        $auDela = $nb === 0 && $pages > 0 && $page > $pages && !$erreur && !$limite;
        $titre = $erreur ? 'Recherche indisponible pour le moment' : ($limite ? 'Recherche en pause' : ($auDela ? 'Page ' . $page . ' : au-delà des résultats' : null));
        // Filtres appliqués à la page reçue qui écartent tout : TMDB a trouvé des titres, la page n'en garde aucun.
        $titre ??= $texte !== '' ? ($vide ? ($de !== null || $a !== null || $lettre !== null ? 'Rien sur cette page pour « ' : 'Rien trouvé pour « ') : 'Résultats pour « ') . $texte . ' »' : ($vide ? 'À découvrir : rien avec ces filtres' : 'À découvrir');
        $annees = match (true) {
            $de !== null && $de === $a => 'sortis en ' . $de,
            $de !== null && $a !== null => 'sortis de ' . $de . ' à ' . $a,
            $de !== null => 'sortis depuis ' . $de,
            $a !== null => 'sortis jusqu\'en ' . $a,
            default => '',
        };
        $initiale = $lettre === null ? '' : 'commençant par ' . ($lettre === 'autre' ? 'un chiffre ou un autre signe' : strtoupper($lettre));
        $surPage = $de !== null || $a !== null || $lettre !== null;
        $suite = $page < $pages;
        $statut = match (true) {
            $erreur => 'La recherche passe par TMDB, qui ne répond pas pour le moment. Réessaie dans une minute.',
            $limite => 'Beaucoup de recherches d\'un coup : attends une minute avant de recommencer.',
            $auDela => 'Les résultats s\'arrêtent à la page ' . $pages . '.',
            $nb === 0 && $texte !== '' => $surPage && $suite ? 'Rien sur cette page avec ces filtres. Essaie la page suivante ou enlève un filtre.' : 'Rien trouvé. Vérifie l\'orthographe, tape un seul mot du titre ou essaie son titre original.',
            $nb === 0 => $lettre !== null && $suite ? 'Aucun titre de cette page ne commence par cette lettre. Essaie la page suivante ou une autre lettre.' : 'Rien à proposer avec ces filtres. Change de type, de genre ou d\'années.',
            $texte !== '' && $surPage => $nb . ($nb > 1 ? ' titres retenus' : ' titre retenu') . ' sur cette page' . ($pages > 1 ? ' (page ' . $page . ' sur ' . $pages . ')' : ''),
            $texte !== '' => $pages > 1 ? 'Page ' . $page . ' sur ' . $pages : ($nb > 1 ? $nb . ' titres trouvés' : '1 titre trouvé'),
            default => match ($tri) { 'note' => 'Les mieux notés', 'annee' => 'Les plus récents', 'az' => 'De A à Z', 'za' => 'De Z à A', default => 'Les plus populaires du moment' }
                . ($annees !== '' ? ', ' . $annees : '') . ($initiale !== '' ? ', ' . $initiale . ' sur cette page' : '') . ($pages > 1 ? ', page ' . $page . ' sur ' . $pages : ''),
        };
        $aide = match (true) {
            $texte !== '' && ($surPage || in_array($tri, ['az', 'za'], true)) => 'Avec un titre tapé, TMDB ne filtre ni par année ni par initiale et ne classe pas par titre : ces choix s\'appliquent aux 20 titres de la page affichée.',
            $texte === '' && $lettre !== null => 'TMDB ne cherche pas par première lettre : l\'initiale s\'applique aux titres de la page affichée.',
            default => '',
        };
        // Catégorie d'anime tirée des mots-clés de TMDB : sa recherche par titre ne les renvoie pas.
        if ($texte !== '' && Catalogue::categorieAMotsCles($d['genre'], $d['type'])) {
            $nom = Catalogue::categoriesAnime()[(string) $d['genre']] ?? '';
            $aide = trim('Avec un titre tapé, la catégorie ' . $nom . ' ne s\'applique pas : TMDB ne la donne que sans titre. Efface le titre pour la parcourir. ' . $aide);
        }
        return ['titre' => $titre, 'statut' => $statut, 'aide' => $aide];
    }

    private static function anneeMax(): int
    {
        return (int) date('Y') + 5;
    }

    /**
     * Choix de la liste « Sortie » : clé => [libellé, de, à]. '' : toutes les années ; 'precis' : champs De et À de la page
     * (montrés seulement pour ce choix). Les autres remplissent De et À d'un clic ; l'adresse ne garde que de= et a=.
     * @return array<string, array{0: string, 1: ?int, 2: ?int}>
     */
    public static function sorties(): array
    {
        $an = (int) date('Y');
        $s = ['' => ['Toutes', null, null], 'annee' => ['En ' . $an, $an, $an]];
        foreach (self::DECENNIES as $d) {
            $s[(string) $d] = ['Années ' . $d, $d, $d + 9];
        }
        return $s + ['avant-1950' => ['Avant 1950', null, 1949], 'precis' => ['Période précise', null, null]];
    }

    /** Choix de la liste « Sortie » qui correspond à des années lues : un choix tout fait, sinon 'precis'. */
    public static function sortie(?int $de, ?int $a): string
    {
        foreach (self::sorties() as $cle => [, $d, $f]) {
            if ((string) $cle !== 'precis' && $d === $de && $f === $a) {
                return (string) $cle;
            }
        }
        return 'precis';
    }

    /**
     * Point d'accès JSON de la recherche (fenêtre de recherche, page sans rechargement) : mêmes paramètres et mêmes
     * données que /recherche/. Visiteur : aucune donnée de membre. Membre : état de chaque titre (F34) et actions
     * possibles. Texte d'une seule lettre : aucun appel. Limite de débit par adresse IP sur les demandes qui appellent TMDB.
     */
    public static function rechercheJson(): void
    {
        $membre = self::membre();
        header('Content-Type: application/json; charset=utf-8');
        header('X-Robots-Tag: noindex');
        $d = self::demandeRecherche();
        $sortie = $d + ['pages' => 0, 'total' => 0, 'resultats' => []];
        if (mb_strlen($d['texte']) !== 1) {
            try {
                $r = self::resultatsLimites($d);
                if ($r === null) {
                    http_response_code(429);
                    header('Retry-After: 60');
                    echo json_encode(['erreur' => 'debit', 'message' => 'Beaucoup de recherches d\'un coup : attends une minute.'], JSON_UNESCAPED_UNICODE);
                    return;
                }
                $suivis = $membre !== null ? Suivi::lignes((int) $membre['id'], $r['resultats']) : [];
                $sortie = array_merge($sortie, ['page' => $r['page'], 'pages' => min($r['pages'], self::MAX_PAGE), 'total' => $r['total']]);
                $sortie += self::textesRecherche($d, count($r['resultats']), $sortie['pages'], false, false);
                $sortie['resultats'] = array_map(static fn (array $o): array => self::resultatJson($o, $membre !== null ? ($suivis[$o['media'] . ':' . (int) $o['tmdb_id']] ?? false) : null), $r['resultats']);
            } catch (SourceIndisponible $e) {
                error_log('Recherche TMDB : ' . $e->getMessage());
                http_response_code(503);
                echo json_encode(['erreur' => 'tmdb', 'message' => 'La recherche passe par TMDB, qui ne répond pas pour le moment.'], JSON_UNESCAPED_UNICODE);
                return;
            }
        }
        echo json_encode($sortie, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
    }

    /**
     * Un résultat pour le JSON. $ligne : null pour un visiteur (aucune donnée de membre), false pour un titre absent de
     * la liste du membre, sinon sa ligne de suivi.
     * @param array<string, mixed> $o @param array<string, mixed>|false|null $ligne @return array<string, mixed>
     */
    private static function resultatJson(array $o, array|false|null $ligne): array
    {
        $type = (string) $o['type'];
        $original = is_string($o['titre_original']) && $o['titre_original'] !== $o['titre'] ? $o['titre_original'] : null;
        $r = [
            'titre' => (string) $o['titre'],
            'langueTitre' => Catalogue::langueTitre($o['titre'], $o['langue'] ?? null),
            'original' => $original,
            'langueOriginal' => Catalogue::langueTitre($original, $o['langue'] ?? null),
            'type' => $type,
            'typeLibelle' => Format::type($type),
            // Film d'animation japonaise : étiquettes Film et Anime sur sa carte (fiche /film/:id/ gardée).
            'filmAnime' => Catalogue::estFilmAnime($o),
            'annee' => $o['annee'] !== null ? (int) $o['annee'] : null,
            'media' => (string) $o['media'],
            'id' => (int) $o['tmdb_id'],
            'lien' => Catalogue::lien($type, (int) $o['tmdb_id']),
            'affiche' => Affiches::sourcesJson('oeuvre', (int) $o['id'], self::AFFICHES_RESULTATS, is_string($o['affiche']) ? $o['affiche'] : null),
        ];
        if ($ligne !== null) {
            $r['etat'] = Suivi::libelle($ligne === false ? null : $ligne);
            $r['vu'] = $o['media'] === 'film';
            // « Tout vu » : série ou anime pas fini ; « Dans Ma liste » mène à l'onglet du statut du titre.
            $r['toutVu'] = $o['media'] === 'serie' && ($ligne === false || $ligne['statut'] !== 'vu');
            $r['statut'] = $ligne === false ? null : (string) $ligne['statut'];
            $r['ajout'] = $ligne === false;
        } else {
            // Visiteur : liens de création de compte qui gardent le geste, faits sur la fiche (App\Suivi\GesteAttente).
            $r['gestes'] = [
                'vu' => \App\Suivi\GesteAttente::donnees('vu', $r['lien'], $r['titre']),
                'ajout' => \App\Suivi\GesteAttente::donnees('ajout', $r['lien'], $r['titre']),
            ];
        }
        return $r;
    }

    /**
     * Paramètres de la recherche lus dans l'adresse, chacun validé (liste blanche ou entier borné). Tri par défaut :
     * pertinence avec un texte, popularité sans texte (« pertinence » n'a pas de sens en découverte). Années hors bornes
     * ignorées, inversées si « de » passe après « à ». Affichage (vue, par) : réglage de présentation, hors de la recherche.
     * @return array{texte: string, type: string, genre: ?string, tri: string, page: int, de: ?int, a: ?int, lettre: ?string, vue: ?string, par: ?int}
     */
    private static function demandeRecherche(): array
    {
        $texte = mb_substr(trim((string) preg_replace('/[[:cntrl:]]+/u', ' ', is_string($_GET['q'] ?? null) ? $_GET['q'] : '')), 0, self::MAX_TEXTE);
        $genre = is_string($_GET['genre'] ?? null) ? $_GET['genre'] : '';
        $tri = is_string($_GET['tri'] ?? null) ? $_GET['tri'] : '';
        $annee = static function (string $nom): ?int {
            $v = $_GET[$nom] ?? null;
            return is_string($v) && preg_match('/^[0-9]{4}$/', $v) === 1 && (int) $v >= self::ANNEE_MIN && (int) $v <= self::anneeMax() ? (int) $v : null;
        };
        [$de, $a] = [$annee('de'), $annee('a')];
        if ($de !== null && $a !== null && $de > $a) {
            [$de, $a] = [$a, $de];
        }
        // Liste « Sortie » envoyée sans JavaScript : un choix tout fait l'emporte sur les champs De et À (cachés alors).
        $sortie = is_string($_GET['sortie'] ?? null) ? $_GET['sortie'] : 'precis';
        $sorties = self::sorties();
        if ($sortie !== 'precis' && isset($sorties[$sortie])) {
            [, $de, $a] = $sorties[$sortie];
        }
        $choix = static fn (string $nom, array $liste): ?string => is_string($_GET[$nom] ?? null) && in_array($_GET[$nom], $liste, true) ? $_GET[$nom] : null;
        $type = $choix('type', Catalogue::TYPES) ?? 'tout';
        return [
            'texte' => $texte,
            'type' => $type,
            // Genre, ou Catégorie pour Anime : slug de la liste du type, sinon ignoré (catégorie d'anime avec Films...).
            'genre' => array_key_exists($genre, Catalogue::filtresGenre($type)) ? $genre : null,
            'tri' => in_array($tri, Catalogue::TRIS, true) && ($tri !== 'pertinence' || $texte !== '') ? $tri : ($texte !== '' ? 'pertinence' : 'popularite'),
            'page' => is_string($_GET['page'] ?? null) && preg_match('/^[1-9][0-9]{0,2}$/', $_GET['page']) === 1 ? min((int) $_GET['page'], self::MAX_PAGE) : 1,
            'de' => $de,
            'a' => $a,
            'lettre' => $choix('lettre', Catalogue::LETTRES),
            'vue' => $choix('vue', self::VUES),
            'par' => is_string($_GET['par'] ?? null) && in_array((int) $_GET['par'], self::PAR_LIGNE, true) && preg_match('/^[2-5]$/', $_GET['par']) === 1 ? (int) $_GET['par'] : null,
        ];
    }

    /**
     * Résultats de Catalogue::chercher, ou null si la limite de débit de cette adresse IP est atteinte. Une réponse déjà
     * gardée ne compte pas : seules les demandes qui appellent TMDB sont limitées (lecons-securite).
     * @param array{texte: string, type: string, genre: ?string, tri: string, page: int, de: ?int, a: ?int, lettre: ?string} $d
     * @return ?array{resultats: list<array<string, mixed>>, page: int, pages: int, total: int}
     */
    private static function resultatsLimites(array $d): ?array
    {
        $demande = [$d['texte'], $d['type'], $d['genre'], $d['tri'], $d['page'], $d['de'], $d['a'], $d['lettre']];
        if (!Catalogue::rechercheEnCache(...$demande)
            && FormGuard::rateLimited('recherche', (int) config('tmdb.recherche_limite', 120), (int) config('tmdb.recherche_limite_minutes', 10))) {
            return null;
        }
        return Catalogue::chercher(...$demande);
    }

    public static function film(string $id): void
    {
        $membre = self::membre();
        $oeuvre = self::charger(static fn (int $n): ?array => Catalogue::film($n, true), $id);
        self::page('oeuvres/film', (string) $oeuvre['titre'], [
            'oeuvre' => $oeuvre,
            'suivi' => Suivi::etatFilm((int) ($membre['id'] ?? self::VISITEUR), $oeuvre),
            'retour' => SuiviController::retourCourant(),
            'riche' => self::riche($oeuvre),
            'heros' => true,
        ]);
    }

    public static function serie(string $id): void
    {
        self::fiche($id, 'serie');
    }

    public static function anime(string $id): void
    {
        self::fiche($id, 'anime');
    }

    public static function saison(string $id, string $n): void
    {
        $membre = self::membre();
        if (preg_match(self::SAISON, $n) !== 1) {
            throw HttpException::notFound();
        }
        $oeuvre = self::charger(static fn (int $i): ?array => Catalogue::serie($i, null, (int) $n), $id);
        $saison = self::sansPanne(static fn (): ?array => Catalogue::saison($oeuvre, (int) $n));
        if ($saison === null) {
            throw HttpException::notFound();
        }
        $numeros = array_map(static fn (array $s): int => (int) $s['numero'], self::ordreSaisons($oeuvre['saisons']));
        $i = array_search((int) $n, $numeros, true);
        // Page des épisodes (?page=n, EPISODES_PAR_PAGE par page) : un entier ; au-delà de la dernière, la dernière.
        $page = is_string($_GET['page'] ?? null) && preg_match('/^[1-9][0-9]{0,3}$/', $_GET['page']) === 1 ? (int) $_GET['page'] : 1;
        $page = min($page, max(1, (int) ceil(count($saison['episodes']) / self::EPISODES_PAR_PAGE)));
        self::page('oeuvres/saison', $oeuvre['titre'] . ', ' . self::nomSaison((int) $n) . ($page > 1 ? ', épisodes page ' . $page : ''), [
            'oeuvre' => $oeuvre,
            'saison' => $saison,
            'page' => $page,
            'precedente' => $i !== false && $i > 0 ? $numeros[$i - 1] : null,
            'suivante' => $i !== false && $i < count($numeros) - 1 ? $numeros[$i + 1] : null,
            'suivi' => Suivi::etatSerie((int) ($membre['id'] ?? self::VISITEUR), $oeuvre),
            'retour' => SuiviController::retourCourant(),
            'heros' => true,
        ]);
    }

    public static function image(string $genre, string $id, string $format): void
    {
        Affiches::servir($genre, $id, $format);
    }

    public static function nomSaison(int $n): string
    {
        return $n === 0 ? 'Épisodes spéciaux' : 'Saison ' . $n;
    }

    /** Saisons numérotées dans l'ordre, épisodes spéciaux (saison 0) en dernier. @param list<array<string, mixed>> $saisons @return list<array<string, mixed>> */
    public static function ordreSaisons(array $saisons): array
    {
        usort($saisons, static fn (array $a, array $b): int => [(int) $a['numero'] === 0, (int) $a['numero']] <=> [(int) $b['numero'] === 0, (int) $b['numero']]);
        return $saisons;
    }

    // ---------------------------------------------------------------- outils

    /**
     * Ce que la fiche montre en plus (F5), lu en base seulement (aucun appel à TMDB) : personnes de la distribution avec
     * photo, images supplémentaires, saga, titres recommandés et similaires.
     * @param array<string, mixed> $oeuvre @return array<string, mixed>
     */
    private static function riche(array $oeuvre): array
    {
        $distribution = is_array($oeuvre['details']['distribution'] ?? null) ? $oeuvre['details']['distribution'] : [];
        $ids = array_map(static fn ($p): int => is_array($p) ? (int) ($p['p'] ?? 0) : 0, array_slice($distribution, 0, Catalogue::DISTRIBUTION_PHOTOS));
        return [
            'personnes' => Catalogue::personnes($ids),
            'images' => Catalogue::images($oeuvre),
            'saga' => Catalogue::liees($oeuvre, 'saga'),
            'recommandations' => Catalogue::recommandations($oeuvre, false),
            'similaires' => Catalogue::liees($oeuvre, 'similaire'),
        ];
    }

    /** Fiche d'une série ou d'un anime ; une série demandée en anime (ou l'inverse) est redirigée vers sa bonne adresse. */
    private static function fiche(string $id, string $voulu): void
    {
        $membre = self::membre();
        // Fiche à lire chez TMDB : la saison ouverte plus bas vient dans le même appel (la dernière que le membre a
        // cochée, sinon la première) ; mauvaise supposition, un second appel comme avant.
        $vue = $membre !== null && preg_match(self::ID, $id) === 1 ? \App\Core\Db::run('SELECT MAX(saison) FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND saison > 0',
            [(int) $membre['id'], 'serie', (int) $id])->fetchColumn() : null;
        // Saison choisie sur la fiche (?saison=n : pastilles des saisons avec JavaScript, fiche.js ne relit que la zone des
        // épisodes) ; sans JavaScript, les pastilles mènent à la page de la saison.
        $demandee = is_string($_GET['saison'] ?? null) && preg_match(self::SAISON, $_GET['saison']) === 1 ? (int) $_GET['saison'] : null;
        $oeuvre = self::charger(static fn (int $n): ?array => Catalogue::serie($n, null, $demandee ?? (is_numeric($vue) ? (int) $vue : 1), true), $id);
        if ($oeuvre['type'] !== $voulu) {
            throw HttpException::redirect(Catalogue::lien((string) $oeuvre['type'], (int) $oeuvre['tmdb_id']), 301);
        }
        $oeuvre['saisons'] = self::ordreSaisons($oeuvre['saisons']);
        $suivi = Suivi::etatSerie((int) ($membre['id'] ?? self::VISITEUR), $oeuvre);
        // Saison ouverte : la saison choisie si la série l'a, sinon celle de l'épisode suivant, sinon la première saison
        // numérotée (épisodes spéciaux en dernier).
        $choisie = null;
        foreach ($oeuvre['saisons'] as $s) {
            $choisie = $demandee === (int) $s['numero'] ? $s : $choisie;
        }
        $ouverte = $choisie !== null ? $demandee : ($suivi['suivant']['saison'] ?? (isset($oeuvre['saisons'][0]) ? (int) $oeuvre['saisons'][0]['numero'] : null));
        $saison = null;
        $erreurEpisodes = false;
        if ($ouverte !== null) {
            try {
                $saison = Catalogue::saison($oeuvre, $ouverte);
            } catch (SourceIndisponible $e) {
                error_log('Épisodes TMDB : ' . $e->getMessage());
                $erreurEpisodes = true;
            }
        }
        $retour = SuiviController::retourCourant();
        self::page('oeuvres/serie', (string) $oeuvre['titre'], [
            'oeuvre' => $oeuvre, 'saison' => $saison, 'erreurEpisodes' => $erreurEpisodes, 'suivi' => $suivi, 'retour' => $retour,
            'riche' => self::riche($oeuvre), 'heros' => true, 'choisie' => $choisie,
            'prochain' => $membre !== null && $suivi['suivant'] !== null ? ['oeuvre' => $oeuvre, 'etat' => $suivi, 'retour' => $retour] : null,
        ]);
    }

    /**
     * @param callable(int): ?array<string, mixed> $lire
     * @return array<string, mixed>
     */
    private static function charger(callable $lire, string $id): array
    {
        if (preg_match(self::ID, $id) !== 1) {
            throw HttpException::notFound();
        }
        $oeuvre = self::sansPanne(static fn (): ?array => $lire((int) $id));
        if ($oeuvre === null) {
            throw HttpException::notFound();
        }
        return $oeuvre;
    }

    /**
     * @param callable(): ?array<string, mixed> $lire
     * @return ?array<string, mixed>
     */
    private static function sansPanne(callable $lire): ?array
    {
        try {
            return $lire();
        } catch (SourceIndisponible $e) {
            error_log('Fiche TMDB : ' . $e->getMessage());
            header('Retry-After: 60');
            throw new HttpException(503, 'Les fiches viennent de TMDB, qui ne répond pas pour le moment. Réessaie dans une minute.');
        }
    }

    /** Membre connecté, ou null pour un visiteur (page servie sans données de membre). La page n'est jamais mise en cache. @return ?array<string, mixed> */
    private static function membre(): ?array
    {
        header('Cache-Control: no-store');
        return MembreAuth::current();
    }

    /**
     * Adresses de création de compte et de connexion avec retour sur la page affichée (chemin local seulement,
     * MembreController::retour), pour les actions d'un visiteur ; gestes : création de compte qui garde le geste demandé
     * sur une fiche (Vu, Ajouter, Noter, Écrire un avis), fait à la confirmation (App\Suivi\GesteAttente).
     * @return array{inscription: string, connexion: string, gestes: array<string, string>}
     */
    public static function entrees(string $retour): array
    {
        $r = MembreController::retour($retour);
        $suite = $r !== null ? '?retour=' . rawurlencode($r) : '';
        $gestes = [];
        foreach (\App\Suivi\GesteAttente::GESTES as $g) {
            $gestes[$g] = \App\Suivi\GesteAttente::lien($g, $r);
        }
        return ['inscription' => MembreMails::chemin('inscription/') . $suite, 'connexion' => MembreMails::chemin('connexion/') . $suite, 'gestes' => $gestes];
    }

    /** @param array<string, mixed> $donnees */
    private static function page(string $gabarit, string $titre, array $donnees): void
    {
        $visiteur = MembreAuth::current() === null;
        $fiche = $gabarit !== 'oeuvres/recherche';
        // Page gardée en mémoire (View::render l'écrit d'un bloc) puis envoyée par envoyer().
        ob_start();
        View::render($gabarit, $donnees + [
            'title' => $titre . ' · Kinzo',
            'noindex' => true,
            // Fiche : oeuvres.css porte aussi les cases des épisodes pour le visiteur ; compte : avis.css dans le head
            // (cartes « Ta note » et « Ton avis », déjà là quand le bloc des avis la redemande) et suivi.css (formulaires de
            // suivi, confirmations). Page d'une saison : saison.css après oeuvres.css (haut de la saison, pages
            // d'épisodes, saisons voisines). Recherche : sa feuille et suivi.css (état de chaque titre, « Vu », « Ajouter »).
            'styles' => $fiche ? ['/assets/css/oeuvres.css', ...($gabarit === 'oeuvres/saison' ? ['/assets/css/saison.css'] : []), ...($visiteur ? [] : ['/assets/css/avis.css', '/assets/css/suivi.css'])] : ['/assets/css/recherche.css', '/assets/css/suivi.css'],
            // Fiches : flèches des rangées et onglets des titres liés (amélioration progressive) ; pour un membre, suivi.js
            // et zones.js demandés par site.js au premier geste (data-suivi-script, data-zones-script), pas avec la page.
            'scripts' => $fiche ? ['/assets/js/fiche.js'] : [],
            'suiviAuGeste' => $fiche,
            'visiteur' => $visiteur,
            'entrees' => self::entrees((string) ($donnees['retour'] ?? '/')),
        ], (string) config('app.layout', 'layout'));
        self::envoyer((string) ob_get_clean());
    }

    /**
     * Page envoyée, puis les lectures secondaires de TMDB en attente (saga d'un film lu pour la première fois) : le
     * navigateur n'attend pas un appel dont la page n'a pas besoin. Réponse close par fastcgi_finish_request (PHP-FPM)
     * ou litespeed_finish_request ; sans elles, rien n'attend (Catalogue::$apresEnvoi : lecture faite avant la page).
     */
    private static function envoyer(string $page): void
    {
        echo $page;
        if (!Catalogue::aFaireApresEnvoi()) {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close(); // les autres requêtes du membre n'attendent pas la fin de la lecture
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        Catalogue::finirDifferes();
    }

}
