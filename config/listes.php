<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Listes par genre (F14). Lu par App\Listes\Listes::reglages() (ou config('listes.…') si config/app.php l'inclut :
 * 'listes' => require __DIR__ . '/listes.php').
 * Chaque liste est une découverte de TMDB (/discover) : titres du type et des genres donnés, qui comptent au moins
 * votes_min votes, les mieux notés d'abord, jusqu'à taille titres. Aucun titre saisi à la main (mode d'emploi).
 * Choix des listes : validé par l'humain le 2026-12-06 ; correction du même jour (mode d'emploi, « Listes par genre,
 * correction ») : genres parasites de TMDB exclus (sans_genres), seuil des séries comiques relevé, séries animées ajoutées.
 */

// Genres TMDB exclus (sans_genres) : un titre qui en porte un seul sort de la liste.
// Films en prises de vue réelles : animation (16) et documentaire (99) ; les films animés ont leurs deux listes.
$sansFilm = [16, 99];
// Toutes les séries : documentaire (99), info (10763), télé-réalité (10764), feuilleton (10766), talk-show (10767).
$sansSerieFiction = [99, 10763, 10764, 10766, 10767];
// Séries en prises de vue réelles : en plus, l'animation (16), qui a sa liste (séries animées) et celle des anime, et la
// jeunesse (10762). Les séries animées gardent la jeunesse (voir plus bas).
$sansSerie = [16, 10762, ...$sansSerieFiction];

return [
    // Liste relue chez TMDB à la visite après ce nombre de jours (bien avant la limite de 6 mois de TMDB).
    'relire_jours' => 30,
    // Après un échec de TMDB, pas de nouvel essai avant ce nombre de minutes.
    'essai_minutes' => 60,
    // Page /listes/ : une liste sans copie en base est lue dès l'affichage (sa carte montre ses affiches tout de suite),
    // toutes dans la limite de ce temps en secondes (mesuré le 2026-12-06 : 4,8 s pour les 15 listes, plus de 10 s
    // quand TMDB répond lentement) ; une liste à rafraîchir seulement : au plus relectures_par_vue par affichage, les
    // autres servent leur copie en base. La tâche planifiée lit aussi toutes les listes sans copie à chaque passage :
    // en ligne, ce long premier affichage n'arrive que si une visite précède son premier passage.
    'lecture_max_secondes' => 15,
    'relectures_par_vue' => 1,
    // Page d'une liste : titres montrés avant « Tout afficher ».
    'affiches' => 50,
    // Seuls les titres sortis il y a plus de ce nombre d'années entrent dans une liste (des classiques, pas l'actualité ;
    // la liste bouge aussi moins d'une relecture à l'autre).
    'age_min_ans' => 2,

    // slug de l'adresse => nom, phrase, type (film, serie, anime), genres TMDB (tous exigés), genres exclus (facultatif),
    // taille, votes minimum. Les critères (votes, ancienneté) sont écrits sous la phrase par la page, depuis ces valeurs.
    // Anime : séries d'animation (16) en japonais ; « Animation japonaise » : films d'animation en japonais.
    // Séries animées : séries d'animation hors japonais (un anime n'est jamais du type serie, Catalogue::estAnime) ;
    // la jeunesse y reste (5 titres sur 50 mesurés le 2026-12-06 : elle n'envahit pas la liste).
    // Séries comiques : 1 500 votes (mesuré le 2026-12-06 : 50 titres sur 66 possibles, Friends 9e, The Office 2e ;
    // 1 000 : Friends 13e, Parks and Recreation 47e ; 2 000 : 43 titres seulement).
    'listes' => [
        'horreur' => ['nom' => '100 classiques de l\'horreur', 'phrase' => 'Les films d\'horreur les mieux notés sur TMDB.', 'type' => 'film', 'genres' => [27], 'sans_genres' => $sansFilm, 'taille' => 100, 'votes_min' => 2000],
        'science-fiction' => ['nom' => '100 classiques de la science-fiction', 'phrase' => 'Les films de science-fiction les mieux notés sur TMDB.', 'type' => 'film', 'genres' => [878], 'sans_genres' => $sansFilm, 'taille' => 100, 'votes_min' => 3000],
        'comedie' => ['nom' => '100 comédies cultes', 'phrase' => 'Les comédies les mieux notées sur TMDB.', 'type' => 'film', 'genres' => [35], 'sans_genres' => $sansFilm, 'taille' => 100, 'votes_min' => 3000],
        'action' => ['nom' => '100 classiques de l\'action', 'phrase' => 'Les films d\'action les mieux notés sur TMDB.', 'type' => 'film', 'genres' => [28], 'sans_genres' => $sansFilm, 'taille' => 100, 'votes_min' => 3000],
        'thriller' => ['nom' => '100 thrillers à voir', 'phrase' => 'Les thrillers les mieux notés sur TMDB.', 'type' => 'film', 'genres' => [53], 'sans_genres' => $sansFilm, 'taille' => 100, 'votes_min' => 3000],
        'animation' => ['nom' => '100 classiques de l\'animation', 'phrase' => 'Les films d\'animation les mieux notés sur TMDB.', 'type' => 'film', 'genres' => [16], 'taille' => 100, 'votes_min' => 2000],
        'animation-japonaise' => ['nom' => '50 films d\'animation japonais', 'phrase' => 'Les films d\'animation japonais les mieux notés sur TMDB.', 'type' => 'film', 'genres' => [16], 'langue' => 'ja', 'taille' => 50, 'votes_min' => 500],
        'romance' => ['nom' => '100 histoires d\'amour', 'phrase' => 'Les romances les mieux notées sur TMDB.', 'type' => 'film', 'genres' => [10749], 'sans_genres' => $sansFilm, 'taille' => 100, 'votes_min' => 2000],
        'guerre' => ['nom' => '50 films de guerre', 'phrase' => 'Les films de guerre les mieux notés sur TMDB.', 'type' => 'film', 'genres' => [10752], 'sans_genres' => $sansFilm, 'taille' => 50, 'votes_min' => 1000],
        'western' => ['nom' => '50 westerns', 'phrase' => 'Les westerns les mieux notés sur TMDB.', 'type' => 'film', 'genres' => [37], 'sans_genres' => $sansFilm, 'taille' => 50, 'votes_min' => 500],
        'series-drame' => ['nom' => '50 séries dramatiques', 'phrase' => 'Les séries dramatiques les mieux notées sur TMDB.', 'type' => 'serie', 'genres' => [18], 'sans_genres' => $sansSerie, 'taille' => 50, 'votes_min' => 1000],
        'series-comedie' => ['nom' => '50 séries comiques', 'phrase' => 'Les séries comiques les mieux notées sur TMDB.', 'type' => 'serie', 'genres' => [35], 'sans_genres' => $sansSerie, 'taille' => 50, 'votes_min' => 1500],
        'series-crime' => ['nom' => '50 séries policières', 'phrase' => 'Les séries policières et criminelles les mieux notées sur TMDB.', 'type' => 'serie', 'genres' => [80], 'sans_genres' => $sansSerie, 'taille' => 50, 'votes_min' => 500],
        'series-animees' => ['nom' => '50 séries animées', 'phrase' => 'Les séries d\'animation les mieux notées sur TMDB. Pas d\'anime ici, ils ont leur liste.', 'type' => 'serie', 'genres' => [16], 'sans_genres' => $sansSerieFiction, 'taille' => 50, 'votes_min' => 500],
        'anime' => ['nom' => '50 anime incontournables', 'phrase' => 'Les anime les mieux notés sur TMDB.', 'type' => 'anime', 'genres' => [16], 'langue' => 'ja', 'taille' => 50, 'votes_min' => 300],
    ],
];
