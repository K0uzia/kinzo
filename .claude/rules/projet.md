# Mode d'emploi : kinzo

- depot: kinzo
- client: Kinzo, projet personnel publié sous la marque Kouzia
- type: espace-client
- metier: culture
- statut: validé le 2026-12-03
- mise à jour: 2026-12-03

Les règles `web-*` et `00-organisation` s'appliquent. Ce fichier ne contient que ce qui est propre au projet.

## Objectif

- **Demande** (mots de l'humain) : « le cahier des charges a été mis a jour, je te laisse commencer le projet » (2026-12-03).
- **Pour qui** : toute personne qui regarde des films, des séries ou des anime et veut tenir son journal et se comparer à ses amis ; d'abord l'humain seul (V0).
- **Réussi quand** (critères vérifiables) :
  - les critères de réception du cahier des charges fourni sont tous vérifiés (`docs/source/fournis/documents/Kinzo-Cahier-des-charges.md`) ;
  - chaque page pèse moins de 100 Ko hors affiches (mesuré) ;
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

- **Dans** : fonctions F1 à F40 du cahier des charges, livrées par versions. Premier lot : V0 (F1 à F10, F21, F26 à F29, F31, F33 à F35), confirmé le 2026-12-03 ; V1 à V3 suivent le même cycle.
- **Hors** (cahier des charges) : diffusion de vidéos, « où regarder », critiques longues, fil public, application native, publicité, revente de données.

## Arborescence

Tirée du cahier des charges fourni. Adresses avec barre finale (rule `web-architecture`). Indexables : l'accueil public et les pages légales (confirmé le 2026-12-03) ; tout le reste est réservé aux comptes et en `noindex`.

| Page | Adresse | Intention du public (question tapée) | Remplace (ancienne adresse) |
|------|---------|--------------------------------------|-----------------------------|
| Accueil | `/` | « appli suivi séries films anime » (public) ; tableau de bord une fois connecté | sans objet |
| Recherche | `/recherche/` | sans objet (application) | sans objet |
| Fiche film | `/film/:id/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Fiche série | `/serie/:id/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Fiche anime | `/anime/:id/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Saison | `/serie/:id/saison/:n/` | sans objet | sans objet |
| Ma liste | `/liste/` | sans objet | sans objet |
| Listes par genre | `/listes/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Liste d'un genre | `/listes/:slug/` | sans objet (réservée aux comptes, noindex) | sans objet |
| Mes stats | `/stats/` | sans objet | sans objet |
| Profil | `/@pseudo/` | sans objet (selon visibilité) | sans objet |
| Stats d'un profil | `/@pseudo/stats/` | sans objet (selon visibilité) | sans objet |
| Comparaison | `/@pseudo/vs/` | sans objet (selon visibilité) | sans objet |
| Top d'un profil | `/@pseudo/top/` | sans objet (selon visibilité) | sans objet |
| Amis | `/amis/` | sans objet | sans objet |
| Réglages | `/reglages/` | sans objet | sans objet |
| Bienvenue | `/bienvenue/` | sans objet | sans objet |
| Ce soir | `/ce-soir/` | sans objet | sans objet |
| Calendrier | `/calendrier/` | sans objet | sans objet |
| Défis | `/defis/` | sans objet | sans objet |
| Un défi | `/defis/:slug/` | sans objet | sans objet |
| Mentions légales | `/mentions/` | indexable | sans objet |
| Confidentialité | `/confidentialite/` | indexable | sans objet |
| Crédits | `/credits/` | indexable | sans objet |
| Accessibilité | `/accessibilite/` | indexable (exigée par les règles d'accessibilité, absente du cahier des charges fourni) | sans objet |

## Décisions validées

| Date | Décision | Raison |
|------|----------|--------|
| 2026-12-01 | Projet gratuit, non commercial, sur kinzo.kouzia.com ; crédit TMDB en pied de page | cadrage fourni, « Questions ouvertes » |
| 2026-12-03 | Notes sur 5 avec demi-points (F38) | cahier des charges, ajout du 2026-12-03 |
| 2026-12-03 | Amis réciproques par demande et acceptation (F11) | cahier des charges |
| 2026-12-03 | Socle : dynamique PHP 8.2+ (`gabarits/socle-php`), sans framework ni Composer (choix technique interne) | le cahier des charges laisse Node ou PHP ; la boîte fournit en PHP l'espace membre, l'envoi d'e-mails, la sauvegarde chiffrée, les tests ; `make socle` ne pose que ce socle pour un espace-client |
| 2026-12-03 | Base : SQLite en mode WAL, au lieu de PostgreSQL proposé (choix technique interne) | un seul serveur, trafic d'un projet personnel ; portée par le socle et `modules/sauvegarde-chiffree` ; repli MariaDB prévu par le socle si la charge l'exige |
| 2026-12-03 | Police Bricolage Grotesque servie en `.woff2` local, sous-ensemble, 2 graisses, au lieu de Google Fonts | rule `web-perf-eco` (aucune police CDN) et engagement « aucun traceur » |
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

## Modèle à respecter

- **Modèle du projet** : charte `docs/source/fournis/charte/Kinzo/` (tokens, logo `kinzo-mark.svg`, règles d'écran) et wireframes `docs/source/fournis/documents/Kinzo-Wireframes.pdf`.
- **Kit** : rules `web-*`, `web-architecture`, conventions de ce mode d'emploi.

## Ton et vocabulaire

- Tutoiement, phrases courtes, un peu d'humour ; pas d'emoji ; majuscules seulement en début de phrase et sur les libellés ; boutons courts (« Vu », « Ajouter », « Comparer », « Tout cocher »). Constaté : charte, « Ton et écriture ».
- Langue : français seul (confirmé le 2026-12-03).

## Hébergement

- Hébergeur : serveur de l'humain (auto-hébergé), dump quotidien gardé 30 jours (cahier des charges). Accès par tunnel Cloudflare, qui termine le HTTPS (décision du 2026-12-03 ; remplace Let's Encrypt du cahier des charges). Machine : Linux Debian ou Ubuntu, PHP 8.2+ et SQLite par les paquets (confirmé le 2026-12-03).
- Domaine et DNS : kouzia.com, zone chez Cloudflare (constaté) ; enregistrement de kinzo.kouzia.com à créer par l'humain.
- E-mails transactionnels (confirmation d'inscription, mot de passe oublié) : compte SMTP de la messagerie de kouzia.com (décision du 2026-12-03).
- Mise en ligne : faite par l'humain, l'agent prépare le paquet et la procédure (skill `web-release`).

## Données et contenus

- Sources uniques : configuration `config/*.php`, migrations, base SQLite ; fiches des œuvres en cache des API, jamais saisies à la main.
- Données personnelles : adresse e-mail, pseudo, avatar, historique de visionnage, notes, avis, liens d'amitié, blocages. Âge minimal 15 ans ; avatars choisis parmi des dessins, aucune photo (décisions du 2026-12-03). Compte inactif : supprimé après 3 ans sans connexion, prévenu 30 jours avant (décision du 2026-12-03). Journaux techniques (IP masquée) : 6 mois, purge automatique (décision du 2026-12-03).
- Images : affiches de TMDB copiées sur le serveur, en WebP à la taille affichée (décision du 2026-12-03).

## Étapes

| # | Étape | Livrable | Preuve attendue | État |
|---|-------|----------|-----------------|------|
| 1 | Interview et mode d'emploi | `.claude/rules/projet.md` | statut `validé` | validé |
| 2 | Cahier des charges | livrable 02 (tiré du cahier fourni) | validation 1 (`make valider`) | validé le 2026-12-03 (v8) |
| 3 | Wireframes | livrable 03 (tiré des wireframes fournis) | validation 2 | en cours |
| 4 | Direction artistique et maquettes | livrable 04 | validation 3 | à faire |
| 5 | Socle et V0 | code, tests | `make verify` vert | à faire |
| 6 | Recette de la V0 | PV de recette | validation 4 | à faire |
| 7 | Mise en ligne de la V0 | dossier de livraison | procédure `web-release` | à faire |
| 8 | Usage seul pendant un mois | notes d'usage | rapport hebdo | à faire |
| 9 | V1, V2, V3 | même cycle, étapes 5 à 7 | idem | à faire |

## À fournir

| Élément | Qui | Pour quand | Bloque |
|---------|-----|------------|--------|
| Clé d'API TMDB (lecture) | l'humain | avant l'étape 5 | étape 5 |
| SIRET, adresse et contact d'Alexandre Kouziaeff EI à afficher dans les mentions légales | l'humain | avant l'étape 7 | étape 7 |
| Accès SMTP de kinzo@kouzia.com (serveur, port, mot de passe d'application), à mettre dans le `.env` du serveur, jamais dans le chat | l'humain | avant l'étape 7 | étape 7 |
| Enregistrement DNS de kinzo.kouzia.com (route du tunnel Cloudflare) | l'humain | avant l'étape 7 | étape 7 |
| Vérification de kinzo.kouzia.com dans Google Search Console et Bing Webmaster Tools (par DNS), envoi du sitemap | l'humain | après l'étape 7 | rien |

## Règles propres au projet

- Moins de 100 Ko par page hors affiches, mesuré à chaque livraison.
- Crédit TMDB (logo et phrase imposés par TMDB) sur chaque page et sur `/credits/`.
- Tout contenu venu de TMDB (fiches, épisodes, affiches) gardé 6 mois au plus : rafraîchi ou supprimé avant (TMDB API Terms §1.C, vérifié le 2026-12-03) ; tout purgé si la licence prend fin (§1.D).
- Crédit TMDB : logo approuvé de TMDB, non modifié, moins visible que le logo de Kinzo, lien vers https://www.themoviedb.org, et la phrase « Ce site utilise TMDB et les API de TMDB, mais n'est ni approuvé, ni certifié, ni autrement validé par TMDB. » (API Terms §3, traduite ; texte anglais d'origine sur `/credits/`).
- Aucun revenu, aucune publicité, aucun usage des données de TMDB pour entraîner une IA : sinon licence commerciale de TMDB obligatoire (API Terms §1.C et §2.A).

## Ajouts à la checklist de livraison

- Poids de chaque page hors affiches < 100 Ko.
- Parcours P1 à P10 de la version livrée joués sans JavaScript.

## Rapport hebdo

- Jour : lundi (confirmé le 2026-12-03).
- Points suivis en particulier : avancement de la version en cours face au planning.

## Journal des erreurs

| Date | Erreur | Cause | Règle ajoutée (où) |
|------|--------|-------|--------------------|
| 2026-12-03 | Tableau des pages du livrable 02 : terme interne « rule » visible du client, adresses coupées (« /listes/, ») | l'Arborescence est reprise telle quelle dans le livrable et le générateur ne garde que la première adresse d'une ligne | une adresse par ligne et aucun terme du kit dans l'Arborescence, appliqué ici (validé le 2026-12-03) |
