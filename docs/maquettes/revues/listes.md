Page : /incontournables/ (compte kouzia, six listes commencées)  ·  relecture indépendante du 2026-12-08 (refonte des parcours)  ·  captures du dossier de travail revue-refonte/captures : apres-_incontournables_-{390,1280}.png, apres-clair-_incontournables_-1280.png, planche-390-a.png ; avant (127.0.0.1:8631) : avant-_incontournables_-{390,1280}.png, avant-clair-_incontournables_-1280.png ; face à docs/maquettes/refonte-parcours/decouvrir.md
Hiérarchie : meilleure : les trois pages de découverte sont enfin réunies : « Découvrir » souligné dans l'en-tête et la barre du bas, sous-navigation centrée « Incontournables · Listes des membres · Défis » au-dessus du titre centré ; Listes des membres et Défis passent à un clic depuis la page (avant : deux sur téléphone, par le volet). Le point focal reste la carte « La plus avancée ».
Rythme : égale : corps inchangé (Mes listes commencées, Les autres listes en deux colonnes).
Images : égale : mêmes mosaïques d'affiches (affiches absentes du banc non comptées).
Typographie : égale : même système.
Identité : égale.
Finition : égale : sous-navigation propre à 1280 px (une ligne, centrée sous un axe commun avec le h1) ; mais à 390 px elle passe sur deux lignes, « Défis » seul en dessous, et le h1 descend de 137 px (273 px du haut au lieu de 136). Barre du bas à 800 px, thème clair net, axe-core sans écart sérieux ni critique (390 et 1280 px, deux thèmes).
Écarts :
- P2 : à 390 px, sous-navigation sur deux lignes avec « Défis » orphelin : les trois entrées doivent tenir sur une ligne (écart réduit entre les liens, texte un cran plus petit, ou « Membres » au lieu de « Listes des membres » dans la sous-navigation seule). Règle : web-ui-states, « Listes à tous les volumes » (pas de rangée orpheline) ; web-design, « Un point focal par écran ».
- P2 : filet de la sous-navigation sur toute la largeur alors que les liens sont centrés ; et même dessin que les onglets de page (voir /explorer/, où les deux se superposent). Règle : web-design, « Un rôle visuel = un composant ».
Verdict : meilleure

## Revues précédentes

Page : /listes/ (compte qui a commencé quatre listes ; galerie seule pour un compte sans liste commencée, couverte par tests/ListesTest.php)  ·  revue du 2026-12-06 (quatrième relecture, relecteur indépendant ; les trois premières ont conclu « à reprendre » : galerie qui répétait les listes commencées, aucun point focal, mosaïques trop petites, paliers en poignées, rangées orphelines)  ·  captures : scratchpad v1-listes/revue/_listes_-{1280,1920}-{dark,light}.png (pleine page), _listes_-390-{dark,light}.png (premier écran) ; face à la maquette en texte docs/maquettes/listes.md et aux listes Letterboxd et MyAnimeList
Hiérarchie : meilleure : titre « Listes » centré, phrase d'introduction, puis un point focal net : la carte large « La plus avancée » (quatre grandes affiches, « 4 / 100 vus » en gros chiffre ambre, barre à paliers, « Prochain palier : 25 %, encore 21 titres. », seul bouton « Continuer »). Les autres listes commencées suivent en cartes plus petites, puis « Les autres listes » avec sa phrase de synthèse. Sur téléphone, le premier écran montre la carte mise en avant et son bouton en entier.
Rythme : égale : les deux sections se distinguent (cartes encadrées avec progression, puis vignettes sans cadre) ; « Les autres listes » enchaîne cinq rangées de deux mosaïques de même poids.
Images : meilleure : vraies affiches nettes, quatre par liste, différentes d'une liste à l'autre, assez grandes pour se reconnaître ; double encadrement de la mosaïque dans les cartes commencées.
Typographie : égale : h1 Oswald grand, chiffre de progression ambre, sur-titre « LA PLUS AVANCÉE » en capitales ambre ; titres et méta des vignettes petits à 1920 px sous des mosaïques larges.
Identité : meilleure : noir neutre, ambre réservé à la progression et à l'action, affiches comme seule couleur, barre à paliers propre au site, même langage que /liste/ et l'accueil ; thème clair propre.
Finition : égale : alignements tenus à 390, 1280 et 1920 px, aucun débordement (320 px et texte à 200 % mesurés), un seul bouton principal. Barres des petites cartes peu contrastées, remplissage de 1 / 100 réduit à un éclat. Écart connu du gabarit commun : entrée « Listes » absente du menu de l'en-tête, des onglets du bas et de « Mes pages » du pied de page (à poser dans templates/layout.php).
Écarts :
- P2 : cinq rangées identiques dans « Les autres listes » ; trois colonnes au-delà de 100 rem ou intertitres par type à essayer.
- P2 : cadre de la mosaïque dans le cadre de la carte (listes commencées).
- P2 : piste des petites barres peu contrastée.
- axe-core (wcag2a, wcag2aa, wcag22aa) : aucun écart, 390 et 1280 px, sombre et clair (Chromium).
Corrections : 1) trois colonnes ou intertitres par type dans « Les autres listes » 2) un seul contenant pour la mosaïque des cartes commencées 3) piste des barres à 3:1 du fond de la carte
Verdict : meilleure
