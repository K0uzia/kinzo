# Kinzo — Cadrage du projet

Dec 1, 2026 · @K0uzia

## Le pitch

Kinzo est un site où chacun tient le journal de tout ce qu'il regarde — films, séries et anime au même endroit — puis le compare avec ses potes.

- **Suivre** : chaque titre a un statut (à voir, en cours, vu, abandonné), et chaque épisode se coche.
- **Comparer** : ouvrir le profil de quelqu'un et voir en un coup d'œil ce qu'on a en commun, ce qu'il a vu et pas moi, et l'inverse.
- **Se marrer avec ses chiffres** : heures passées devant un écran, nombre d'épisodes, records et stats absurdes.

Le tout dans un site léger, sans pub ni pistage, fait à la main.

## Le nom

**Kinzo**, sur kinzo.kouzia.com. Le nom vient de « kino », qui veut dire cinéma en allemand et en russe : il est court, se prononce comme il s'écrit, marche dans toutes les langues et on sent qu'il parle de films.

Vérifié le 1er décembre 2026 : aucune app de suivi de films ou de séries ne porte ce nom. Le seul « Kinzo » trouvé est un développeur sur Google Play, avec une app sans rapport.

Écartés en route : Bobine (« La Bobine » existe déjà), les mots anglais évidents (watch, seen, couch, binge, popcorn, flix : secteur saturé), Seenzo (argot « seenzone »), Reelo et Tikko (déjà pris).

## Ce qui existe déjà

Le créneau est occupé, mais éclaté : chaque outil couvre un seul type de contenu, et aucun ne fait de la comparaison entre amis son cœur. Et la place laissée par TV Time est à prendre : l'app a annoncé sa fermeture définitive au 15 juillet 2026 ([Purebreak](https://www.purebreak.com/news/tv-time-ferme-ses-portes-3-alternatives-pour-continuer-de-suivre-vos-series-favorites/262902)).

| Outil | Couvre | Ce qui manque |
| --- | --- | --- |
| Letterboxd | Films | Pas de séries ni d'anime |
| BetaSeries | Séries, films | Pas d'anime sérieux, interface chargée |
| MyAnimeList / AniList | Anime, manga | Rien d'autre que l'anime |
| SensCritique | Films, séries, livres, jeux | Orienté critique, pas suivi d'épisodes |
| Trakt, Simkl | Tout | En anglais, pensés pour les power users |
| TV Time | Séries, films | Fermé en juillet 2026 |

**Ce que Kinzo fait de différent** : les trois types dans un seul compte, la comparaison entre profils comme fonction principale, des stats fun plutôt que des notes, et un site léger sans pub. Prévoir un import TV Time / Letterboxd / MAL pour récupérer les gens qui ont déjà un historique.

## Fonctionnalités

**Compte et profil**

- Inscription par email (ou lien magique), pseudo, avatar.
- Profil public, privé ou visible des amis seulement.
- Système d'amis (demande / acceptation) ou d'abonnement à sens unique.

**Listes et suivi**

- Recherche unique : films, séries et anime dans la même barre.
- Statuts : À voir · En cours · Vu · En pause · Abandonné.
- Cochage par épisode et « marquer la saison entière comme vue ».
- Revisionnages comptés (j'ai vu Shrek 4 fois).
- Note optionnelle sur 5, date de visionnage optionnelle.
- Listes perso en plus des statuts (« Films à voir avec Léa », « Anime pour débuter »).

**Comparaison**

- Pourcentage de compatibilité entre deux profils.
- Trois colonnes : vu tous les deux · vu par lui seulement · vu par moi seulement.
- « Ce qu'on pourrait regarder ensemble » : titres dans nos deux listes À voir.
- Classement entre amis (le plus d'heures ce mois-ci, le plus d'anime…).

**Listes à cocher par genre**

- Listes toutes faites par style : horreur, SF, comédies françaises, shōnen, Ghibli, films de Noël, séries policières…
- Chaque liste s'affiche comme une grille d'affiches à cocher, avec une barre de progression (« 34 / 100 »).
- Cocher un titre dans une liste le marque Vu partout, et l'inverse.
- Listes de départ générées depuis les genres et mots-clés de TMDB (les mieux notés par genre), puis retouchées à la main.
- Plus tard : chacun peut créer et partager sa propre liste, et défier ses amis dessus.
- Côté base : deux tables en plus, lists et list\_items.

**À côté**

- Prochains épisodes des séries en cours.
- Import depuis TV Time, Letterboxd, MyAnimeList ; export CSV/JSON de ses données.

## Les stats à la con

Toutes se calculent à partir de la durée de chaque film ou épisode, fournie par les APIs.

**Les bases**

- Temps total de visionnage, en heures et en jours (« 41 jours de ta vie »).
- Nombre de films, de séries, d'anime, d'épisodes.
- Répartition films / séries / anime et par genre.

**Les absurdes**

- Équivalences : « tu aurais pu faire Paris–Huelgoat à pied 12 fois », « lire 30 fois Harry Potter ».
- La série la plus longue terminée, le plus gros binge en une journée.
- Le pays, l'année de sortie et l'acteur que tu vois le plus.
- Le cimetière : tes séries abandonnées et le temps qu'il te reste pour les finir.
- La pile de la honte : temps nécessaire pour vider ta liste À voir.

**Par genre, entre amis**

- Ton profil par genre : heures et nombre de titres en horreur, SF, anime, etc.
- Classement des amis par genre : qui a vu le plus d'horreur, le plus de Ghibli.
- Badges quand une liste est complétée à 25, 50 et 100 %.
- Sur la page de comparaison : « toi, c'est la SF ; lui, c'est les comédies ».

**Le récap annuel** façon Spotify Wrapped en décembre, partageable en image.

## D'où viennent les données

Personne ne saisit les films à la main : les fiches, affiches et durées viennent d'APIs publiques, et Kinzo ne stocke que ce que chaque utilisateur a vu.

| Source | Pour | Conditions |
| --- | --- | --- |
| [TMDB](https://developer.themoviedb.org/docs/faq) | Films, séries (et une bonne partie des anime) | Gratuit en usage non commercial avec attribution ; licence à demander si le projet rapporte de l'argent |
| AniList (API GraphQL) | Anime : épisodes, saisons, titres japonais | Gratuit, non commercial |
| [TVmaze](https://www.tvmaze.com/threads/6552/using-posters-and-data-from-tvmaze-api-on-a-commercial-website) | Séries, plan B | Licence CC BY-SA, usage commercial accepté avec crédit |

**Le piège à anticiper** : beaucoup d'anime existent à la fois dans TMDB (en série) et dans AniList (découpés par saison). Pour la V1, tout prendre dans TMDB ; ajouter AniList plus tard avec une table de correspondance.

## Modèle de données

Six tables suffisent pour la V1 ; les fiches des œuvres sont un cache des APIs, pas une base à maintenir.

| Table | Contient | Champs clés |
| --- | --- | --- |
| users | Les comptes | id, pseudo, email, avatar, visibilité |
| titles | Cache des fiches (film, série, anime) | id, source, source\_id, type, titre, affiche, durée, nb d'épisodes |
| episodes | Cache des épisodes | id, title\_id, saison, numéro, durée |
| user\_titles | Le statut d'un titre pour un user | user\_id, title\_id, statut, note, nb de revisionnages |
| watches | Chaque visionnage (film ou épisode) | user\_id, title\_id, episode\_id, date |
| friendships | Les liens entre comptes | user\_a, user\_b, état |

Les stats se calculent depuis `watches` × durées : une requête SQL par stat, mise en cache par utilisateur et recalculée à chaque ajout.

## Stack et hébergement

Proposition alignée avec la ligne Kouzia : pages rendues côté serveur, peu de JS, zéro template, hébergé chez soi.

- **Back** : Node (Fastify) ou PHP, au choix de ce que tu maîtrises le mieux.
- **Base** : PostgreSQL.
- **Front** : HTML/CSS faits main, un peu de JS pour cocher les épisodes sans recharger.
- **Images** : affiches servies depuis le CDN de TMDB, pas stockées.
- **Hébergement** : un sous-domaine de kouzia.com, auto-hébergé.
- **Mesure** : viser des pages sous 100 Ko hors affiches, et le dire sur le site.

## Feuille de route

1. **V0 — pour soi** : compte, recherche TMDB, statuts, cochage d'épisodes, page « mes stats » avec temps total et compteurs.
2. **V1 — entre potes** : amis, profils publics/privés, page de comparaison, % de compatibilité, import TV Time et Letterboxd.
3. **V2 — anime pour de vrai** : AniList, correspondance avec TMDB, import MyAnimeList.
4. **V3 — le fun** : stats absurdes, classements entre amis, récap annuel partageable.

La V0 doit être utilisable seul pendant quelques semaines avant d'ouvrir à d'autres : c'est elle qui valide l'idée.

## Questions ouvertes

- [ ] Décidé : projet perso gratuit, sous kouzia.com. Usage non commercial pour TMDB, avec le crédit obligatoire en pied de page.
- [ ] Décidé : le nom est Kinzo, sur kinzo.kouzia.com.
- [ ] Amis réciproques ou abonnements à sens unique ?
- [ ] Notes sur 5 ou pas de notes du tout, pour rester sur le suivi et pas la critique ?
- [ ] Site web seul, ou PWA installable sur téléphone dès la V1 ?
- [ ] Combien de temps les fiches TMDB peuvent rester en cache selon leurs conditions ?
