Référence du récap annuel : Movix Wrapped (https://movix.ninja/wrapped)  ·  observée le 2026-12-08  ·  idées et mécanique d'interface seulement : aucun code, texte, image, couleur ni police repris (licence CC BY-NC 4.0 du code de Movix, incompatible avec la GPL de Kinzo ; engagement « aucun traceur »).

## Ce qui a pu être vu

- https://movix.ninja/wrapped, https://movix.ninja/wrapped/2026 et l'ancienne adresse https://movix.paris/wrapped (redirigée vers movix.ninja) ouverts dans Chromium à 390 × 844 et à 1280 × 800, sans compte : les trois montrent le même écran, « MOVIX WRAPPED », « Log in to an account », « Movix Wrapped works with the data linked to your account. Log in or create an account to use it. », un bouton « Log in », un lien « Create account ». Aucun bouton « Commencer », aucun écran du récap : la séquence n'est visible qu'avec un compte.
- Aucun compte ouvert, aucune donnée saisie, aucun code source téléchargé (consigne). Une recherche publique (« Movix Wrapped 2026 ») ne donne ni vidéo ni description de la séquence.
- Seul indice technique affiché par le site : son pied de page cite Framer Motion parmi ses outils (animations à ressort, entrées et sorties d'écrans, éléments qui passent d'une place à l'autre).
- Captures : scratchpad de la session, `recap-movix/ref/` (sonde-390.png, sonde-1280.png). Jamais dans le dépôt.

Conséquence : les durées, transitions, animations, couleurs et contrôles de Movix Wrapped ne sont **pas observés**. Le récap de Kinzo est repris d'après les mécaniques connues du genre (Spotify Wrapped, stories d'Instagram), décrites ci-dessous, et d'après le retour de l'humain (« full animé », « aucune différence avec le récap »).

À fournir : un enregistrement d'écran de la séquence de Movix Wrapped après « Commencer » (téléphone, de bout en bout), par l'humain, depuis son compte, pour une comparaison écran par écran.

## Mécanique du genre (Spotify Wrapped, stories), retenue pour Kinzo

1. Entrée : un écran de départ avec un seul bouton (« Commencer ») ; le récap passe alors en plein écran, sans l'en-tête du site, et part tout seul.
2. Enchaînement : une suite d'écrans plein cadre, une barre de progression par écran en haut, toucher à gauche ou à droite, appui tenu pour une pause, une croix pour sortir.
3. Transitions entre écrans : de vraies coupes de montage (volet, cercle qui s'ouvre, rideau), l'écran d'avant qui recule dessous ; jamais un simple fondu de 300 ms.
4. Temps de chaque écran : une amorce d'abord (une phrase ou un titre seul, en grand, au centre), puis le chiffre qui jaillit et compte, puis la phrase qui arrive mot à mot ; le texte se lit seul, sans action.
5. Ambiance : tant que l'écran est affiché, quelque chose bouge lentement (fond, image qui recule, affiches qui dérivent) ; l'écran n'est jamais figé pendant ses 8 à 10 secondes.
6. Typographie énorme : un chiffre ou un mot sur toute la largeur.
7. Couleur : chaque écran a son aplat, jamais celui du voisin.
8. Fin : une carte de synthèse et le partage de son image.
9. Son : souvent une musique chez Spotify. Kinzo n'en met pas sans décision écrite de l'humain (poids, lecture automatique de son interdite par le kit).

## Écart du récap de Kinzo (commit 787f0d8) avec ce niveau

Mesuré sur le banc (compte kouzia, `/stats/recap/2026/`, 390 × 844, vidéo et captures toutes les 250 ms : `recap-movix/avant-390/`).

- Pas d'entrée : la lecture part au chargement, dans la page, sous l'en-tête et le fil d'Ariane ; jamais en plein écran.
- Sur ordinateur, la souris posée sur l'écran met la lecture en pause : avec la souris sur la scène, rien ne défile (cause probable du « aucune différence »).
- Transitions : un glissement de 1,5 rem et un fondu de 300 ms ; d'un écran à l'autre, la coupe est sèche.
- Mise en scène : tout arrive en 0,3 à 0,9 s, puis l'écran reste figé 6 à 9 s (planche `avant-390-a.png` : 4 à 6 vignettes identiques par écran).
- Pas d'amorce : titre, chiffre et phrase arrivent ensemble.
- Pas d'ambiance : seule l'image de l'ouverture recule doucement.
- Typographie déjà grande, couleurs alternées, partage de l'image, Pause et mouvement réduit : déjà au niveau, gardés.

## Ce que Kinzo fait depuis la reprise du 2026-12-08

Idée de chaque mécanique, recodée à la main dans l'univers « salle de ciné » (couleurs Salle, ambre et rouge fauteuil, Oswald et Source Sans 3, perforations de pellicule) : voir `docs/maquettes/recap.md`, « Mouvement ».

- Commencer, plein écran, croix et Échap pour sortir ; la souris ne met plus en pause.
- Rideau rouge fauteuil qui s'ouvre au départ et un écran sur quatre ; sinon volet et iris (cercle parti du point touché) en alternance ; l'écran d'avant recule dessous.
- Amorce : le titre de l'écran arrive seul, en grand, au centre, puis rejoint sa place ; le chiffre jaillit avec un rebond et compte ; les noms arrivent lettre à lettre ; la phrase mot à mot.
- Typographie : le grand chiffre prend la largeur de l'écran (mesuré à chaque écran).
- Ambiance pendant la lecture, linéaire jusqu'à la fin de l'écran : faisceau de projecteur (cône plat translucide) qui balaie l'écran, grand chiffre qui grossit doucement, image de fond et portrait qui reculent ou approchent, mur d'affiches qui monte, bande d'affiches qui file ; tout se fige à la pause.
- Entrées propres à chaque composition : affiches qui volent en place, éventail qui se déplie, affiche qui pivote et macaron de la note qui tombe comme un tampon, chemin Paris-Huelgoat qui se trace, avatars qui se rejoignent, tombes qui sortent de terre, affiches de la pile qui tombent.
