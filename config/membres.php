<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Espace membre (comptes visiteurs publics, table membres). Inclus par config/app.php :
 *   'membres' => require __DIR__ . '/membres.php',
 * Lu par config('membres.cle'). Aucun secret ici.
 */
return [
    // Préfixe des pages du compte (à garder dans security.private_prefixes : noindex et no-store).
    'base' => '/compte',
    // Page du compte (Réglages de l'arborescence validée) ; base . '/' y redirige en 301. Préfixe privé lui aussi.
    'page' => '/reglages/',
    // Page ouverte après la connexion sans page de retour : l'accueil connecté (tableau de bord).
    'apres_connexion' => '/',
    // Page ouverte juste après la confirmation de l'adresse : Bienvenue (F21, remplir son historique en 2 minutes).
    'apres_confirmation' => '/bienvenue/',
    // Gabarit de page des écrans publics (gabarits/site-public-php : 'site/layout').
    'layout' => 'layout',
    // Nom de l'espace dans les e-mails et les titres (« ton compte sur ... »). Vide : app.name.
    'nom' => 'Kinzo',

    // Durées de validité des liens envoyés par e-mail, en minutes.
    'confirmation_minutes' => 2880,   // 48 heures
    'reinitialisation_minutes' => 60,
    'adresse_minutes' => 1440,        // changement d'adresse : 24 heures

    // Comptes jamais confirmés supprimés par la tâche planifiée après ce nombre de jours.
    'non_confirmes_jours' => 7,

    // Comptes sans connexion (décision du 2026-12-03, promise sur /confidentialite/) : supprimés avec tout leur historique
    // après ce nombre de mois sans connexion (36 : 3 ans), avec un e-mail d'avertissement ce nombre de jours avant.
    'inactifs_mois' => 36,
    'inactifs_preavis_jours' => 30,

    // Session : fermée après ce délai d'inactivité, et dans tous les cas après la durée absolue (secondes).
    'inactivite' => 7200,
    'duree_absolue' => 86400,

    // Limites : essais de connexion par IP et par quart d'heure ; échecs d'un compte avant un blocage court.
    'connexion_par_ip' => 10,
    'echecs_avant_blocage' => 10,
    'blocage_minutes' => 15,
    // Inscriptions par IP et par heure ; demandes de lien par IP et par quart d'heure, et par compte.
    'inscriptions_par_ip' => 5,
    'liens_par_ip' => 5,
    'liens_par_compte' => 3,

    // Téléphone : jamais demandé dans Kinzo (le pseudo remplace prénom, nom et téléphone).
    'telephone' => false,

    // Pseudo : minuscules, chiffres et _, 3 à 20 caractères ; mots réservés refusés.
    'pseudos_reserves' => ['admin', 'kinzo', 'compte', 'moderation'],

    // Avatars (F2) : nom du dessin (public/assets/avatars/<nom>.svg) => nom affiché. Aucune photo envoyée.
    // L'ordre fixe l'avatar de départ (tour à tour selon l'identifiant) ; la même liste est dans migrations/300_profil.sql.
    'avatars' => [
        'pop-corn' => 'Pop-corn',
        'ticket' => 'Ticket',
        'bobine' => 'Bobine',
        'clap' => 'Clap',
        'fauteuil' => 'Fauteuil',
        'projecteur' => 'Projecteur',
        'lunettes-3d' => 'Lunettes 3D',
        'soda' => 'Soda',
        'megaphone' => 'Mégaphone',
        'pellicule' => 'Pellicule',
        'televiseur' => 'Téléviseur',
        'etoile-filante' => 'Étoile filante',
    ],

    // Page de la politique de confidentialité, citée sous le formulaire d'inscription.
    'confidentialite' => '/confidentialite/',
];
