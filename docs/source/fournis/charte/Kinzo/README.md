# Kinzo

Tout ce que tu regardes, au même endroit.

Kinzo est un site gratuit (kinzo.kouzia.com) pour suivre ses films, séries et anime, compléter des listes par genre et comparer ses stats avec ses amis. Projet perso publié sous la marque Kouzia : léger, sans pub, fait à la main.

## L'idée de la marque

On est dans une salle de ciné : le noir de la salle, l'ambre du projecteur, le rouge des fauteuils. Kinzo vient de « kino », le cinéma. Le geste central du site, c'est **cocher** : le logo est une case cochée sur une bande de pellicule.

Trois principes guident chaque écran :

1. **Les affiches d'abord.** Ce sont elles qui portent la couleur et l'émotion. L'interface autour reste sobre : fond `surface`, lignes `line`, texte `ink`.
2. **Un clic pour cocher.** Le bouton ou la case qui marque un titre comme vu est toujours le plus visible de l'écran, en `projo`.
3. **Léger.** Une seule police web (Bricolage Grotesque, titres seulement), le texte courant en police système, pas d'ombres, pas de dégradés, pas d'images décoratives.

## Ton et écriture

- **Tutoiement**, phrases courtes, un peu d'humour : « 41 jours de ta vie devant un écran », « Ta pile de la honte : 312 h ».
- Les chiffres sont les héros : on les écrit en grand (style `stat`) avec l'unité en petit à côté.
- Pas d'emoji dans l'interface. Pas de majuscules partout : seulement en début de phrase et sur les labels (style `label`).
- Boutons à l'infinitif ou à l'impératif court : « Vu », « Ajouter », « Comparer », « Tout cocher ».

## Couleurs

Le thème **Salle (sombre)** est celui par défaut ; **Jour (clair)** existe pour ceux qui le préfèrent.

| Rôle | Tokens | Règle |
| --- | --- | --- |
| Fonds | `surface`, `surface-raised` | `surface` pour la page, `surface-raised` pour les cartes et la navigation |
| Texte | `ink`, `muted` | `muted` seulement pour les métadonnées (année, durée) |
| Marque | `projo`, `fauteuil` | `projo` = action principale et progression ; `fauteuil` = accent rare, statut Abandonné, suppression |
| Texte sur couleur | `on-accent`, `ivory` | `on-accent` sur projo, série, anime, vu ; `ivory` sur fauteuil |
| Types | `type-film`, `type-serie`, `type-anime` | Pastilles de type, toujours avec le mot écrit |
| Statuts | `statut-vu`, `statut-en-cours`, `statut-a-voir`, `statut-abandonne` | Pastilles et pictos de statut, toujours avec le mot |
| Focus | `focus` | Anneau de 2px autour de tout élément focalisé au clavier |

Contrastes : tout texte atteint 4.5:1 sur son fond dans les deux thèmes. Pour un lien ambre en thème Jour, utiliser `projo-text`, pas `projo`.

## Typographie

- **Titres et grands chiffres** : Bricolage Grotesque (Google Fonts), graisses 700 et 800 seulement, chargée en `font-display: swap`. Styles `display`, `h1`, `h2`, `stat`.
- **Texte courant** : police système (`system-ui`), zéro octet à télécharger. Styles `body`, `small`, `label`.

## Mise en page

- Espacements : `space-1` à `space-10`. Marge de page `space-4` sur mobile, `space-10` sur grand écran.
- Arrondis : `radius-md` pour affiches, cartes, boutons et champs ; `radius-sm` pour les pastilles et les cases à cocher ; `radius-lg` pour les grands blocs mis en avant ; `radius-pill` pour les barres de progression, les filtres et les avatars. Aucune autre valeur d'arrondi.
- Seules valeurs d'espacement autorisées : 4, 8, 16, 24, 40 px (`space-1` à `space-10`).
- Séparer par des lignes (`line`, 1px), jamais par des ombres.
- Affiches toujours au ratio 2:3, en grille : 3 colonnes sur mobile, 6 à 8 sur grand écran, écart `space-2`.

## Squircle partout

Tous les coins de Kinzo sont des **squircles** (superellipses) : affiches, cartes, boutons, pastilles, cases, avatars, logo. Jamais d'arrondi circulaire classique, jamais d'angle droit.

- En CSS : la valeur d'arrondi du token + `corner-shape: squircle`. Le plus simple est une règle globale : `*, *::before, *::after { corner-shape: squircle; }`.
- Les navigateurs qui ne connaissent pas encore `corner-shape` affichent un arrondi classique : c'est le repli prévu, rien ne casse.
- En SVG (logo, couverture, illustrations) : dessiner le squircle en tracé (superellipse, exposant 4 à 5), pas un `rect` avec `rx`.

## Règles pour les écrans

- Le seul bouton principal est en `projo` avec texte `on-accent`. `fauteuil` ne sert jamais de bouton principal : seulement pour supprimer, quitter ou signaler Abandonné.
- Pour comparer deux personnes : toi en `projo`, l'autre en `type-serie`, toujours avec une légende écrite.
- Textes : uniquement les styles `display`, `h1`, `h2`, `stat`, `body`, `small`, `label`. Titre de page en `h1`, titre de section en `h2`, chiffres en `stat`.
- Grilles d'affiches : 3 colonnes sur mobile.

## Logo

Le logo est une case cochée ambre (`projo`), en squircle, sur une bande de pellicule : six perforations et une coche, en `on-accent`. Il est dans le groupe d'assets Logos (`kinzo-mark.svg`).

- Le nom s'écrit **Kinzo** (K majuscule), en Bricolage Grotesque 800, à droite du logo.
- Zone de protection : un quart de la largeur du logo tout autour.
- Taille minimale : 24px (favicon).
- Ne pas changer ses couleurs, ne pas l'entourer, ne pas lui ajouter d'ombre.

## Iconographie

Icônes au trait, 2px, coins arrondis, en `ink` ou `muted`, 20px dans l'interface. Pictos clés : coche (vu), play (en cours), signet (à voir), pause, croix (abandonné), loupe, deux silhouettes (amis), barres (stats). Une icône seule a toujours un libellé accessible.

## Composants clés

Pas encore de composants codés dans ce système. Ceux à construire en premier, tels qu'utilisés dans les maquettes :

- **Carte affiche** : affiche 2:3 en `radius-md` squircle, case à cocher `projo` en bas à droite, pastille de type en haut à gauche.
- **Bouton principal** : fond `projo`, texte `on-accent`, `radius-md`, 44px de haut minimum.
- **Pastille de statut / type** : fond de la couleur du statut, texte `on-accent` (ou `ivory` sur `fauteuil`), style `label`, `radius-sm`.
- **Barre de progression** : fond `line`, remplissage `projo` (ou `statut-vu` à 100 %), `radius-pill`, 8px.
- **Tuile de stat** : chiffre en `stat`, unité et libellé en `small` `muted`, sur `surface-raised` bordé de `line`.
