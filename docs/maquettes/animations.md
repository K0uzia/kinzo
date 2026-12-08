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
- Relecture indépendante (une passe, vidéos avant et après) : haut de fiche, stats, profil au niveau du récap ; haut de l'accueil, transitions, badge, liste complétée « presque » ; série terminée la plus discrète (phrase et état « Vu », rayons tenus faibles par la règle de contraste). Corrigé ensuite : frappe réservée à la médaille (la carte entière devenait illisible), état « Vu » salué, entrée non rejouée au retour arrière. Restent ouverts : chiffres « 5 / 5 » et « 8 / 8 » qui ne comptent pas au changement, faisceau absent du haut de l'accueil, image intermédiaire de l'affiche qui grandit vers la fiche (déjà là avant), phrase du geste insérée sous le titre qui pousse la méta pendant le fondu de la zone relue (déjà là avant).
