<h1 align="center">
  <img src="docs/readme/banniere.png" alt="Kinzo : tout ce que tu regardes, au même endroit." width="960">
</h1>

<p align="center">
  Films, séries et anime dans un seul journal, à comparer avec tes potes.<br>
  Gratuit, sans pub, sans pistage, fait à la main.<br>
  <a href="https://kinzo.kouzia.com">kinzo.kouzia.com</a> · bientôt
</p>

---

## Kinzo, c'est quoi ?

Tu regardes des films sur Letterboxd, tes séries sur BetaSeries, tes anime sur AniList… et TV Time a fermé en juillet 2026 en emportant ton historique. Kinzo réunit tout ça dans un seul compte, et fait de la comparaison entre amis le cœur du site.

Le principe tient en un geste : **cocher**. Tu as vu un film ? Un clic. Un épisode ? Un clic, et le suivant s'affiche aussitôt. Kinzo s'occupe du reste : ta liste, tes stats, et ce que tu as en commun avec les autres.

## Ce que tu peux y faire

### Suivre tout ce que tu regardes
Une seule barre de recherche pour les films, les séries et les anime. Chaque titre a son statut (À voir, En cours, Vu, En pause, Abandonné), chaque épisode se coche, et Kinzo te dit combien de temps il te reste (« reste 3 h 20 »). Tu as vu Shrek quatre fois ? Les revisionnages sont comptés : « Vu 4× ».

### Te comparer à tes amis
Ouvre le profil d'un pote et vois en un coup d'œil votre **% de compatibilité**, ce que vous avez vu tous les deux, ce qu'il a vu et pas toi, et l'inverse. « Toi, c'est la SF ; lui, c'est les comédies. »

### Savoir quoi regarder ce soir
Tu choisis les amis présents et le temps dispo, Kinzo pioche dans vos listes À voir communes ce qui tient dans la soirée.

### Compléter des collections
Des listes toutes faites par genre (les classiques de l'horreur, les Ghibli, les films de Noël, les shōnen…) s'affichent en grille d'affiches à cocher, avec une barre de progression : « 34 / 100 ». Et des défis entre amis, comme « Octobre de l'horreur : 31 films ».

### Te marrer avec tes chiffres
« 41 jours de ta vie devant un écran. » « Ta pile de la honte : 312 h. » Ton plus gros binge, ton binôme de canapé, le cimetière de tes séries abandonnées, et un récap annuel à partager en décembre.

### Arriver avec ton historique
Tu viens de TV Time, de Letterboxd ou de MyAnimeList ? Tu déposes ton export, Kinzo reconnaît tes titres. Tu pars de zéro ? En deux minutes, tu réponds « Vu » ou « Pas vu » aux titres les plus connus et ta liste est déjà remplie.

## Pour qui ?

| Si tu es… | Kinzo t'aide à… |
| --- | --- |
| **Binge-watcheur** | savoir où tu en es dans tes séries et cocher vite |
| **Fan d'anime** | suivre les épisodes de saisons longues et compléter des listes |
| **Cinéphile** | remplir des collections par genre et voir tes stats |
| **Groupe de potes** | vous comparer et trouver quoi regarder ensemble |
| **Ancien de TV Time** | récupérer ton historique sans tout ressaisir |

## Nos engagements

- **Léger** : moins de 100 Ko par page hors affiches, et on le dit sur le site.
- **Respectueux** : aucune pub, aucun traceur, aucun cookie en dehors de ta session. Tes données restent en France, tu peux les exporter ou supprimer ton compte quand tu veux.
- **Pour tout le monde** : pensé d'abord pour le téléphone (on coche depuis le canapé), utilisable au clavier, accessible (WCAG AA), et il marche même sans JavaScript.
- **Honnête sur les données** : les fiches et les affiches viennent de [TMDB](https://www.themoviedb.org), crédité sur chaque page. Kinzo ne stocke que ce que tu as vu.

Kinzo ne diffuse rien et ne dit pas sur quelle plateforme regarder un titre : d'autres le font très bien.

## L'univers

On est dans une salle de ciné : le **noir** de la salle, l'**ambre** du projecteur, le **rouge** des fauteuils. Le nom vient de « kino », le cinéma en allemand et en russe. Le logo est une case cochée sur une bande de pellicule.

Les affiches portent la couleur, l'interface reste sobre autour. Le ton est celui d'un pote : tutoiement, phrases courtes, un peu d'humour.

## Feuille de route

| Version | Ce qu'elle apporte | État |
| --- | --- | --- |
| **V0 : pour soi** | Compte, recherche, suivi des titres et des épisodes, Ma liste, premières stats | en conception |
| **V1 : entre potes** | Amis, comparaison, listes par genre, imports TV Time et Letterboxd, Ce soir, calendrier des épisodes, thème clair | à venir |
| **V2 : anime pour de vrai** | Données AniList, saisons bien découpées, import MyAnimeList | à venir |
| **V3 : le fun** | Stats absurdes, badges, défis, listes perso, récap annuel | à venir |

La V0 sera d'abord utilisée seul pendant un mois avant d'ouvrir aux autres : c'est elle qui valide l'idée.

## Les documents du projet

| Document | Ce qu'on y trouve |
| --- | --- |
| [Cadrage](docs/source/fournis/documents/Kinzo-Cadrage%20du%20projet.md) | Le pitch, le nom, la concurrence, les idées de fonctions et de stats |
| [Cahier des charges](docs/source/fournis/documents/Kinzo-Cahier-des-charges.md) ([PDF](docs/source/fournis/documents/Kinzo-Cahier-des-charges.pdf)) | Les 36 fonctions, les pages du site, les parcours, les exigences et le planning |
| [Wireframes](docs/source/fournis/documents/Kinzo-Wireframes.pdf) | La structure de chaque écran, en 19 pages |
| [Charte graphique](docs/source/fournis/charte/Kinzo/README.md) | Couleurs, typographie, ton, logo |

## Coulisses

Kinzo est un projet personnel publié sous la marque Kouzia. Le dépôt est organisé avec le kit de travail Kouzia (`.claude/`) ; les choix techniques sont dans le cahier des charges, et le mode d'emploi du projet dans [`.claude/rules/projet.md`](.claude/rules/projet.md).

Code sous licence GPL-3.0 ou ultérieure, avec mention d'auteur obligatoire : voir [`LICENSE`](LICENSE) et [`NOTICE`](NOTICE). Les fiches et affiches des œuvres appartiennent à TMDB et à leurs ayants droit.
