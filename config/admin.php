<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Tableau de bord d'administration (décision du 2026-12-11, docs/maquettes/admin/README.md). Inclus par config/app.php :
 *   'admin' => require __DIR__ . '/admin.php',
 * Lu par config('admin.cle'). Aucun secret ici : le mot de passe SMTP se saisit dans /admin/e-mails/ et se garde chiffré
 * en base (App\Admin\ReglagesEnvoi, décision du 2026-12-12), les variables SMTP_* du .env en repli.
 */
return [
    // Préfixe des pages (déjà dans security.private_prefixes : noindex, no-store).
    'base' => '/admin',
    // Garde commune du socle (contrat des modules) : rôle du membre et second facteur.
    'guard' => App\Admin\Garde::class,
    // Gabarit des pages : coquille de back-office (décision du 2026-12-12), templates/admin/coquille.php.
    'layout' => 'admin/coquille',
    // Nom affiché dans l'application d'authentification.
    'emetteur' => 'Kinzo',

    // Zone d'administration : code redemandé après cette inactivité dans l'administration, et au plus tard après cette
    // durée depuis la saisie du code ; avertissement ce nombre de secondes avant (WCAG 2.2.1).
    'inactivite' => 900,
    'duree_absolue' => 3600,
    'avertir' => 120,

    // Code d'accès : essais par compte avant un délai, délai en minutes ; essais par IP sur la même durée.
    'essais_code' => 5,
    'delai_code_minutes' => 15,
    'essais_par_ip' => 5,
    // Codes de secours créés à l'enrôlement et à chaque renouvellement.
    'codes_secours' => 10,
    // Enrôlement : durée pendant laquelle le QR code reste valable après la saisie du mot de passe (secondes).
    'enrolement_secondes' => 600,

    // E-mails : plafond d'envoi par heure tant que la limite réelle de la messagerie n'est pas connue (réglable depuis
    // /admin/e-mails/, entre les deux bornes), messages abandonnés effacés après ce nombre de jours, compteurs gardés.
    'plafond_heure' => 50,
    'plafond_min' => 1,
    'plafond_max' => 1000,
    'abandonnes_jours' => 30,
    'compteurs_jours' => 90,
    // E-mail d'essai : un par minute au plus.
    'essai_secondes' => 60,

    // Membres : délai entre deux liens de même type envoyés pour un compte (un double clic n'envoie qu'un e-mail) ;
    // recherches par adresse e-mail permises sur cette durée (minutes), au-delà la recherche attend.
    'lien_secondes' => 120,
    'recherches_adresse' => 10,
    'recherches_minutes' => 15,

    // Journal de l'administration : gardé un an (déclencheur de la migration 600), puis purgé.
    'journal_jours' => 365,
    'journal_par_page' => 50,

    // Tâche planifiée : alerte si elle n'est pas passée depuis ce nombre de minutes. Compte rendu gardé dans ce fichier.
    'cron_alerte_minutes' => 30,
    'cron_etat' => ROOT . '/data/cron-etat.json',

    // Remèdes de Système (« Lancer maintenant », « Sauvegarder maintenant »…) : bornes d'une action faite dans une
    // requête ; au-delà, le travail reste à la tâche planifiée (ou à la ligne de commande).
    'lancer_secondes' => 20,
    'sauvegarde_site_mo' => 200,
    'tmdb_lot' => 10,
    'imports_secondes' => 15,
    // Membres : comptes par page de la liste.
    'membres_par_page' => 25,

    // Résumé par e-mail des alertes à l'administrateur : une fois par jour au plus, seulement s'il y a une alerte.
    'resume_heures' => 24,

    // Messagerie de kouzia.com (Système, lecture seule) : domaine de l'expéditeur et sélecteurs DKIM essayés ; résultat
    // gardé quelques heures (une page ne relance pas trois requêtes DNS à chaque affichage).
    'dkim_selecteurs' => ['hostingermail1', 'hostingermail2', 'hostingermail3', 'default', 'dkim', 'mail'],
    'dns_cache_heures' => 6,
];
