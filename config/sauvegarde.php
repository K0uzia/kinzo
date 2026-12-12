<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Sauvegardes chiffrées de la base SQLite (modules/sauvegarde-chiffree), incluses par config/app.php.
 * La clé n'est JAMAIS ici : BACKUP_KEY dans le .env du serveur (hors de la racine web), et une copie hors du serveur.
 * Lancées une fois par jour par scripts/cron.php ; à la main : php scripts/sauvegarde.php (creer, verifier, restaurer, liste, etat).
 */
return [
    // Base à sauvegarder. Vide : celle de config/database.php (sqlite:...).
    'base' => '',
    // Dossier hors du dossier public (data/sauvegardes, à côté de la base), droits 0700, fichiers 0600. BACKUP_DIR le
    // remplace (tests, banc d'essai sur une copie de la base : jamais les sauvegardes du site).
    'dossier' => ($_ENV['BACKUP_DIR'] ?? '') !== '' ? $_ENV['BACKUP_DIR'] : ROOT . '/data/sauvegardes',
    'prefixe' => 'kinzo',
    // Mode d'emploi : dump quotidien gardé 30 jours. Aucune sauvegarde mensuelle en plus (un compte supprimé
    // ne doit pas survivre plus de 30 jours dans les sauvegardes).
    'retention_jours' => 30,
    'retention_mois' => 0,
    // Tables sans lesquelles une sauvegarde n'est pas restaurable.
    'tables_requises' => ['schema_migrations', 'membres', 'suivis', 'visionnages'],
    // Tables dont la vérification compare le nombre de lignes avec la base actuelle.
    'tables_comptees' => ['membres', 'suivis', 'visionnages'],
    // Heure (Europe/Paris) à partir de laquelle la tâche planifiée fait la sauvegarde du jour.
    'heure_quotidienne' => 3,
    // Vérification complète de la plus récente (déchiffrement, intégrité) quand la dernière date de plus de 7 jours.
    'verification_jours' => 7,
    'alerte_sauvegarde_jours' => 2,
    'alerte_verification_jours' => 8,
    // Pas d'action web : création, vérification et restauration en ligne de commande (SSH de l'hébergement).
    'web_actions' => false,
    'web_restauration' => false,
    // null : chiffrement exigé partout sauf APP_ENV=local.
    'exiger_chiffrement' => null,
];
