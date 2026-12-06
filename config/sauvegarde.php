<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Sauvegardes chiffrées de la base SQLite (modules/sauvegarde-chiffree), incluses par config/app.php.
 * La clé n'est JAMAIS ici : BACKUP_KEY dans le .env (variables du site dans le hub), et une copie hors du serveur.
 * Lancées une fois par jour par scripts/cron.php ; à la main : php scripts/sauvegarde.php (creer, verifier, restaurer, liste, etat).
 */
return [
    // Base à sauvegarder. Vide : celle de config/database.php (sqlite:...).
    'base' => '',
    // Dossier persistant hors du dossier public (hub : shared/data/sauvegardes), droits 0700, fichiers 0600.
    'dossier' => ROOT . '/data/sauvegardes',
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
    // Pas d'écran d'administration dans Kinzo : tout se fait en ligne de commande (ou par le bouton Scripts du hub).
    'web_actions' => false,
    'web_restauration' => false,
    // null : chiffrement exigé partout sauf APP_ENV=local.
    'exiger_chiffrement' => null,
];
