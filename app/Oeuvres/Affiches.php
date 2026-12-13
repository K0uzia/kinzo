<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Oeuvres;

use App\Core\Db;
use App\Core\HttpException;

/**
 * Affiches et images de fond des œuvres, servies par Kinzo (aucune adresse de visiteur chez TMDB).
 * Récupérées une fois chez TMDB à la taille affichée, converties en WebP (GD), rangées dans tmdb.dossier_images
 * (data/images/<version>/<genre>/<format>/<id>.webp, hors de public/ et de tout dossier vendor), gardées 6 mois au plus.
 * Formats jusqu'à trois fois la plus grande largeur affichée (écrans haute densité) ; fonds de 1920 et 2560 px tirés
 * de l'image d'origine de TMDB, réduite par GD, jamais agrandie. Un format absent est d'abord tiré de la plus petite copie
 * locale plus grande que lui (aucun appel à TMDB), sinon lu chez TMDB.
 * Format : WebP. AVIF (GD de PHP 8.3 sous Alpine le sait écrire) mesuré le 2026-12-08 : environ 22 % plus léger à qualité
 * égale (PSNR), au seuil des 20 % du kit, pour une balise picture à poser partout ; pas retenu pour l'instant.
 * Le chemin du fichier ne contient que des valeurs validées : genre et format en liste blanche, identifiant entier de la base.
 * Conversion reprise de la brique modules/vignettes-images (fichier temporaire puis renommage).
 */
final class Affiches
{
    /**
     * format => [colonne de la base, largeur, taille TMDB], par largeur croissante dans chaque colonne. a240 et f300 :
     * vignettes de téléphone (100 à 128 px affichés en densité 2), entre deux tailles de TMDB. e400 : miniature d'épisode
     * d'une grille de trois cartes (17 à 31 rem) en densité 1, au lieu de e600. a1140 : haut plein cadre
     * d'un téléphone de 360 à 390 px en densité 2 (environ 1 130 px utiles). f1440 : haut plein cadre d'un écran de
     * 1 290 à 1 440 px (au lieu de f1920).
     */
    public const FORMATS = [
        'a92' => ['affiche', 92, 'w92'],
        'a185' => ['affiche', 185, 'w185'],
        'a240' => ['affiche', 240, 'w342'],
        'a342' => ['affiche', 342, 'w342'],
        'a500' => ['affiche', 500, 'w500'],
        'a780' => ['affiche', 780, 'w780'],
        'a1140' => ['affiche', 1140, 'original'],
        'a1280' => ['affiche', 1280, 'original'],
        'f300' => ['fond', 300, 'w300'],
        'f480' => ['fond', 480, 'w780'],
        'f780' => ['fond', 780, 'w780'],
        'f1280' => ['fond', 1280, 'w1280'],
        'f1440' => ['fond', 1440, 'original'],
        'f1920' => ['fond', 1920, 'original'],
        'f2560' => ['fond', 2560, 'original'],
        'e185' => ['image', 185, 'w185'],
        'e300' => ['image', 300, 'w300'],
        'e400' => ['image', 400, 'original'],
        'e600' => ['image', 600, 'original'],
    ];
    /**
     * Formats proposés au navigateur (srcset), selon l'emplacement ; attributs() y ajoute les formats intermédiaires
     * (a240 entre a185 et a342, a1140, f1440).
     */
    public const AFFICHE = ['a185', 'a342', 'a500', 'a780'];
    public const AFFICHE_PETITE = ['a92', 'a185', 'a342'];
    /** Affiche plein écran (haut de page en portrait, téléphone à forte densité) : jusqu'à 1280 px, tirée de l'image d'origine. */
    public const AFFICHE_GRANDE = ['a342', 'a500', 'a780', 'a1280'];
    /**
     * Condition (attribut media) de l'affiche en portrait du haut des fiches (film, série, anime, saison), à la place du
     * fond en paysage : là où le cadre de l'image est plus haut que large. Dès 64 rem, le cadre est tout l'écran (portrait
     * suffit) ; en dessous, il fait la largeur de l'écran sur 32 rem de haut au plus (oeuvres.css, --h-image) : l'affiche
     * seulement sur un écran de téléphone (3/5 au plus). Sur une tablette en portrait (800 × 900), l'affiche découpée en
     * bande de 800 × 439 pesait 506 Ko (a1140) pour 37 % de sa hauteur ; le fond y montre l'image presque entière.
     */
    public const PORTRAIT = '(orientation: portrait) and (min-width: 64rem), (max-aspect-ratio: 3/5)';
    /**
     * Haut plein cadre en paysage, sizes="100vw" : sur un écran plus haut que 16:9, l'image en cover est agrandie d'environ
     * 10 % (1 280 × 800 : 1 280 px pour 1 422 utiles). La taille juste (177,78vh) mesurée le 2026-12-08 : fond 27 % plus
     * lourd à 1 280 px, sept fiches au-delà des 500 Ko au chargement ; gardé à 100vw.
     */
    public const FOND = ['f780', 'f1280', 'f1920', 'f2560'];
    /** Image 16:9 d'une carte, de la vignette de téléphone (8 rem) à la carte large d'un grand écran. */
    public const FOND_CARTE = ['f300', 'f480', 'f780', 'f1280'];
    /**
     * Miniature 16:9 d'un épisode (still_path de TMDB), en grand sur toute la liste (demande du 2026-12-09) : de 42 % d'une
     * carte de téléphone à toute la largeur d'une carte en grille (17 à 31 rem), densité 2 comprise : jusqu'à 600 px
     * (e400 ajouté entre e300 et e600 par completer).
     */
    public const EPISODE = ['e185', 'e300', 'e600'];
    /** genre => table (liste blanche : son nom entre dans le SQL). personne : photo de la distribution (formats portrait) ;
     * image : fond ou affiche supplémentaire d'une fiche ; episode : miniature d'un épisode (formats e*, colonne image,
     * réservés à ce genre). */
    private const GENRES = ['oeuvre' => 'oeuvres', 'saison' => 'saisons', 'personne' => 'personnes', 'image' => 'images_oeuvres', 'episode' => 'episodes'];
    /**
     * Cache du navigateur : 30 jours (une copie de TMDB ne se garde pas plus de 6 mois, tmdb.conservation_jours), sans
     * revalidation quand l'adresse porte la version juste (?v= change avec l'image) ; une autre adresse, un jour.
     */
    private const CACHE_SECONDES = 2592000;
    /**
     * Qualités WebP essayées dans l'ordre : 82 d'abord (skill web-media, photo) ; une grande image (BUDGET_PIXELS et plus)
     * qui dépasse BUDGET_OCTETS octets par pixel est refaite à la qualité suivante, 65 au plus bas. Le grain de pellicule
     * de certaines images de TMDB double leur poids à 82 (fond de FROM en 1280 px : 185 Ko, page à 538 Ko au chargement)
     * pour un grain qu'on ne voit pas sous le voile du haut de page ; mesuré le 2026-12-13 sur captures agrandies : peau,
     * cheveux et textures nets à 65. Une image ordinaire reste à 82 (médiane des fonds de 1280 px : 0,116 octet par pixel).
     */
    private const QUALITES = [82, 76, 70, 65];
    private const BUDGET_PIXELS = 500000;
    private const BUDGET_OCTETS = 0.13;
    /**
     * Version des fichiers : changer de formats ou de qualité la change, les anciennes copies sont refaites puis purgées.
     * Copies de VERSION_PRECEDENTE dans le budget : identiques à ce que la conversion actuelle ferait (même source, qualité
     * 82), reprises telles quelles (reprendre) au lieu d'être relues chez TMDB ; les autres sont refaites.
     */
    private const VERSION = 'v3';
    private const VERSION_PRECEDENTE = 'v2';
    /** Image d'origine trop grande pour la mémoire de PHP (pixels) : la taille w1280 de TMDB la remplace. */
    private const PIXELS_MAX = 10000000;
    /**
     * Largeur du conteneur principal (.conteneur de site.css : min(100% - 2rem, clamp(60rem, 86vw, 100rem))),
     * par largeur d'écran minimale en rem.
     */
    private const CONTENEUR = [[0.0, '100vw - 2rem'], [62.0, '60rem'], [69.77, '86vw'], [116.28, '100rem']];

    /**
     * Panne de TMDB constatée en servant une image (fichier panne-tmdb du dossier des images, daté) : pendant 5 minutes,
     * les pages ne proposent que les formats servis sans TMDB ; sans aucun, pas de balise d'image (le cadre seul, aussi
     * sans JavaScript) au lieu d'une image cassée.
     */
    private const PANNE_SECONDES = 300;

    /** Dossier des images (config tmdb.dossier_images ; les tests posent un dossier temporaire). */
    public static ?string $dossier = null;

    /** Conversions remises après l'envoi (apresEnvoi) : null, décidé au premier besoin ; les tests le posent. */
    public static ?bool $apresEnvoi = null;
    /** @var list<array{0: string, 1: int, 2: list<string>, 3: string}> genre, identifiant, formats, octets de l'origine */
    private static array $differes = [];

    /** Adresse publique de l'image, ou null si TMDB n'en a pas ; ?v= change quand TMDB change d'image. */
    public static function url(string $genre, int $id, string $format, ?string $chemin): ?string
    {
        if ($chemin === null || $chemin === '' || !self::accepte($genre, $format) || $id < 1) {
            return null;
        }
        return '/images/' . $genre . '/' . $id . '/' . $format . '.webp?v=' . self::empreinte($chemin);
    }

    /** Genre et format connus, et faits l'un pour l'autre : la colonne image n'existe que dans la table des épisodes. */
    private static function accepte(string $genre, string $format): bool
    {
        return isset(self::GENRES[$genre], self::FORMATS[$format]) && (self::FORMATS[$format][0] === 'image') === ($genre === 'episode');
    }

    /** Valeur de ?v= : change avec l'image de TMDB et avec la version des copies. */
    private static function empreinte(string $chemin): string
    {
        return substr(hash('sha256', self::VERSION . $chemin), 0, 8);
    }

    /** En-tête Cache-Control d'une image : $aJour quand l'adresse demandée porte la version de l'image servie. */
    public static function cache(bool $aJour): string
    {
        return $aJour ? 'public, max-age=' . self::CACHE_SECONDES . ', immutable' : 'public, max-age=86400';
    }

    /** Vrai pendant PANNE_SECONDES après un échec de TMDB au service d'une image. */
    private static function enPanne(): bool
    {
        $f = self::racine() . '/panne-tmdb';
        return is_file($f) && (int) filemtime($f) > time() - self::PANNE_SECONDES;
    }

    /**
     * TMDB en panne : formats gardés seulement s'ils se servent sans elle (copie faite, ou tirée d'une copie locale plus
     * grande) ; liste vide, pas d'image. Sinon la liste telle quelle (aucune lecture de fichier).
     * @param list<string> $formats @return list<string>
     */
    private static function locaux(string $genre, int $id, array $formats): array
    {
        if (!isset(self::GENRES[$genre]) || $id < 1 || !self::enPanne()) {
            return $formats;
        }
        return array_values(array_filter($formats, static fn (string $f): bool => self::accepte($genre, $f)
            && (is_file(self::fichier($genre, $id, $f)) || self::reprendre($genre, $id, $f) || self::copieLocale($genre, $id, $f) !== null)));
    }

    /**
     * Liste de formats complétée des formats de la même colonne compris entre le plus petit et le plus grand demandés,
     * par largeur croissante : le navigateur choisit au plus près de la taille affichée.
     * @param list<string> $formats @return list<string>
     */
    private static function completer(array $formats): array
    {
        $colonnes = array_unique(array_map(static fn (string $f): ?string => self::FORMATS[$f][0] ?? null, $formats));
        if (count($formats) < 2 || count($colonnes) !== 1 || $colonnes[0] === null) {
            return $formats;
        }
        $largeurs = array_map(static fn (string $f): int => self::FORMATS[$f][1], $formats);
        [$min, $max] = [min($largeurs), max($largeurs)];
        return array_keys(array_filter(self::FORMATS, static fn (array $d): bool => $d[0] === $colonnes[0] && $d[1] >= $min && $d[1] <= $max));
    }

    /**
     * Attributs src, srcset et sizes d'une image en plusieurs formats, prêts à insérer, ou null sans image.
     * @param list<string> $formats du plus petit au plus grand ; le premier sert de src ; complétés (completer)
     */
    public static function attributs(string $genre, int $id, array $formats, ?string $chemin, string $sizes): ?string
    {
        $formats = self::locaux($genre, $id, self::completer($formats));
        $src = self::url($genre, $id, $formats[0] ?? '', $chemin);
        if ($src === null) {
            return null;
        }
        $candidats = [];
        foreach ($formats as $f) {
            $candidats[] = e((string) self::url($genre, $id, $f, $chemin)) . ' ' . self::FORMATS[$f][1] . 'w';
        }
        return 'src="' . e($src) . '"' . (count($candidats) > 1 ? ' srcset="' . implode(', ', $candidats) . '" sizes="' . e($sizes) . '"' : '');
    }

    /**
     * Image sous la première vue, posée par site.js à l'approche (template[data-approche]) : jamais chargée avec la page,
     * même quand un outil force le chargement des images paresseuses ; noscript sans JavaScript. $img : balise déjà échappée.
     */
    public static function differee(string $img): string
    {
        return '<template data-approche>' . $img . '</template><noscript>' . $img . '</noscript>';
    }

    /**
     * Adresses d'une image pour un client JavaScript (fenêtre de recherche) : src et srcset, ou null sans image.
     * @param list<string> $formats du plus petit au plus grand
     * @return ?array{src: string, srcset: string}
     */
    public static function sourcesJson(string $genre, int $id, array $formats, ?string $chemin): ?array
    {
        $formats = self::locaux($genre, $id, self::completer($formats));
        $src = self::url($genre, $id, $formats[0] ?? '', $chemin);
        if ($src === null) {
            return null;
        }
        $candidats = array_map(static fn (string $f): string => self::url($genre, $id, $f, $chemin) . ' ' . self::FORMATS[$f][1] . 'w', $formats);
        return ['src' => $src, 'srcset' => implode(', ', $candidats)];
    }

    /**
     * Attributs srcset et sizes seuls, pour l'élément source d'un picture (autre cadrage selon l'écran), ou null sans image.
     * @param list<string> $formats du plus petit au plus grand
     */
    public static function sources(string $genre, int $id, array $formats, ?string $chemin, string $sizes): ?string
    {
        $attributs = self::attributs($genre, $id, $formats, $chemin, $sizes);
        return $attributs !== null && count($formats) > 1 ? (string) preg_replace('/^src="[^"]*" /', '', $attributs) : null;
    }

    /**
     * Attribut sizes d'une image qui remplit une colonne d'une grille posée dans le conteneur principal : la largeur
     * réelle de la colonne à chaque largeur d'écran, recopiée des règles CSS de la grille.
     * @param list<array{0: float, 1: int, 2: float}> $paliers [largeur d'écran minimale en rem, colonnes, écart en rem], croissants, le premier à 0
     */
    public static function sizesGrille(array $paliers): string
    {
        $bornes = array_unique(array_merge(array_column(self::CONTENEUR, 0), array_map('floatval', array_column($paliers, 0))), SORT_REGULAR);
        rsort($bornes);
        $parties = [];
        foreach ($bornes as $b) {
            $c = '';
            foreach (self::CONTENEUR as [$min, $largeur]) {
                $c = $min <= $b ? $largeur : $c;
            }
            [$n, $ecart] = [1, 0.0];
            foreach ($paliers as [$min, $colonnes, $e]) {
                [$n, $ecart] = $min <= $b ? [$colonnes, $e] : [$n, $ecart];
            }
            $retrait = ($n - 1) * $ecart;
            $taille = $n === 1 ? (str_contains($c, ' ') ? 'calc(' . $c . ')' : $c)
                : 'calc((' . $c . ($retrait > 0 ? ' - ' . self::nombre($retrait) . 'rem' : '') . ') / ' . $n . ')';
            $parties[] = ($b > 0 ? '(min-width: ' . self::nombre($b) . 'rem) ' : '') . $taille;
        }
        return implode(', ', $parties);
    }

    /**
     * Attribut sizes d'une grille repeat(auto-fill, minmax($colonne, 1fr)) dans le conteneur principal : autant de
     * colonnes que la largeur en laisse passer, calculées palier par palier.
     */
    public static function sizesRemplissage(float $colonne, float $ecart): string
    {
        $paliers = [[0.0, 1, $ecart]];
        for ($n = 2; $n <= 20; $n++) {
            $seuil = $n * $colonne + ($n - 1) * $ecart; // largeur du conteneur qui loge $n colonnes
            if ($seuil > 100) {
                break;
            }
            $ecran = $seuil <= 60 ? $seuil + 2 : $seuil / 0.86;
            $paliers[] = [ceil($ecran * 100) / 100, $n, $ecart];
        }
        return self::sizesGrille($paliers);
    }

    private static function nombre(float $x): string
    {
        return rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.');
    }

    /**
     * Route /images/{genre}/{id}/{format}.webp : fichier en cache, sinon tiré d'une copie locale plus grande, sinon lu
     * chez TMDB, converti puis servi.
     */
    public static function servir(string $genre, string $id, string $format): void
    {
        if (!self::accepte($genre, $format) || preg_match('/^[1-9][0-9]{0,9}$/', $id) !== 1 || ($genre === 'episode' && !Catalogue::imagesEpisodes())) {
            throw HttpException::notFound();
        }
        $id = (int) $id;
        $fichier = self::fichier($genre, $id, $format);
        [$colonne, $largeur, $taille] = self::FORMATS[$format];
        if (!is_file($fichier) && $genre === 'oeuvre' && $colonne === 'fond') {
            self::choisirFond($id);
        }
        $chemin = Db::run('SELECT ' . $colonne . ' FROM ' . self::GENRES[$genre] . ' WHERE id = ?', [$id])->fetchColumn();
        if (!is_string($chemin) || $chemin === '') {
            throw HttpException::notFound();
        }
        if (!is_file($fichier)) {
            self::reprendre($genre, $id, $format);
        }
        if (!is_file($fichier) && ($locale = self::copieLocale($genre, $id, $format)) !== null
            && self::convertir((string) file_get_contents($locale), $largeur, $fichier)) {
            // Même âge que la copie d'origine : la purge des 6 mois (TMDB API Terms §1.C) la retire en même temps.
            touch($fichier, (int) filemtime($locale));
        }
        if (!is_file($fichier)) {
            try {
                try {
                    $octets = Catalogue::source()->image($chemin, $taille);
                } catch (SourceIndisponible $e) {
                    // Image d'origine au-delà de la taille lue (tmdb.max_octets) : repli sur w1280 juste dessous.
                    if ($taille !== 'original') {
                        throw $e;
                    }
                    error_log('Image TMDB d\'origine écartée : ' . $e->getMessage());
                    $octets = null;
                }
                $ok = $octets !== null && self::convertir($octets, $largeur, $fichier);
                if ($taille === 'original') {
                    // Une seule lecture de l'image d'origine pour les formats qui en viennent ; trop lourde : la plus
                    // grande taille nommée de TMDB (w1280 pour un fond, w780 pour une affiche, w300 pour une miniature).
                    if (!$ok) {
                        $octets = Catalogue::source()->image($chemin, match ($colonne) {
                            'affiche' => 'w780',
                            'image' => 'w300',
                            default => 'w1280',
                        });
                        $ok = $octets !== null && self::convertir($octets, $largeur, $fichier);
                    }
                    $autres = array_keys(array_filter(self::FORMATS, static fn (array $d, string $autre): bool
                        => $autre !== $format && $d[0] === $colonne && $d[2] === 'original', ARRAY_FILTER_USE_BOTH));
                    if ($ok && $autres !== []) {
                        self::apresEnvoi($genre, $id, $autres, (string) $octets);
                    }
                }
            } catch (SourceIndisponible $e) {
                error_log('Image TMDB indisponible : ' . $e->getMessage());
                if (is_dir(self::racine()) || mkdir(self::racine(), 0775, true)) {
                    touch(self::racine() . '/panne-tmdb');
                }
                header('Retry-After: 60');
                throw new HttpException(503, 'Image indisponible pour le moment.');
            }
            if (!$ok) {
                throw HttpException::notFound();
            }
        }
        $modifie = (int) filemtime($fichier);
        header('Content-Type: image/webp');
        $v = $_GET['v'] ?? null;
        header('Cache-Control: ' . self::cache(is_string($v) && hash_equals(self::empreinte($chemin), $v)));
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modifie) . ' GMT');
        $depuis = strtotime((string) ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));
        if ($depuis !== false && $depuis >= $modifie) {
            http_response_code(304);
            return;
        }
        header('Content-Length: ' . (string) filesize($fichier));
        readfile($fichier);
    }

    /**
     * Autres formats tirés de la même lecture de l'image d'origine que celui servi : convertis une fois la réponse close
     * (PHP-FPM, LiteSpeed), pour que l'image demandée parte sans attendre leur conversion (environ 1,3 s pour un fond de
     * 3840 px). Ailleurs (serveur de développement d'un seul processus, ligne de commande), rien : chacun est fait à sa
     * première demande. Même protection que toute copie (fichier temporaire puis renommage), même conservation (6 mois).
     * @param list<string> $formats
     */
    private static function apresEnvoi(string $genre, int $id, array $formats, string $octets): void
    {
        self::$apresEnvoi ??= PHP_SAPI !== 'cli' && (function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'));
        if (!self::$apresEnvoi) {
            return;
        }
        if (self::$differes === []) {
            register_shutdown_function(static function (): void {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                } elseif (function_exists('litespeed_finish_request')) {
                    litespeed_finish_request();
                }
                self::finirDifferes();
            });
        }
        self::$differes[] = [$genre, $id, $formats, $octets];
    }

    /** Conversions en attente faites maintenant (fin de requête ; les tests l'appellent). */
    public static function finirDifferes(): void
    {
        while (($attente = array_shift(self::$differes)) !== null) {
            [$genre, $id, $formats, $octets] = $attente;
            foreach ($formats as $f) {
                if (!is_file(self::fichier($genre, $id, $f))) {
                    self::convertir($octets, self::FORMATS[$f][1], self::fichier($genre, $id, $f));
                }
            }
        }
    }

    /**
     * Image reçue (JPEG, PNG ou WebP) réduite à $largeur au plus et écrite en WebP dans $cible.
     * Faux sans GD avec WebP, pour une image illisible ou démesurée (dimensions lues avant le décodage).
     */
    public static function convertir(string $octets, int $largeur, string $cible): bool
    {
        if (!function_exists('imagewebp') || !function_exists('imagecreatefromstring')) {
            error_log('Conversion d\'image impossible : GD avec WebP absent.');
            return false;
        }
        $info = getimagesizefromstring($octets);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] > 5000 || $info[1] > 5000 || $info[0] * $info[1] > self::PIXELS_MAX) {
            return false;
        }
        set_error_handler(static fn (): bool => true); // image corrompue : avertissement de GD ignoré, échec traité plus bas
        try {
            $image = imagecreatefromstring($octets);
        } finally {
            restore_error_handler();
        }
        if ($image === false) {
            return false;
        }
        if ($info[0] > $largeur) {
            $reduite = imagescale($image, $largeur, max(1, (int) round($info[1] * $largeur / $info[0])), IMG_BICUBIC);
            unset($image);
            if ($reduite === false) {
                return false;
            }
            $image = $reduite;
        }
        $dossier = dirname($cible);
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            return false;
        }
        // Fichier temporaire puis renommage : deux visites simultanées ne servent jamais une image à moitié écrite.
        $temporaire = $cible . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $pixels = imagesx($image) * imagesy($image);
        $ok = false;
        foreach (self::QUALITES as $qualite) {
            clearstatcache(true, $temporaire);
            $ok = imagewebp($image, $temporaire, $qualite);
            if (!$ok || !self::horsBudget($pixels, (int) filesize($temporaire))) {
                break;
            }
        }
        $ok = $ok && rename($temporaire, $cible);
        unset($image);
        if (!$ok && is_file($temporaire)) {
            unlink($temporaire);
        }
        return $ok;
    }

    /**
     * Fond d'un film choisi parmi les images proposées par TMDB (oeuvres.fonds), à la première copie : la plus lisible,
     * mesurée avec GD sur une copie réduite (w300). Le choix est écrit dans oeuvres.fond et fonds passe à « [] » (choix fait).
     * Rien à choisir (une seule image, GD absent) : l'image par défaut reste. TMDB muet : choix remis à plus tard.
     */
    public static function choisirFond(int $id): void
    {
        $ligne = Db::run('SELECT fond, fonds FROM oeuvres WHERE id = ?', [$id])->fetch();
        if (!$ligne || !is_string($ligne['fonds']) || $ligne['fonds'] === '[]') {
            return;
        }
        $candidats = array_values(array_filter((array) json_decode($ligne['fonds'], true),
            static fn ($c): bool => is_string($c) && preg_match('#^/[A-Za-z0-9_-]{1,80}\.(jpe?g|png|webp)$#', $c) === 1));
        $meilleur = is_string($ligne['fond']) ? $ligne['fond'] : ($candidats[0] ?? null);
        $score = -1.0;
        if (function_exists('imagecreatefromstring')) {
            foreach ($candidats as $c) {
                try {
                    $octets = Catalogue::source()->image($c, 'w300');
                } catch (SourceIndisponible $e) {
                    error_log('Choix du fond, TMDB indisponible : ' . $e->getMessage());
                    return;
                }
                $l = $octets !== null ? self::luminance($octets) : null;
                if ($l !== null && self::lisibilite($l) > $score) {
                    $score = self::lisibilite($l);
                    $meilleur = $c;
                }
            }
        }
        if (Db::run('UPDATE oeuvres SET fond = ?, fonds = ? WHERE id = ? AND fonds = ?', [$meilleur, '[]', $id, $ligne['fonds']])->rowCount() === 1 && $meilleur !== $ligne['fond']) {
            foreach (self::FORMATS as $format => [$colonne]) {
                foreach ([self::VERSION, self::VERSION_PRECEDENTE] as $version) {
                    if ($colonne === 'fond' && is_file($f = self::fichierVersion($version, 'oeuvre', $id, $format))) {
                        unlink($f);
                    }
                }
            }
        }
    }

    /** Luminance moyenne d'une image, de 0 (noir) à 1 (blanc), mesurée sur une réduction à 32 px de large ; null si illisible. */
    public static function luminance(string $octets): ?float
    {
        $info = getimagesizefromstring($octets);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] > 5000 || $info[1] > 5000) {
            return null;
        }
        set_error_handler(static fn (): bool => true); // image corrompue : avertissement de GD ignoré, échec traité plus bas
        try {
            $image = imagecreatefromstring($octets);
        } finally {
            restore_error_handler();
        }
        if ($image === false) {
            return null;
        }
        $petite = imagescale($image, 32, max(1, (int) round($info[1] * 32 / $info[0])));
        unset($image);
        if ($petite === false) {
            return null;
        }
        $somme = 0.0;
        $l = imagesx($petite);
        $h = imagesy($petite);
        for ($x = 0; $x < $l; $x++) {
            for ($y = 0; $y < $h; $y++) {
                $c = imagecolorat($petite, $x, $y);
                $somme += 0.2126 * (($c >> 16) & 0xFF) + 0.7152 * (($c >> 8) & 0xFF) + 0.0722 * ($c & 0xFF);
            }
        }
        return $somme / (255 * $l * $h);
    }

    /**
     * Lisibilité d'une image de fond selon sa luminance : la plus lumineuse l'emporte jusqu'à 0,6 ; au-delà elle perd,
     * car une image trop claire délave le dégradé sombre qui porte le titre blanc.
     */
    public static function lisibilite(float $luminance): float
    {
        return min($luminance, 1.2 - $luminance);
    }

    /** Images d'une œuvre ou d'une saison supprimées (image changée chez TMDB, fiche purgée). */
    public static function supprimer(string $genre, int $id): void
    {
        if (!isset(self::GENRES[$genre]) || $id < 1) {
            return;
        }
        foreach (array_keys(self::FORMATS) as $format) {
            // Copie de la version précédente aussi : gardée, elle serait reprise (reprendre) à la place de la nouvelle image.
            foreach ([self::VERSION, self::VERSION_PRECEDENTE] as $version) {
                $f = self::accepte($genre, $format) ? self::fichierVersion($version, $genre, $id, $format) : '';
                if ($f !== '' && is_file($f)) {
                    unlink($f);
                }
            }
        }
    }

    /**
     * Images de plus de $jours jours supprimées (relues chez TMDB à la visite suivante), ainsi que les copies d'une
     * version précédente (anciens formats ou ancienne qualité), sauf celles de VERSION_PRECEDENTE encore valables : reprises
     * (reprendre). Renvoie le nombre supprimé.
     */
    public static function purger(int $jours): int
    {
        $limite = time() - $jours * 86400;
        $n = 0;
        $dossiers = array_merge([self::racine()], glob(self::racine() . '/v*', GLOB_ONLYDIR) ?: []);
        foreach ($dossiers as $dossier) {
            $actuel = basename($dossier) === self::VERSION;
            $precedente = basename($dossier) === self::VERSION_PRECEDENTE;
            foreach (array_keys(self::GENRES) as $genre) {
                foreach (glob($dossier . '/' . $genre . '/*/*.webp') ?: [] as $f) {
                    $format = basename(dirname($f));
                    $id = basename($f, '.webp');
                    if ($precedente && filemtime($f) >= $limite && self::accepte($genre, $format) && preg_match('/^[1-9][0-9]{0,9}$/', $id) === 1
                        && !is_file(self::fichier($genre, (int) $id, $format)) && self::reprendre($genre, (int) $id, $format)) {
                        continue;
                    }
                    if ((!$actuel || filemtime($f) < $limite) && is_file($f) && unlink($f)) {
                        $n++;
                    }
                }
            }
        }
        return $n;
    }

    /** Grande image (BUDGET_PIXELS et plus) au-delà de BUDGET_OCTETS octets par pixel : refaite à une qualité plus basse. */
    private static function horsBudget(int $pixels, int $octets): bool
    {
        return $pixels >= self::BUDGET_PIXELS && $octets > $pixels * self::BUDGET_OCTETS;
    }

    /**
     * Copie de VERSION_PRECEDENTE déplacée dans la version actuelle quand elle tient dans le budget (même octets que la
     * conversion actuelle) ; même date de fichier, pour que la purge des 6 mois la retire au même jour. Faux sans copie
     * précédente ou hors budget : l'image est refaite (copie locale plus grande, sinon TMDB).
     */
    private static function reprendre(string $genre, int $id, string $format): bool
    {
        $ancien = self::fichierVersion(self::VERSION_PRECEDENTE, $genre, $id, $format);
        $info = is_file($ancien) ? getimagesize($ancien) : false;
        if ($info === false || self::horsBudget($info[0] * $info[1], (int) filesize($ancien))) {
            return false;
        }
        $cible = self::fichier($genre, $id, $format);
        $dossier = dirname($cible);
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            return false;
        }
        set_error_handler(static fn (): bool => true); // deux visites simultanées : la seconde ne trouve plus l'ancienne copie
        try {
            rename($ancien, $cible);
        } finally {
            restore_error_handler();
        }
        return is_file($cible);
    }

    /** Plus petite copie déjà faite de la même image, plus large que $format (réduite par GD au lieu d'un appel à TMDB). */
    private static function copieLocale(string $genre, int $id, string $format): ?string
    {
        [$colonne, $largeur] = self::FORMATS[$format];
        foreach (self::FORMATS as $autre => [$col, $l]) {
            if ($col === $colonne && $l > $largeur && is_file($f = self::fichier($genre, $id, $autre))) {
                return $f;
            }
        }
        return null;
    }

    public static function fichier(string $genre, int $id, string $format): string
    {
        return self::fichierVersion(self::VERSION, $genre, $id, $format);
    }

    private static function fichierVersion(string $version, string $genre, int $id, string $format): string
    {
        if (!self::accepte($genre, $format) || $id < 1) {
            throw new \InvalidArgumentException('Image inconnue.');
        }
        return self::racine() . '/' . $version . '/' . $genre . '/' . $format . '/' . $id . '.webp';
    }

    private static function racine(): string
    {
        return rtrim(self::$dossier ?? (string) config('tmdb.dossier_images', ROOT . '/data/images'), '/\\');
    }
}
