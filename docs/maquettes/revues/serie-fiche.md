# Revue visuelle : fiche série, dix pistes

Revue indépendante (sous-agent neuf, images et grille seules), face aux références du concept (`docs/source/references/` : TMDB, MyAnimeList, TVmaze).

## Page intégrée

Page : /serie/:id/ (essais : /serie/95396/ Severance, /serie/1396/ Breaking Bad ; visiteur sans session, comptes essai-suivi et essai-plein)  ·  revue du 2026-12-05 (relecture r5, relecteur indépendant)  ·  captures : .claude/etat/revues-2026-12-05-r5/fiches/serie-{severance,bb}-{visiteur,suivi}-{390,800,1280,1920,2560}-ecran.png, serie-*-{visiteur,suivi,plein}-{390,1280}-pleine.png, serie-*-plein-{390,1280}-ecran.png, clair/ (mêmes noms), ff-serie-*-{visiteur,suivi}-{390,1280}-*.png (Firefox, thème sombre) ; Chromium sans interface et Firefox ; face à la maquette en texte docs/maquettes/serie-fiche.md, à pistes/10-soiree et aux références (docs/source/references/concurrents-2026-12.md)
Hiérarchie : meilleure : héros plein cadre (390 × 1 227 à 1 608 px avec affiche en portrait ; fenêtre entière dès 1280 px, 1920 × 1080 et 2560 × 1440), titre en capitales sur le dégradé ; à 390 px membre, un seul bouton jaune avec du texte à l'écran à 0, 25, 50, 75 et 100 % du défilement de .defile : le « Vu » de la barre « Prochain épisode » (barre de 689 à 779 px, au-dessus des onglets), Chromium et Firefox, sombre et clair.
Rythme : meilleure : héros, Épisodes, Distribution (bande plus claire), Bande-annonce et Informations, À voir ensuite (bande plus claire), Images ; le contrôle « 3 sections de suite au même traitement » ne se déclenche plus (aucune suite de 3, mesuré à 1280 px, deux thèmes, trois rôles).
Images : meilleure : image nette, panneau à cheval sans couvrir de visage ; photos de la distribution en rangée qui défile, titres liés en affiches ; images repliées sous « Voir les images (14) » ; 1 image en première vue (36 à 223 Ko selon la largeur), 7 à 15 de plus au défilement, aucune requête externe.
Typographie : meilleure : Oswald en capitales, numéros d'épisode nets, progression « 13 / 19 épisodes vus, reste 5 h 24 » lisible.
Identité : meilleure : piste 10 reconnaissable, jaune réservé à l'action ; thème clair propre, scène du héros sombre comme décidé.
Finition : meilleure : aucun débordement horizontal (document, .defile et éléments hors cadre : aucun, 5 largeurs, Chromium et Firefox) ; visiteur : invitation « Tu la regardes ? » (« Vu », « Ajouter à ma liste », « Noter ») et cases d'épisode en liens vers la création de compte, aucun formulaire POST ; titres d'épisode cachés avec « Afficher » ; bande-annonce en lien YouTube (nouvel onglet annoncé, rel noopener noreferrer).
Écarts :
- P0 : aucun. P1 : aucun.
- P2 : à 800 px le haut de l'affiche (titre « Breaking Bad » de l'affiche) passe derrière le menu ; contraste au pixel suffisant (10,8:1 au plus bas), mais lecture encombrée (clair/serie-bb-visiteur-390-ecran.png, serie-bb-suivi-800-ecran.png) ; épisodes vus en cercles pleins du jaune de l'action, à côté du « Vu » de la barre (3 cercles et le « Vu » visibles ensemble à 25 % du défilement, 390 px) : le jaune n'est plus réservé à l'action ; sections « Dans le même esprit » et « Images » réduites à un bouton sur une bande entière ; distribution sans lien « Voir toute la distribution » sur les séries (présent sur les films) ; texte et polices de la page à 85 à 89 Ko compressés (gzip), proche de la limite de 100 Ko.
- axe-core (wcag2a, wcag2aa, wcag22aa) : aucun écart, 5 largeurs, deux thèmes, trois rôles (Chromium), 390 et 1280 px sous Firefox. « Incomplet » sur les textes posés sur l'image : contraste au pixel (texte masqué, 5e centile), chaque texte amené dans la zone visible de .defile : titre 14,9 à 15,7:1, méta et notes 11,4:1, progression 11,4 à 16,8:1, résumé 13,6:1, pastille « Série » 4,7 à 5,2:1, en-tête et fil d'Ariane 7,8 à 15,5:1, sombre et clair, 390 à 2560 px.
Corrections : 1) cercles des épisodes vus dans une teinte de statut plutôt que le jaune de l'action 2) haut de l'affiche assombri sous l'en-tête à 800 px 3) « Dans le même esprit » et « Images » regroupés dans une même bande
Verdict : meilleure

## Piste 1 : fidèle

Page : /serie/:id/  ·  revue du 2026-12-03  ·  captures : pistes/1-fidele/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : meilleure : titre, progression 12/19 et « Vu : S02 É04 » ambre tiennent dans le premier écran (bureau et mobile), et l'épisode 4 est surligné dans la liste, alors que TMDB n'offre aucune action.
Rythme : égale : bandeau, liste et notes des amis se suivent sur trois bruns presque identiques, la distinction entre sections est faible.
Images : égale : affiche d'environ 240 px comparable à TVmaze, sans visuel d'épisode comme TMDB.
Typographie : égale : grand titre gras lisible, mais le compteur 12/19 et les métadonnées restent petits, peu de contraste de tailles.
Identité : meilleure : cercles ambre cochés, avatars rouges et fond de salle sombre forment un produit propre, loin du gabarit de TMDB.
Finition : égale : liste nette et bien alignée, mais barre de progression qui dépasse la colonne du résumé sur grand écran, vide à droite du bandeau et liens pointillés « Titre caché, afficher » répétés sur chaque épisode ; en mobile la durée passe sur une deuxième ligne et allonge chaque épisode.
Corrections : 1) donner un fond franc au bandeau ou à la section des amis (ambre ou rouge) pour marquer les sections 2) aligner la barre de progression sur la colonne du résumé et grossir le compteur 12/19 3) remplacer les liens « Titre caché, afficher » répétés par un seul réglage au-dessus de la liste et garder la durée sur la ligne du titre en mobile
Verdict : à reprendre

## Piste 2 : modernisée

Page : /serie/:id/  ·  revue du 2026-12-03  ·  captures : pistes/2-modernisee/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : moins bonne : à 1280 px le bouton « Vu : S02 É04 » tombe vers 1000 px de haut, sous le premier écran, derrière le grand titre et le résumé (en mobile il est bien placé).
Rythme : moins bonne : toute la page tient sur un seul fond noir, sans bandeau ni section distincte, plus monotone que le bandeau de TMDB.
Images : meilleure : affiche d'environ 300 px bien cadrée dans la carte latérale, la plus généreuse des trois pistes.
Typographie : meilleure : grand titre à empattement et résumé en romain donnent du caractère, face à la liste en linéale.
Identité : égale : bouton ambre et pastille rouge sont là, mais l'ensemble lit plus éditorial que cinéma.
Finition : égale : colonnes alignées et carte soignée, mais vide en haut à droite à côté du titre ; en mobile les notes des amis passent avant le résumé et la liste.
Corrections : 1) remonter la carte latérale à hauteur du titre pour que « Vu » soit dans le premier écran 2) créer un bandeau d'en-tête teinté (titre et affiche) et séparer par le fond la liste des épisodes et les amis 3) en mobile, placer les notes des amis après la liste des épisodes
Verdict : à reprendre

## Piste 3 : contrastée

Page : /serie/:id/  ·  revue du 2026-12-03  ·  captures : pistes/3-contrastee/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : meilleure : titre géant, « Vu : S02 É04 » noir et compteur 12/19 tiennent dans le bandeau ambre du premier écran (bureau et mobile), l'épisode 4 est surligné.
Rythme : meilleure : bandeau ambre à ampoules, liste noire, bande rouge des amis : trois sections nettes.
Images : égale : affiche d'environ 240 px comparable à TVmaze, sans visuel d'épisode.
Typographie : meilleure : titre condensé, compteur 12/19 et notes en grands chiffres, numéros 01 à 10 : échelle très contrastée.
Identité : meilleure : marquise, ambre et rouge fauteuil font un produit propre, loin du gabarit de TMDB.
Finition : égale : liste nette, mais fine bande noire du fil d'Ariane coincée entre l'en-tête et le bandeau ambre, plus de barre de progression, liens « Titre caché, afficher » répétés, et en mobile durée sur une deuxième ligne.
Corrections : 1) remettre une barre de progression sous 12/19 2) intégrer le fil d'Ariane au bandeau ambre 3) remplacer les liens « Titre caché, afficher » répétés par un seul réglage et garder la durée sur la ligne du titre en mobile
Verdict : meilleure

## Piste 4 : bannière

Page : /serie/:id/  ·  revue du 2026-12-03  ·  captures : pistes/4-banniere/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : égale : titre, « 12 / 19 », épisode suivant, « Vu » se lisent dans l'ordre, mais la bannière de droite, plus grande, attire l'œil loin de l'action.
Rythme : meilleure : en-tête crème, liste claire, bande rouge des amis, étagère du même genre : quatre temps, contre le blanc continu de TMDB.
Images : moins bonne : bannière posée à droite, pas en fond d'en-tête ; ni affiche verticale ni image d'épisode, alors que TMDB en montre une par épisode.
Typographie : égale : titre et « 12 / 19 » ressortent, mais numéros et titres d'épisodes de même poids, notes des amis qui écrasent leurs noms.
Identité : moins bonne : Oswald et aplat rouge font gabarit ; la case ronde de « Vu » est le seul signe propre.
Finition : moins bonne : ligne de l'épisode 4 décalée d'environ 12 px ; note de Léa collée au nom « Sam » ; environ 400 px vides dans la colonne de droite ; en mobile séparateur manquant dans « 57 min17 janv. 2025 » et barre fixe sur les onglets de saison.
Corrections : 1) bannière en fond d'en-tête pleine largeur avec affiche verticale, titre, progression et « Vu » posés dessus 2) ligne active alignée sur la grille, séparateur rétabli en mobile 3) chaque ami avec sa note dans une carte, colonne de droite remplie
Verdict : à reprendre

## Piste 5 : étagères

Page : /serie/:id/  ·  revue du 2026-12-03  ·  captures : pistes/5-etageres/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : égale : la carte de progression est claire, mais reléguée en troisième colonne, et le titre et le menu « Statut » lui disputent le regard.
Rythme : égale : en-tête blanc, liste, bande rouge des amis, puis le pied de page : trois temps, fin brusque sans étagère « même genre ».
Images : moins bonne : une affiche d'environ 210 × 310 px, sans image d'ambiance ni image d'épisode.
Typographie : égale : numéros 01 à 10 en Oswald rythment la liste, mais « Saison 2 » répété (titre et onglet), notes des amis plus grosses que leurs noms.
Identité : égale : onglets en pilule et liste en deux colonnes plus personnels, sans signe de la charte.
Finition : moins bonne : ligne active décalée ; note de Léa collée à « Sam » ; en mobile titre centré sous la carte « Vu » alors que le reste est à gauche ; séparateur manquant dans « 57 min17 janv. 2025 ».
Corrections : 1) en mobile, ordre titre, informations, progression, « Vu », tout à gauche ; sur grand écran action sous le titre 2) image d'ambiance en en-tête et étagère « Dans le même genre » 3) supprimer le titre « Saison 2 » répété, aligner la ligne active, regrouper chaque ami avec sa note
Verdict : à reprendre

## Piste 6 : mosaïque

Page : /serie/:id/  ·  revue du 2026-12-03  ·  captures : pistes/6-mosaique/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : égale : titre très grand et carte « Vu » se lisent, mais l'onglet « Saison 2 » du même jaune que « Vu » crée un second appel.
Rythme : égale : en-tête crème, liste pleine largeur, bloc amis gris : trois temps, longue liste qui paraît vide.
Images : moins bonne : aucune image en haut ; la bannière n'apparaît qu'en bas près des amis et disparaît en mobile.
Typographie : égale : titre le plus fort des pistes, mais « Statut » flotte seul à droite de « Épisodes », notes des amis qui écrasent leurs noms.
Identité : égale : ton et « Ce qu'en pensent tes amis » propres à Kinzo, mais sans image d'ouverture la page fait formulaire.
Finition : moins bonne : environ 700 px entre le titre d'un épisode et sa durée ; ligne active décalée ; « 4,5 » collé à « Sam » ; en mobile barre fixe sur les onglets et séparateur manquant.
Corrections : 1) image en fond d'en-tête avec affiche verticale, retirée du bas 2) jaune réservé à « Vu », « Statut » dans la carte de progression 3) liste limitée à environ 760 px ou image par épisode, ligne active alignée, ami et note regroupés
Verdict : à reprendre

## Piste 7 : mélange

Page : /serie/:id/  ·  revue du 2026-12-04  ·  captures : pistes/7-melange/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : meilleure : bandeau image, affiche qui le chevauche, grand titre, encart de progression avec le seul « Vu » jaune.
Rythme : meilleure : bandeau, en-tête crème, liste et carte latérale, étagère du même genre.
Images : meilleure : image d'ouverture et affiche verticale, comme une fiche Apple TV ; en mobile elles restent.
Typographie : égale : titre très fort, saisons soulignées sans jaune, notes des amis regroupées avec leur nom.
Identité : égale : « Tes amis l'ont noté » et le statut dans la carte latérale ; squircles de la charte absents.
Finition : égale : encart de progression passé devant le bandeau (corrigé) ; ligne active alignée ; en mobile durée sous le titre de l'épisode.
Corrections : aucune bloquante
Verdict : proposée au client

## Piste 8 : grand écran

Page : /serie/:id/  ·  revue du 2026-12-04  ·  captures : pistes/8-grand-ecran/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : meilleure : titre, progression et « Vu » à gauche, grande image à droite.
Rythme : meilleure : en-tête crème coupé en deux, liste des épisodes, deux cartes (statut, notes des amis), étagère.
Images : égale : image 16:9 en aplat (vraie image à l'intégration).
Typographie : meilleure : Oswald et Source Sans 3, numéros d'épisode lisibles.
Identité : meilleure : notes des amis sur 5, tutoiement.
Finition : égale : notes des amis passées à la ligne après correction ; carte « Statut » plus haute que son contenu.
Corrections : aucune bloquante
Verdict : proposée au client

## Piste 9 : salon

Page : /serie/:id/  ·  revue du 2026-12-04  ·  captures : pistes/9-salon/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : meilleure : grande image, titre, puis la carte « À suivre » avec progression et un seul « Vu ».
Rythme : meilleure : en-tête crème, épisodes en lignes avec vignette, colonne statut et notes des amis, étagère.
Images : égale : vignette 16:9 par épisode, à la Netflix, sans allonger la liste (dix épisodes en un écran et demi en mobile).
Typographie : meilleure : Oswald et Source Sans 3, numéros d'épisode lisibles, durée et date séparées en mobile après correction.
Identité : meilleure : notes des amis sur 5, titres à venir masqués, tutoiement.
Finition : égale : plus de débordement horizontal en mobile après correction.
Corrections : aucune bloquante
Verdict : proposée au client

## Piste 10 : soirée

Page : /serie/:id/  ·  revue du 2026-12-04 (entre-deux)  ·  captures : pistes/10-soiree/maquettes/serie-fiche-bureau.png, serie-fiche-mobile.png
Hiérarchie : meilleure : grande image avec le titre en très grand et la progression 12/19, panneau « Ton suivi » (statut, note sur 5 et étoiles, épisode suivant et son « Vu », réglage des titres à venir) posé à cheval sur l'image, à droite sur grand écran et juste dessous sur mobile.
Rythme : meilleure : image et titre, panneau de suivi, résumé, épisodes en lignes compactes à côté des notes des amis, puis « Dans le même genre ».
Images : égale : une ligne par épisode sans photo ; épisode suivant marqué par un fond et son numéro en rouge.
Typographie : meilleure : Oswald pour le titre et les notes, Source Sans 3 pour le texte ; durée et date sous le titre de l'épisode sur mobile.
Identité : égale : tout sombre (thème Salle), rouge fauteuil, jaune réservé à « Vu » ; dégradé seulement sous le titre posé sur l'image (décision du 2026-12-04).
Finition : égale : aucune barre de défilement, aucun débordement à 390 et 1280 px (mesuré).
Corrections : aucune bloquante
Verdict : proposée au client
