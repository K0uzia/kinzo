# Concept : direction artistique de Kinzo

Intention : complice, cinéphile, léger.

Signe fort : la salle de cinéma. Le noir de la salle, l'ambre du projecteur et le rouge des fauteuils (charte fournie) ; la case cochée posée sur une pellicule (logo `kinzo-mark.svg`) ; le geste de cocher, rendu par le bouton « Vu », le plus visible de chaque écran. Les affiches au format 2:3 portent la couleur ; l'interface reste sobre autour d'elles. Les chiffres sont des héros (heures regardées, épisodes, pourcentage de compatibilité).

Ce que l'ancien site fait bien : sans objet (aucun site existant à remplacer). Base de départ : la charte et les 19 wireframes fournis, aux couleurs de la charte (`docs/source/fournis/`).

Ce qui l'affaiblit : sans objet. Ce que les sites du métier font mal et que Kinzo corrige : bannières de consentement et publicités qui couvrent la page, menus chargés, épisodes en longues cartes à photo qui obligent à défiler pour cocher, information répartie sur plusieurs onglets.

Références (capturées le 2026-12-03 dans `docs/source/references/`, en 1280 et 390 px) :
  https://www.themoviedb.org/tv/1396-breaking-bad/season/1 : hiérarchie claire (bandeau de couleur avec l'affiche et le titre, puis la liste des épisodes) et navigation entre saisons en haut de liste ; mais une grande photo par épisode, trois épisodes par écran et aucun moyen de cocher : Kinzo garde le bandeau et la navigation des saisons, et passe à une ligne compacte par épisode avec sa case.
  https://myanimelist.net/anime/16498/Shingeki_no_Kyojin : affiche verticale en colonne gauche, informations en liste de libellés et valeurs ; dense et datée (bleu partout, petits textes, onglets nombreux), couverte par une fenêtre de consentement : Kinzo reprend l'affiche en colonne et les informations courtes, avec une typographie plus grande et un seul niveau d'onglets.
  https://www.tvmaze.com/shows/169/breaking-bad : grand titre de série en tête, affiche et résumé côte à côte, encadré d'informations à droite ; publicités et consentement en plein écran : Kinzo retient le grand titre et l'affiche à côté du résumé, sans bloc parasite.
  Letterboxd (fiche film et statistiques), modèle reconnu du métier pour les affiches en grille et les chiffres en grand : capture impossible le 2026-12-03 (contrôle anti-robot de Cloudflare), non retenu comme référence capturée.

Point fort par page :
  Accueil public (`/`) : la phrase d'accroche et le logo à la case cochée, parce que le visiteur doit comprendre en un regard ce que fait Kinzo, puis le bouton « Créer mon compte ».
  Accueil connecté (`/`) : les affiches des séries en cours avec leur bouton « Vu », parce que l'action principale est de cocher l'épisode suivant.
  Fiche série (`/serie/:id/`) : l'affiche et la progression (« 12 / 26 épisodes », « reste 11 h 40 »), puis le bouton « Vu » de l'épisode suivant.
  Mes stats (`/stats/`) : le grand chiffre des heures regardées.
  Comparaison (`/@pseudo/vs/`) : le pourcentage de compatibilité, en très grand.

Contraintes qui pèsent sur toutes les pistes : moins de 100 Ko par page hors affiches, tout sans JavaScript, WCAG 2.2 AA dans les thèmes Salle et Jour, aucune image décorative, aucune ombre ni dégradé (charte), polices en `.woff2` local.

## Révision du 2026-12-03 : pistes 4 à 6

Les pistes 1 à 3 ont été refusées par l'humain : mise en page et ambiance trop sombre. Retenu de la piste 3 : les polices (Oswald pour les titres, Source Sans 3 pour le texte). Référence donnée : Apple TV et Netflix.

Ce qu'on en retient, en clair (thème Jour de la charte) :
  Une vedette par écran : l'épisode suivant, avec son titre, sa durée et un grand bouton « Vu ».
  Des rangées d'affiches qui défilent à l'horizontale, chacune avec « Tout voir ».
  Des images au format 16:9 pour la vedette ; les affiches 2:3 restent à taille de vignette.
  Rouge fauteuil et ambre en bandes franches, jamais en dégradé ni en ombre.

Écart à dire au client : Apple TV et Netflix sont sombres ; les pistes 4 à 6 reprennent leur composition, pas leur fond.

## Révision du 2026-12-04 : piste 7

Demande de l'humain : un mélange des pistes 4 à 6. Piste 7 : bandeau du soir et mosaïque (6), étagères d'affiches (5), bande de comparaison (4), polices de la piste 3, fonds clairs, jaune réservé à « Vu ».

## Révision du 2026-12-04 : piste 8

Demande de l'humain : un nouveau mélange. Piste 8 : grande image du soir avec la carte « Ce soir » à cheval et la liste « Ensuite », semaine et comparaison en deux cartes ; fiche coupée en deux (texte à gauche, image à droite).

## Révision du 2026-12-04 : piste 9

Demande de l'humain : un mélange de Netflix et d'Apple TV. Piste 9 : en haut, l'épisode du soir (nouvel épisode sorti, sinon l'épisode suivant de la dernière série, sinon un film de la liste avec un lien vers « Ce soir », compte neuf : une phrase et la recherche), titre à gauche et grande image à droite comme Apple TV ; « Reprendre » en vignettes 16:9 avec barre de progression et le top 10 des amis à grands chiffres comme Netflix ; fonds clairs, jaune réservé à « Vu ».

## Révision du 2026-12-04 : piste 10

Demande de l'humain : la piste 9 n'est « pas encore assez Netflix et Apple TV ». Une première piste 10 (grande image bord à bord, dégradé sous le titre, rangées qui défilent) a été refusée : barres de défilement partout, « trop Netflix », suivi pas assez en avant (« c'est pas un site de streaming »).

Piste 10 reprise : thème Salle tout sombre, clarté d'Apple TV, sans effet de streaming. Accueil : carte du soir (épisode, progression, « Vu »), séries en cours en grille avec leur case, top des amis et compatibilité côte à côte. Fiche : panneau « Ton suivi » en tête (statut, note, épisode suivant et « Vu », réglages), épisodes en lignes compactes, notes des amis à côté. Aucune rangée qui défile, aucun dégradé, jaune réservé à « Vu ».

Entre-deux (même jour) : la piste reprise n'avait « plus rien de Netflix et Apple TV ». Piste 10 actuelle : grande image du soir aux coins arrondis avec le titre en très grand sur un dégradé, « Reprendre » en vignettes 16:9 avec barre rouge et case, top des amis à grands chiffres, bande de comparaison ; sur la fiche, grande image et titre comme Apple TV, panneau « Ton suivi » à cheval sur l'image. Tout en grilles : aucune rangée qui défile, aucune barre de défilement ; jaune réservé à « Vu ».
