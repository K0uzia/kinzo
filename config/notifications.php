<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Appli installable (manifeste, service worker) et notifications de nouveaux épisodes (fin de F25, décision du
 * 2026-12-07). Lu par config('notifications.cle'). Aucun secret ici : les clés VAPID vont dans le .env du serveur
 * (VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY, créées par make vapid) ; sans elles, les notifications sont absentes.
 */
return [
    // Manifeste : couleurs du thème Salle de la charte (--color-bg), les mêmes que <meta name="theme-color">.
    'appli' => [
        'nom' => 'Kinzo',
        'description' => 'Ton journal de films, séries et anime.',
        'couleur_fond' => '#0e0d0c',
        'couleur_theme' => '#0e0d0c',
    ],

    // Contact donné aux services de push dans chaque jeton VAPID (RFC 8292, champ sub) : ils écrivent ici en cas de
    // problème d'envoi. Adresse de l'expéditeur des e-mails de Kinzo.
    'contact' => 'mailto:kinzo@kouzia.com',

    // Services de push des navigateurs acceptés pour un abonnement (HTTPS, port 443, hôte exact ou sous-domaine
    // d'un suffixe commençant par un point). Chrome, Edge sous Android, Opera, Samsung Internet : Google (FCM) ;
    // Firefox : Mozilla ; Safari (macOS 13 et plus, iPhone et iPad 16.4 et plus) : Apple ; Edge sous Windows : Microsoft (WNS).
    'services' => ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com', '.push.apple.com', '.notify.windows.com'],

    // Appareils abonnés par compte, au plus.
    'max_abonnements' => 10,
    // Échecs de suite (refus du service autres que 404 et 410, panne) avant de retirer un abonnement.
    'max_echecs' => 5,

    // Envoi : une notification groupée par jour et par membre au plus, au premier passage de la tâche planifiée entre
    // ces heures (fuseau du calendrier, Europe/Paris), seulement si une série ou un anime suivi a un épisode qui sort
    // ce jour-là. Jour manqué (serveur arrêté) : rien n'est rattrapé le lendemain.
    'heure_debut' => 18,
    'heure_fin' => 22,
    // Membres traités par passage de la tâche planifiée.
    'lot' => 30,
    // Délai d'un envoi au service de push, en secondes.
    'delai' => 8,
    // Notifications composées gardées ce nombre de jours (relues par l'appareil à la réception), puis supprimées.
    'garder_jours' => 30,
];
