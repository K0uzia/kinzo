<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Calendrier des prochains épisodes (F25) et récap par e-mail. Lu par App\Calendrier\Calendrier::reglage('cle').
 * Les dates de diffusion viennent du cache des fiches de TMDB (tables oeuvres, saisons, episodes), jamais saisies :
 * elles sont relues plus souvent pour les séries suivies, et purgées à 6 mois au plus avec le reste du cache.
 */
return [
    // Fuseau du jour courant (« Aujourd'hui », « Demain ») et de la semaine du récap. Les dates de TMDB sont des jours
    // sans heure, affichés tels quels.
    'fuseau' => 'Europe/Paris',
    // Nombre de jours montrés dans « Cette semaine », aujourd'hui compris.
    'jours' => 7,
    // Statuts de Ma liste suivis par le calendrier : « En cours », et « Vu » d'une série toujours diffusée (tout vu,
    // on attend la suite). En pause, abandonnée et À voir n'y sont pas.
    'statuts' => ['en_cours', 'vu'],
    // Statuts TMDB d'une série terminée : plus rien à attendre, elle sort du calendrier.
    'terminees' => ['Ended', 'Canceled'],

    // Fraîcheur des dates : fiche de la série (nouvelle saison annoncée) et épisodes de la saison en cours, en jours.
    'serie_jours' => 2,
    'saison_jours' => 1,
    // Tâche planifiée : au plus ce nombre d'appels à TMDB par passage pour rafraîchir les séries suivies.
    'cron_appels' => 40,
    // Affichage de la page : au plus ce nombre d'appels à TMDB (les autres séries servent leur copie en base).
    'page_appels' => 3,
    // « Plus tard » : séries montrées avant « Tout afficher ».
    'plus_tard_max' => 8,

    // Récap par e-mail : jour ISO (1 = lundi) et heure (fuseau ci-dessus) à partir desquels la tâche planifiée l'envoie,
    // une fois par semaine au plus ; rien n'est envoyé si la semaine est vide.
    'recap_jour' => 1,
    'recap_heure' => 8,
    // Membres traités par passage de la tâche planifiée.
    'recap_lot' => 50,
    // Lien de désinscription de chaque récap : valable ce nombre de jours, un seul usage.
    'desinscription_jours' => 60,
];
