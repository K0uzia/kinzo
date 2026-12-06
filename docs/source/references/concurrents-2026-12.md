# Étude de concurrence : Kinzo, décembre 2026

Relevé du 2026-12-05. But : savoir ce que font les applis de suivi que Kinzo veut remplacer, ce que leurs utilisateurs aiment et détestent, puis en tirer des propositions qui tiennent les engagements de Kinzo (gratuit, sans pub, sans traceur, moins de 100 Ko par page hors affiches, fonctionne sans JavaScript, WCAG 2.2 AA, affiches servies par Kinzo, aucune donnée de TMDB pour une IA).

**Niveau de preuve.** Chaque fait porte sa source. Letterboxd et plusieurs stores refusent la lecture automatique (erreur 403) : les éléments d'interface marqués « (observé, à revérifier) » viennent de la connaissance du produit avant 2026 et sont à confirmer sur capture avant d'être cités au client. Aucune capture n'a été faite pour ce relevé.

## 1. Le marché fin 2026

- **TV Time a fermé le 15 juillet 2026** (25 millions d'utilisateurs inscrits, plus de 25 000 signataires d'une pétition contre la fermeture). Raison : service gratuit devenu intenable, pas assez de demande pour une version payante, rachat de Whip Media par Blue Torch Capital en 2025 et virage vers l'IA d'entreprise. Export RGPD en ZIP jusqu'au 15 juillet. Sources : [TechCrunch](https://techcrunch.com/2026/07/02/popular-tv-tracking-app-tv-time-is-shutting-down-as-company-focuses-on-ai), [MacRumors](https://www.macrumors.com/2026/07/02/show-tracking-app-tv-time-shutting-down/), [Tribune](https://tribune.com.pk/story/2616137/the-end-of-tv-time-popular-tracking-app-announces-shutdown).
- **Le report des utilisateurs** s'est fait vers Trakt, Serializd et Simkl (les serveurs de Simkl ont eu du mal sous l'afflux), BetaSeries côté francophone ; JustWatch a sorti un outil de migration. Sources : [TechCrunch](https://techcrunch.com/2026/07/02/popular-tv-tracking-app-tv-time-is-shutting-down-as-company-focuses-on-ai), [AlternativeTo](https://alternativeto.net/news/2026/7/tv-time-is-shutting-down-its-service-on-july-15-2026-here-are-some-great-replacements/), [Purebreak](https://www.purebreak.com/news/tv-time-ferme-ses-portes-3-alternatives-pour-continuer-de-suivre-vos-series-favorites/262902).
- **Nouveaux venus de 2026** : Bingers (lancé en août 2026 par Antonio Pinto, cofondateur de TV Time, sur la communauté et les réactions par épisode, gratuit avec dons) ; Refract (iPhone, films, séries et anime, gratuit sans pub, import Letterboxd et TV Time, export à tout moment, social annoncé) ; Sofa Time (iPhone, achat à vie), Rewatch, Play/Pause. Sources : [iThinkDiff, Bingers](https://www.ithinkdiff.com/?p=343434), [Mezha](https://mezha.net/eng/bukvy/7a86d979_tv_time_co-founder/), [Refract sur l'App Store](https://apps.apple.com/app/id6760271872), [JustGeek](https://www.justgeek.fr/?p=152846), [iThinkDiff, 9 remplaçants](https://www.ithinkdiff.com/?p=341245).

**Ce qui reste libre.** Personne ne réunit à la fois : films, séries et anime dans un seul compte ; le français ; le web sans application ; la comparaison entre amis chiffrée ; la gratuité sans pub. C'est exactement la place de Kinzo.

## 2. Fiches par concurrent

### Letterboxd (films seulement)

| Point | Relevé |
|-------|--------|
| Visiteur non connecté | Fiches de films, critiques, listes, profils et journaux publics lisibles sans compte ; tendances « populaires cette semaine » ; recherche ouverte. Les actions (noter, journal, liste d'envies) renvoient à l'inscription. Source : [Letterboxd, bienvenue](https://letterboxd.com/welcome/), [PopSci](https://www.popsci.com/diy/how-to-use-letterboxd/). Accueil public : grande image de fond d'un film, phrase « suis les films que tu as vus, garde ceux que tu veux voir, dis à tes amis ce qui vaut le coup », bouton d'inscription gratuit, puis une rangée de films populaires (observé, à revérifier). |
| Accueil connecté | Films, critiques et listes populaires ; la page se personnalise avec le réseau suivi (ce que regardent les amis, populaire chez les amis). Source : [Letterboxd, bienvenue](https://letterboxd.com/welcome/). Pas de héros plein écran : rangées d'affiches (observé, à revérifier). |
| Héros | Seul l'accueil public a une grande image de fond, fixe, sans carrousel (observé, à revérifier). |
| Fiche | Image de fond en haut, affiche, titre, année, réalisateur, synopsis ; onglets distribution, équipe, détails, genres, sorties ; colonne d'actions (vu, j'aime, liste d'envies, note à demi-étoiles, journal, ajout à une liste) ; histogramme des notes ; activité des amis ; critiques populaires et récentes ; films liés ; listes qui le citent ; « où regarder » par JustWatch (observé, à revérifier). Moyenne des notes des amis : réservée à Pro. Source : [Letterboxd Pro](https://letterboxd.com/about/pro/). |
| Profil et social | Quatre films favoris, activité récente, journal, listes, abonnés et abonnements (suivi à sens unique). Aucune comparaison entre deux profils (observé, à revérifier). |
| Recommandations | Pas de recommandations personnelles : la découverte passe par les gens suivis et les listes ; c'est un argument (« refuge pour qui fuit l'algorithme »). Source : [inkl](https://www.inkl.com/news/a-movie-diary-how-letterboxd-became-a-film-review-haven-for-the-algorithm-averse). |
| Aiment | Le journal, la communauté, les critiques, les listes. |
| Détestent | Publicités tierces et pistage pour les comptes gratuits ; statistiques personnelles, filtres « où regarder », moyenne des amis réservés à Pro ou Patron ; aucune série. Source : [Letterboxd Pro](https://letterboxd.com/about/pro/), [JustGeek](https://www.justgeek.fr/?p=152846). |

### Trakt (films et séries, anime dans le même catalogue)

| Point | Relevé |
|-------|--------|
| Visiteur | Fiches, tendances, populaires, attendus, profils publics (observé, à revérifier). Accueil orienté « catégories de découverte » (populaire, à venir). Source : [Moviebase, Trakt et Simkl](https://moviebase.app/resources/trakt-vs-simkl). |
| Accueil connecté | « Continuer à regarder » avec l'épisode suivant et la progression, section « Now Playing » persistante, recommandations. Source : [Moviebase](https://moviebase.app/resources/trakt-vs-simkl), [AlternativeTo, refonte](https://alternativeto.net/news/2025/11/trakt-unveils-a-full-redesign-of-its-movie-and-tv-tracking-platform-for-web-and-mobile). |
| Héros | Grande image de fond sur les fiches (observé, à revérifier). |
| Fiche | Actions de suivi, informations et contexte communautaire sur la même page. Source : [Moviebase](https://moviebase.app/resources/trakt-vs-simkl). |
| Recommandations | Personnelles, d'après l'historique et les notes (observé, à revérifier). |
| Aiment | Écosystème (synchronisation avec les lecteurs), données complètes. |
| Détestent | Limites des comptes gratuits durcies en 2025 (« prédateur ») puis fixées en 2026 : 250 titres en liste d'envies, 5 listes ; VIP passé de 30 à 60 dollars par an, anciens tarifs supprimés ; refonte de novembre 2025 jugée encombrée (« Now Playing » permanent), fonctions manquantes, anciens utilisateurs qui réclament la version classique ; pubs maison pour VIP. Sources : [AlternativeTo, limites](https://alternativeto.net/news/2025/2/trakt-tv-has-set-stricter-limits-for-free-users-and-raised-vip-subscription-prices-by-100-), [Forum Trakt, limites 2026](https://forums.trakt.tv/t/updating-trakt-limits-for-2026/101592), [Neowin](https://www.neowin.net/amp/trakt-vip-receives-up-to-300-price-hike-going-back-on-promise-to-honor-legacy-subs/), [Forum Trakt, nouvelle interface](https://forums.trakt.tv/t/trakt-new-ui-ux-doesnt-align-with-trakts-about-page-description/106157). |

### Simkl (séries, films, anime)

| Point | Relevé |
|-------|--------|
| Accueil connecté | Planning de diffusion classé par date ; barres de progression par saison. Source : [Moviebase](https://moviebase.app/resources/trakt-vs-simkl). |
| Fiche | Fiche compacte avec cases d'épisodes. Source : idem. |
| Anime | Catégorie à part, synchronisation MyAnimeList (VIP). Source : [Moviebase, TV Time et Simkl](https://moviebase.app/resources/tv-time-vs-simkl). |
| Aiment | Le plus proche de TV Time, import direct du ZIP de TV Time, 23 services importés, suivi automatique des plateformes. Sources : [Moviebase](https://moviebase.app/resources/tv-time-vs-simkl), [JustGeek](https://www.justgeek.fr/?p=152846). |
| Détestent | Pubs en gratuit (sans pub, sauvegardes et synchronisation de calendrier en VIP) ; anglais seul ; prise en main moins agréable ; l'appli renvoie souvent vers le site mobile ; serveurs saturés à la fermeture de TV Time. Sources : [Moviebase](https://moviebase.app/resources/tv-time-vs-simkl), [JustGeek](https://www.justgeek.fr/?p=152846), [TechCrunch](https://techcrunch.com/2026/07/02/popular-tv-tracking-app-tv-time-is-shutting-down-as-company-focuses-on-ai). |

### BetaSeries (francophone, séries et films)

| Point | Relevé |
|-------|--------|
| Fonctions | Cocher les épisodes, planning des épisodes, notes par saison, « où regarder », sous-titres, communauté, import TV Time. Sources : [Presse-citron](https://www.presse-citron.net/telecharger/loisirs/betaseries.html), [Futura](https://www.futura-sciences.com/tech/definitions/logiciels-betaseries-26908/). |
| Aiment | En français, gratuit, communauté. |
| Détestent | Publicité (option payante pour l'enlever) ; import TV Time sans les films ; notes moyennes 3,8 sur le Play Store, 4 sur l'App Store. Sources : [Presse-citron](https://www.presse-citron.net/telecharger/loisirs/betaseries.html), [JustGeek](https://www.justgeek.fr/?p=152846). Anime peu traités (cahier des charges, § 2). |

### SensCritique (francophone, films, séries, livres, jeux)

| Point | Relevé |
|-------|--------|
| Fonctions | Notes, critiques longues, listes, envies, suivi des « éclaireurs » (gens suivis) ; nouvelle application « repensée, fluide » notée 4,1 sur iOS. Sources : [App Store](https://apps.apple.com/fr/app/senscritique/id6738689514), [Geekslands](https://geekslands.fr/cinema-allocine-senscritique-letterboxd-sur-quelles-plateformes-se-fier-avant-de-payer-sa-place/). |
| Visiteur | Fiches et critiques publiques, bien référencées (observé, à revérifier). |
| Limite pour Kinzo | Pensé pour noter et critiquer, pas pour cocher épisode par épisode (observé, à revérifier). |

### Serializd (séries seulement)

| Point | Relevé |
|-------|--------|
| Fonctions | « Letterboxd des séries » : note par épisode, saison ou série, journal, critiques, séries favorites sur le profil, affiches personnalisées, stats (temps total, séries finies, genres). Gratuit. Sources : [App Store](https://apps.apple.com/us/app/id1581244120?l=en-us), [Gizmodo](https://gizmodo.com/download/serializd). |
| Détestent | Bugs et plantages, lenteur, liste d'envies qui perd des séries, recherche d'épisode fastidieuse, séries non anglophones mal couvertes, **pas de compteur de revisionnages**. Sources : [JustUseApp](https://justuseapp.com/en/app/1581244120/serializd/reviews), [Gizmodo](https://gizmodo.com/download/serializd). |

### MyAnimeList et AniList (anime)

| Point | Relevé |
|-------|--------|
| MyAnimeList | Base énorme, critiques nombreuses, référence. Détestent : interface « pas refaite depuis le milieu des années 2000 », 4 ou 5 pubs par page, 15 secondes de chargement sans bloqueur, notifications au rechargement seulement. Sources : [DEV](https://dev.to/has_tag/myanimelist-is-showing-its-age-here-are-the-platforms-that-have-moved-on-2id9), [Forum MAL](https://myanimelist.net/forum/message/50725841?goto=topic). Capture déjà rangée : `myanimelist-fiche-anime-bureau.png`. |
| AniList | Interface moderne, thèmes, notation au choix, statistiques détaillées, revisionnages comptés, fil d'activité social, appli soignée, gratuit. Sources : [AlternativeTo](https://alternativeto.net/software/anilist-co/about), [Wondershare](https://recoverit.wondershare.com/video-tips/myanimelist-similar-alternatives.html). Limite : anime et manga seulement. |

### TV Time (fermé) : ce qui manque à ses utilisateurs

| Point | Relevé |
|-------|--------|
| Ce qu'ils aimaient | « Up Next » (l'épisode suivant de chaque série, coché d'un geste), calendrier des épisodes à venir, statistiques de temps passé, note des épisodes, réactions (émotions) et vote du personnage préféré par épisode, commentaires par épisode. Sources : [App Store](https://apps.apple.com/app/id431065232), [Mezha](https://mezha.net/eng/bukvy/7a86d979_tv_time_co-founder/). |
| Ce qu'ils regrettent le plus | Les réactions et la communauté par épisode, que les autres applis n'ont jamais reproduites (c'est le pari de Bingers) ; la tenue de l'historique complet, parfois partagé en famille. Sources : [iThinkDiff](https://www.ithinkdiff.com/?p=343434), [Tribune](https://tribune.com.pk/story/2616137/the-end-of-tv-time-popular-tracking-app-announces-shutdown). |
| Ce qu'ils détestaient | Bugs, lenteur, épisodes manquants ou faux, traduction, modération ; 68,8 % d'avis négatifs ; « qu'elle se concentre sur son but au lieu de tout socialiser ». Source : [Kimola, avis App Store FR](https://kimola.com/reports/unlock-insights-tv-time-app-user-feedback-analysis-app-store-fr-144807), [JustUseApp](https://justuseapp.com/en/app/431065232/tv-time-track-shows-movies/reviews). |

## 3. Synthèse

| Concurrent | Forces | Faiblesses |
|------------|--------|------------|
| Letterboxd | journal, communauté, demi-étoiles, profils (4 favoris) | films seuls, pubs et pistage, stats et moyenne des amis payantes, pas de comparaison |
| Trakt | données complètes, « continuer à regarder », recommandations | limites en gratuit, VIP 60 $/an, refonte encombrée, anglais |
| Simkl | séries, films, anime ; import TV Time ; planning | pubs, anglais seul, prise en main, serveurs saturés |
| BetaSeries | français, planning, communauté | pubs, import sans films, anime faibles, notes moyennes en store |
| SensCritique | français, critiques, référencement | noter plutôt que cocher épisode par épisode |
| Serializd | notes par épisode, gratuit, profil | séries seules, bugs, lenteur, pas de revisionnages |
| MyAnimeList | base anime, critiques | pubs massives, lenteur, interface datée |
| AniList | moderne, stats, social, revisionnages | anime seuls |
| TV Time (fermé) | « Up Next », calendrier, stats de temps, réactions par épisode | bugs, lenteur, fermeture : données perdues |
| Refract, Bingers | gratuits, imports TV Time | iPhone d'abord (Refract), communauté d'abord (Bingers), jeunes |

**Les cinq leçons.** 1) Le cœur est « cocher l'épisode suivant » en un geste (TV Time, Trakt). 2) Toutes les applis gratuites mettent des pubs ou brident leurs fonctions : être gratuit sans rien brider est un argument à écrire en grand. 3) La lenteur et les bugs font fuir (MAL, Serializd, TV Time) : la légèreté de Kinzo est un avantage visible. 4) Le social qui marche est entre amis proches (Letterboxd, AniList), pas une foule ; la comparaison chiffrée n'existe nulle part. 5) Personne ne compte bien les revisionnages hors AniList : F8 et F29 de Kinzo sont un vrai plus.

## 4. Propositions pour Kinzo

Chaque proposition : inspiration, ce que Kinzo fait mieux, fonction touchée, version, données. **Attention au cadrage** : plusieurs propositions ouvrent des pages au public ou ajoutent des fonctions. Les décisions du 2026-12-03 disent « accueil public et pages légales indexables, tout le reste réservé aux comptes » et la validation 2 a figé la structure des 25 pages. Toute ouverture au public ou tout ajout est donc un changement de périmètre à faire décider par l'humain (rule `00-organisation`), puis à inscrire dans « Décisions validées ».

### Classement par importance

**1. « À cocher » en tête de l'accueil connecté (cœur de V0).**
Inspiration : « Up Next » de TV Time, « continuer à regarder » de Trakt. Mieux : un bouton « Vu » par série en cours qui marche sans JavaScript (formulaire POST, retour sur l'accueil à la même place par ancre), avec « Annuler » 5 s (F27), « Tu l'as revu ? » (F29), temps restant « reste 3 h 20 » (F35), titre de l'épisode flouté s'il n'est pas vu (F26) ; tri « presque fini » d'abord (F33). Touche : wireframe 1, F7, F26, F27, F29, F35. Version : V0, déjà prévu. Données : `user_titles`, `watches`, `episodes` (aucun appel TMDB à l'affichage).

**2. Accueil public clair, avec un héros plein écran et les tendances de la semaine.**
Inspiration : accueil public de Letterboxd (phrase de promesse et bouton gratuit sur une grande image). Mieux : promesse qui dit ce que personne ne dit (« Films, séries et anime dans un seul compte. Gratuit, sans pub, sans pistage. Compare-toi à tes amis. »), un seul bouton principal « Créer mon compte », lien « Récupérer mon historique TV Time » (dès que F16 existe).
- **Héros** : une image de fond (backdrop TMDB copiée et convertie en WebP, `fetchpriority="high"`, la seule chargée d'emblée), titre et bouton dessus avec le dégradé validé le 2026-12-04.
- **Carrousel des tendances** : 5 titres (3 étouffent l'effet, au-delà de 5 personne ne voit la fin). **Pas de défilement automatique** : le critère 2.2.2 est alors satisfait d'office, et c'est le plus sûr pour le poids et l'attention. Sans JavaScript : une liste `ul` de liens en défilement horizontal à accroche (`scroll-snap`), chaque diapositive est un vrai lien. Avec JavaScript : boutons « Précédent » et « Suivant » (nom accessible, 44 px), indicateur « 2 sur 5 », `aria-roledescription="carrousel"` sur le groupe et « diapositive » sur chaque élément (motif WAI-ARIA, [APG Carousel](https://www.w3.org/WAI/ARIA/apg/patterns/carousel/)). Si l'humain veut quand même une rotation : bouton Pause visible en premier dans le carrousel, arrêt au survol et au focus, arrêt définitif en `prefers-reduced-motion`, aucune rotation avant 5 s.
- **Sections suivantes** : « Ce que tu peux faire » (cocher, stats, comparer, en 3 visuels de l'interface réelle), « Ce que Kinzo ne fera jamais » (pub, revente, pistage), « Tu viens de TV Time ? » (import, V1), crédit TMDB.
Touche : page Accueil (visiteur), arborescence. Tendances : **ajout** (aucune fonction F). Version : héros et sections en V0 (page déjà prévue) ; carrousel des tendances en V0 si l'humain l'accepte, sinon V1. Données : TMDB `GET /trending/all/week` une fois par jour par tâche planifiée, table `trending` (semaine, rang, `title_id`) liée au cache `titles` (ajouter la colonne `backdrop`). Poids : images d'arrière-plan à compter comme les affiches (hors budget de 100 Ko) : **à confirmer par l'humain**, sinon le héros doit rester sous le budget.

**3. Accueil connecté : un héros « pour toi » plein écran, puis les nouveautés.**
Inspiration : recommandations de Trakt, rangées de Netflix (piste 10 validée). Mieux : pas de boîte noire ni d'IA, une raison écrite sous chaque proposition (« Parce que tu regardes *Severance* », « Tes amis l'ont vu : 3 », « Ton genre favori : horreur »), et seulement des titres absents de tes listes.
- **Ordre de la page** : 1) « À cocher » (proposition 1) reste en tête, car c'est l'action principale du mode d'emploi ; 2) héros « pour toi » juste dessous, ou en tête quand rien n'est en cours (état vide F31) ; 3) « Nouveaux épisodes » de tes séries (sorties depuis ta dernière visite) ; 4) « Bientôt » (7 prochains jours, lien vers `/calendrier/`) ; 5) « Tes amis ont vu » (V1) ; 6) un raccourci stats (« 42 h ce mois-ci »).
- **Héros « pour toi »** : 5 propositions au plus, même carrousel accessible que l'accueil public, bouton « Ajouter à À voir » (POST, sans JavaScript), lien vers la fiche.
- **Calcul (règles simples, sans IA)** : pour les 5 titres en cours ou vus récemment, lire `GET /movie/{id}/recommendations` et `GET /tv/{id}/recommendations` (anime : séries TMDB d'animation d'origine japonaise) ; écarter les titres déjà dans `user_titles` ; donner un point par titre source qui le recommande, un bonus si le genre est dans les 3 genres les plus vus (déjà calculés pour F10) ; repli si l'historique est vide : `GET /discover/movie` ou `/discover/tv` par genre favori choisi à la bienvenue (F21). « Similar » de TMDB est moins pertinent (mots-clés et genres) : seulement en repli.
Touche : wireframe 1 (structure figée : l'ajout du héros est un changement à faire valider). Recommandations : **ajout**. Nouveautés et « Bientôt » : F25 (V1). Version : recommandations en V1 (après l'usage seul d'un mois, quand l'historique existe), nouveautés en V1 avec le calendrier. Données : table `title_recos` (`title_id`, `reco_title_id`, rang, `fetched_at`), rafraîchie avec la fiche (règle des 6 mois de TMDB) ; `episodes.air_date` ; `GET /tv/{id}` (`next_episode_to_air`, `last_episode_to_air`) par tâche planifiée ; `users.last_seen_at`. Rien n'est envoyé à TMDB depuis le navigateur.

**4. Import TV Time (et Letterboxd) mis en avant dès l'accueil public.**
Inspiration : Simkl, Refract, BetaSeries. Mieux : films compris (BetaSeries les perd), revisionnages gardés, page de résultat qui dit ce qui n'a pas été reconnu. Touche : F16. Version : V1, à garder en tête de V1 : c'est le premier argument (cahier des charges, § 2). Données : lecture du ZIP, correspondance par identifiants TMDB ou TVDB, `watches`.

**5. Comparaison entre amis visible tout de suite.**
Inspiration : aucune (absente partout : Letterboxd n'a que les favoris, Trakt rien). Mieux : pourcentage, phrase qui l'explique (F30), « À regarder ensemble » (F13), « toi 3×, lui 1× ». Sur l'accueil connecté, une carte « Ta meilleure compatibilité : Léa, 72 % ». Touche : F12, F13, F30. Version : V1. Données : `watches`, `friendships`.

**6. Note des amis sur la fiche, gratuite.**
Inspiration : moyenne des amis de Letterboxd, réservée à Pro. Mieux : gratuite, avec la liste des notes et des avis courts (spoilers masqués). Touche : F38, F39. Version : V1. Données : `reviews`, `friendships`, `blocks`.

**7. Fiches publiques (film, série, anime, saison) pour le visiteur.**
Inspiration : Letterboxd, SensCritique, Trakt : leurs fiches publiques sont leur vitrine et leur porte d'entrée par les moteurs. Mieux : fiche légère, lisible sans JavaScript, avec les notes des membres de Kinzo (seulement au-dessus d'un seuil, par exemple 10 notes, pour ne pas afficher un chiffre vide), le nombre de membres qui l'ont vu, et un bouton « Cocher » qui mène à la création de compte puis revient sur la fiche (adresse de retour locale, rule `lecons-securite`). **Franchise** : c'est à l'opposé de la décision du 2026-12-03 (fiches réservées aux comptes, `noindex`). Risques : contenu repris de TMDB donc peu propre aux yeux des moteurs, charge du serveur personnel, robots. Ce que je propose : rester fermé en V0 (usage seul d'un mois) ; décider en V1 avec l'humain ; si ouverture, fiches ouvertes à la lecture mais en `noindex` tant qu'elles n'ont pas de contenu propre (notes, avis), puis indexables par paliers. Touche : arborescence, rule `web-seo`. Version : V1 au plus tôt, par décision. Données : celles de F5, plus agrégats de `reviews`.

**8. Profil public selon la visibilité choisie.**
Inspiration : 4 favoris de Letterboxd, profil de Serializd. Mieux : top 10 mixte films, séries, anime avec une phrase par titre (F37), stats amusantes. Visiteur : profil visible seulement si « public » (F2) ; « Ajouter en ami » mène à l'inscription. Touche : F2, F37. Version : V1. Données : `tops`, `users.visibility`.

**9. Réactions par épisode, entre amis seulement.**
Inspiration : ce que regrettent le plus les utilisateurs de TV Time (réactions, vote du personnage). Mieux : sans foule ni modération lourde, entre amis, spoilers masqués. Touche : prolonge F39 et F40 (aujourd'hui sur un titre ou une saison, pas un épisode). **Ajout**. Version : V3 au plus tôt, à décider. Données : `reviews` avec `episode_id` facultatif, `reactions`.

**10. Ne pas faire.** « Où regarder » (hors périmètre, BetaSeries le fait), fil public ou forum (modération : ce qui a usé TV Time), recommandations par IA (interdit par les conditions de TMDB pour l'entraînement, et contraire à l'image « sans boîte noire »), fonctions réservées à un abonnement.

### Ce que demandent les propositions aux données (résumé)

| Donnée | Appel TMDB | Table | Proposition |
|--------|------------|-------|-------------|
| Tendances de la semaine | `/trending/all/week`, une fois par jour | `trending` | 2 |
| Image d'arrière-plan | champ `backdrop_path` des fiches | `titles.backdrop` | 2, 3 |
| Recommandations | `/movie/{id}/recommendations`, `/tv/{id}/recommendations` ; repli `/discover/*` | `title_recos` | 3 |
| Prochains épisodes | `/tv/{id}` (`next_episode_to_air`), `/tv/{id}/season/{n}` | `episodes.air_date` | 3 |
| Dernière visite | aucun | `users.last_seen_at` | 3 |
| Notes des membres | aucun | agrégat de `reviews` | 6, 7 |

Toutes les données TMDB restent soumises à la règle du projet : gardées 6 mois au plus, crédit TMDB sur chaque page, aucun usage pour une IA.
