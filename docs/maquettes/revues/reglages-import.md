Page : /reglages/import/, état « import terminé » (compte rendu MyAnimeList avec « À savoir »)  ·  revue du 2026-12-07 (relecteur indépendant)  ·  captures : scratchpad de la session, v2-mal/c6/bilan-{dark,light}-{1280,390}.png ; avant : v2-mal/c2/bilan-dark-1280.png, v2-mal/c2/bilan-light-390.png
Hiérarchie : meilleure : le chiffre domine enfin ; trois groupes de raisons au lieu de dix entrées, compte rendu d'environ 650 px au lieu de 860 à 1280 px ; lecture : chiffre, compteurs, À savoir, titres non importés.
Rythme : meilleure : les groupes séparés par un filet, avec leur pastille, cassent la répétition ; le bloc « À savoir » reste trois phrases grises sans structure.
Images : égale : aucune image avant comme après.
Typographie : égale : même échelle ; pastilles nettes ; raisons longues en gras qui pèsent plus que le nom de l'œuvre, surtout à 390 px.
Identité : égale : en-tête, Oswald, ambre ; le compte rendu reste une carte de formulaire.
Finition : meilleure : pastilles alignées à droite, filets réguliers, aucun vide déséquilibré ; peu d'air avant « À savoir » ; pastille pâle en thème Jour (contraste à mesurer) ; « Voir ma liste » en bas de la carte.
Corrections : 1) noms d'œuvre en gras, raison courte en sur-titre et explication en gris, noms en gras aussi dans « À savoir » 2) plus d'air avant « À savoir » et « Titres non importés », « Voir ma liste » sous les compteurs 3) un signe de Kinzo dans le bilan (ambre, vignettes) et contraste des pastilles en thème Jour vérifié
Verdict : meilleure

## Revue du 2026-12-07, page entière (avant le bloc « À savoir »)

Page : /reglages/import/ (V2, import MyAnimeList ; comptes d'essai essai_mal, essai_mal2, essai_mal3 sur une copie de la base de dev)  ·  revue du 2026-12-07 (relecteur indépendant, cinquième passage ; les quatre premiers ont rendu « à reprendre » et ont été corrigés)  ·  captures : scratchpad de la session, v2-mal/c4/{vide,ouvert,fin,bilan}-{dark,light}-{1280,390}.png ; ancienne page : v2-mal/captures/avant/vide-{dark,light}-{1280,390}.png (version du dernier commit) ; maquette en texte docs/maquettes/reglages-import.md
Hiérarchie : meilleure : sans import, les trois volets fermés (Letterboxd, TV Time, MyAnimeList, chacun avec une ligne de résumé) remplacent les deux colonnes de consignes et ramènent le champ d'envoi et « Envoyer » plus haut (à 390 px, le bouton passe d'environ 850 à 600 px). Au bilan, « 93 » en grand donne un point focal net ; réserve : les 609 lignes non importées restent en petit.
Rythme : égale : une seule carte sans import ; au bilan, deux cartes de même fond et même style de titre ; dans la liste des raisons, filets et pastilles rythment, mais les six entrées ont le même poids.
Images : égale : aucune image, ni avant ni après ; la page ne s'y prête pas.
Typographie : meilleure : vrai écart des tailles (chiffre très grand, libellé petit, services en Oswald avec leur résumé en petit, titre du volet ouvert en ambre). Défaut : chaque raison est une phrase entière en gras, sur quatre ou cinq lignes à 390 px.
Identité : égale : même en-tête, sur-titre ambre, titre Oswald, cartes à filet fin dans les deux thèmes ; le volet ouvert (filet et titre ambre, fond teinté) ajoute une touche propre au site.
Finition : meilleure : le vide déséquilibré de l'ancienne page disparaît ; volets de même hauteur, chevrons alignés, état ouvert soigné dans les deux thèmes, pastilles calées à droite. À reprendre : « Titres non importés » trop près du paragraphe précédent, volets serrés (8 px), barre à 100 % rouge avec « Arrêter l'import » encore proposé à l'état « fin » (composants communs).
Écarts :
- P2 : raisons en phrases longues et grasses ; un titre court en gras et l'explication dessous se liraient mieux.
- P2 : carte « Envoyer un autre export » au même poids que le compte rendu ; « 609 non importées » peu visible face au « 93 ».
- P2 (commun, hors de ce changement) : barre de progression rouge fauteuil à 100 %, « Arrêter l'import » proposé quand il ne reste que les choix, bouton natif du champ fichier dans la langue du navigateur.
- Non vérifié : axe-core sur cette page connectée, Firefox et Safari, 800, 1920 et 2560 px, texte à 200 %, lecteur d'écran.
Corrections : 1) au bilan, mettre les lignes non importées au niveau du chiffre importé et dire quoi faire pour la raison la plus nombreuse 2) raccourcir chaque raison en un titre court en gras, l'explication en texte normal dessous 3) plus d'air au-dessus de « Titres non importés » et entre les volets, carte d'envoi traitée en secondaire après un import
Verdict : meilleure

## Revue du 2026-12-06 (V1, avant MyAnimeList)

Page : /reglages/import/ (comptes d'essai essai-import et essai-verif, copie de la base de dev)  ·  revue du 2026-12-06 (auteur de la page, pas un relecteur indépendant)  ·  captures : scratchpad de la session, v1-import/{vide,apres-envoi,verifier}-{dark,light}-{390,1280}.png ; Chromium seul ; face au cahier des charges (F16, P5 « Réglages → Import ») et à la maquette en texte de Réglages (docs/maquettes/reglages.md), aucune maquette propre à cette page
Hiérarchie : sur-titre « Ton historique », titre « Importer mon historique », une phrase ; puis une carte par étape : envoi (marche à suivre Letterboxd et TV Time côte à côte, champ fichier, « Envoyer »), avancement (pourcentage en grand, barre, compte des lignes, « Continuer l'import », « Arrêter l'import »), titres à vérifier (un groupe de cases par titre, lien vers la fiche de chaque candidat), compte rendu (importées, déjà dans le suivi, non importées avec leur raison).
Rythme : mêmes cartes que Réglages (espace-membre.css), colonne de 56 rem centrée, fil d'Ariane sur le même axe que le contenu.
Identité : thème Salle et thème Jour propres ; jaune réservé au bouton principal (« Envoyer », « Continuer l'import » ou « Enregistrer mes choix » quand il ne reste que les choix) ; « Arrêter l'import » en contour rouge fauteuil.
Finition : un seul bouton principal par écran ; aucune bulle : le compte rendu d'un envoi est une phrase sous le titre ; aucun débordement à 390 et 1280 px (scrollWidth mesuré).
Écarts :
- P2 : le bouton natif du champ fichier garde la langue du navigateur (« Choose Files » dans le Chromium de test).
- P2 : deux candidats de même titre et même année ne se distinguent que par « Voir la fiche » et le titre original quand TMDB le donne.
- axe-core (wcag2a, wcag2aa, wcag22aa) : aucun écart, deux états (envoi et compte rendu ; import en cours avec titres à vérifier), 390 et 1280 px, sombre et clair.
- Non vérifié : Firefox et Safari, 800, 1920 et 2560 px, texte à 200 %, lecteur d'écran, relecture indépendante.
Corrections : 1) faire relire la page par un relecteur indépendant 2) rien de bloquant
Verdict (V1) : à relire
