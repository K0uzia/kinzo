<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Import de l'historique (F16) : exports de TV Time et de Letterboxd. Lu par App\Import\Import::reglage(), sans entrée
 * dans config/app.php. Aucun secret ici.
 */
return [
    // Fichier envoyé (ZIP ou CSV), en octets. upload_max_filesize (16M) et post_max_size (20M) de public/.user.ini doivent rester au moins égaux.
    'octets' => 16 * 1024 * 1024,
    // Archive : entrées au plus (lues dans le répertoire avant toute décompression), octets réellement décompressés par
    // fichier lu et pour toute l'archive (seuls les fichiers attendus sont décompressés).
    'archive' => ['fichiers' => 2000, 'octets_fichier' => 60 * 1024 * 1024, 'octets_total' => 120 * 1024 * 1024],
    // CSV : lignes par fichier, colonnes, caractères gardés par cellule.
    'csv' => ['lignes' => 100000, 'colonnes' => 60, 'cellule' => 500],
    // Lignes retenues pour un import (tous fichiers confondus) et titres différents.
    'lignes_max' => 100000,
    'titres_max' => 20000,

    // Limites de débit : envois de fichier par compte et par IP, et clics sur « Continuer ».
    'envois' => ['max' => 6, 'minutes' => 60],
    'continuer' => ['max' => 120, 'minutes' => 10],

    // Travail fait par requête (« Continuer », et à l'envoi) : titres rapprochés de TMDB et lignes appliquées au suivi.
    // Chaque titre coûte un appel à TMDB (recherche ou correspondance), chaque nouveau titre appliqué une lecture de fiche.
    'lot_page' => ['titres' => 8, 'lignes' => 150, 'secondes' => 8],
    // Tâche planifiée (scripts/cron.php) : même travail, en plus grand, imports en cours les plus anciens d'abord.
    'lot_cron' => ['titres' => 200, 'lignes' => 5000, 'secondes' => 240],
    // Un import « en cours de traitement » depuis plus longtemps est repris (arrêt brutal d'une requête).
    'verrou_secondes' => 300,

    // Candidats montrés pour un titre à vérifier, et écart d'année accepté pour les proposer.
    'candidats' => 5,
    'ecart_annee' => 1,

    // Imports terminés ou arrêtés gardés ce nombre de jours (compte rendu, titres non importés), puis supprimés.
    // Les visionnages importés restent dans le suivi ; seules les empreintes des lignes déjà importées sont gardées
    // avec le compte, pour qu'un nouvel envoi du même fichier ne double rien.
    'conservation_jours' => 30,
    // Import laissé en cours sans aucune activité : arrêté après ce nombre de jours.
    'abandon_jours' => 30,
];
