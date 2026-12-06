<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Contenu des pages légales (gabarits/pages-legales-php), lu par config('legal.*').
 * Une valeur null masque son bloc : rien n'est inventé. Les valeurs à fournir sont notées dans le mode d'emploi.
 */
return [
    'nom' => 'Kinzo',
    'url' => 'https://kinzo.kouzia.com',
    'email' => 'kinzo@kouzia.com',

    'editeur' => [
        'nom' => 'Alexandre Kouziaeff EI',
        'directeur_publication' => 'Alexandre Kouziaeff',
        // Relevé sur https://kouzia.com/mentions-legales/ le 2026-12-04.
        'siret' => '108 580 028 00018',
        'immatriculation' => 'Registre national des entreprises (RNE)',
        'adresse' => '13 Le Petit Moulin, 29690 Huelgoat, France',
        'telephone' => '07 78 55 18 25',
    ],

    'hebergeur' => [
        'texte' => 'Kinzo est hébergé sur le serveur personnel de l\'éditeur, à la même adresse et au même téléphone que lui. La connexion entre ton navigateur et le serveur passe par Cloudflare, Inc., 101 Townsend Street, San Francisco, CA 94107, États-Unis.',
    ],

    // Une ligne par traitement : nom, données, finalité, durée.
    'traitements' => [
        ['nom' => 'Ton compte', 'donnees' => 'adresse e-mail, pseudo, avatar choisi, mot de passe chiffré', 'finalite' => 'te connecter et retrouver ton journal', 'duree' => 'tant que tu utilises Kinzo ; compte supprimé après 3 ans sans connexion, avec un e-mail d\'avertissement 30 jours avant'],
        ['nom' => 'Ton journal', 'donnees' => 'films, épisodes et anime cochés, dates, notes, avis, listes', 'finalite' => 'tenir ton suivi et calculer tes statistiques', 'duree' => 'supprimé avec ton compte'],
        ['nom' => 'Tes amis', 'donnees' => 'demandes d\'amitié, amis, comptes bloqués', 'finalite' => 'comparer tes goûts avec tes amis (fonction à venir)', 'duree' => 'supprimé avec ton compte ou dès que le lien est retiré'],
        ['nom' => 'Journaux techniques', 'donnees' => 'date, adresse de la page, adresse IP masquée', 'finalite' => 'sécurité du site et correction des pannes', 'duree' => '6 mois, puis effacés automatiquement'],
    ],

    'credits' => [
        'tmdb_texte_original' => 'This website uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB.',
        'polices' => [
            ['nom' => 'Oswald', 'auteur' => 'Vernon Adams, Kalapi Gajjar, Cyreal', 'licence' => 'SIL Open Font License 1.1', 'url' => 'https://fonts.google.com/specimen/Oswald/license'],
            ['nom' => 'Source Sans 3', 'auteur' => 'Paul D. Hunt, Adobe', 'licence' => 'SIL Open Font License 1.1', 'url' => 'https://fonts.google.com/specimen/Source+Sans+3/license'],
        ],
        'code_source' => null,
    ],

    'accessibilite' => [
        'referentiel' => 'WCAG 2.2',
        'perimetre' => 'toutes les pages publiques et celles de ton compte',
        // Niveau prouvé par l'audit seulement (skill web-a11y-audit), jamais un niveau visé : null tant que le passage avec
        // un lecteur d'écran n'est pas fait.
        'niveau' => null,
        'date_audit' => '2026-12-05',
        'methode' => 'analyse automatique axe-core de chaque page dans les deux thèmes, fenêtres ouvertes comprises ; passe complète au clavier dans les deux sens ; largeur de 320 px, zoom du texte à 200 % ; mouvement réduit ; contrastes mesurés au pixel sur les images ; essais dans Chromium, Firefox et WebKit. Les défauts trouvés ont été corrigés puis mesurés de nouveau le même jour',
        'non_conformites' => [
            'Le site n\'a pas encore été essayé avec un lecteur d\'écran (NVDA, VoiceOver) : c\'est la dernière étape avant d\'annoncer un niveau.',
            'Sur un écran de 320 px de large avec le texte agrandi à 200 %, au-delà de ce que demande WCAG 2.2, la recherche, la liste des épisodes d\'une série, tes stats et les réglages défilent encore un peu de côté, et les libellés des onglets du bas se chevauchent.',
            'Le site n\'a pas encore été essayé dans Safari sur un vrai iPhone ou Mac, seulement avec son moteur (WebKit) sur un ordinateur Windows.',
        ],
        'recours' => ['nom' => 'Défenseur des droits', 'url' => 'https://www.defenseurdesdroits.fr'],
    ],

    'erreur' => [
        'liens' => [
            ['url' => '/', 'label' => 'Accueil'],
            ['url' => '/confidentialite/', 'label' => 'Confidentialité'],
            ['url' => '/credits/', 'label' => 'Crédits'],
        ],
    ],

    // Pages indexables (rule web-seo) : elles seules vont dans sitemap.xml.
    'sitemap' => ['/', '/mentions/', '/confidentialite/', '/credits/', '/accessibilite/'],

    // Titre et description des pages indexables (clé : 'accueil' pour /, sinon le chemin sans barres) : lus par les pages,
    // llms.txt et Open Graph.
    'titres' => [
        'accueil' => 'Kinzo : suivi de tes films, séries et anime',
        'mentions' => 'Mentions légales',
        'confidentialite' => 'Confidentialité',
        'credits' => 'Crédits',
        'accessibilite' => 'Accessibilité',
    ],
    'meta' => [
        'accueil' => 'Kinzo tient le journal de tes films, séries et anime : coche chaque épisode vu, garde tes stats et compare-toi à tes amis. Gratuit, sans pub ni traceur.',
        'mentions' => 'Mentions légales de Kinzo : éditeur du site, directeur de la publication, hébergement et origine des fiches et des affiches des films, séries et anime.',
        'confidentialite' => 'Ce que Kinzo garde de toi, pourquoi et combien de temps : aucun traceur, aucune publicité, tes données exportables et supprimables à tout moment.',
        'credits' => 'Crédits de Kinzo : fiches et affiches fournies par TMDB, polices sous licence libre, design et développement par Kouzia, code sous licence GPL.',
        'accessibilite' => 'Accessibilité de Kinzo : référentiel WCAG 2.2, niveau prouvé par audit, limites connues et adresse pour signaler un problème d\'accès au site.',
    ],
];
