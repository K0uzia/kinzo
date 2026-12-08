Sujet : animations du site en deux niveaux (décision du 2026-12-08)  ·  niveau du récap pour les moments forts, gestes du quotidien vifs et courts  ·  méthode : inventaire de l'existant, intégré sur le serveur de développement, mesuré (poids, images par seconde, décalage), relu
Règles : rule web-design « Mouvement » (opacity et transform d'abord), web-a11y (mouvement réduit), web-perf-eco (100 Ko par page hors images), web-code (« Mise à jour instantanée ») ; décisions du 2026-12-08 (deux niveaux ; dégradés et ombres permis pour le décor si le texte garde son contraste ; parallaxe réservée au récap) et du 2026-12-06 (transitions entre pages, modernisation). Le récap (templates/recap, recap.css, recap.js) n'est pas touché ici.

## Inventaire avant ce lot (2026-12-08)

Relevé sur les feuilles et scripts de public/assets (récap exclu). « fast » 150 ms, « sortie » 200 ms, « base » 300 ms ; courbes en tokens (`--ease`, `--ease-sortie`, `--ease-ressort`) dans site.css. Mouvement réduit : règle globale de site.css qui coupe toute animation et toute transition.

### Socle (toutes les pages)

| Fichier | Élément | Effet |
|---------|---------|-------|
| site.css, site.js | En-tête collant | fond, filet et ombre en fondu quand on défile (`data-anime` posé après le chargement) ; transparent sur un haut plein cadre |
| site.css | Menu du haut | trait de survol qui se déploie depuis le centre (scaleX) |
| site.css | `.icone-bouton` | icône qui grossit au survol (ressort) |
| site.css | `.bouton`, `.bouton-vu` | survol : monte de 2 px et halo de sa couleur ; appui : scale 0,96 ; désactivé ; envoi en cours : cercle qui tourne après 150 ms |
| site.css | `.bouton-secondaire` | survol : filet et fond ; appui ; envoi en cours |
| site.css | `.case` (épisode) | survol scale 1,05 (150 ms ease-out, valeurs en dur) ; appui |
| site.css | `.carte-affiche` | survol et focus : l'affiche monte de 0,375 rem avec ombre, image ×1,06 ; appui scale 0,98 |
| site.css | Menu du compte | panneau en fondu, glissement et léger zoom (150 ms) |
| site.css, site.js | Volets `details` ouverts par un geste | contenu en fondu et glissement (300 ms) |
| site.css, site.js | Navigation qui tarde | barre ambre au bas de l'en-tête après 150 ms |
| site.css, site.js | Entrées au défilement (`data-apparition`, titres de section, grilles) | fondu et glissement de 1,25 rem, cascade de 70 ms plafonnée à 4 ; jamais ce qui est à l'écran au chargement |
| site.css, theme.js | Images qui arrivent | fondu de 300 ms au chargement, jamais l'image principale |
| site.css, theme.js | Transitions entre pages (Chromium) | fondu du contenu de 200 ms ; affiche cliquée qui devient le haut de la fiche (300 ms) ; en-tête, onglets du bas et traits de la page courante nommés (le trait glisse d'un lien à l'autre) |
| site.css | Onglets du bas | couleur, appui sur l'icône (scale 0,88) |
| fenetres.css | Fenêtres (recherche, compte, formulaires) | entrée en fondu, glissement et zoom à ressort ; sortie de 200 ms ; fond en fondu |
| zones.js | Zones relues après une action | fondu de la page de 200 ms (startViewTransition) |

### Pages

| Fichier | Élément | Effet |
|---------|---------|-------|
| heros.css, carrousel.js | Haut plein cadre des accueils | rien au chargement ; après Précédent ou Suivant, la légende entre en cascade courte ; boutons : fond et appui |
| oeuvres.css | Haut de fiche | rien au chargement (seule l'affiche partagée de la transition entre pages) |
| oeuvres.css | Pastilles de saison, épisodes, `.case` de la fiche, statut, rangées, bande-annonce, navigation entre fiches | survol, appui, barre de saison qui s'allonge (width) |
| suivi.css | Coche de la carte « Reprendre » et de Ma liste | anneau ambre en box-shadow (600 ms), coche à ressort (450 ms), épisode suivant qui glisse, barre qui s'allonge |
| suivi.css | `.message--fait` | fondu et glissement (300 ms) |
| accueil-compte.css, accueil.css | Carte Reprendre, raccourcis, tendances | survol : translate, ombre, image ×1,06 |
| stats.css, stats.js | Graphiques de Mes stats | barres et colonnes qui poussent à leur arrivée à l'écran, cascade plafonnée à 400 ms ; rien pour ce qui est à l'écran au chargement ; chiffres fixes |
| profil.css | Profil | menu « … » en fondu ; anneau de compatibilité fixe ; haut et top 10 fixes (entrées au défilement seules) |
| top.css, top.js | Page du top | survol des lignes, déplacement au clavier |
| defis.css | Défis | médaille : transition de transform ; cartes : survol ; mosaïque : survol ; badge gagné : aucun moment (le badge apparaît, rien ne le salue) |
| listes.css, listes.js | Incontournables | survol des cartes ; palier atteint : le point se remplit sans mouvement |
| communaute.css, communaute-pages.css | Cœur, vote, listes des membres | cœur et vote : couleur, fond, appui (transform) ; piles d'affiches : survol |
| avis.css | Avis, étoiles | survol, « J'aime » (icône en transform) |
| social.css, comparaison.css, calendrier.css, espace-membre.css, import.css, recherche.css, liste.css, top.css | Cartes et contrôles | survol et appui (couleur, filet, transform) |

### Écarts relevés

- Moments forts absents : badge gagné, défi réussi, série terminée, liste complétée passent sans aucun mouvement ; hauts plein cadre, stats et profil sont immobiles au chargement.
- Gestes : le retour de la coche n'existe que sur la carte Reprendre et Ma liste, en box-shadow et en 450 à 600 ms (au-delà des 300 ms voulus) ; cœur, vote, rejoindre, note : rien après la réponse du serveur (le bouton relu change d'état sans le dire).
- Valeurs en dur : `.case` (150 ms ease-out), `.p10-vs__lien` et `.p10-saisons a` (background 150 ms ease-out).
- Transitions entre pages : fondu linéaire seul, sans sens de navigation.

## Ce qui est fait (2026-12-08)

### Moments forts, au niveau du récap

1. Moteur commun (site.js, `kinzoMoment(élément, sorte)`) : l'élément est salué une fois, à son arrivée à l'écran, et un éclat décoratif est posé dessous puis retiré : halo, rayons qui tournent (dégradé conique), étincelles. Trois sortes : frappe (médaille d'un badge, d'un palier ou de « Réussi » : seule la médaille arrive de très grand en tournant, à ressort, 720 ms, l'éclat part d'elle ; la carte et son texte restent lisibles), texte (la phrase monte et se pose, 640 ms), point (le point de palier grossit puis revient, 600 ms). Plusieurs à la fois : l'un après l'autre (220 ms). Mouvement réduit ou sans JavaScript : rien, l'élément est déjà là.
2. Qui le déclenche. Page relue après une action (zones.js) : tout élément `[data-moment]` absent de l'ancienne zone (défi réussi, médaille de palier, carte « Réussi » de Mes défis). Au chargement : `[data-moment-nouveau]`, posé par le serveur sur un badge que `Badges::actualiser` vient d'écrire dans cette requête (`Badges::nouveau`), chez son titulaire seulement (badges du profil, Mes badges de /defis/, médailles et « Défi réussi ! » de la page d'un défi, carte « Réussi »). Liste (listes.js) : palier qui vient d'être atteint, puis « Liste complétée. Bravo ! ». Série vue en entier (suivi.js, champ `complet` du JSON de la coche) : la phrase du geste « … : vue en entier », une fois la page relue, puis sur la fiche l'état « Vu » du panneau « Ton suivi », qui frappe.
3. Haut plein cadre de l'accueil (heros.css) : l'image de la première diapositive recule vers sa place (1,8 s), l'accroche monte, puis la légende en cascade, titre mot à mot (`Format::mots`, un span par mot), la pellicule glisse depuis son bord.
4. Haut de fiche (oeuvres.css) : l'image recule vers sa place (gardée dans son cadre : aucun bord clair sous le texte), un faisceau de projecteur ambre traverse la scène une fois sous le texte, le titre monte mot à mot, méta, notes et résumé en cascade, le panneau « Ton suivi » arrive en dernier. Jamais rejoué dans la zone relue après une coche (`data-relue`, posé par zones.js) ; les positions du panneau sont relevées après l'entrée (site.js), sinon la page sautait de 20 px.
5. Stats (stats.css, stats.js, `data-monte`) : le billet se pose comme un ticket qu'on tend, son talon détaché glisse à sa place ; les heures et les trois comptes montent de 0 à leur valeur (900 ms, freinage) ; la barre des types et les barres des genres se remplissent aussitôt si elles sont à l'écran (avant : seulement plus bas), en cascade ; en défilant, 700 ms au lieu de 300.
6. Profil (profil.css) : le bandeau se pose, l'avatar arrive à ressort en tournant, les chiffres montent, l'anneau de compatibilité se remplit (1,1 s) ; top 10 : le numéro 1 pivote vers soi et son « 1 » frappe, les rangs des suivants sautent en cascade.
7. Chiffres qui montent (site.js, `data-monte`, repris du récap) : copie décorative qui compte posée sur le vrai texte (gardé, lu par les lecteurs d'écran, qui garde la largeur : aucun décalage). Mouvement réduit : rien.
8. Transitions entre pages (Chromium) : type « page » déclaré par `@view-transition` ; l'ancienne page s'efface en reculant, la nouvelle monte à sa place (360 ms) ; retour arrière (type « retour », theme.js) : dans l'autre sens. Les zones relues et la page Amis gardent le fondu seul. Firefox et Safari : navigation normale, rien de cassé.
9. Page rendue d'avance (fiches) : animations en pause jusqu'à ce qu'elle soit montrée (theme.js, `data-prerendu`). Retour dans l'historique : l'entrée du haut de page ne rejoue pas (theme.js, `data-retour`).

### Gestes du quotidien, moins de 300 ms

- Bouton de suivi suivi de sa phrase (Vu, Revu, case d'épisode, Ajouter, partout) : le bouton saute à ressort (260 ms), sa coche aussi (280 ms), un anneau ambre part du bouton et s'efface (280 ms, transform) ; remplace l'anneau en box-shadow de 600 ms de la carte Reprendre.
- Bouton relu après une action (cœur, vote, rejoindre, statut) : même saut sur le bouton qui remplace celui qu'on vient d'utiliser (`data-geste-fait`, zones.js) ; « Dans Ma liste » qui prend la place de « Ajouter » (suivi.js).
- Phrase du geste (« S01 É03 coché. Annuler ») : entrée en fondu de 200 ms, jamais rejouée quand la page relue la repose.
- Rien n'attend l'animation : l'envoi part au clic, le focus est posé tout de suite.

### Corrections en passant

- 320 px, texte à 200 % : cartes « Toi et tes amis » de Mes stats (/@pseudo/stats/ chez soi) et binôme de canapé, carte du mois du calendrier de /defis/ : colonnes bornées, marges réduites sur écran étroit, pseudo et pastille « En cours » qui passent à la ligne ; carte « Ton genre n° 1 » (1 px). Aucun défilement horizontal (mesuré).
- Valeurs en dur remplacées par les tokens (`.case`, `.p10-vs__lien`, `.p10-saisons a`).

### Mesures (banc, copie de la base, 2026-12-08)

- Poids hors images, Brotli, avant puis après : accueil 84,0 puis 86,3 Ko ; fiche film 89,1 puis 91,4 ; fiche série 90,4 puis 92,7 ; Mes stats 80,1 puis 82,2 ; profil 86,9 puis 89,1 ; défis 92,3 puis 94,4 ; Ma liste 76,6 puis 78,7 ; Incontournables 72,2 puis 74,0. Toutes sous 100 Ko.
- Images par seconde, processeur ×4, 390 et 1280 px : entrées de l'accueil, des fiches, des stats et du profil, moments (médaille, palier, phrase) à 58 à 60 i/s ; les rares images de plus de 20 ms tombent au premier affichage (chargement), comme avant.
- Décalage (CLS) : 0 sur les pages mesurées (accueil, fiches, stats, profils, défis, liste perso), 390 et 1280 px.
- Premier affichage principal (4G lente, processeur ×4) : écart avec l'état d'avant de -120 à +200 ms selon les pages, dans le bruit de la mesure.
- Contraste du texte posé sur le faisceau et les éclats, animations figées à 4 instants, mesuré sur la capture sans texte : 4,5:1 au moins partout (3:1 pour les titres), deux thèmes, 390 et 1280 px. Pour y arriver, la phrase et le point de palier n'ont ni étincelles claires ni rayons forts.
- axe-core (wcag2a, wcag2aa, wcag22aa) : aucune violation sérieuse ni critique, 10 pages, 390 et 1280 px, deux thèmes.

### Limites

- Badge gagné dans une page demandée d'avance par le navigateur et jamais ouverte : salué nulle part (le badge reste).
- Défi réussi par une coche faite ailleurs que sur la page du défi : salué à la prochaine ouverture de Mes défis, du défi ou du profil.
- Relecture indépendante (une passe, vidéos avant et après) : haut de fiche, stats, profil au niveau du récap ; haut de l'accueil, transitions, badge, liste complétée « presque » ; série terminée la plus discrète (phrase et état « Vu », rayons tenus faibles par la règle de contraste). Corrigé ensuite : frappe réservée à la médaille (la carte entière devenait illisible), état « Vu » salué, entrée non rejouée au retour arrière. Restés ouverts, repris au lot 2 (plus bas) : chiffres « 5 / 5 » et « 8 / 8 » qui ne comptaient pas au changement, faisceau absent du haut de l'accueil, image intermédiaire de l'affiche qui grandit vers la fiche, phrase du geste insérée sous le titre qui poussait la méta pendant le fondu de la zone relue.

## Lot 2 : restes ouverts (2026-12-08)

1. Série vue en entier, au niveau d'un badge : une médaille (rond ambre et coche, décor) se pose devant la phrase « … : vue en entier » et frappe comme celle d'un badge, avec son éclat entier (rayons, étincelles) ; sur la fiche, le faisceau retraverse le haut (oeuvres.css, `data-fin`), le compteur des épisodes compte jusqu'au total, puis l'état « Vu » du panneau frappe. La phrase se pose sous l'état du panneau « Ton suivi » (zones.js, `data-phrase-bloc` et `data-phrase-apres`), près du geste, au lieu de sous le titre.
2. Compteurs qui changent (site.js, `kinzoCompte`) : « 4 / 5 vus » d'une liste, « 7 / 62 épisodes vus », pastille et progression de la saison, chiffre d'un défi, compteurs des zones relues (zones.js, depuis la valeur affichée avant ; depuis 0 pour un compteur qui apparaît) comptent jusqu'à leur nouvelle valeur (350 à 900 ms, freinage). La copie qui compte est posée par-dessus le vrai texte (attribut `data-compte-vu`, texte de remplacement vide : jamais lue, aucun décalage) ; le vrai texte reste juste pour les scripts et les lecteurs d'écran. Compteur hors de l'écran (coche plus bas dans la liste) : il garde l'ancienne valeur et compte à son arrivée. Mouvement réduit : rien.
3. Haut de l'accueil : le faisceau du projecteur traverse l'image une fois au chargement (heros.css), sous le voile : il éclaire l'image (fondu en « screen », clair et chaud), jamais le texte, qui garde son contraste (mesuré). Keyframes partagées avec les fiches (`entree-faisceau`, site.css).
4. Transition vers une fiche (Chromium) : seule l'image de la fiche, voile compris (voile déplacé dans le cadre de l'image), est l'élément partagé avec l'affiche ; texte, fil d'Ariane et panneau ont leur nom et arrivent par-dessus une fois l'image presque en place. Le cadre part lentement : l'affiche devient l'image tant qu'elle est petite (ni floue ni recadrée longtemps), puis l'image nette grandit. Avant : toute la scène, texte compris, était rétrécie dans le cadre de l'affiche (titre minuscule, image recadrée au centre). Barres du bas (onglets, prochain épisode) nommées et au-dessus de tout pendant la transition. Phrase du geste : voir le point 1 (elle ne pousse plus la méta).
5. Barres du bas (téléphone, compte connecté) : elles sont dans le flux (la page défile dans `.defile`, au-dessus d'elles), rien ne passe dessous (mesuré sur 14 pages, Chromium et Firefox) ; mais le haut des fiches était calé sur toute la hauteur de l'écran, barres comprises, et le résumé tombait sous elles au premier affichage. La place des barres est réservée (`--barres-h`, site.css : onglets, plus la barre du prochain épisode) : l'image du haut de fiche prend 60 % de la hauteur visible au-dessus d'elles, le texte remonte d'autant (Breaking Bad à 390 px : le résumé visible au premier affichage).

6. Pellicule de l'accueil (décision du 2026-12-08) : centrée sous le menu du compte (0,375 rem plus à droite), plus de photogramme noir au milieu. Elle court sur toute la hauteur de l'accueil, jusqu'au filet du pied de page sans y entrer : décor latéral de main (heros.css, `main::after`), à la même place, dans une marge réservée à droite du contenu (4,375 rem dès 48 rem de large) ; sur téléphone, fine, dans la gouttière droite. Jamais sur un contenu, immobile (rien à couper en mouvement réduit), le haut plein cadre passe au-dessus.
   Retour de l'humain (« la pellicule est trop visible », « gros problème de lisibilité » sur les boutons et « 1 sur 5 ») : bande en filigrane (filets à 18 % du texte de la scène au lieu de 42 %, perforations à 24 % au lieu de 58 %, plus de voile, perforations réduites de 0,5 × 0,75 rem à 0,375 × 0,5 rem, `perforations-fines-v.svg` et `-h.svg`) ; sous le haut, 9 % du texte au lieu de 30 % (1,2:1 sur le fond dans les deux thèmes, au lieu de 2,5:1 et 1,9:1). Commandes regroupées dans une pastille sombre à elles (verre dépoli à 84 %, 94 % sans flou), contour clair et ombre : elles ne touchent plus l'image. Mesuré sur les 5 diapositives réelles et sur des images d'essai blanche, noire et bruitée (voile retiré), visiteur et membre, 390 et 1280 px, deux thèmes : « 1 sur 5 » 12,4:1 au moins (10,1:1 sur les essais ; avant : 2,0:1 aux coins du fond du numéro), icônes 7,8:1 (6,0:1), contour des boutons 7,8:1 dedans et 8,2:1 dehors (6,0:1 ; avant : 1,7:1 dehors, sur l'image).
7. Retour arrière depuis « À voir ensuite » : l'affiche de la carte n'était posée qu'à l'approche (Affiches::differee), absente quand la page revenait : aucune image ne rejoignait sa carte. theme.js la pose tout de suite pour la transition ; l'image de la fiche rapetisse vers sa carte comme ailleurs, et reste nette jusqu'au bout (type « rapetisse »).

Relecture indépendante (une passe, vidéos avant et après) : points 1 à 5 corrigés, aucun P0. Corrigé ensuite : la phrase « vue en entier » s'affichait d'abord en bas du panneau puis sautait sous l'état (posée tout de suite sous l'état, suivi.js) ; le fondu des zones relues superposait l'ancien et le nouveau panneau, illisibles (l'ancien part en 90 ms avant que le nouveau n'arrive) ; faisceau de l'accueil trop discret (renforcé, contraste remesuré). Restés : la valeur d'un compteur qui avance d'un seul cran passe sans compter (un cran) ; en-tête transparent sur le titre de la fiche pendant 0,2 s quand on défile vite (déjà là avant) ; encart « Sorties de la semaine » visible sous l'en-tête pendant la transition vers une fiche (déjà là avant).

### Poids regagné

Les ajouts du lot (moins de 1 Ko compressé sur la fiche série et /defis/) sont regagnés dans les copies allégées (App\Core\Allegement) : feuilles sans les blancs sans effet (autour de { } ; , et après :) ni le dernier point-virgule d'un bloc ; scripts sans les espaces autour de { } ( ) , ; : = (fins de ligne gardées). Vérifié : mêmes règles lues par Chromium et Firefox pour les 31 feuilles, scripts identiques aux espaces près et sans erreur de syntaxe. Gain sur toutes les pages : 3,1 Ko compressés sur l'ensemble des feuilles, 1,4 Ko sur l'ensemble des scripts. Bilan des feuilles et scripts servis (gzip 9), avant le lot (e229290) puis après lui (chantiers voisins du même jour compris) : fiche série -0,1 Ko, /defis/ -0,5 Ko, accueil +0,2 Ko (pellicule et faisceau).

Place des barres du bas (signalé après le lot) : la barre du prochain épisode arrive en fin de page ; déduite par `:has()`, sa place n'était réservée qu'à son arrivée et le haut de la fiche pouvait remonter (décalage intermittent de 0,01 à 0,025 sur téléphone). Le gabarit pose la classe `avec-prochain` sur body dès le premier octet (layout.php) : CLS 0 sur 16 chargements de fiches à 390 px (4G lente, processeur ×4).

### Mesures du lot 2 (banc, 2026-12-08)

- Images par seconde, processeur ×4 : entrées de l'accueil (faisceau compris), des fiches, des stats, du profil à 59 à 60 i/s, 390 et 1280 px.
- Décalage (CLS) : 0 sur les 9 pages mesurées, 390 et 1280 px.
- Contraste du texte sur le faisceau de l'accueil et sur l'éclat de la médaille (rendu figé à 4 à 6 instants, deux thèmes, 390 et 1280 px) : au-dessus du seuil partout, au plus 0,4 point sous l'état d'avant ; les seuls textes sous le seuil le sont autant avant (boîtes qui contiennent une image ou une pastille, artefact de la mesure).
- axe-core : aucune violation sérieuse ni critique (10 pages, 390 et 1280 px, deux thèmes).
- Firefox : aucune erreur, aucun texte resté transparent ; pas de transition entre pages (attendu).

### Limites

- Retour arrière d'une fiche vers l'accueil : la page revient à sa position de défilement après le début de la transition, l'affiche n'y est pas encore à l'écran : fondu seul, pas d'affiche qui rapetisse.
- Compteur hors de l'écran remplacé par une zone relue avant d'y arriver : il compte depuis la valeur affichée, une fois arrivé.
