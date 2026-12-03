# Kinzo — Cahier des charges

1er décembre 2026 · @K0uzia

Kinzo est un site gratuit, sur kinzo.kouzia.com, pour suivre les films, séries et anime qu'on regarde, compléter des listes par genre et comparer ses stats avec ses amis.

## Sommaire

1. [Présentation](#1-présentation) — contexte, objectifs, statut du projet, indicateurs de réussite
2. [Concurrence directe](#2-concurrence-directe) — BetaSeries, SofaTime, Simkl et ce qu'on en retient
3. [Utilisateurs cibles](#3-utilisateurs-cibles) — les 5 profils d'utilisateurs visés
4. [Périmètre fonctionnel](#4-périmètre-fonctionnel) — les fonctions F1 à F40, leurs priorités et leurs versions
5. [Arborescence du site](#5-arborescence-du-site) — toutes les pages du site et leurs adresses
6. [Parcours clés](#6-parcours-clés) — les parcours P1 à P10, dont le revisionnage, Ce soir, les défis et le top 10
7. [Exigences non fonctionnelles](#7-exigences-non-fonctionnelles) — sobriété, performance, accessibilité, RGPD, sécurité
8. [Données, APIs et règles de calcul](#8-données-apis-et-règles-de-calcul) — sources, modèle de données, calcul des stats et des revisionnages
9. [Architecture technique](#9-architecture-technique) — stack proposée, cache, hébergement, sauvegardes
10. [Planning par versions](#10-planning-par-versions) — les versions V0 à V3, leurs durées et leurs conditions
11. [Critères de réception et hors périmètre](#11-critères-de-réception-et-hors-périmètre) — ce qui valide une version, ce qui n'est pas prévu

## 1. Présentation

**Contexte.** Les outils de suivi existants sont éclatés : Letterboxd pour les films, BetaSeries pour les séries, AniList ou MyAnimeList pour l'anime. TV Time, très utilisé, a fermé en juillet 2026. Aucun ne fait de la comparaison entre amis son cœur.

**Objectifs.**

1. Un seul compte pour suivre films, séries et anime.
2. Comparer ses listes et ses stats avec ses amis.
3. Compléter des listes thématiques par genre, comme une collection.
4. Un site léger, sans pub ni pistage, fait à la main.

**Statut.** Projet personnel gratuit, publié sous la marque Kouzia. Aucun revenu prévu.

**Indicateurs de réussite.**

| Indicateur | Cible |
| --- | --- |
| Utilisation perso de la V0 | Tout ce que je regarde est saisi pendant 1 mois |
| Comptes actifs après la V1 | 20 personnes (cercle d'amis élargi) |
| Poids d'une page | Moins de 100 Ko hors affiches |
| Temps pour cocher un épisode | 1 clic, sans rechargement |

## 2. Concurrence directe

TV Time a fermé définitivement après le 15 juillet 2026. Purebreak cite trois apps pour récupérer ses utilisateurs ([article](https://www.purebreak.com/news/tv-time-ferme-ses-portes-3-alternatives-pour-continuer-de-suivre-vos-series-favorites/262902)) : ce sont les trois références à étudier en priorité.

| App | Ce qu'elle fait bien | Modèle | Ce que Kinzo fait en plus |
| --- | --- | --- | --- |
| [BetaSeries](https://www.betaseries.com) | Meilleur choix francophone, indique où regarder, communauté active, sous-titres, import TV Time en préparation | Gratuit | Anime bien gérés, listes par genre, comparaison entre amis |
| [SofaTime](https://apps.apple.com/app/id1491037404) | Interface épurée, 500+ plateformes recensées, import TV Time | Achat à vie 6,99 ou 8,99 €, surtout iPhone | Gratuit, site web accessible partout, côté social |
| [Simkl](https://simkl.com) | Séries, films et anime détaillés, import TV Time en quelques clics, très personnalisable, devs à l'écoute sur Discord | Gratuit + options payantes | En français, plus simple, stats fun, listes par genre |

Les autres outils (Letterboxd, MyAnimeList / AniList, SensCritique, Trakt) couvrent chacun un seul usage ; ils restent dans le tableau du doc de cadrage.

**Ce qu'on en retient pour Kinzo :**

- L'import TV Time est le premier argument : TV Time livre un ZIP via un formulaire RGPD, Kinzo doit le lire tel quel (F16).
- Ne pas faire « où regarder » : BetaSeries et SofaTime le font déjà bien (hors périmètre).
- Se différencier par le social et le jeu : comparaison, listes par genre, classements.
- Étudier ces apps pour l'ergonomie, sans copier ni aspirer leurs données : leurs fiches viennent de TMDB, que Kinzo utilise directement.

## 3. Utilisateurs cibles

| Profil | Ce qu'il regarde | Ce qu'il attend de Kinzo |
| --- | --- | --- |
| Le binge-watcheur | Séries, plusieurs en parallèle | Savoir où il en est, cocher vite |
| Le fan d'anime | Anime, saisons longues | Suivre les épisodes, compléter des listes |
| Le cinéphile | Films | Remplir des listes par genre, voir ses stats |
| Le groupe de potes | Un peu de tout | Se comparer, savoir quoi regarder ensemble |
| L'ancien de TV Time | Séries, films | Importer son historique sans tout ressaisir |

## 4. Périmètre fonctionnel

Priorités : **Indispensable** = sans ça la version ne sort pas · **Important** = prévu dans la version · **Bonus** = si le temps le permet.

| Réf. | Module | Fonction | Priorité | Version |
| --- | --- | --- | --- | --- |
| F1 | Compte | Inscription email + mot de passe, connexion, mot de passe oublié | Indispensable | V0 |
| F2 | Compte | Profil : pseudo, avatar, visibilité (public, amis, privé) | Indispensable | V0 |
| F3 | Compte | Suppression du compte et export de ses données (JSON/CSV) | Indispensable | V0 |
| F4 | Recherche | Barre unique films + séries + anime, résultats avec affiche et année | Indispensable | V0 |
| F5 | Fiche titre | Affiche, synopsis, durée, genres, saisons et épisodes | Indispensable | V0 |
| F6 | Suivi | Statuts : À voir, En cours, Vu, En pause, Abandonné | Indispensable | V0 |
| F7 | Suivi | Cocher un épisode, une saison entière, une série entière | Indispensable | V0 |
| F8 | Suivi | Revisionnages : revoir un film, un épisode, une saison ou toute une série autant de fois qu'on veut, chaque passage s'ajoute aux stats ; note sur 5 optionnelle, date de visionnage | Important | V0 |
| F9 | Ma liste | Vue par statut et par type, tri et filtres | Indispensable | V0 |
| F10 | Stats | Temps total, nombre de films / séries / épisodes, répartition par type et genre | Indispensable | V0 |
| F11 | Social | Ajouter un ami (demande + acceptation), liste d'amis | Indispensable | V1 |
| F12 | Comparaison | % de compatibilité, vus en commun, vus par l'un seulement | Indispensable | V1 |
| F13 | Comparaison | « À regarder ensemble » : titres dans les deux listes À voir | Important | V1 |
| F14 | Listes par genre | Listes toutes faites par style, grille d'affiches à cocher, progression | Indispensable | V1 |
| F15 | Listes par genre | Classement des amis par genre et par liste | Important | V1 |
| F16 | Import | Import TV Time, Letterboxd | Important | V1 |
| F17 | Anime | Données AniList, correspondance TMDB, import MyAnimeList | Important | V2 |
| F18 | Stats | Stats absurdes, badges de listes complétées | Bonus | V3 |
| F19 | Stats | Récap annuel partageable en image | Bonus | V3 |
| F20 | Listes | Créer et partager ses propres listes, défis entre amis | Bonus | V3 |

### Ajouts validés le 1er décembre 2026

| Réf. | Module | Fonction | Priorité | Version |
| --- | --- | --- | --- | --- |
| F21 | Bienvenue | Remplir son historique en 2 min : défilement des titres les plus connus, un geste « Vu » / « Pas vu » | Indispensable | V0 |
| F22 | Ce soir | « On regarde quoi ce soir ? » : choix des amis présents et du temps dispo, propositions tirées des listes À voir communes qui tiennent dans ce temps | Important | V1 |
| F23 | Social | « Vu avec… » : indiquer avec qui on a regardé, stat « ton binôme de canapé » | Important | V1 |
| F24 | Défis | Défis par thème et par période (ex. « Octobre de l'horreur : 31 films »), classement entre amis, badge | Important | V3 |
| F25 | Calendrier | Prochains épisodes des séries en cours, récap par mail une fois par semaine (au choix) ; notifications de l'appli installable (PWA) en V3 | Important | V1 |
| F26 | Fiche titre | Mode anti-spoiler : titres et résumés des épisodes non vus floutés par défaut | Important | V0 |
| F27 | Suivi | « Annuler » pendant 5 s après chaque coche (message en bas de l'écran) | Indispensable | V0 |
| F28 | Fiche titre | Barre « Prochain épisode » fixée en bas de la fiche sur mobile, avec le bouton Vu | Important | V0 |
| F29 | Suivi | Recocher un titre déjà vu demande « Tu l'as revu ? » avant de compter un passage | Indispensable | V0 |
| F30 | Comparaison | Explication du % de compatibilité en une phrase, avec un lien « comment c'est calculé » | Important | V1 |
| F31 | Général | États vides soignés : la bannière complète et une seule action (importer, ajouter un ami, chercher) | Important | V0 |
| F32 | Général | Raccourcis clavier sur ordinateur : `/` chercher, `V` marquer vu, `←` `→` épisode précédent / suivant | Bonus | V1 |
| F33 | Ma liste | Affichage en grille ou en liste, tri « presque fini » | Important | V0 |
| F34 | Recherche | État de chaque résultat affiché (« Vu 2× », « En cours », « À voir ») | Indispensable | V0 |
| F35 | Suivi | Temps restant affiché à côté de chaque série en cours (« reste 3 h 20 ») | Important | V0 |
| F36 | Réglages | Choix du thème sombre ou clair | Important | V1 |

### Ajouts validés le 3 décembre 2026

| Réf. | Module | Fonction | Priorité | Version |
| --- | --- | --- | --- | --- |
| F37 | Profil | Top 10 sur son profil : films, séries, anime ou mixte, ordre modifiable par glisser-déposer, une phrase possible par titre ; visible selon la visibilité du profil (amis par défaut) | Important | V1 |
| F38 | Notes | Note sur 5 avec demi-points, sur un film, une série ou une saison ; sur la fiche, moyenne de mes amis et liste de leurs notes ; stats « ta note moyenne par genre » et « toi vs tes amis » | Important | V1 |
| F39 | Commentaires | Avis court (500 caractères max) sur un titre ou une saison, visible des amis, case « contient des spoilers » qui le masque, modifiable et supprimable | Important | V1 |
| F40 | Commentaires | Réactions des amis sur un avis (« j'aime », réponse d'une ligne) ; je peux supprimer une réponse sur mon avis et bloquer un ami | Important | V1 |

La note sur 5 de F8 (V0) reste privée ; F38 la rend visible des amis et ajoute la moyenne et les stats.

## 5. Arborescence du site

- **Accueil** `/` — visiteur : présentation + inscription · connecté : « En cours » et prochains épisodes
- **Recherche** `/recherche`
- **Fiche titre** `/film/:id`, `/serie/:id`, `/anime/:id`
    - Saisons et épisodes `/serie/:id/saison/:n`
- **Ma liste** `/liste` — onglets par statut
- **Listes par genre** `/listes`
    - Une liste `/listes/:slug`
- **Mes stats** `/stats`
- **Profil public** `/@pseudo`
    - Stats publiques `/@pseudo/stats`
    - Comparaison `/@pseudo/vs`
- **Amis** `/amis`
- **Réglages** `/reglages` — profil, visibilité, import, export, suppression
- **Pages légales** `/mentions`, `/confidentialite`, `/credits` (crédit TMDB)

**Pages ajoutées le 1er décembre 2026 :**

- **Bienvenue** `/bienvenue` — remplir son historique à l'inscription (F21)
- **Ce soir** `/ce-soir` — trouver quoi regarder avec ses amis (F22)
- **Calendrier** `/calendrier` — prochains épisodes des séries en cours (F25)
- **Défis** `/defis`
    - Un défi `/defis/:slug` (F24)

**Ajout du 3 décembre 2026 :** le profil `/@pseudo` affiche le top 10, les dernières notes et les derniers avis (F37 à F39) ; `/@pseudo/top` pour modifier son top 10.

## 6. Parcours clés

**P1 — Ajouter un film vu**

1. Je tape le titre dans la recherche.
2. Je clique sur « Vu » directement depuis le résultat.
3. Le film passe dans Ma liste et mes stats se mettent à jour.

**P2 — Avancer dans une série**

1. Depuis l'accueil, je vois la série dans « En cours » avec le prochain épisode.
2. Je coche l'épisode : le suivant s'affiche aussitôt.
3. Au dernier épisode, la série passe en « Vu ».

**P3 — Compléter une liste par genre**

1. J'ouvre « Listes » et je choisis « 100 classiques de l'horreur ».
2. Je coche les affiches des films que j'ai vus ; la barre de progression avance.
3. Je vois où je me situe par rapport à mes amis sur cette liste.

**P4 — Me comparer à un ami**

1. J'ouvre le profil d'un ami et je clique sur « Comparer ».
2. Je vois notre % de compatibilité, nos genres préférés et nos titres en commun.
3. Je découvre ce qu'on pourrait regarder ensemble.

**P5 — Arriver de TV Time**

1. Je crée mon compte et je vais dans Réglages → Import.
2. Je dépose mon export TV Time.
3. Kinzo me montre les titres reconnus et ceux à vérifier, puis tout apparaît dans Ma liste.

**P6 — Revoir une série déjà finie**

1. Sur la fiche d'une série marquée « Vu 2× », je clique sur « Revoir la série ».
2. Un 3e passage commence : les épisodes se décochent et je les recoche au fil de l'eau.
3. Mes heures augmentent à chaque épisode, et la fiche passe à « Vu 3× » au dernier épisode.

**P7 — Remplir son historique à l'inscription**

1. Juste après la création du compte, Kinzo affiche les titres les plus connus, un par un.
2. Je réponds « Vu » ou « Pas vu » d'un geste ; je peux passer ou arrêter à tout moment.
3. Au bout de 2 minutes, ma liste et mes premières stats sont déjà remplies.

**P8 — Trouver quoi regarder ce soir**

1. J'ouvre « Ce soir », je choisis les amis présents et le temps dispo (« 2 h »).
2. Kinzo propose des titres présents dans nos listes À voir qui tiennent dans ce temps.
3. On choisit, et le titre passe « En cours » pour tout le monde, marqué « vu avec » chacun.

**P9 — Relever un défi**

1. J'ouvre « Octobre de l'horreur : 31 films » et je rejoins le défi.
2. Chaque film coché avant la date de fin fait avancer ma barre et mon rang parmi mes amis.
3. À la fin, je reçois le badge si j'ai atteint l'objectif.

**P10 — Noter, commenter et composer son top 10**

1. Je marque un film vu : Kinzo me propose de le noter (4,5 / 5) et d'écrire un avis court, en cochant « contient des spoilers » si besoin.
2. Mes amis voient la note et l'avis sur la fiche du film et sur mon profil ; ils peuvent réagir ou répondre d'une ligne.
3. Depuis mon profil, j'ajoute le film à mon top 10 et je le glisse à la 3e place.

## 7. Exigences non fonctionnelles

| Domaine | Exigence |
| --- | --- |
| Sobriété | Moins de 100 Ko par page hors affiches ; affiches en lazy-loading et au format WebP le plus petit utile |
| Performance | Pages rendues côté serveur, affichage en moins d'1 s sur une connexion 4G |
| JavaScript | Le site fonctionne sans JS ; le JS ajoute seulement le cochage sans rechargement |
| Responsive | Pensé mobile d'abord (on coche ses épisodes depuis le canapé), utilisable jusqu'au grand écran |
| Accessibilité | WCAG 2.1 AA : contrastes, navigation au clavier, textes alternatifs sur les affiches |
| Confidentialité | Aucun traceur, aucune pub, aucun cookie hors session ; données hébergées en France |
| RGPD | Export et suppression du compte en libre-service ; email utilisé seulement pour le compte |
| Sécurité | Mots de passe hachés (Argon2), HTTPS partout, protection CSRF, limite de tentatives de connexion |
| Attribution | Logo et mention TMDB sur la page Crédits et en pied de page |
| Langue | Interface en français ; titres affichés en français quand TMDB les fournit |

## 8. Données, APIs et règles de calcul

**Sources.**

| Source | Usage | Version |
| --- | --- | --- |
| TMDB | Films, séries, anime : fiches, affiches, durées, genres, épisodes | V0 |
| AniList (GraphQL) | Anime : découpage par saison, titres japonais | V2 |

**Modèle de données.**

| Table | Contenu |
| --- | --- |
| users | Comptes : pseudo, email, avatar, visibilité |
| titles | Cache des fiches : source, id source, type, titre, affiche, durée, genres |
| episodes | Cache des épisodes : titre, saison, numéro, durée |
| user_titles | Statut d'un titre pour un utilisateur, note, nombre de fois vu en entier, passage en cours |
| watches | Chaque visionnage : film ou épisode, date, numéro de passage (1er, 2e, 3e visionnage…) |
| friendships | Liens entre comptes et leur état |
| lists, list_items | Listes par genre et leurs titres |

**Tables ajoutées le 3 décembre 2026 :**

| Table | Contenu |
| --- | --- |
| tops | Top 10 d'un utilisateur : type (films, séries, anime, mixte), position 1 à 10, titre, phrase optionnelle |
| reviews | Note (0,5 à 5) et avis court d'un utilisateur sur un titre ou une saison, case spoiler, date |
| reactions | « J'aime » et réponses d'une ligne sur un avis |
| blocks | Amis bloqués par un utilisateur |

**Règles de calcul.**

- Temps total = somme des durées de chaque ligne de `watches` (chaque passage compte : une série de 20 h vue 3 fois ajoute 60 h).
- Durée manquante : on prend la durée moyenne des épisodes de la série, sinon 45 min (série), 24 min (anime), 100 min (film).
- Compatibilité = titres vus par les deux ÷ titres vus par au moins l'un des deux, en %.
- Progression d'une liste = titres de la liste marqués Vu ÷ titres de la liste.

**Règles des revisionnages.**

- Un film peut être marqué vu plusieurs fois : chaque clic sur « Revu » ajoute une ligne dans `watches` avec un nouveau numéro de passage.
- Pour une série ou un anime, « Revoir la série » ouvre un nouveau passage : les cases se décochent à l'écran, mais les passages précédents restent comptés. On peut aussi revoir une seule saison ou un seul épisode.
- Nombre de fois vu en entier = nombre de passages terminés (tous les épisodes cochés). Affiché sur la fiche et sur l'affiche : « Vu 3× ».
- Le temps total, le nombre d'épisodes et les stats par genre comptent tous les passages. Les compteurs de titres (nombre de films, de séries) et la progression des listes par genre comptent chaque titre une seule fois.
- Comparaison entre amis : un titre revu compte une fois dans « vus en commun », mais le nombre de passages s'affiche (« toi 3×, lui 1× »).
- Nouvelles stats : « Ton titre le plus revu », « Heures passées à revoir », part du temps en revisionnage.

## 9. Architecture technique

| Couche | Choix proposé | À valider |
| --- | --- | --- |
| Front | HTML/CSS faits main, rendu serveur, un petit script pour le cochage | — |
| Back | Node (Fastify) ou PHP | Choix du langage |
| Base | PostgreSQL | — |
| Cache | Fiches TMDB en base, rafraîchies au bout de 7 jours | Durée conforme aux conditions TMDB |
| Images | Affiches servies par le CDN de TMDB, jamais stockées | — |
| Tâches de fond | File d'attente pour les imports et le recalcul des stats | — |
| Hébergement | Auto-hébergé, sous-domaine kinzo.kouzia.com, HTTPS Let's Encrypt | — |
| Sauvegardes | Dump quotidien de la base, conservé 30 jours | — |

Les appels à TMDB partent toujours du serveur : la clé API n'est jamais exposée au navigateur.

## 10. Planning par versions

Durées estimées en travail à temps partiel ; chaque version ne démarre que quand la précédente passe ses critères de réception.

| Version | Contenu | Fonctions | Durée estimée | Condition pour passer à la suite |
| --- | --- | --- | --- | --- |
| V0 — Pour soi | Compte, bienvenue, recherche, suivi, Ma liste, stats de base, confort de cochage | F1 à F10, F21, F26 à F29, F31, F33 à F35 | 6 semaines | 1 mois d'utilisation perso sans bloquer |
| V1 — Entre potes | Amis, comparaison, listes par genre, imports, Ce soir, Vu avec, calendrier, thème clair, top 10, notes et avis entre amis | F11 à F16, F22, F23, F25, F30, F32, F36 à F40 | 6 semaines | 20 comptes actifs |
| V2 — Anime | AniList, correspondance, import MAL | F17 | 2 semaines | Anime bien découpés pour les testeurs |
| V3 — Le fun | Stats absurdes, badges, récap annuel, listes perso, défis, notifications PWA | F18 à F20, F24, fin de F25 | 4 semaines | Récap prêt pour décembre |

## 11. Critères de réception et hors périmètre

**Une version est acceptée quand :**

- [ ] Toutes ses fonctions « Indispensable » marchent sur mobile et sur ordinateur.
- [ ] Les parcours clés qui la concernent se font sans aide.
- [ ] Chaque page pèse moins de 100 Ko hors affiches.
- [ ] Le site reste utilisable avec JavaScript désactivé.
- [ ] Aucune erreur bloquante d'accessibilité (audit WCAG AA).
- [ ] Le crédit TMDB est visible.
- [ ] L'export et la suppression de compte fonctionnent.

**Hors périmètre :**

- Regarder des films ou des séries sur le site (Kinzo ne diffuse rien).
- Dire sur quelle plateforme un titre est disponible.
- Critiques longues (au-delà de 500 caractères) et fil d'actualité public façon réseau social : les avis courts entre amis, eux, sont prévus (F39).
- Application mobile native (le site suffit, une PWA est envisageable plus tard).
- Publicité, abonnement payant, revente de données.
