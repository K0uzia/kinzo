<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Défis (F24) et badges (F18), V3 (décision du 2026-12-07). Lu par config('defis.…') (config/app.php l'inclut).
 * Calendrier de Kinzo : un défi par mois, revenu chaque année (adresse /defis/<slug>-<année>/), du premier au dernier
 * jour du mois, heure de Paris. Proposition de l'agent du 2026-12-07, à faire valider par l'humain sur le serveur de
 * développement (thèmes, objectifs, textes) : rien n'est encore décidé.
 * Chaque défi : slug (minuscules, mots séparés par « - », jamais terminé par une année), nom, phrase, mesure (titres :
 * films vus, séries ou anime avancés d'au moins un épisode pendant le mois ; episodes ; heures), objectif, et sa règle :
 * type (film, serie, anime ; absent : tous), genre (clé de config tmdb.genres_filtre ; absent : tous), incontournable
 * (slug de config/listes.php : seuls ses titres comptent). Une entrée mal formée est écartée et journalisée.
 * Tout se calcule depuis les visionnages datés du membre : rien n'est saisi à la main.
 */
return [
    'calendrier' => [
        1 => ['slug' => 'janvier-anime', 'nom' => 'Janvier en anime', 'phrase' => 'Il fait froid dehors, il fait chaud au Japon : 30 épisodes d\'anime avant février.', 'mesure' => 'episodes', 'objectif' => 30, 'type' => 'anime'],
        2 => ['slug' => 'fevrier-romance', 'nom' => 'Février romantique', 'phrase' => 'Huit films d\'amour. Les mouchoirs ne sont pas fournis.', 'mesure' => 'titres', 'objectif' => 8, 'type' => 'film', 'genre' => 'romance'],
        3 => ['slug' => 'mars-science-fiction', 'nom' => 'Mars, planète SF', 'phrase' => 'Huit films de science-fiction, décollage immédiat.', 'mesure' => 'titres', 'objectif' => 8, 'type' => 'film', 'genre' => 'science-fiction'],
        4 => ['slug' => 'avril-comedie', 'nom' => 'Avril, poisson compris', 'phrase' => 'Dix comédies, films ou séries. Rire compte double, mais pas dans le calcul.', 'mesure' => 'titres', 'objectif' => 10, 'genre' => 'comedie'],
        5 => ['slug' => 'mai-animation', 'nom' => 'Mai des classiques animés', 'phrase' => 'Six films des 100 classiques de l\'animation.', 'mesure' => 'titres', 'objectif' => 6, 'type' => 'film', 'incontournable' => 'animation'],
        6 => ['slug' => 'juin-series', 'nom' => 'Juin des séries', 'phrase' => 'Cinquante épisodes de séries avant l\'été. Un épisode de plus, et au lit.', 'mesure' => 'episodes', 'objectif' => 50, 'type' => 'serie'],
        7 => ['slug' => 'juillet-action', 'nom' => 'Juillet explosif', 'phrase' => 'Dix films d\'action. Les explosions comptent pour du beurre, les films pour de vrai.', 'mesure' => 'titres', 'objectif' => 10, 'type' => 'film', 'genre' => 'action'],
        8 => ['slug' => 'aout-marathon', 'nom' => 'Août marathon', 'phrase' => 'Quarante heures devant l\'écran, tout compte : films, séries, anime.', 'mesure' => 'heures', 'objectif' => 40],
        9 => ['slug' => 'septembre-thriller', 'nom' => 'Septembre sous tension', 'phrase' => 'Huit thrillers pour la rentrée. Garde un œil sur la porte.', 'mesure' => 'titres', 'objectif' => 8, 'type' => 'film', 'genre' => 'thriller'],
        10 => ['slug' => 'octobre-horreur', 'nom' => 'Octobre de l\'horreur', 'phrase' => 'Un film d\'horreur par soir, 31 en tout. Lumières éteintes, de préférence.', 'mesure' => 'titres', 'objectif' => 31, 'type' => 'film', 'genre' => 'horreur'],
        11 => ['slug' => 'novembre-policier', 'nom' => 'Novembre au commissariat', 'phrase' => 'Cinq séries policières à ouvrir ou à reprendre : un épisode vu dans le mois suffit pour chacune.', 'mesure' => 'titres', 'objectif' => 5, 'type' => 'serie', 'genre' => 'crime'],
        12 => ['slug' => 'decembre-familial', 'nom' => 'Décembre en famille', 'phrase' => 'Six films à regarder tous ensemble, même avec l\'oncle qui commente tout.', 'mesure' => 'titres', 'objectif' => 6, 'type' => 'film', 'genre' => 'familial'],
    ],

    // Première année du calendrier : les adresses des années d'avant n'existent pas (404), ni celles au-delà de l'an prochain.
    'premiere_annee' => 2026,
    // Page /defis/ : mois du calendrier montrés à partir du mois en cours.
    'mois_montres' => 12,
    // Défis des membres : plafonds par compte, création par heure, défis publics montrés sur /defis/.
    'defis_max' => 50,
    'creations_par_heure' => 10,
    'publics_montres' => 12,
    // Un défi d'un membre dure au plus ce nombre de jours et commence au plus tard dans ce nombre de jours.
    'duree_max_jours' => 366,
    'debut_max_jours' => 366,

    // Badges (F18) : une liste perso ne donne de badge qu'à partir de ce nombre de titres (une liste de deux films
    // complétée ne vaut pas une médaille), et seulement les siennes et celles en favori.
    'badges' => [
        'liste_min_titres' => 10,
    ],
];
