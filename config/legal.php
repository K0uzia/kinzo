<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Contenu des pages légales (gabarits/pages-legales-php), lu par config('legal.*').
 * Une valeur null masque son bloc : rien n'est inventé. Les valeurs à fournir sont notées dans le mode d'emploi.
 */
return [
    'nom' => 'Kinzo',
    // Première année du site, pour la mention de copyright du pied de page (« © 2026-<année en cours> »).
    'annee_debut' => 2026,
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

    // Hébergeur relevé le 2026-12-12 dans les conditions d'utilisation d'Hostinger (https://www.hostinger.com/fr/tos, version
    // du 2026-10-09 : société contractante pour les clients de l'Union européenne) ; Hostinger ne publie aucun téléphone,
    // l'adresse de contact est celle de ces conditions.
    // Téléphone : déclaré par Hostinger International Limited au registre RIPE NCC (liste des membres de Chypre, relevée le
    // 2026-12-12) ; ses conditions (version du 2026-10-09) n'en publient pas. LCEN art. 6 : nom, adresse et téléphone.
    'hebergeur' => [
        'texte' => 'Kinzo est hébergé par Hostinger International Limited, 61 Lordou Vironos str., 6023 Larnaca, Chypre, téléphone +370 645 03378 (www.hostinger.com, compliance@hostinger.com). Devant le site, Cloudflare, Inc., 101 Townsend Street, San Francisco, CA 94107, États-Unis, reçoit les requêtes de ton navigateur et les transmet au serveur.',
    ],

    // Une ligne par traitement : nom, données, finalité, durée.
    'traitements' => [
        ['nom' => 'Ton compte', 'donnees' => 'adresse e-mail, pseudo, avatar choisi, mot de passe chiffré', 'finalite' => 'te connecter et retrouver ton journal. L\'éditeur ne voit de ton compte, dans l\'administration, que ton pseudo, ton avatar, ton adresse masquée (a•••@g•••.com), les dates exactes de ton inscription, de la confirmation de ton adresse et de ta dernière connexion, et l\'état du compte (confirmé, connexion suspendue, averti pour inactivité) ; jamais ton journal, tes notes, tes listes, tes amis ni ton Wrapped, et il ne se connecte jamais à ta place. À ta demande, il peut t\'envoyer un nouveau lien de confirmation ou de mot de passe (tu choisis toi-même le mot de passe), et supprimer ton compte si tu le lui demandes par écrit', 'duree' => 'tant que tu utilises Kinzo ; compte supprimé après 3 ans sans connexion, avec un e-mail d\'avertissement 30 jours avant'],
        ['nom' => 'Tes réglages d\'affichage', 'donnees' => 'thème (sombre ou clair), taille du texte, et si tu as choisi le contraste renforcé, les liens soulignés, le texte espacé, les animations réduites ou la police plus lisible', 'finalite' => 'te montrer Kinzo comme tu l\'as réglé, sur chacun de tes appareils, dès le premier affichage de chaque page. Ils ne se montrent à personne', 'duree' => 'enregistrés avec ton compte la première fois que tu les changes une fois connecté (avant, ils restent dans ton navigateur) ; gardés jusqu\'à ton prochain changement, supprimés avec ton compte, et dans l\'export de tes données'],
        ['nom' => 'Ton journal', 'donnees' => 'films, épisodes et anime cochés, dates, notes, avis, listes', 'finalite' => 'tenir ton suivi et calculer tes statistiques', 'duree' => 'supprimé avec ton compte'],
        ['nom' => 'Tes notes, avis et tops', 'donnees' => 'notes des titres et des saisons, avis (500 caractères au plus) et qui les lit (« Mes amis » ou « Public »), réponses et « j\'aime » donnés aux avis, tes tops 10 et leurs phrases', 'finalite' => 'partager tes goûts. Tes notes ne se lisent que de tes amis, et de personne si ton profil est réglé sur « toi seul ». Pour chaque avis, tu choisis qui le lit : « Mes amis », proposé d\'abord (rien n\'est public sans ton geste), le réserve à tes amis, comme tes notes ; « Public » le montre à tout visiteur de la fiche, même sans compte, avec ton pseudo et ta note de ce titre, mais pas aux moteurs de recherche (les fiches leur sont fermées) ; tout membre connecté peut alors l\'aimer, et seul le nombre de « j\'aime » se montre. Tu changes ce choix quand tu veux en modifiant ton avis. Les réponses restent entre amis, même sous un avis public. Ta note entre, sans ton pseudo, dans la moyenne de Kinzo affichée sur la fiche, même si elle est la seule ; tes tops se montrent selon le réglage de ton profil ; un membre que tu bloques ne lit plus tes avis, même publics, et n\'y réagit plus', 'duree' => 'tant que tu ne les supprimes pas ; un avis supprimé emporte ses réponses, ses « j\'aime » et les signalements qui le visent ; un avis repassé en « Mes amis » perd les « j\'aime » des membres qui ne sont pas tes amis ; tout part avec ton compte, et tout est dans l\'export de tes données, avec le choix « Mes amis » ou « Public » de chaque avis'],
        ['nom' => 'Tes amis', 'donnees' => 'demandes d\'amitié envoyées et reçues, amis, comptes bloqués, et « vu avec » (les amis avec qui tu as regardé un titre)', 'finalite' => 'comparer tes goûts, tes stats et tes listes avec tes amis ; ne plus voir ni être vu d\'un membre que tu bloques. Ta liste d\'amis, tes blocages et tes « vu avec » ne sont visibles que de toi ; ta demande montre ton pseudo à celui qui la reçoit ; ton profil, tes stats et ta place dans le classement des listes se montrent selon ton réglage « Qui voit ton profil » (tous les membres, tes amis ou toi seul), comme ce que tu regardes en ce moment (tes séries et anime en cours, avec le dernier épisode vu) et tes derniers titres vus ; ton Wrapped (le récap de ton année) ne se montre qu\'à toi, sauf si tu le partages par un lien ; la comparaison avec toi (titres vus en commun, pourcentage) et ta liste « À voir », lue pour proposer un titre à regarder ensemble ce soir, ne se montrent qu\'à tes amis, et à personne si ton profil est réglé sur toi seul', 'duree' => 'une amitié et ses « vu avec » partent dès que l\'un de vous la retire ou bloque l\'autre ; un blocage, jusqu\'à ce que tu le lèves ; une demande refusée reste notée (sans que son auteur l\'apprenne) pour ignorer ses nouvelles demandes pendant 30 jours ; tout part avec ton compte'],
        ['nom' => 'Lien de partage de ton Wrapped', 'donnees' => 'l\'année du Wrapped, la date du lien et une empreinte de son code secret (le code lui-même n\'est jamais gardé)', 'finalite' => 'ouvrir ton Wrapped de cette année, en lecture, à qui reçoit le lien, même sans compte, quand tu choisis « Partager le lien » à la fin de ton Wrapped. Le lien montre ton pseudo et les écrans de ton Wrapped, sans tes notes ni l\'ami avec qui tu as le plus en commun ; il est fermé aux moteurs de recherche, et Kinzo ne sait pas à qui tu l\'envoies. Sans lien, ton Wrapped ne se montre qu\'à toi', 'base' => 'ta demande : tu crées le lien toi-même (RGPD, article 6, 1, b) ; aucun lien n\'existe au départ', 'duree' => 'jusqu\'à ce que tu le coupes, que tu en crées un nouveau pour la même année (l\'ancien ne marche plus aussitôt) ou que tu supprimes ton compte ; dans l\'export de tes données'],
        ['nom' => 'Import de ton historique', 'donnees' => 'le fichier d\'export que tu envoies (TV Time, Letterboxd, MyAnimeList) : titres, dates de visionnage, statuts, notes, titres à voir', 'finalite' => 'remplir ton journal sans tout ressaisir, à ta demande. Les titres sont retrouvés chez TMDB par le serveur, et les anime de MyAnimeList grâce à la table de correspondance AnimeAPI, que le serveur télécharge lui-même depuis GitHub : rien sur toi n\'est envoyé à TMDB, à GitHub ni à MyAnimeList', 'duree' => 'le fichier lui-même n\'est jamais gardé : il est lu, puis oublié. Les lignes utiles restent le temps de l\'import, puis 30 jours après sa fin pour le compte rendu (titres importés, à vérifier, non importés), et sont supprimées. Ce qui est importé rejoint ton journal. Une empreinte de chaque ligne déjà importée (un code qui ne permet pas de retrouver son contenu) est gardée avec ton compte pour qu\'un nouvel envoi du même fichier ne compte rien deux fois ; elle part avec ton compte'],
        ['nom' => 'Récap du calendrier par e-mail', 'donnees' => 'ton choix (activé ou non) et sa date, l\'adresse e-mail de ton compte, un lien de désinscription par récap', 'finalite' => 't\'envoyer chaque lundi les sorties de la semaine de tes séries ; rien n\'est envoyé une semaine sans sortie', 'base' => 'ta demande : tu coches la case sur la page Calendrier (RGPD, article 6, 1, b) ; elle est décochée au départ', 'duree' => 'ton choix, jusqu\'à ce que tu le retires (même case, ou lien de chaque e-mail) ou que tu supprimes ton compte ; chaque lien de désinscription marche 60 jours, une seule fois, puis il est effacé'],
        ['nom' => 'Notifications de nouveaux épisodes', 'donnees' => 'pour chaque appareil que tu abonnes : l\'adresse d\'envoi et les clés que ton navigateur crée pour Kinzo, un nom court de l\'appareil (par exemple « Firefox sur Android »), sa date d\'abonnement et celle de la dernière notification reçue ; le texte de la notification du jour (titres de tes séries et numéros des épisodes)', 'finalite' => 'te prévenir le jour où sort un épisode d\'une série ou d\'un anime que tu suis, une fois par jour au plus. Kinzo passe par le service de notification de ton navigateur : Google (Chrome, Edge sous Android, Opera, Samsung Internet), Mozilla (Firefox), Apple (Safari, iPhone, iPad) ou Microsoft (Edge sous Windows). Ce service reçoit seulement l\'adresse d\'envoi de ton appareil et un signal vide, sans titre ni texte : ton appareil relit ensuite la notification directement chez Kinzo', 'base' => 'ta demande : tu actives les notifications toi-même dans Réglages, et ton navigateur te demande ton accord (RGPD, article 6, 1, b) ; rien n\'est activé au départ', 'duree' => 'chaque appareil, jusqu\'à ce que tu le retires ou coupes ses notifications, que tu te déconnectes de cet appareil, que tu supprimes ton compte, ou que son navigateur se désabonne (il est alors effacé au premier envoi refusé). Le texte de chaque notification, 30 jours'],
        ['nom' => 'Tes listes, favoris et votes', 'donnees' => 'les listes que tu crées (nom, description, titres et leur ordre, qui la voit, montrée ou non sur ton profil), les cœurs que tu poses sur des titres et des listes, et tes votes pour ou contre les listes publiques des autres membres', 'finalite' => 'ranger tes titres comme tu veux, les partager et retrouver ce que tu aimes. Chaque liste se montre selon son réglage : toi seul, tes amis, ou tous les membres connectés (jamais les moteurs de recherche) ; une liste ouverte à tous entre dans la page Listes des membres avec ton pseudo et son score. Tes favoris se montrent sur ton profil et sur sa page Favoris, à qui peut le voir. Tes votes ne se montrent à personne : seul le score d\'une liste (la somme des votes) est affiché', 'duree' => 'tant que tu ne les supprimes pas ; une liste supprimée emporte ses votes et les favoris posés dessus ; tout part avec ton compte, et tout est dans l\'export de tes données'],
        ['nom' => 'Signalements et modération', 'donnees' => 'le signalement que tu envoies (contenu visé, motif, précision facultative, date, ton pseudo ; sans compte, par e-mail : ton adresse e-mail et ton message), lu par l\'éditeur seul et jamais montré à l\'auteur du contenu ; pour un contenu masqué, la date et la raison du masquage ; un journal des décisions (date, décision, raison, numéros du contenu, de son auteur et de l\'administrateur, sans pseudo ni nom de liste)', 'finalite' => 'retirer du public un contenu illégal ou contraire aux conditions de publication de Kinzo, en donner la raison à son auteur (écrite sur son contenu et envoyée par e-mail) et la décision à qui l\'a signalé (règlement européen sur les services numériques, articles 16 et 17)', 'base' => 'une obligation légale de Kinzo, qui héberge le contenu de ses membres (RGPD, article 6, 1, c)', 'duree' => 'un signalement est effacé 6 mois après la décision, et avec ton compte ou le contenu visé s\'ils sont supprimés avant ; la raison d\'un masquage reste sur le contenu tant qu\'il est masqué ; le journal des décisions est gardé un an, pour répondre à une contestation'],
        ['nom' => 'E-mails envoyés par Kinzo', 'donnees' => 'l\'adresse du destinataire, l\'objet et le texte du message, le temps de l\'envoi ; pour un message qui n\'a pas pu partir, la cause du refus', 'finalite' => 't\'envoyer les e-mails de ton compte (confirmation, mot de passe, récap, décision de modération). Ils partent par la messagerie de kouzia.com, hébergée par Hostinger (la même société que l\'hébergeur du site), en attendant une boîte propre à Kinzo. L\'administration voit l\'adresse masquée (a•••@g•••.com), jamais le texte', 'duree' => 'effacés dès que le message est parti ; un message qui n\'a pas pu partir est gardé 30 jours pour être relancé une fois, puis effacé ; seuls des nombres d\'envois par heure, sans adresse, sont gardés 90 jours'],
        ['nom' => 'Journal de l\'administration', 'donnees' => 'chaque action faite dans l\'administration de Kinzo : date, action (entrée, code refusé, e-mail relancé ou retiré…), numéro du compte ou du message concerné, résultat, adresse IP masquée de l\'administrateur ; jamais d\'adresse e-mail, de pseudo ni de contenu de message', 'finalite' => 'sécurité de l\'administration et preuve des actions faites sur un compte ou un e-mail', 'base' => 'l\'intérêt légitime de Kinzo à protéger son administration et à garder la trace de ce qui y est fait (RGPD, article 6, 1, f)', 'duree' => 'un an, puis effacé automatiquement ; rien ne s\'y modifie ni ne s\'y efface avant'],
        ['nom' => 'Journaux techniques', 'donnees' => 'journal des erreurs de Kinzo : date, adresse de la page, adresse IP masquée ; journal des connexions tenu par l\'hébergeur (Hostinger) : date, adresse IP et pays, page demandée, réponse du serveur, navigateur', 'finalite' => 'sécurité du site et correction des pannes', 'duree' => 'journal des erreurs de Kinzo : 6 mois, puis effacé automatiquement ; journal des connexions de l\'hébergeur : 7 jours, durée fixée par Hostinger'],
    ],

    // Conditions de publication du contenu des membres (listes et défis publics, avis publics des fiches), montrées sur
    // /mentions/#publier, rappelées par Explorer, le formulaire d'avis, le volet « Signaler » et la page de modération
    // (DSA art. 14, 16, 17).
    'publication' => [
        'intro' => 'Une liste ou un défi ouverts à tous se lisent par tous les membres connectés de Kinzo, et un avis public par tout visiteur de la fiche, même sans compte, toujours avec ton pseudo. Ils suivent ces règles, en plus de la loi.',
        'interdit' => [
            'un contenu illégal : apologie ou incitation à la violence, au terrorisme ou à la haine, contenus pédocriminels, contrefaçon, menace, diffamation ou injure',
            'la haine ou le harcèlement envers une personne ou un groupe',
            'un contenu sexuel ou choquant dans un nom, une description ou un avis',
            'la publicité, le démarchage, les liens vers des sites de téléchargement ou de diffusion illégale, le spam',
            'les données personnelles d\'une autre personne (nom, adresse, téléphone, photo), et se faire passer pour quelqu\'un d\'autre',
        ],
        'signaler' => 'Un contenu public te semble contraire à ces règles ou à la loi : le bouton « Signaler », sous le contenu, envoie son adresse, le motif et une précision si tu veux. Sans compte, le lien « Signaler par e-mail », sous chaque avis public, prépare un e-mail à l\'adresse de contact avec l\'adresse de l\'avis. Tu peux aussi écrire à l\'adresse de contact. Kinzo ne surveille pas les listes, les défis ni les avis à l\'avance : il agit sur signalement.',
        'suite' => 'L\'éditeur de Kinzo regarde chaque signalement, lui-même, sans programme qui décide. Si le contenu enfreint ces règles ou la loi, il est masqué : plus personne ne le voit, à part son auteur et l\'éditeur, et son auteur reçoit la raison par e-mail, écrite aussi sur son contenu. Celui qui a signalé reçoit la décision. Un contenu illégal grave peut être transmis aux autorités. Tu n\'es pas d\'accord avec une décision : réponds à l\'e-mail reçu ou écris à l\'adresse de contact, elle sera revue ; tu peux aussi saisir le juge.',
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
        'date_audit' => '2026-12-11',
        'methode' => 'audit des lecteurs d\'écran fait aux outils, en relisant page par page ce que le navigateur leur transmet (arbre d\'accessibilité : noms des boutons et des liens, titres, repères, annonces des zones qui se mettent à jour), avec l\'analyse automatique axe-core, une passe au clavier, une largeur de 320 px et le texte agrandi à 200 %, dans Chromium et Firefox. Il suit l\'audit du 5 décembre 2026 (axe-core dans les deux thèmes, contrastes mesurés au pixel, mouvement réduit, essais aussi dans WebKit). Les défauts trouvés ont été corrigés puis vérifiés de nouveau',
        'non_conformites' => [
            'Le site n\'a pas encore été essayé avec un vrai lecteur d\'écran (NVDA, VoiceOver) : l\'audit du 11 décembre 2026 a lu ce que le navigateur leur transmet, pas ce qu\'ils disent vraiment. C\'est la dernière étape avant d\'annoncer un niveau.',
            'Le texte agrandi à 200 % sur un écran de 320 px de large a été vérifié dans Chrome et Firefox, pas encore dans Safari.',
            'Le site n\'a pas encore été essayé dans Safari sur un vrai iPhone ou Mac, seulement avec son moteur (WebKit) sur un ordinateur Windows.',
        ],
        'recours' => ['nom' => 'Défenseur des droits', 'url' => 'https://www.defenseurdesdroits.fr'],
    ],

    'erreur' => [
        'liens' => [
            ['url' => '/', 'label' => 'Accueil'],
            ['url' => '/confidentialite/', 'label' => 'Confidentialité'],
            ['url' => '/credits/', 'label' => 'Crédits'],
            ['url' => '/plan-du-site/', 'label' => 'Plan du site'],
        ],
    ],

    // Pages indexables (rule web-seo) : elles seules vont dans sitemap.xml.
    'sitemap' => ['/', '/mentions/', '/confidentialite/', '/credits/', '/accessibilite/', '/plan-du-site/'],

    // Titre et description des pages indexables (clé : 'accueil' pour /, sinon le chemin sans barres) : lus par les pages,
    // llms.txt et Open Graph.
    'titres' => [
        'accueil' => 'Kinzo : suivi de tes films, séries et anime',
        'mentions' => 'Mentions légales',
        'confidentialite' => 'Confidentialité',
        'credits' => 'Crédits',
        'accessibilite' => 'Accessibilité',
        'plan-du-site' => 'Plan du site',
    ],
    'meta' => [
        'accueil' => 'Kinzo tient le journal de tes films, séries et anime : coche chaque épisode vu, garde tes stats et compare-toi à tes amis. Gratuit, sans pub ni traceur.',
        'mentions' => 'Mentions légales de Kinzo : éditeur du site, directeur de la publication, hébergement et origine des fiches et des affiches des films, séries et anime.',
        'confidentialite' => 'Ce que Kinzo garde de toi, pourquoi et combien de temps : aucun traceur, aucune publicité, tes données exportables et supprimables à tout moment.',
        'credits' => 'Crédits de Kinzo : fiches et affiches fournies par TMDB, polices sous licence libre, design et développement par Kouzia, code sous licence GPL.',
        'accessibilite' => 'Accessibilité de Kinzo : référentiel WCAG 2.2, niveau prouvé par audit, limites connues et adresse pour signaler un problème d\'accès au site.',
        'plan-du-site' => 'Plan du site de Kinzo : la recherche des films, séries et anime, la création de ton compte, la connexion et les pages légales (mentions, confidentialité).',
    ],
];
