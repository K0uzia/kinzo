<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Données des œuvres (TMDB, API v3). Inclus par config/app.php : 'tmdb' => require __DIR__ . '/tmdb.php'.
 * Aucun secret ici : le jeton de lecture (TMDB_API_READ, prioritaire) ou la clé v3 (TMDB_API_KEY) vivent dans le .env.
 * Tous les appels partent du serveur : aucune adresse IP de visiteur n'arrive chez TMDB.
 */
return [
    'api' => 'https://api.themoviedb.org/3',
    'images' => 'https://image.tmdb.org/t/p',
    'langue' => 'fr-FR',
    // Délai d'attente d'un appel, en secondes : au-delà, la page affiche l'erreur du site.
    'delai' => 4,
    // Taille maximale d'une réponse lue, en octets (fiche, saison, image).
    'max_octets' => 3 * 1024 * 1024,

    // Fiche relue chez TMDB à la visite si elle a plus de ce nombre de jours (sinon servie depuis la base).
    'rafraichir_jours' => 7,
    // Saison dont aucun épisode n'a ni image ni résumé : relue après ce nombre de jours (TMDB complété entre-temps).
    'rafraichir_vides_jours' => 1,
    // Tâche planifiée : fiches de plus de ce nombre de jours rafraîchies, par lots, avant la limite de conservation.
    'cron_rafraichir_jours' => 150,
    'cron_lot' => 40,
    // Conservation maximale de tout contenu venu de TMDB (API Terms §1.C : 6 mois au plus), images comprises.
    'conservation_jours' => 180,

    // Tendances de la semaine (accueil public) : relues après ce nombre d'heures ; après un échec, nouvel essai après
    // ce nombre de minutes ; liste plus vieille que ce nombre de jours plus montrée (section masquée).
    'tendances_heures' => 24,
    'tendances_essai_minutes' => 60,
    'tendances_garde_jours' => 7,
    'connus_heures' => 168,
    // Recommandations de TMDB pour une œuvre (accueil « Pour toi ») : relues après ce nombre d'heures ; au plus ce nombre
    // d'appels à TMDB par affichage de l'accueil (les autres œuvres sources servent leur copie en base).
    'recommandations_heures' => 24,
    'recommandations_appels' => 2,

    // Genres des résultats de liste (recherche, tendances, recommandations), donnés par identifiant : nom envoyé par TMDB
    // en français, ensuite simplifié par la table genres ci-dessous. Identifiants stables de TMDB (GET /genre/movie|tv/list).
    'genres_ids' => [
        28 => 'Action', 12 => 'Aventure', 16 => 'Animation', 35 => 'Comédie', 80 => 'Crime', 99 => 'Documentaire',
        18 => 'Drame', 10751 => 'Familial', 14 => 'Fantastique', 36 => 'Histoire', 27 => 'Horreur', 10402 => 'Musique',
        9648 => 'Mystère', 10749 => 'Romance', 878 => 'Science-Fiction', 10770 => 'Téléfilm', 53 => 'Thriller',
        10752 => 'Guerre', 37 => 'Western', 10759 => 'Action & Adventure', 10762 => 'Kids', 10763 => 'News',
        10764 => 'Reality', 10765 => 'Science-Fiction & Fantastique', 10766 => 'Soap', 10767 => 'Talk',
        10768 => 'Guerre & Politique',
    ],

    // Genres : TMDB a deux listes, films et séries, et renvoie pour les séries des genres combinés ou non traduits.
    // Chaque nom reçu de TMDB (clé) est remplacé par un ou plusieurs genres simples, en français, ceux des films ;
    // un nom absent de la table est gardé tel quel. Lu par App\Oeuvres\Format::genres() (fiches et Mes stats).
    'genres' => [
        'Action & Adventure' => ['Action', 'Aventure'],
        'Sci-Fi & Fantasy' => ['Science-fiction', 'Fantastique'],
        'Science-Fiction & Fantastique' => ['Science-fiction', 'Fantastique'],
        'Science-Fiction' => ['Science-fiction'],
        'Science Fiction' => ['Science-fiction'],
        'War & Politics' => ['Guerre', 'Politique'],
        'Guerre & Politique' => ['Guerre', 'Politique'],
        'Kids' => ['Jeunesse'],
        'News' => ['Actualités'],
        'Reality' => ['Téléréalité'],
        'Soap' => ['Feuilleton'],
        'Talk' => ['Talk-show'],
        'Action' => ['Action'],
        'Adventure' => ['Aventure'],
        'Animation' => ['Animation'],
        'Comedy' => ['Comédie'],
        'Crime' => ['Crime'],
        'Documentary' => ['Documentaire'],
        'Drama' => ['Drame'],
        'Family' => ['Familial'],
        'Fantasy' => ['Fantastique'],
        'History' => ['Histoire'],
        'Horror' => ['Horreur'],
        'Music' => ['Musique'],
        'Mystery' => ['Mystère'],
        'Romance' => ['Romance'],
        'TV Movie' => ['Téléfilm'],
        'War' => ['Guerre'],
        'Western' => ['Western'],
    ],

    // Recherche et découverte (page /recherche/ et fenêtre de recherche) : réponse de TMDB gardée ce nombre de minutes
    // (même demande, aucun nouvel appel) ; au plus recherche_limite demandes qui appellent TMDB par adresse IP en
    // recherche_limite_minutes minutes (un visiteur sans compte déclenche ces appels).
    'recherche_minutes' => 60,
    'recherche_limite' => 120,
    'recherche_limite_minutes' => 10,
    // Tri « Note » de la recherche et de la découverte : nombre minimal de votes TMDB par média pour être classé (en
    // dessous, le titre passe après les autres dans une recherche et n'est pas proposé en découverte).
    'note_votes_min' => ['film' => 300, 'serie' => 200],

    // « Dans le même esprit » d'une fiche : une découverte de TMDB (/discover) construite sur l'œuvre, lue une fois par
    // relecture de la fiche (Catalogue::requeteEsprit) : au plus esprit_mots_cles mots-clés de l'œuvre (l'un ou l'autre),
    // dans l'ordre de TMDB, sans les mots-clés qui ne disent rien du sujet (esprit_mots_exclus, noms anglais de TMDB) ;
    // titres d'au moins esprit_votes_min votes ; moins de esprit_min titres retenus : la liste n'est pas montrée.
    'esprit_mots_cles' => 5,
    'esprit_votes_min' => ['film' => 200, 'serie' => 100],
    'esprit_min' => 3,
    'esprit_mots_exclus' => [
        'duringcreditsstinger', 'aftercreditsstinger', 'post-credits scene', 'mid-credits scene', 'woman director',
        'female protagonist', 'male protagonist', 'based on novel or book', 'based on comic', 'based on manga',
        'based on light novel', 'based on video game', 'based on true story', 'based on young adult novel',
        'based on short story', 'based on play or musical', 'based on tv series', 'based on children\'s book', 'sequel',
        'prequel', 'remake', 'live action remake', 'reboot', 'spin off', 'anime', 'animation', 'cartoon', 'cgi',
        'cgi animation', 'computer animation', '3d', 'adult animation', 'shounen', 'shoujo', 'seinen', 'josei',
        'independent film', 'short film', 'black and white', 'miniseries', 'tv movie', 'web series',
    ],

    // Genres du filtre de la recherche : slug de l'adresse => [nom affiché, genres TMDB des films, genres TMDB des séries]
    // (GET /genre/movie|tv/list). Un genre sans équivalent chez les séries (ou les films) écarte ce média du résultat.
    'genres_filtre' => [
        'action' => ['Action', [28], [10759]],
        'animation' => ['Animation', [16], [16]],
        'aventure' => ['Aventure', [12], [10759]],
        'comedie' => ['Comédie', [35], [35]],
        'crime' => ['Crime', [80], [80]],
        'documentaire' => ['Documentaire', [99], [99]],
        'drame' => ['Drame', [18], [18]],
        'familial' => ['Familial', [10751], [10751, 10762]],
        'fantastique' => ['Fantastique', [14], [10765]],
        'guerre' => ['Guerre', [10752], [10768]],
        'histoire' => ['Histoire', [36], []],
        'horreur' => ['Horreur', [27], []],
        'musique' => ['Musique', [10402], []],
        'mystere' => ['Mystère', [9648], [9648]],
        'romance' => ['Romance', [10749], []],
        'science-fiction' => ['Science-fiction', [878], [10765]],
        'thriller' => ['Thriller', [53], []],
        'western' => ['Western', [37], [37]],
    ],

    // Catégories du filtre de la recherche quand le type est Anime (liste « Catégorie », décision du 2026-12-13) : slug de
    // l'adresse => [nom affiché, films, séries], chaque média décrit par 'genres' (genres TMDB, toujours appliqués) ou
    // 'mots' (mots-clés TMDB, l'un ou l'autre ; /discover seulement : la recherche par titre de TMDB ne les renvoie pas).
    // Un média sans description est écarté du résultat. Les anime restent l'animation japonaise (genre 16, langue ja).
    // Publics et univers : seulement les plus connus et les plus regardés, mesurés le 2026-12-13 (nombre de séries du
    // mot-clé sur TMDB, titres et membres sur MyAnimeList) ; écartés : josei (49 séries sur TMDB), magical girl et idol
    // (peu regardés hors d'une ou deux licences), ecchi et hentai (jamais). Genres : ceux des genres_filtre qui ont un sens
    // pour un anime, mêmes slugs (le choix reste quand on change de type) ; Romance et Horreur n'existent pas chez les séries
    // de TMDB : mot-clé pour elles. Mots-clés : https://www.themoviedb.org/keyword/<id>.
    'categories_anime' => [
        'shonen' => ['Shōnen', ['mots' => [207826]], ['mots' => [207826]]],
        'seinen' => ['Seinen', ['mots' => [195668]], ['mots' => [195668]]],
        'shojo' => ['Shōjo', ['mots' => [206437]], ['mots' => [206437]]],
        'action' => ['Action', ['genres' => [28]], ['genres' => [10759]]],
        'aventure' => ['Aventure', ['genres' => [12]], ['genres' => [10759]]],
        'comedie' => ['Comédie', ['genres' => [35]], ['genres' => [35]]],
        'crime' => ['Crime', ['genres' => [80]], ['genres' => [80]]],
        'drame' => ['Drame', ['genres' => [18]], ['genres' => [18]]],
        'familial' => ['Familial', ['genres' => [10751]], ['genres' => [10751, 10762]]],
        'fantastique' => ['Fantastique', ['genres' => [14]], ['genres' => [10765]]],
        'guerre' => ['Guerre', ['genres' => [10752]], ['genres' => [10768]]],
        'horreur' => ['Horreur', ['genres' => [27]], ['mots' => [315058]]],
        'isekai' => ['Isekai', ['mots' => [237451]], ['mots' => [237451]]],
        'mecha' => ['Mecha', ['mots' => [10046]], ['mots' => [10046]]],
        'mystere' => ['Mystère', ['genres' => [9648]], ['genres' => [9648]]],
        'psychologique' => ['Psychologique', ['mots' => [272553]], ['mots' => [272553]]],
        'romance' => ['Romance', ['genres' => [10749]], ['mots' => [9840]]],
        'science-fiction' => ['Science-fiction', ['genres' => [878]], ['genres' => [10765]]],
        'sport' => ['Sport', ['mots' => [6075]], ['mots' => [6075]]],
        'surnaturel' => ['Surnaturel', ['mots' => [6152]], ['mots' => [6152]]],
        'tranche-de-vie' => ['Tranche de vie', ['mots' => [9914]], ['mots' => [9914]]],
    ],

    // Dossier des affiches converties en WebP (jamais versionné, hors de public/ et de tout dossier vendor). Les fichiers
    // portent l'identifiant de la base : un serveur d'essai sur une copie de la base prend son propre dossier (IMAGES_DIR).
    'dossier_images' => ($_ENV['IMAGES_DIR'] ?? '') !== '' ? $_ENV['IMAGES_DIR'] : dirname(__DIR__) . '/data/images',
];
