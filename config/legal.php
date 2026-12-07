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
        ['nom' => 'Tes notes, avis et tops', 'donnees' => 'notes des titres et des saisons, avis (500 caractères au plus), réponses et « j\'aime » donnés aux avis, tes tops 10 et leurs phrases', 'finalite' => 'partager tes goûts avec tes amis : tes notes et tes avis ne se lisent que de tes amis, et de personne si ton profil est réglé sur « toi seul » ; tes tops se montrent selon ce même réglage ; un membre que tu bloques ne lit plus tes avis et n\'y réagit plus', 'duree' => 'tant que tu ne les supprimes pas ; un avis supprimé emporte ses réponses et ses « j\'aime » ; tout part avec ton compte, et tout est dans l\'export de tes données'],
        ['nom' => 'Tes amis', 'donnees' => 'demandes d\'amitié envoyées et reçues, amis, comptes bloqués, et « vu avec » (les amis avec qui tu as regardé un titre)', 'finalite' => 'comparer tes goûts, tes stats et tes listes avec tes amis ; ne plus voir ni être vu d\'un membre que tu bloques. Ta liste d\'amis, tes blocages et tes « vu avec » ne sont visibles que de toi ; ta demande montre ton pseudo à celui qui la reçoit ; ton profil, tes stats et ta place dans le classement des listes se montrent selon ton réglage « Qui voit ton profil » (tous les membres, tes amis ou toi seul) ; la comparaison avec toi (titres vus en commun, pourcentage) et ta liste « À voir », lue pour proposer un titre à regarder ensemble ce soir, ne se montrent qu\'à tes amis, et à personne si ton profil est réglé sur toi seul', 'duree' => 'une amitié et ses « vu avec » partent dès que l\'un de vous la retire ou bloque l\'autre ; un blocage, jusqu\'à ce que tu le lèves ; une demande refusée reste notée (sans que son auteur l\'apprenne) pour ignorer ses nouvelles demandes pendant 30 jours ; tout part avec ton compte'],
        ['nom' => 'Import de ton historique', 'donnees' => 'le fichier d\'export que tu envoies (TV Time, Letterboxd, MyAnimeList) : titres, dates de visionnage, statuts, notes, titres à voir', 'finalite' => 'remplir ton journal sans tout ressaisir, à ta demande. Les titres sont retrouvés chez TMDB par le serveur, et les anime de MyAnimeList grâce à la table de correspondance AnimeAPI, que le serveur télécharge lui-même depuis GitHub : rien sur toi n\'est envoyé à TMDB, à GitHub ni à MyAnimeList', 'duree' => 'le fichier lui-même n\'est jamais gardé : il est lu, puis oublié. Les lignes utiles restent le temps de l\'import, puis 30 jours après sa fin pour le compte rendu (titres importés, à vérifier, non importés), et sont supprimées. Ce qui est importé rejoint ton journal. Une empreinte de chaque ligne déjà importée (un code qui ne permet pas de retrouver son contenu) est gardée avec ton compte pour qu\'un nouvel envoi du même fichier ne compte rien deux fois ; elle part avec ton compte'],
        ['nom' => 'Récap du calendrier par e-mail', 'donnees' => 'ton choix (activé ou non) et sa date, l\'adresse e-mail de ton compte, un lien de désinscription par récap', 'finalite' => 't\'envoyer chaque lundi les sorties de la semaine de tes séries ; rien n\'est envoyé une semaine sans sortie', 'base' => 'ta demande : tu coches la case sur la page Calendrier (RGPD, article 6, 1, b) ; elle est décochée au départ', 'duree' => 'ton choix, jusqu\'à ce que tu le retires (même case, ou lien de chaque e-mail) ou que tu supprimes ton compte ; chaque lien de désinscription marche 60 jours, une seule fois, puis il est effacé'],
        ['nom' => 'Journaux techniques', 'donnees' => 'date, adresse de la page, adresse IP masquée', 'finalite' => 'sécurité du site et correction des pannes', 'duree' => '6 mois, puis effacés automatiquement'],
    ],

    'credits' => [
        'tmdb_texte_original' => 'This website uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB.',
        // Bases de données de tiers (F17) : nom, auteur, adresse, licence et son adresse, usage dans Kinzo.
        'donnees' => [
            ['nom' => 'AnimeAPI', 'auteur' => 'nattadasu, à partir notamment d\'Anime Offline Database (manami-project)', 'url' => 'https://github.com/nattadasu/animeApi',
                'licence' => 'Open Database License 1.0', 'licence_url' => 'https://opendatacommons.org/licenses/odbl/1-0/',
                'usage' => 'table de correspondance entre MyAnimeList et TMDB, pour l\'import de ton historique MyAnimeList. Kinzo n\'en garde que les identifiants MyAnimeList, TMDB et TheTVDB ; la base ainsi extraite reste sous la même licence'],
        ],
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
