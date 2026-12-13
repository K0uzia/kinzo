# Mode d'emploi : kinzo

- depot: kinzo
- client: Kinzo, projet personnel publié sous la marque Kouzia
- type: espace-client
- metier: culture
- statut: validé le 2026-12-03
- mise à jour: 2026-12-07

Les règles `web-*` et `00-organisation` s'appliquent. Ce fichier ne contient que ce qui est propre au projet.

## Objectif

- **Demande** (mots de l'humain) : « le cahier des charges a été mis a jour, je te laisse commencer le projet » (2026-12-03).
- **Pour qui** : toute personne qui regarde des films, des séries ou des anime et veut tenir son journal et se comparer à ses amis ; d'abord l'humain seul (V0).
- **Réussi quand** (critères vérifiables) :
  - les critères de réception du cahier des charges fourni sont tous vérifiés (`docs/source/fournis/documents/Kinzo-Cahier-des-charges.md`) ;
  - chaque page vise moins de 100 Ko hors affiches, 120 Ko au plus (mesuré ; décision du 2026-12-06) ;
  - tout fonctionne sans JavaScript, JavaScript ne sert qu'à cocher sans recharger ;
  - WCAG 2.2 AA prouvé par l'audit (le cahier des charges dit 2.1 AA, le kit exige 2.2 AA) ;
  - aucun traceur, aucun cookie hors session ;
  - la V0 est utilisée seul pendant un mois avant l'ouverture à d'autres (README).
- **Échéance** : V0 en 6 semaines, V1 en 6, V2 en 2, V3 en 4 (cahier des charges, planning) ; départ le 2026-12-03, V0 attendue vers le 2027-01-14 (confirmé le 2026-12-03).

## Contexte

- Kinzo : suivi de films, séries et anime dans un seul compte, comparaison entre amis, statistiques. Constaté : `README.md`, `docs/source/fournis/documents/Kinzo-Cadrage du projet.md` (2026-12-01).
- Projet gratuit, non commercial, sans publicité ni revente de données. Constaté : cadrage, « Questions ouvertes ».
- Adresse : kinzo.kouzia.com. Constaté : cadrage. Le sous-domaine n'existe pas encore (`nslookup kinzo.kouzia.com` : domaine inexistant, 2026-12-03).
- Zone DNS de kouzia.com chez Cloudflare (`nslookup -type=NS kouzia.com` : cartman et meiling.ns.cloudflare.com, 2026-12-03).
- Données des œuvres : TMDB (usage non commercial, attribution obligatoire), AniList en V2, TVmaze en plan B. Constaté : cadrage.
- Concurrence : Letterboxd, BetaSeries, MyAnimeList, AniList, SensCritique, Trakt, Simkl ; TV Time fermé le 15 juillet 2026. Constaté : cadrage.
- Fonctions F1 à F40, parcours P1 à P10, tables, règles de calcul, planning V0 à V3 : constaté, cahier des charges fourni (version du 2026-12-01, ajouts F37 à F40 du 2026-12-03).
- Charte fournie (univers « salle de ciné », thèmes Salle et Jour, Bricolage Grotesque, squircles) : `docs/source/fournis/charte/Kinzo/`.
- Wireframes fournis, déjà aux couleurs de la charte (19 écrans en mobile) : `docs/source/fournis/documents/Kinzo-Wireframes.pdf`.
- Aucun site existant à remplacer.

## Publics et action principale

1. Le spectateur connecté : doit voir en un écran ce qu'il a en cours et cocher l'épisode suivant (accueil, wireframe 1).
2. L'ami d'un utilisateur (V1) : doit voir en un écran ce qu'ils ont en commun et le pourcentage de compatibilité (`/@pseudo/vs`).
3. Le visiteur non connecté : doit comprendre ce que fait Kinzo et créer son compte (page publique d'accueil).

## Périmètre

- **Dans** : fonctions F1 à F40 du cahier des charges, livrées par versions. Tableau de bord d'administration (ajout au cahier des charges, décision du 2026-12-11). Premier lot : V0 (F1 à F10, F21, F26 à F29, F31, F33 à F35), confirmé le 2026-12-03 ; V1 à V3 suivent le même cycle.
- **Hors** (cahier des charges) : diffusion de vidéos, « où regarder », critiques longues, fil public, application native, publicité, revente de données.

## Arborescence

Tirée du cahier des charges fourni. Adresses avec barre finale (rule `web-architecture`). Indexables : l'accueil public et les pages légales (confirmé le 2026-12-03) ; fiches et recherche ouvertes aux visiteurs en `noindex` (2026-12-05) ; tout le reste est réservé aux comptes et en `noindex`.

| Page | Adresse | Intention du public (question tapée) | Remplace (ancienne adresse) |
|------|---------|--------------------------------------|-----------------------------|
| Accueil | `/` | « appli suivi séries films anime » (public) ; tableau de bord une fois connecté | sans objet |
| Recherche | `/recherche/` | sans objet (application) | sans objet |
| Fiche film | `/film/:id/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Fiche série | `/serie/:id/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Fiche anime | `/anime/:id/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Saison | `/serie/:id/saison/:n/` | sans objet | sans objet |
| Ma liste | `/liste/` | sans objet | sans objet |
| Incontournables (listes par genre) | `/incontournables/` | sans objet (réservée aux comptes, noindex) | `/listes/` (301) |
| Un incontournable | `/incontournables/:slug/` | sans objet (réservée aux comptes, noindex) | `/listes/:slug/` (301) |
| Mes stats | `/stats/` | sans objet | sans objet |
| Profil | `/@pseudo/` | sans objet (selon visibilité) | sans objet |
| Stats d'un profil | `/@pseudo/stats/` | sans objet (selon visibilité) | sans objet |
| Comparaison | `/@pseudo/vs/` | sans objet (selon visibilité) | sans objet |
| Top d'un profil | `/@pseudo/top/` | sans objet (selon visibilité) | sans objet |
| Amis | `/amis/` | sans objet | sans objet |
| Réglages | `/reglages/` | sans objet | sans objet |
| Importer | `/reglages/import/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Remplir ma liste | `/bienvenue/` | sans objet | sans objet |
| Ce soir | `/ce-soir/` | sans objet | sans objet |
| Calendrier | `/calendrier/` | sans objet | sans objet |
| Wrapped (récap annuel) | `/stats/wrapped/:annee/` | sans objet (réservée aux comptes, noindex) | `/stats/recap/:annee/` (301) |
| Wrapped partagé | `/wrapped/:jeton/` (lien secret créé par le propriétaire) | sans objet (noindex) | `/recap/:jeton/` (301) |
| Listes d'un profil | `/@pseudo/listes/` | sans objet (selon visibilité) | sans objet |
| Une liste perso | `/@pseudo/listes/:slug/` | sans objet (selon visibilité) | sans objet |
| Listes des membres (onglet de Découvrir, ancien nom « Explorer ») | `/explorer/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Favoris d'un profil (« Mes favoris » chez soi) | `/@pseudo/favoris/` | sans objet (selon visibilité, noindex) | `/favoris/` (301 vers ceux du membre connecté) |
| Pas de réseau (appli installée) | `/hors-ligne/` | sans objet (noindex) | sans objet |
| Signalements | `/admin/signalements/` | sans objet (administrateur, noindex) | sans objet |
| Administration | `/admin/` | sans objet (administrateur, noindex) | sans objet |
| Code d'accès de l'administration | `/admin/code/` | sans objet (administrateur, noindex) | sans objet |
| E-mails (administration) | `/admin/e-mails/` | sans objet (administrateur, noindex) | sans objet |
| Système (administration) | `/admin/systeme/` | sans objet (administrateur, noindex) | sans objet |
| Journal de l'administration | `/admin/journal/` | sans objet (administrateur, noindex) | sans objet |
| Sécurité de l'administration | `/admin/securite/` | sans objet (administrateur, noindex) | sans objet |
| Membres (administration) | `/admin/membres/` | sans objet (administrateur, noindex) | sans objet |
| Un membre (administration) | `/admin/membres/:pseudo/` | sans objet (administrateur, noindex) | sans objet |
| Défis | `/defis/` | sans objet | sans objet |
| Un défi | `/defis/:slug/` | sans objet | sans objet |
| Mentions légales | `/mentions/` | indexable | sans objet |
| Confidentialité | `/confidentialite/` | indexable | sans objet |
| Crédits | `/credits/` | indexable | sans objet |
| Accessibilité | `/accessibilite/` | indexable (exigée par les règles d'accessibilité, absente du cahier des charges fourni) | sans objet |
| Plan du site | `/plan-du-site/` | indexable (version visiteur, comme les pages légales ; version d'un membre en noindex) | sans objet |

## Décisions validées

| Date | Décision | Raison |
|------|----------|--------|
| 2026-12-01 | Projet gratuit, non commercial, sur kinzo.kouzia.com ; crédit TMDB en pied de page | cadrage fourni, « Questions ouvertes » |
| 2026-12-03 | Notes sur 5 avec demi-points (F38) | cahier des charges, ajout du 2026-12-03 |
| 2026-12-03 | Amis réciproques par demande et acceptation (F11) | cahier des charges |
| 2026-12-03 | Socle : dynamique PHP 8.2+ (`gabarits/socle-php`), sans framework ni Composer (choix technique interne) | le cahier des charges laisse Node ou PHP ; la boîte fournit en PHP l'espace membre, l'envoi d'e-mails, la sauvegarde chiffrée, les tests ; `make socle` ne pose que ce socle pour un espace-client |
| 2026-12-03 | Base : SQLite en mode WAL, au lieu de PostgreSQL proposé (choix technique interne) | un seul serveur, trafic d'un projet personnel ; portée par le socle et `modules/sauvegarde-chiffree` ; repli MariaDB prévu par le socle si la charge l'exige |
| 2026-12-05 | Polices Oswald (titres) et Source Sans 3 (texte) de la piste 10, servies en `.woff2` local, sous-ensemble, 2 graisses, au lieu de Bricolage Grotesque et de Google Fonts | piste 10 validée ; rule `web-perf-eco` (aucune police CDN) et engagement « aucun traceur » ; accord de l'humain (« oui valide les polices ») |
| 2026-12-03 | Référentiel d'accessibilité : WCAG 2.2 AA | rule `web-a11y` (le cahier des charges dit 2.1 AA, 2.2 le contient) |
| 2026-12-03 | Type `espace-client`, premier lot = V0 | réponse de l'humain à l'interview |
| 2026-12-03 | Affiches copiées sur le serveur (récupérées une fois, converties en WebP à la taille affichée, servies par Kinzo) au lieu du CDN de TMDB ; les conditions de TMDB ne l'interdisent ni ne l'imposent (vérifié le 2026-12-03, API Terms du 2023-10-20, FAQ) | réponse de l'humain : aucune IP de visiteur envoyée à TMDB (engagement « aucun pistage ») |
| 2026-12-03 | Pages publiques indexables : accueil public et pages légales ; tout le reste réservé aux comptes, en `noindex` | réponse de l'humain à l'interview |
| 2026-12-03 | E-mails transactionnels par le compte SMTP de la messagerie de kouzia.com, expéditeur kinzo@kouzia.com (réponses possibles) ; capteur local en développement et en recette | réponse de l'humain à l'interview |
| 2026-12-03 | Avatars : choix parmi une série d'avatars dessinés aux couleurs de Kinzo (SVG légers), aucune photo envoyée | réponse de l'humain à l'interview |
| 2026-12-03 | Âge minimal : 15 ans, case « j'ai 15 ans ou plus » à l'inscription (loi Informatique et libertés, art. 45) | réponse de l'humain à l'interview |
| 2026-12-03 | Direction artistique : trois pistes (charte fournie en piste fidèle, deux réinterprétations), maquettes en mobile et grand écran | réponse de l'humain à l'interview |
| 2026-12-03 | Éditeur du site : Alexandre Kouziaeff EI, directeur de publication Alexandre Kouziaeff ; hébergeur : lui-même (serveur personnel) | réponse de l'humain à l'interview (LCEN art. 6) |
| 2026-12-03 | `robots.txt` : `Content-Signal: search=yes, ai-input=yes, ai-train=no` | réponse de l'humain à l'interview (rule `web-seo`) |
| 2026-12-03 | Compte sans connexion depuis 3 ans : e-mail d'avertissement 30 jours avant, puis suppression avec son historique ; export possible à tout moment | réponse de l'humain à l'interview (recommandation de la CNIL) |
| 2026-12-03 | Accès Internet par tunnel Cloudflare (aucun port ouvert ; Cloudflare termine le HTTPS, mentionné dans la politique de confidentialité ; mandataire déclaré pour l'IP du client, rule `lecons-securite`) | réponse de l'humain à l'interview |
| 2026-12-03 | Validation 1 : cahier des charges (livrable 02, version 8) validé par Alexandre Kouziaeff ; le type `espace-client` est figé | accord écrit de l'humain (« go »), enregistré par `make valider` |
| 2026-12-03 | Validation 2 : wireframes (livrable 03, version 4) validés par Alexandre Kouziaeff ; la structure des 25 pages est figée | accord écrit de l'humain (« je valide »), enregistré par `make valider` |
| 2026-12-04 | Piste 10 de direction artistique en thème Salle (tout sombre), façon Netflix et Apple TV | réponse de l'humain (« Tout sombre (thème Salle) ») |
| 2026-12-04 | Dégradé sombre sous le titre posé sur une grande image (piste 10), écart à la charte (« aucune ombre ni dégradé ») accepté | réponse de l'humain : lisibilité du titre sur l'image, effet Netflix et Apple TV |
| 2026-12-04 | Validation 3 : piste 10 « Soirée » (livrable 04, version 19) retenue par Alexandre Kouziaeff ; tokens posés par `make appliquer` ; petits ajustements faits pendant l'intégration | accord écrit de l'humain (« c'est mieux, y aura des petits ajustements à faire mais on les fera sur le dev »), enregistré par `make valider` |
| 2026-12-04 | Thème sombre (Salle) par défaut quel que soit le réglage de l'appareil ; bouton dans l'en-tête pour passer au thème clair (Jour), choix gardé dans le navigateur, sans cookie ; bouton absent sans JavaScript | réponse de l'humain (« un bouton pour changer de thème mais par défaut c'est le sombre ») |
| 2026-12-04 | Mentions légales : SIRET 108 580 028 00018, RNE, 13 Le Petit Moulin, 29690 Huelgoat, 07 78 55 18 25, repris des mentions de kouzia.com | réponse de l'humain (« va sur kouzia.com tu as tout ») |
| 2026-12-05 | Thème sombre en noir neutre (`#0e0d0c`, surfaces et filets assortis, `docs/maquettes/pistes/10-soiree/couleurs.json`) au lieu du brun calculé ; ambre et rouge fauteuil gardés ; livrable 04 laissé en v19 (ajustement d'intégration) | réponse de l'humain (« on avait dégagé le thème marron ? », livrable 04 « laisser en v19 ») |
| 2026-12-05 | Bande-annonce par un lien vers YouTube (nouvel onglet), jamais de lecteur intégré | engagement « aucun traceur » ; accord de l'humain (« ok ») |
| 2026-12-05 | « Où regarder » et liens vers les plateformes : restent hors périmètre, repris seulement sur demande | cahier des charges (« Hors ») ; réponse de l'humain (« on le fera si on me le demande ») |
| 2026-12-05 | Aucun code repris de MovixOpenSource (licence CC BY-NC 4.0, incompatible avec la GPL du projet et de la boîte) ; idées d'interface recodées seulement | accord de l'humain (« ok ») |
| 2026-12-05 | Proposition validée : héros plein cadre avec carrousel en boucle (5 tendances, sans défilement automatique) sur l'accueil public ; héros « Pour toi » (recommandations TMDB des titres en cours, raison écrite) sur l'accueil connecté ; même héros sur les fiches ; en-tête transparent et collant ; recherche et connexion en fenêtres (pages gardées sans JavaScript) ; recherche globale filtrée par type, genre et tri ; fiches enrichies de TMDB (distribution, équipe, production, saga, titres liés, images, lien de bande-annonce), sans les mots-clés (en anglais chez TMDB) | réponse de l'humain (« pour l'instant je valide », « retire les mots clés ») |
| 2026-12-05 | Fiches film, série, anime, saison et recherche ouvertes aux visiteurs sans compte, en `noindex` (contenu venu de TMDB) ; actions (Vu, Ajouter, Noter) renvoyées vers la création de compte ; notes affichées : moyenne des membres de Kinzo à partir de 3 notes, note TMDB à côté ; remplace pour ces pages la décision du 2026-12-03 « tout le reste réservé aux comptes » | demande de l'humain (« le public non connecté peut littéralement rien faire ») et validation de la proposition |
| 2026-12-05 | Pages servies compressées par le serveur (gzip ou Brotli, sans perte : le texte rendu est identique, les images ne sont pas recompressées) ; contrôle à la mise en ligne | réponse de l'humain (« le serveur doit compresser mais sans perdre la qualité ») ; règle des 100 Ko par page |
| 2026-12-05 | Aucune bulle de notification flottante : une coche se confirme sur le bouton lui-même (« Vu » et lien « Annuler » gardés jusqu'à l'action suivante ou au changement de page, sans délai, au lieu des 5 s de F27) ; les messages du compte sont une phrase dans la page, sous le titre | réponse de l'humain (les notifications « font très dashboard », choix « Dans la page ») ; critère WCAG 2.2.1 (délai) |
| 2026-12-06 | Validation 4 : PV de recette de la V0 (livrable 05, version 3) validé par Alexandre Kouziaeff, avec ses réserves (poids sous 100 Ko à mesurer en ligne avec la compression ; 320 px et texte à 200 % : quatre pages débordent un peu, onglets du bas qui se chevauchent ; aucun lecteur d'écran essayé, aucun niveau d'accessibilité annoncé) | accord écrit de l'humain (« ok continue »), enregistré par `make valider` |
| 2026-12-06 | Copie des sauvegardes hors du serveur par les sauvegardes planifiées de Proxmox (conteneur du hub vers un autre stockage), rien à coder dans Kinzo ni dans le hub | réponse de l'humain (« Proxmox ») ; `proc_open` désactivé dans le CT |
| 2026-12-06 | V0 : e-mails de Kinzo capturés par le hub et redirigés vers l'adresse de l'humain ; envoi réel plus tard, en branchant le compte SMTP et IMAP de l'adresse comme pour l'ERP, une fois la partie publique finie et avec un tableau de bord d'administration (absent du cahier des charges : à y ajouter avant) | réponse de l'humain (« on fera ça quand toute la partie publique sera finie et qu'on ajoutera un dashboard admin ») |
| 2026-12-06 | Mise en ligne de la V0 et mois d'usage seul reportés : la V1 se développe d'abord en local (serveur de développement), mise en ligne quand le site sera plus complet | réponse de l'humain (« on continue en local ») |
| 2026-12-06 | Listes par genre (F14) : 14 listes tirées de la découverte TMDB par type et genres (au moins N votes, sorties depuis plus de 2 ans, les mieux notées d'abord), réglées dans `config/listes.php` : 100 films d'horreur, de science-fiction, comédies, d'action, thrillers, d'animation, romances ; 50 films d'animation japonaise, de guerre, westerns ; 50 séries dramatiques, comiques, policières ; 50 anime | proposition validée par l'humain (« ok ») ; le cahier des charges ne fixait pas les listes |
| 2026-12-06 | Listes par genre, correction : genres parasites de TMDB exclus (films en prises de vue réelles sans animation ni documentaire ; séries sans animation, jeunesse, feuilletons, télé-réalité, talk-shows, info ni documentaire) ; seuil de votes des séries comiques relevé à 1 500 (mesuré : 2 000 ne remplit que 43 places) ; 15e liste : 50 séries animées (`/listes/series-animees/`, anime exclus, au moins 500 votes) | réponse de l'humain aux propositions (« Toy Story dans les comédies, Rick et Morty dans les séries comiques ») |
| 2026-12-06 | Import de l'historique (F16) sur une page `/reglages/import/`, liée depuis « Mes données » des réglages | proposition validée par l'humain (« ok ») |
| 2026-12-06 | « On lance » de Ce soir (F22, P8) ne change que la liste de celui qui lance (série En cours, film À voir, amis notés « vu avec ») ; les listes des amis ne bougent pas, au lieu de « En cours pour tout le monde » du parcours P8 | réponse de l'humain (« oui ») : aucune liste modifiée sans le geste de son propriétaire |
| 2026-12-06 | Modernisation de l'interface (visuel, animations, UI et UX) lancée tout de suite, sur tout le site : ce que ferait un framework, fait à la main en HTML, CSS et JavaScript modernes, en amélioration progressive (tout marche sans JavaScript ; 100 Ko par page, accessibilité et décisions ci-dessus gardées) ; montrée sur le serveur de développement, gardée ou retirée par l'humain | demande de l'humain (« moderniser à fond le site, visuel, animation, UI, UX, faire ce que ferait un framework mais à la main, HTML CSS JS moderne 2026, on va le faire maintenant ») |
| 2026-12-06 | Socle modernisé (choix techniques internes) : transitions entre pages (`@view-transition`) seulement dans Chromium, coupées dans WebKit tant qu'elles le font planter, Firefox sans transition ; fiches rendues d'avance au survol (Speculation Rules `prerender`), autres pages préchargées en HTML seul, jamais `/compte/`, `/suivi/`, la recherche, les exports ni les liens à jeton ; une page demandée d'avance (`Sec-Purpose`) ne consomme ni message ni saisie gardée ; commentaires retirés des CSS et JS dans le paquet de mise en ligne (environ 6 Ko par page) | demande de modernisation de l'humain ; amélioration progressive ; règle des 100 Ko par page |
| 2026-12-06 | Poids : 100 Ko par page hors affiches devient un objectif, avec un plafond de 120 Ko (au-delà, on corrige) | réponse de l'humain (« Objectif, pas plafond ») ; les deux polices pèsent déjà 50 Ko ; remplace le seuil strict du cahier des charges |
| 2026-12-06 | Listes par genre (F14) renommées « Incontournables » (`/incontournables/`, anciennes adresses `/listes/` en 301) : « Ma liste » et « Listes » se confondaient | réponse de l'humain |
| 2026-12-07 | Haut de l'accueil connecté gardé en grand (image plein cadre), même quand une série est en cours ; la carte « Reprendre » reste juste dessous | réponse de l'humain (« c'était très bien d'avoir l'image en grand, là ça fait un bandeau écrasé ») ; prime sur « en un écran » de l'action principale |
| 2026-12-06 | Fenêtre du compte : refus et confirmations (mauvais mot de passe, « Regarde tes e-mails », champs en erreur) affichés dans la fenêtre, sans changer de page ; pages gardées sans JavaScript | demande de l'humain (« ça change de page au lieu de rester dans la modale ») |
| 2026-12-07 | V2 sans AniList : ses conditions d'utilisation (point 5, depuis le 2026-08-18) interdisent les services de suivi d'anime, données des œuvres comprises. Fiches des anime gardées sur TMDB ; import de l'historique MyAnimeList (F17) rapproché de TMDB par la table de correspondance animeApi (données sous ODbL 1.0 : citée sur `/credits/` et dans NOTICE, extraction faite par un script du dépôt), décalage d'épisodes calculé par Kinzo | réponse de l'humain (« Sans AniList, animeApi ») ; conditions d'AniList relues le 2026-12-07 (https://docs.anilist.co/guide/terms-of-use) |
| 2026-12-07 | Import MyAnimeList : épisode vu sans date dans l'export coché à la date du jour de l'import (phrase dans le bilan) ; anime terminé qui compte 1 ou 2 épisodes de plus que la saison TMDB : toute la saison cochée, écart noté ; liens « Importer depuis TV Time » renommés « Importer mon historique » | réponses de l'humain (les exports MyAnimeList n'ont souvent aucune date) |
| 2026-12-07 | V3, appli installable (PWA) et notifications (fin de F25) : manifeste et service worker, notifications de nouveaux épisodes par le Web Push standard (serveurs de push des navigateurs, nommés dans la confidentialité ; aucun contenu envoyé au service, l'appli relit Kinzo), iPhone compris (iOS 16.4 et plus, appli ajoutée à l'écran d'accueil, sans compte développeur ni coût) | réponses de l'humain (« installable avec push ») ; une appli installée depuis le site n'est pas signée |
| 2026-12-07 | V3, listes perso (F20) : chaque liste privée, entre amis ou publique, et montrée ou non sur le profil ; public = membres connectés seulement (page Explorer classée par votes, noindex) | réponses de l'humain |
| 2026-12-07 | V3, contenu public : votes pour ou contre sur les listes et défis publics, favoris (cœur) sur films, séries, anime, listes et défis avec une page Mes favoris montrée sur le profil selon sa visibilité ; bouton Signaler sur tout contenu public et page de modération `/admin/signalements/` (compte administrateur : l'humain), raison envoyée à l'auteur (DSA art. 16 et 17) | réponses de l'humain ; obligation de signalement de tout hébergeur de contenu |
| 2026-12-07 | V3, récap annuel (F19) : suite d'écrans plein cadre façon story (idée de movix.paris/wrapped et de Spotify Wrapped, recodée, aucun code repris), ouvert à partir du 1er décembre, visible selon le profil, image à télécharger | réponse de l'humain |
| 2026-12-07 | V3, défis (F24) : calendrier de défis de Kinzo réglé dans la configuration, plus défis créés par les membres (privés, entre amis ou publics, votes et favoris comme les listes) ; badges des défis et des listes complétées à 25, 50 et 100 % (F18) | réponse de l'humain |
| 2026-12-07 | Appli et notifications, choix techniques internes : manifeste servi à `/manifest.json` et service worker à `/sw.js` par PHP (version tirée des fichiers gardés), sans `clients.claim()` ; push sans contenu, l'appareil relit sa notification par son abonnement (pas par la session, qui ne doit pas être prolongée en arrière-plan) ; au plus une notification par jour, entre 18 h et 22 h ; à la déconnexion, `Clear-Site-Data: "cache"`, caches du service worker vidés, service worker désinscrit et abonnement de l'appareil retiré, mais stockage local gardé (thème et préférences, réponse de l'humain : « garde tout à la déconnexion sur le localStorage de l'appareil ») | rule `lecons-securite` (service worker) ; aucun contenu confié aux services de push |
| 2026-12-08 | Défis : calendrier des 12 défis de Kinzo validé ; « Défis » dans le menu du haut ; badges des listes perso à partir de 10 titres ; un visionnage ne compte pour un défi qu'à partir du jour où le membre l'a rejoint ; depuis un défi, chaque affiche mène à la fiche du titre (pour le cocher) | réponses de l'humain (« valide + ajout dans la nav + oui + non ») |
| 2026-12-08 | Après la note d'un film, lien « Écrire ton avis » gardé ; interface de la note, de l'avis et du vote à reprendre (carte à part sur toutes les fiches, confirmation visible) | réponse de l'humain |
| 2026-12-08 | Moyenne des notes de Kinzo affichée dès la première note (avec le nombre de notes), au lieu de 3 ; la politique de confidentialité dit que la note d'un membre entre sans son pseudo dans cette moyenne, même seule ; remplace la règle des 3 notes du 2026-12-05 | réponse de l'humain (« dès 1 note, texte à jour ») |
| 2026-12-08 | Commentaires publics sur les fiches : à l'écriture d'un avis, choix « Public » ou « Mes amis » ; un avis public se lit de tous les visiteurs de la fiche, avec Signaler (modération existante) ; les avis déjà écrits restent entre amis ; compte obligatoire pour écrire un avis et noter ; note et avis séparés sur la fiche | réponse de l'humain (« choix par avis ») ; DSA art. 16 et 17 |
| 2026-12-08 | Refonte des parcours, gros changements (questions A à I de `docs/maquettes/refonte-parcours/README.md`) : en-tête de 5 entrées (Accueil, Ma liste, Ce soir, Découvrir, Amis) plus un lien direct vers la recherche en plus de la loupe ; « Défis » rangé sous Découvrir ; bouton « Vu » de l'épisode suivant dans le haut de l'accueil (l'image reste en grand ; remplace « la carte Reprendre reste juste dessous » du 2026-12-07) ; barre du bas sur téléphone sans « Recherche » mais avec « Moi » ; pied de page sans colonne de pages, plan du site sur sa propre page ; `/@pseudo/favoris/` créée ; séries en cours montrées aux amis sous la visibilité du profil ; geste demandé par un visiteur (Vu, Ajouter, Noter) appliqué une fois son compte confirmé ; nom d'« Explorer » choisi d'après movix.ninja ; validation 2 (structure) rouverte pour ces pages | réponses de l'humain (« a. ok + lien direct recherche, b. range, c. ok, d. ok, e. plan du site, f. ok, g. oui, h. oui, i. base-toi sur movix.ninja ») |
| 2026-12-08 | Refonte des parcours, intégration (choix techniques internes) : « Recherche » en sixième lien du menu de l'en-tête (la loupe ouvre la fenêtre de recherche) ; barre du bas sous 56 rem (le menu de six liens tient dès 50 rem environ, mesuré) ; sous-navigations entre le fil d'Ariane et le titre ; « Découvrir » absent des fils d'Ariane (un groupe du menu, pas une page) ; menu du compte gardé tel quel (Mon profil, Réglages, Se déconnecter), Mes stats, Mes listes et Mes favoris dans les onglets du profil ; « Vu » d'une série par un visiteur rangé en « Ajouter » (épisodes inconnus) ; « Explorer » renommé « Listes des membres », adresse `/explorer/` gardée : movix.ninja n'a pas pu être consulté depuis le poste (accès refusé), nom à confirmer par l'humain | maquettes `docs/maquettes/refonte-parcours/` ; mesures du banc |
| 2026-12-08 | Dégradés et ombres permis pour le décor et les animations (récap, fonds animés, rideau, faisceaux, profondeur), écart à la charte (« aucune ombre ni dégradé ») ; condition : tout texte posé dessus garde son contraste (4,5:1, 3:1 en grand titre), mesuré sur le rendu réel, et le visuel est relu sur capture | réponse de l'humain (« tu peux faire du dégradé et de l'ombre pour ce genre de choses ou animation, mais il faut bien regarder la lisibilité du texte ») |
| 2026-12-08 | Récap sur ordinateur : expérience plein écran composée pour l'écran large (pas une carte de téléphone au milieu), visuels personnalisés par les titres du membre | demande de l'humain |
| 2026-12-08 | Formulaires de contexte en fenêtre (`dialog`) : écrire ou modifier un avis, modifier une liste ou un défi, signaler, créer une liste ou un défi, et tout formulaire court lié à ce qu'on regarde ; en amélioration progressive (sans JavaScript, le formulaire reste dans la page ou sur sa page) | demande de l'humain (« tout ce qui a un form ou un input suivant le contexte peut passer en modale ») ; rule web-design « Page ou fenêtre » |
| 2026-12-08 | Avis publics : « Mes amis » coché au départ (rien d'ouvert à tous sans un geste, RGPD art. 25, 2) ; sous un avis public, tout membre peut aimer, les réponses restent entre amis (pas de fil public, exclu par le cahier des charges) ; un visiteur signale par e-mail (DSA art. 16) | réponses de l'humain |
| 2026-12-08 | Premiers pas du nouveau membre sur l'accueil pendant les 30 premiers jours du compte, tant que les trois ne sont pas faits ; carte « Ajoute un ami » dans « Et aussi » | réponse de l'humain (« oui ») |
| 2026-12-08 | Images : WebP gardé, pas d'AVIF pour l'instant (gain mesuré d'environ 22 %, au seuil) ; à rouvrir à la mise en ligne, après vérification de la conversion AVIF sur le hub | réponse de l'humain (« pas maintenant ») |
| 2026-12-08 | Animations du site en deux niveaux : niveau du récap pour les moments forts (badge gagné, défi réussi, série terminée, haut de l'accueil et des fiches, stats, profil, transitions entre pages) ; gestes du quotidien (Vu, Ajouter, noter, voter) vifs et courts, moins de 300 ms, sans rien bloquer ; mouvement réduit respecté, 100 Ko par page et 60 images/s gardés | réponse de l'humain (« deux niveaux ») ; rule web-design « Mouvement » |
| 2026-12-08 | Exception à la rule web-design (« Interdit : parallaxe ») : le décor du récap bouge légèrement avec la souris, seulement dans le récap, coupé en mouvement réduit | réponse de l'humain |
| 2026-12-08 | Miniatures des épisodes (image TMDB de l'épisode) : nettes pour les épisodes vus, floutées pour les autres (révélées au clic), chargées à l'approche | réponse de l'humain ; titres cachés des épisodes non vus (F26) |
| 2026-12-08 | Images du bas des fiches : galerie plein écran au clic (flèches, glisser, Échap), sans bouton de téléchargement (images des ayants droit, reçues de TMDB pour l'affichage) | réponse de l'humain |
| 2026-12-08 | Défilement natif gardé (doux seulement vers une ancre), barre de défilement aux couleurs de Kinzo sur tout le site | réponse de l'humain ; rule web-design (défilement détourné interdit) |
| 2026-12-08 | Pellicule de l'accueil : recalée sous le menu du compte, style revu (plus de bande noire centrale), et elle court sur toute la hauteur de l'accueil comme fil conducteur | réponse de l'humain |
| 2026-12-08 | Recherche : filtres d'année et d'ordre alphabétique (demandés à TMDB sans texte, appliqués à la page reçue avec un texte, phrase d'aide sur la page) et filtre par initiale (toujours sur la page reçue : TMDB ne cherche pas par initiale) ; pagination par blocs de 5 ; affichage en cartes, affiches ou liste, 2 à 5 titres par ligne, gardé dans l'adresse et le navigateur | demande de l'humain ; possibilités de l'API TMDB relues le 2026-12-08 |
| 2026-12-08 | Réglages d'affichage (brique `panneau-accessibilite`) : seul bouton de l'en-tête pour l'affichage, thème compris (bouton de thème séparé retiré à la demande de l'humain le 2026-12-08) ; taille du texte, contraste renforcé, liens soulignés, espacement, mouvement réduit, police plus lisible, et le thème ; enregistrés avec le compte d'un membre (colonne `membres.preferences`, appliqués avant le premier affichage sur chaque appareil), dans le navigateur pour un visiteur ; confort seulement, jamais cité dans la déclaration d'accessibilité | demande de l'humain ; rule web-a11y |
| 2026-12-09 | Page `/bienvenue/` nommée « Remplir ma liste » partout (titre d'onglet, fil d'Ariane, plan du site, premiers pas ; h1 « Tu l'as vu ? » gardé) ; l'étape des premiers pas est cochée à 5 titres | réponses de l'humain |
| 2026-12-09 | « Ce soir » reste dans la navigation pour tous, même sans ami ; sur téléphone, Ce soir est un sous-onglet de Ma liste (barre du bas à 5 entrées) | réponses de l'humain |
| 2026-12-09 | Section « Moi » : chaque page de la famille du profil (profil, stats, top, listes, favoris, comparaison) commence par le bandeau du profil (complet sur le profil et la comparaison, compact ailleurs avec le nom de la page), puis les mêmes onglets au même endroit ; fil d'Ariane Accueil › pseudo › page | réponse de l'humain |
| 2026-12-09 | Visionnages importés sans date : marqués en base ; ils comptent dans les totaux, mais pas dans « 7 derniers jours », le calendrier, les défis ni les récaps par période ; précise la décision du 2026-12-07 (date du jour de l'import) | réponse de l'humain |
| 2026-12-09 | Récap personnel : chacun ne voit que le sien, sans réglage de visibilité (le réglage « Qui voit mon récap » est retiré) ; à la fin du récap, « Partager » crée un lien secret (jeton impossible à deviner, `noindex`) qui ouvre ce récap à qui le reçoit, avec ou sans compte, et que son propriétaire peut couper ; le récap de l'année s'ouvre le 1er décembre et reste mis en avant (talon du profil, accueil) jusqu'au 15 janvier ; les récaps des années passées restent ouverts à leur propriétaire depuis Mes stats ; remplace « visible selon le profil » du 2026-12-07 | réponse de l'humain |
| 2026-12-10 | Le récap annuel s'appelle « Wrapped » partout (titres, liens, menus, adresses, anciennes adresses en 301) ; pendant sa période de mise en avant (1er décembre au 15 janvier), un bouton « Wrapped » au style propre apparaît dans la navigation du membre ; écrans fusionnés (les deux équivalences, « Le cimetière » et « La pile de la honte »), aucune mention de Huelgoat ; ambiance sonore de vieux film, calme, sans effet de jeu vidéo ; amorce de lancement façon compte à rebours des vieilles pellicules (cercle et balayage en cône) | demande de l'humain (« le récap ça s'appelle un wrapped », « ça fait trop jeux vidéo ») |
| 2026-12-10 | Wrapped au rythme d'un réel : écrans de 4,5 à 6 s (2,5 à 4 s jusqu'au 2026-12-10, rallongés de 2 s à la demande de l'humain), transitions vives et variées, moments forts spectaculaires (niveau « ouah »), 60 images/s, mouvement réduit respecté | demande de l'humain (« trop mou, lent, long », « comme un réel Instagram ») |
| 2026-12-10 | Poids des fiches (choix techniques internes) : HTML servi sans retraits (blancs en début de ligne retirés, `textarea`, `pre`, `script` et `style` intacts) ; styles des gestes (moments forts, chiffres qui montent, question « Vu quand ? ») dans `gestes.css`, chargée au premier geste avec les scripts de suivi, ou dès l'arrivée sur une page qui montre un moment ; logo aux perforations factorisées | fiche anime à 100,3 Ko gzip, au-dessus de l'objectif de 100 Ko ; rendu identique mesuré sur captures |
| 2026-12-09 | Récap : son (musique et bruitages) coupé au départ, bouton « Son » visible, rien ne joue sans clic ; fichiers sous licence CC0 seulement (source et licence citées sur `/credits/` et dans NOTICE), légers et chargés au premier clic sur « Son » | réponse de l'humain ; WCAG 1.4.2 |
| 2026-12-10 | Sons du Wrapped sous CC0 ou CC BY (auteur, source et licence cités sur `/credits/` et dans NOTICE), au lieu de CC0 seulement ; musique : « Essaouira » d'Amine Maxwell (CC BY 4.0 lue sur archive.org, non confirmée sur le SoundCloud de l'artiste) ; projecteur : démarrage de projecteur 35 mm d'imagery2 (CC0) | choix de l'humain (« Oui, CC BY cité ») ; licences Pixabay écartées (redistribution du fichier brut interdite, dépôt public) |
| 2026-12-09 | Coches en lot de rattrapage (« Tout vu », saison entière, « Remplir ma liste ») : question « Vu quand ? » (aujourd'hui, à la sortie des épisodes, ou je ne sais plus = sans date, compté dans les totaux mais pas dans les périodes) ; une coche d'un seul épisode reste datée de maintenant ; les coches en lot déjà faites le 2026-12-08 sur le compte de l'humain passent sans date par un script qu'il lance lui-même | réponses de l'humain |
| 2026-12-09 | Titres des épisodes affichés par défaut, même non vus (fin du « Titre caché » de F26) ; résumé et miniature d'un épisode non vu restent cachés ensemble : pastille « Afficher » au centre de la miniature floutée et ligne « Résumé caché » ; une fois révélé, « Masquer » devient une petite icône dans un coin de la miniature ; réglage « Cacher les spoilers des épisodes pas vus », coché par défaut, dans les préférences du compte ; numéro affiché « EP.01 » sur la miniature | demande de l'humain |
| 2026-12-09 | Résumés des épisodes : quand TMDB n'a aucun résumé en français pour une saison, seconde lecture en anglais pour cette saison seulement, chaque résumé marqué « (en anglais) » (`lang="en"`) | réponse de l'humain (« anglais, marqué ») |
| 2026-12-08 | Plan du site `/plan-du-site/`, lié depuis le pied de page court | demande de l'humain |
| 2026-12-08 | Clic sur l'avatar de l'en-tête : petit menu (Mon profil, Réglages, Se déconnecter) | réponse de l'humain |
| 2026-12-08 | Récap annuel : défilement automatique façon story avec Pause toujours visible (arrêté en mouvement réduit), partage de l'image par le partage du navigateur, sans script ni bouton tiers | demande de l'humain ; engagement « aucun traceur » ; WCAG 2.2.2 |
| 2026-12-08 | Refonte des parcours (`docs/maquettes/refonte-parcours/README.md`) : petits changements sans changement d'adresse lancés (pied de page court, menu du compte, profil compacté) ; les gros changements attendent les réponses A à I de l'humain | réponse de l'humain |
| 2026-12-08 | Import TV Time : archive chiffrée non prise en charge (ni mot de passe demandé, ni guide) | réponse de l'humain (« trop chiant pour des utilisateurs ») |
| 2026-12-08 | Parcours et interface à revoir en entier (nouveau visiteur, nouveau membre, membre habitué : navigation, accès aux pages, profil) : proposition à valider avant l'intégration | demande de l'humain |
| 2026-12-08 | Modération : signalements traités gardés 6 mois après la décision, journal des décisions (identifiants seulement, ajout seul) gardé 1 an, purge par `scripts/cron.php` | réponse de l'humain (« 6 mois et 1 an ») ; délai de contestation de 6 mois (DSA art. 20) |
| 2026-12-08 | Validation 4 bis : PV de recette V1, V2 et V3 validés par Alexandre Kouziaeff, avec leurs réserves | accord écrit de l'humain (« 5. ok »), enregistré par `make valider` |
| 2026-12-11 | Page `/explorer/` nommée « Listes des membres » (onglet de Découvrir), confirmée ; remplace « nom à confirmer par l'humain » de la décision du 2026-12-08 | réponse de l'humain (« 5 oui ») |
| 2026-12-11 | Tableau de bord d'administration ajouté au cahier des charges : `/admin/`, `/admin/code/`, `/admin/e-mails/`, `/admin/systeme/`, `/admin/journal/`, `/admin/securite/` avant l'envoi réel des e-mails, `/admin/membres/` ensuite (recherche, renvoi du lien de confirmation, lien de nouveau mot de passe, suppression sur demande écrite, jamais d'adresse en clair ni d'historique), messagerie IMAP plus tard ; administrateur seul (l'humain, son compte membre), second facteur TOTP avec 10 codes de secours (remise à zéro en ligne de commande), zone d'administration fermée après 15 min d'inactivité et 1 h au plus (avertissement 2 min avant), journal des actions en ajout seul gardé un an (identifiants seulement, confidentialité complétée), e-mails abandonnés effacés à 30 jours, relance une fois par message si son lien est encore valable, e-mail d'essai vers l'adresse de l'administrateur seulement, plafond d'envoi réglable (50 par heure en attendant la limite réelle), résumé par e-mail une fois par jour au plus et seulement s'il y a une alerte, SPF, DKIM et DMARC vérifiés en lecture seule depuis Système, « Administration » à la place de « Signalements » dans le menu du compte avec le nombre d'alertes ; gabarit du site ; envoi SMTP branché comme pour l'ERP Kouzia | réponses de l'humain aux questions de `docs/maquettes/admin/README.md` (« tout recommandé », « pour le smtp on fera comme pour l'ERP Kouzia ») |
| 2026-12-11 | Administration, choix techniques internes : variables d'envoi alignées sur l'ERP Kouzia (`SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM` ; anciens noms `SMTP_PASSWORD` et `MAIL_FROM` acceptés) avec le transport de Kinzo, aucun réglage SMTP en base ; secret TOTP chiffré par libsodium (XChaCha20-Poly1305) sous une sous-clé HKDF d'`APP_KEY` ; compte rendu du cron dans `data/cron-etat.json` ; pages d'administration dans le gabarit du site, `admin.css` chargée sous `/admin/` seulement | demande de l'humain (« comme pour l'ERP Kouzia ») ; openssl non chargée en ligne de commande sur le poste, libsodium déjà utilisée par les sauvegardes ; rule `lecons-securite` (une clé, un usage) |
| 2026-12-12 | Hébergement chez Hostinger (offre d'hébergement web de l'humain, 100 sites, mutualisé) au lieu de KouziaHub ; sous-domaine kinzo.kouzia.com au départ, domaine propre plus tard si le site plaît ; Cloudflare gardé devant le site (mandataire, plus de tunnel). Remplace l'hébergement du 2026-12-05, le tunnel du 2026-12-03 et la copie des sauvegardes par Proxmox du 2026-12-06 ; section « Hébergement », procédure de mise en ligne, mentions légales, confidentialité et « À fournir » à reprendre. Limites du mutualisé (nombre de fichiers, processeur) dites à l'humain : passage à MySQL (repli prévu par le socle) ou à une offre Cloud ou VPS si le trafic l'exige | réponse de l'humain (« un gros pack hébergement web de 100 sites », « je garde Cloudflare devant ») : site qui peut grossir |
| 2026-12-12 | Administration refaite en back-office sur la coquille de la boîte (`gabarits/admin-coquille` et sections `admin-*`, maquette `docs/maquettes/admin/maquette/`) : barre latérale, barre du haut compacte, indicateurs, graphiques, tableaux ; plus de menu ni de pied de page du site public dans l'administration. Remplace « gabarit du site » de la décision du 2026-12-11 | réponse de l'humain (« Tu appelles ça un dashboard administrateur ? », maquette validée : « oui ») |
| 2026-12-12 | Réglages SMTP (serveur, port, sécurité, identifiant, mot de passe chiffré, expéditeur) saisis dans l'administration, comme le module `envoi-email` de la boîte (`Mailer::$configProvider`, `Mailer::seal`, bouton Tester) ; variables du `.env` gardées en repli tant que rien n'est saisi ; remplace « aucun réglage SMTP en base » du 2026-12-11 | réponse de l'humain (« config smtp dans panel admin comme c'est fait dans la boîte à outils ») |
| 2026-12-12 | Téléphone de l'hébergeur dans les mentions légales : +370 645 03378, déclaré par Hostinger International Limited au registre RIPE NCC (ses conditions n'en publient pas) | demande de l'humain (« Google cherche ») ; LCEN art. 6 |
| 2026-12-12 | Pas de copie des sauvegardes hors d'Hostinger : sauvegarde chiffrée de Kinzo et sauvegardes automatiques d'Hostinger ; centre de données en Europe ; liens à jeton dans le journal d'accès d'Hostinger (7 jours) acceptés : liens de compte à usage unique et courts, lien du Wrapped partagé coupable par son propriétaire | réponses de l'humain |
| 2026-12-12 | Administration, suite : une action de remède par carte de Système en Attention ou Erreur (sauvegarder, lancer la tâche planifiée, rafraîchir TMDB, reprendre un import, relancer un e-mail, vérifier le DNS, créer les clés de notification, régler les mandataires de confiance ; clés et réglages chiffrés en base, `.env` en repli) ; plus de phrases d'explication permanentes ; Membres en liste des comptes (les plus récents d'abord, pagination, filtres, tri, recherche par pseudo ou adresse entière, dates exactes d'inscription, de confirmation et de dernière connexion, adresse toujours masquée), d'après les briques `admin-liste` et `admin-adherents` ; remplace « aucune liste de comptes » et « au mois près » du 2026-12-11 | demande de l'humain (« un bouton par card », « phrases complètement inutiles », « afficher la liste des membres… c'est la base d'un dashboard ») |
| 2026-12-12 | Confidentialité : e-mails envoyés par la messagerie de kouzia.com (Hostinger) en attendant une boîte propre à Kinzo si le site prend et passe sur son propre domaine | réponse de l'humain |
| 2026-12-13 | Recherche, type Anime : liste « Catégorie » à la place de « Genre » (genres TMDB des séries, plus publics visés et univers tirés des mots-clés de TMDB), seulement les publics et univers les plus connus et les plus regardés, mesurés sur TMDB ; appliquée à la découverte (sans texte tapé), phrase qui le dit ; titres adultes toujours exclus ; listes de filtres de la recherche sur la brique `menu-deroulant`, ouvertes sous le bouton | réponse de l'humain (« je valide tant que c'est les publics et univers les plus connus et regardés ») ; TMDB n'a pas de genres d'anime |
| 2026-12-13 | Recherche : « Anime » montre les séries et les films d'animation japonaise ; « Séries » sans les séries anime, « Films » sans les films anime (filtres exprès) ; un film anime porte les deux étiquettes « Film » et « Anime » sur sa carte ; chaque fiche garde son adresse (`/anime/:id/` pour une série anime, `/film/:id/` pour un film). Pagination jusqu'à la limite de TMDB (500 pages) au lieu de 50 | réponses de l'humain (« les films n'affichent pas les films d'anime, on filtre exprès pour ça », « le Ghibli a le tag film et anime ») ; TMDB compte 5 519 séries anime |
| 2026-12-13 | Même classement partout où le site range par type (fenêtre de recherche, Ma liste, stats, Incontournables et tout autre filtre ou regroupement par type) : un film d'animation japonaise est rangé en Anime avec les étiquettes « Film » et « Anime », plus en Films ; totaux généraux inchangés ; fiche toujours `/film/:id/` | réponse de l'humain (« oui aligne tout ») |
| 2026-12-13 | Défis par type : un défi « Films » ne compte plus les films d'animation japonaise (ils comptent pour un défi « Anime ») ; un défi construit sur un Incontournable garde le contenu de sa liste ; la progression d'un défi « Films » en cours peut baisser | réponse de l'humain (« oui ») ; même classement partout que la recherche |
| 2026-12-13 | Film d'animation japonaise : étiquettes « Film » et « Anime » aussi sur sa fiche, dans le haut de l'accueil et dans les rangées « Si tu as aimé » et « Dans le même esprit » des fiches | réponse de l'humain (« oui go », « oui applique la règle ») |

## Modèle à respecter

- **Modèle du projet** : charte `docs/source/fournis/charte/Kinzo/` (tokens, logo `kinzo-mark.svg`, règles d'écran) et wireframes `docs/source/fournis/documents/Kinzo-Wireframes.pdf`.
- **Kit** : rules `web-*`, `web-architecture`, conventions de ce mode d'emploi.

## Ton et vocabulaire

- Tutoiement, phrases courtes, un peu d'humour ; pas d'emoji ; majuscules seulement en début de phrase et sur les libellés ; boutons courts (« Vu », « Ajouter », « Comparer », « Tout cocher »). Constaté : charte, « Ton et écriture ».
- Langue : français seul (confirmé le 2026-12-03).

## Hébergement

- Hébergeur : Hostinger, offre d'hébergement web mutualisé de l'humain (100 sites, accès SSH, LiteSpeed qui lit `public/.htaccess`), centre de données en Europe, kouzia.com sur le même compte (décisions du 2026-12-12 ; remplacent le serveur personnel, le tunnel, KouziaHub et Proxmox).
- Domaine et DNS : kinzo.kouzia.com, enregistrement proxifié dans la zone Cloudflare de kouzia.com ; domaine propre plus tard si le site plaît.
- Cloudflare devant le site en mandataire : SSL « Full (strict) », « Always Use HTTPS », aucune règle « Cache Everything » ; Rocket Loader, Email Obfuscation, Web Analytics, Zaraz et Bot Fight Mode coupés ; CDN d'Hostinger coupé ; `TRUSTED_PROXIES=cloudflare`, vérifié dans `/admin/systeme/`.
- Disposition : code hors de la racine web (`~/domains/kouzia.com/kinzo-app/`, versions côte à côte, `shared/.env` en 600, `shared/data` en 700), racine du sous-domaine liée à `current/public` ; PHP 8.3 et extensions listées dans la procédure ; base SQLite, repli MySQL prévu par le socle si le trafic l'exige.
- Tâche planifiée : une tâche Cron de hPanel toutes les 15 minutes (`scripts/cron.php`).
- Sauvegardes : sauvegarde chiffrée quotidienne de Kinzo gardée 30 jours, plus les sauvegardes automatiques d'Hostinger ; aucune copie hors d'Hostinger (décision de l'humain du 2026-12-12 : tout chez un seul prestataire, risque dit).
- E-mails transactionnels : SMTP de la messagerie de kouzia.com (chez Hostinger), réglé dans l'administration (décision du 2026-12-12) ; plus de capteur en ligne.
- Journal d'accès d'Hostinger : 7 jours, IP complète et adresse demandée, non réglable ; les liens à jeton y passent en clair (risque accepté le 2026-12-12).
- Mise en ligne : faite par l'humain, l'agent prépare le paquet et la procédure (skill `web-release`) : `docs/livrables/sources/06-procedure-mise-en-ligne.md`.

## Données et contenus

- Sources uniques : configuration `config/*.php`, migrations, base SQLite ; fiches des œuvres en cache des API, jamais saisies à la main.
- Données personnelles : adresse e-mail, pseudo, avatar, historique de visionnage, notes, avis, liens d'amitié, blocages. Âge minimal 15 ans ; avatars choisis parmi des dessins, aucune photo (décisions du 2026-12-03). Compte inactif : supprimé après 3 ans sans connexion, prévenu 30 jours avant (décision du 2026-12-03). Journaux techniques (IP masquée) : 6 mois, purge automatique (décision du 2026-12-03).
- Images : affiches de TMDB copiées sur le serveur, en WebP à la taille affichée (décision du 2026-12-03).

## Étapes

| # | Étape | Livrable | Preuve attendue | État |
|---|-------|----------|-----------------|------|
| 1 | Interview et mode d'emploi | `.claude/rules/projet.md` | statut `validé` | validé |
| 2 | Cahier des charges | livrable 02 (tiré du cahier fourni) | validation 1 (`make valider`) | validé le 2026-12-03 (v8) |
| 3 | Wireframes | livrable 03 (tiré des wireframes fournis) | validation 2 | validé le 2026-12-03 (v4) |
| 4 | Direction artistique et maquettes | livrable 04 | validation 3 | validé le 2026-12-04 (v19, piste 10) |
| 5 | Socle et V0 | code, tests | `make verify` vert | livré le 2026-12-05 |
| 6 | Recette de la V0 | PV de recette | validation 4 | validé le 2026-12-06 (v3) |
| 7 | Mise en ligne de la V0 | dossier de livraison | procédure `web-release` | reportée (2026-12-06), procédure prête |
| 8 | Usage seul pendant un mois | notes d'usage | rapport hebdo | reporté avec l'étape 7 |
| 9 | V1, V2, V3 | même cycle, étapes 5 à 7 | idem | V1 intégrée en local (commit du 2026-12-07) ; V2 livrée en local (2026-12-07) ; V3 intégrée en local (commits du 2026-12-08), à montrer à l'humain ; recettes V1, V2, V3 validées le 2026-12-08 (avec réserves) |
| 10 | Tableau de bord d'administration | maquette `docs/maquettes/admin/` validée, puis code et tests | `make verify` vert | partie indispensable intégrée en local le 2026-12-11 (commit `a175abc`) ; `/admin/membres/` ensuite, messagerie IMAP plus tard |

## À fournir

| Élément | Qui | Pour quand | Bloque |
|---------|-----|------------|--------|
| Sous-domaine `kinzo` dans hPanel, PHP 8.3 et extensions, CDN d'Hostinger coupé, SSH activé, certificat d'origine (procédure) | l'humain | avant l'étape 7 | étape 7 |
| Enregistrement `kinzo` proxifié et réglages Cloudflare (procédure, § 6) | l'humain | avant l'étape 7 | étape 7 |
| `.env` du serveur écrit en SSH (`APP_KEY`, `BACKUP_KEY`, `TRUSTED_PROXIES`, TMDB, VAPID), jamais dans le chat | l'humain | avant l'étape 7 | étape 7 |
| Accès SMTP de kinzo@kouzia.com saisis dans l'administration, jamais dans le chat ; sortie vers le port 465 ou 587 vérifiée par l'e-mail d'essai | l'humain | à l'étape 7 | inscriptions |
| Sauvegardes automatiques comprises dans l'offre Hostinger (fréquence, durée) vérifiées dans hPanel | l'humain | avant l'étape 7 | rien (risque) |
| Vérification de kinzo.kouzia.com dans Google Search Console et Bing Webmaster Tools (par DNS), envoi du sitemap | l'humain | après l'étape 7 | rien |
| Limite d'envoi par heure et par jour de la messagerie de kouzia.com ; SPF, DKIM et DMARC de kouzia.com | l'humain | avant l'envoi réel | délivrabilité |

## Règles propres au projet

- Poids par page hors affiches : objectif 100 Ko, plafond 120 Ko (au-delà, on corrige), mesuré à chaque livraison.
- Crédit TMDB (logo et phrase imposés par TMDB) sur chaque page et sur `/credits/`.
- Tout contenu venu de TMDB (fiches, épisodes, affiches) gardé 6 mois au plus : rafraîchi ou supprimé avant (TMDB API Terms §1.C, vérifié le 2026-12-03) ; tout purgé si la licence prend fin (§1.D).
- Crédit TMDB : logo approuvé de TMDB, non modifié, moins visible que le logo de Kinzo, lien vers https://www.themoviedb.org, et la phrase « Ce site utilise TMDB et les API de TMDB, mais n'est ni approuvé, ni certifié, ni autrement validé par TMDB. » (API Terms §3, traduite ; texte anglais d'origine sur `/credits/`).
- Aucun revenu, aucune publicité, aucun usage des données de TMDB pour entraîner une IA : sinon licence commerciale de TMDB obligatoire (API Terms §1.C et §2.A).

## Ajouts à la checklist de livraison

- Poids de chaque page hors affiches : 120 Ko au plus, écart à l'objectif de 100 Ko noté.
- Parcours P1 à P10 de la version livrée joués sans JavaScript.

## Rapport hebdo

- Jour : lundi (confirmé le 2026-12-03).
- Points suivis en particulier : avancement de la version en cours face au planning.

## Journal des erreurs

| Date | Erreur | Cause | Règle ajoutée (où) |
|------|--------|-------|--------------------|
| 2026-12-03 | Tableau des pages du livrable 02 : terme interne « rule » visible du client, adresses coupées (« /listes/, ») | l'Arborescence est reprise telle quelle dans le livrable et le générateur ne garde que la première adresse d'une ligne | une adresse par ligne et aucun terme du kit dans l'Arborescence, appliqué ici (validé le 2026-12-03) |
| 2026-12-12 | Administration dans le gabarit du site au lieu d'un vrai back-office ; réglages SMTP dans le `.env` au lieu de l'administration | recommandations faites sans lire la boîte à outils (`gabarits/admin-coquille`, `modules/envoi-email`) | règle du kit `rules/boite-a-outils.md` (« Avant de coder »), validée le 2026-12-12 ; corrections : décisions du 2026-12-12 |
