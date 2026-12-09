Pages : fiches film `/film/:id/`, série `/serie/:id/`, anime `/anime/:id/`, saison `/serie/:id/saison/:n/`  ·  public : spectateur connecté, visiteur sans compte (fiches ouvertes en noindex, décision du 2026-12-05)
Maquettes d'origine, toujours valables pour le contenu : `film-fiche.md`, `serie-fiche.md`, `anime-fiche.md`, `serie-fiche-saison-fiche.md`. Ce fichier ne décrit que la refonte de ce qui vient sous le haut de fiche.

## Refonte 2026-12-06

Demande : « il y a eu peu de modernisation du site », vraie refonte moderne de chaque page, faite à la main en HTML, CSS et JavaScript natifs. Le socle commun (`modernisation.md` : transitions entre pages, préchargement, images en fondu, états des boutons, entrées au défilement, volets animés) et le haut de fiche plein cadre (`partials/oeuvres/une.php`, son panneau « Ton suivi ») restent au socle : la refonte s'appuie dessus sans changer leur structure.
Références à dépasser : Apple TV (rangées de distribution en portraits ronds, rangées de titres liés avec flèches dans l'en-tête de section), Netflix (liste des épisodes avec sélecteur de saison dans l'en-tête, numéro en grand), Letterboxd (notes et avis des amis, journal des visionnages), Trakt (progression par saison, « reste 3 h 20 »), Serializd (saisons en pastilles avec leur progression, épisode suivant marqué dans la liste). On en retient : un en-tête de section qui porte ses commandes (flèches, sélecteur), la progression par saison sur la pastille même, l'épisode suivant marqué « À suivre » dans la liste, les portraits ronds. On évite : la rangée qui défile seule, les flèches posées sur les images (cachent le contenu, ratées au doigt), le tableau de bord en tuiles de même poids, la note TMDB en grand chiffre isolé.
Action principale (inchangée) : film, cocher Vu ; série et anime, cocher l'épisode suivant ; sans recharger, avec repli sans JavaScript.

### Ordre des sections, sous le haut de fiche

Les fonds alternent (fond de page, bande de surface) pour qu'on voie où une section commence ; jamais plus de deux sections de suite au même fond.

| Film | Série, anime | Saison |
|------|--------------|--------|
| Haut de fiche (socle) et « Ton suivi » | Haut de fiche (socle) et « Ton suivi » | Haut de saison (refait ici) |
| Mes visionnages (deux fois ou plus) | Épisodes (point focal sous le haut) | Épisodes |
| Notes et avis (compte) | Notes et avis (compte) | Notes et avis sur la saison (compte) |
| Distribution et équipe (bande) | Distribution et équipe (bande) | Autres saisons (pastilles et voisines) |
| Bande-annonce et À propos | Bande-annonce et À propos | |
| À voir ensuite : saga, puis onglets « Si tu as aimé » et « Dans le même esprit » (bande) | À voir ensuite (bande) | |
| Images | Images | |

### 1. En-tête de section (nouveau bloc commun)

Titre de section en Oswald, à gauche ; à côté, en petit, le nombre (« 52 personnes », « 13 images ») ; à droite, les commandes de la section : flèches « Précédents » et « Suivants » d'une rangée, ou sélecteur de saison. Sur téléphone, les flèches restent sur la ligne du titre (le doigt fait défiler, les flèches servent au clavier et à la souris).

### 2. Rangées qui défilent (distribution, titres liés, images)

- Défilement au doigt, à la molette horizontale, au clavier (la rangée sans lien prend le focus), aimanté au début d'une carte. Jamais de défilement automatique.
- Avec JavaScript (nouveau `public/assets/js/fiche.js`, chargé sur les fiches seulement) : deux boutons ronds dans l'en-tête de section, nommés « Précédents » et « Suivants » avec le nom de la rangée, qui avancent d'une largeur visible ; grisés (`aria-disabled`) au bout, jamais retirés (le focus ne se perd pas) ; masqués si la rangée tient en entier. Défilement doux coupé en mouvement réduit.
- Bord de la rangée fondu (masque en dégradé) seulement du côté où il reste du contenu, pour dire qu'il y a une suite.
- Sans JavaScript : la rangée défile au doigt et à la barre, boutons absents (attribut `hidden`).
- Une ou deux cartes : plus de rangée, cartes mises en avant sur la ligne (règle « listes à un ou deux éléments »).

### 3. Épisodes (série, anime, saison)

- En-tête : « Épisodes », et à droite le choix de la saison :
  - jusqu'à 7 saisons (épisodes spéciaux compris) : pastilles en liens réels vers la page de chaque saison, la saison affichée marquée (`aria-current` : contour et fond neutres, comme le statut choisi), avec sous le nom la progression du membre sur les épisodes déjà diffusés (« 4 / 10 », comme le haut de fiche) et une barre fine ; saison finie : coche verte ; sur téléphone, grille de deux colonnes (toutes visibles) ;
  - au-delà : un sélecteur repliable (`details`) « Saison 2 · 9 saisons » qui ouvre une grille des mêmes pastilles ; sans JavaScript, il s'ouvre et se ferme seul.
- Résumé de la saison affichée, sur une ligne : « Saison 2 · 10 épisodes · 2012 », puis pour un membre « 4 / 10 vus · reste 3 h 12 » et la barre de progression ; ces chiffres se mettent à jour après une coche sans rechargement (suivi.js).
- Liste : une ligne par épisode, en carte basse. Coche ronde à gauche (premier élément de la ligne, ordre du clavier inchangé), numéro sur la miniature (« EP.05 », lu « Épisode 5 » dans le titre), titre toujours visible (choix du 2026-12-09) ; épisode jamais vu : miniature floutée avec la pastille « Afficher » (œil) au centre, « Résumé caché » sous le titre, un clic révèle image et résumé puis « Masquer » devient un petit bouton (œil barré) dans un coin de la miniature ; réglage « Cacher les spoilers des épisodes pas vus » (coché au départ, panneau d'affichage et Réglages > Préférences) : décoché, tout est montré directement, durée et date à droite (sous le titre sur téléphone). Épisode suivant (compte seulement) : fond teinté, contour ambre et étiquette « À suivre » ; elle passe à l'épisode suivant après une coche (classe posée par suivi.js). Épisode vu : coche verte, numéro atténué, « vu le 3 déc. ». Épisode pas encore diffusé : étiquette « À venir » et date.
- Micro-interactions : la coche qui se remplit grossit brièvement (ressort, 150 ms), la ligne se teinte en fondu ; rien en mouvement réduit.
- Saison longue (plus de 12 épisodes) sur la fiche : 10 épisodes autour de l'épisode suivant, puis « Voir les 25 épisodes » (inchangé).
- Pied : « Tout cocher la saison 2 » (bouton secondaire, confirmation) et « Page de la saison 2 ».
- États : TMDB injoignable, phrase dans la page ; saison sans épisode annoncé, phrase ; visiteur, coches en liens vers la création de compte, aucun chiffre de progression.

### 4. Distribution et équipe

- Portraits ronds (photo copiée par Kinzo, cadrée sur le visage), nom en gras, rôle en dessous ; sans photo, initiales dans le rond. Rangée qui défile (point 2).
- À droite sur grand écran (dessous sur téléphone), « Équipe » : réalisation ou création, scénario, musique, en liste courte (rôle en petit, noms en gras), tirés des informations de TMDB ; masquée sans donnée.
- « Voir toute la distribution (52) » en volet, liste sur plusieurs colonnes (inchangé).
- Masquée sans distribution.

### 5. Bande-annonce et À propos

- Bande-annonce : grande vignette 16:9 (image de l'œuvre, jamais une image de YouTube), bouton lecture ambre, lien qui ouvre YouTube dans un nouvel onglet avec la phrase de sortie (décision du 2026-12-05, inchangée). Masquée sans vidéo.
- À propos : faits en tuiles sur deux ou trois colonnes (libellé en petit, valeur en gras), sans cadre lourd : titre original, pays, langue, date, durée, diffusion, épisodes, budget, recettes, classification, saga, production ou studio, chaînes. Sans bande-annonce, les tuiles prennent toute la largeur.

### 6. À voir ensuite

- Saga (films) : les autres films de la saga (TMDB ne renvoie pas le film de la fiche), dans l'ordre de sortie, en rangée ; un ou deux films : cartes mises en avant.
- « Si tu as aimé » et « Dans le même esprit » : avec JavaScript, deux onglets (motif APG Tabs : flèches du clavier, un seul panneau visible) ; sans JavaScript, les deux rangées l'une sous l'autre avec leur titre. Une seule des deux : sa rangée seule, sans onglets.
- Masquée sans titre lié.

### 7. Images

- Rangée de grandes images 16:9 et d'affiches, posées à l'approche, chaque image en lien vers sa grande version (nom accessible « Image 3 de Inception, en grand »). Visible directement (plus de volet « Voir les images »), rangée qui défile (point 2). Masquée sans image.

### 8. Mes visionnages (film, compte)

- Seulement à partir de deux visionnages : le panneau « Ton suivi » dit déjà « Vu, dernière fois le … » pour un seul. Frise horizontale : un point par visionnage, rang (« 1re fois ») et date, le plus récent à droite et marqué.

### 9. Ton suivi (panneau du haut de fiche, socle)

- Structure du panneau inchangée. Deux contrôles refaits dans `partials/suivi/` :
  - Statut : pastilles (« À voir », « En cours », « Vu », « En pause », « Abandonné ») au lieu de la liste et du bouton « OK » ; « Vu » seulement quand c'est le statut actuel (recette du 2026-12-09 : le grand bouton « Vu » ou « Tout cocher la série » le font déjà) ; un clic, vrai bouton d'envoi (marche sans JavaScript), statut actuel marqué (`aria-pressed`, contour et fond neutres : l'ambre reste au bouton Vu) ; légende « Ranger dans ta liste » tant que le titre n'y est pas (c'est l'action « Ajouter »).
  - Note : étoiles à demi-points (même composant que la note d'une saison) et bouton « Noter », au lieu de la liste déroulante ; aucun envoi au simple choix (WCAG 3.2.2).

### 10. Haut de saison

- Même scène que la fiche (fond de la série). Affiche de la saison en vignette, lien vers la série au-dessus du titre, titre « Saison 3 », méta, progression du membre (mise à jour après une coche), invitation pour le visiteur, résumé (replié sur téléphone).
- Autres saisons, en bas de page : les pastilles de saison (point 3) et les cartes « Précédente » et « Suivante ».

### Titre pauvre en données (ex. série 344862, sans affiche, sans résumé)

Chaque section sans donnée disparaît : pas d'affiche, pas de fond (scène unie du socle), pas de résumé, une seule personne (carte mise en avant au lieu d'une rangée), À propos réduit à ses faits connus. Rien n'est inventé.

### Mouvement

Socle : entrées au défilement (`data-apparition` sur les en-têtes de section), volets animés. Ici : coche qui se remplit, flèches des rangées qui glissent d'un cran au survol, cartes soulevées (socle), défilement doux des rangées. Tout coupé en mouvement réduit.

### Poids

Règle des 100 Ko par page hors affiches (mesurée à froid, gzip, polices comprises) : la recherche sort dans sa propre feuille (`recherche.css`), le visiteur ne charge plus `suivi.css` (les trois règles de la case utiles passent dans `oeuvres.css`), commentaires narratifs retirés de `oeuvres.css`, deux tailles d'image au lieu de trois dans les rangées. Le reste du dépassement est au socle (voir le compte rendu).

### Besoins du socle (non faits ici)

Écrits dans le compte rendu : le haut de fiche (`partials/oeuvres/une.php`) et la barre « Prochain épisode » ne changent pas ; ce qu'il faudrait y changer est noté pour l'agent du socle.

## Mise à jour après une action

Défaut signalé le 2026-12-06 : « sur la fiche d'un film, j'ai cliqué sur Vu, la fiche n'est pas mise à jour […] pour avoir la notation ; j'ai dû actualiser ». Après une coche sans rechargement, seuls le bouton et quelques textes changeaient ; la note, « Ton avis », le top 10, le statut, le journal et les progressions restaient dans l'ancien état. Règle appliquée : la vue reflète tout le nouvel état après une action, sans rafraîchissement parasite (rule `web-code`).

### Méthode

- Un bloc qui dépend de l'état du membre est une zone : `data-zone="nom"`, nom unique dans la page. Après l'action, `public/assets/js/zones.js` relit la page au serveur (même adresse, GET, `credentials: same-origin`, sans cache), l'analyse sans exécuter de script (`DOMParser`, page du même site, scripts retirés, aucun `innerHTML`) et remplace chaque zone par la sienne, dans une transition de vue (fondu du socle) quand le navigateur la connaît et que le mouvement n'est pas réduit. Une zone absente de la page relue disparaît ; une zone apparue (journal, barre du prochain épisode) se pose à côté de son voisin.
- Gardés pendant le remplacement : le bouton utilisé reste à la même hauteur à l'écran (défilement corrigé, sauf quand le panneau « Ton suivi » grandit vers le haut sur grand écran : voir plus bas), le focus revient sur l'élément équivalent (même formulaire, même bouton), sinon sur la phrase du geste ; « Annuler » et la phrase restent après le bouton ; les volets ouverts restent ouverts, une saisie en cours (avis) n'est pas perdue, les images déjà chargées ne clignotent pas. La phrase est lue par la zone `role="status"` du gabarit.
- Zone `data-zone-json` (accueil, Ma liste) : le JSON de la coche suffit (carte, chiffres de la semaine) ; la page n'est relue que s'il ne suffit pas (série finie, bilan de la semaine qui apparaît, statut changé). Aucune double requête pour l'épisode coché sur l'accueil.
- Les formulaires des avis (écrire, supprimer, j'aime, répondre, note d'une saison) et « Ajouter à mon top » partent aussi sans rechargement : leur POST suit la redirection du serveur et la page obtenue fournit les zones (une seule requête) ; le message du serveur ou le champ en erreur reçoit le focus. « Annuler » aussi, sur une page à zones.
- Repli : requête en échec ou autre page à l'arrivée, envoi classique (rechargement), comme avant. Sans JavaScript, rien ne change : POST puis redirection, la page affiche l'état et « Annuler » à côté du bouton.

### Inventaire des actions sans rechargement

| Page | Action | Ce qui doit changer dans la page | Comment |
|------|--------|----------------------------------|---------|
| Fiche film | Vu, Revu (« Tu l'as revu ? ») | Ton suivi : état « Vu, dernière fois le … », bouton « Revu », phrase « Tu l'as revu ? », pastille Vu, note en étoiles (le titre entre dans la liste) ; Mes visionnages (apparaît à deux) ; Notes et avis : « Ta note », « Écrire ton avis », Ton top 10 | zones `haut`, `visionnages`, `avis` |
| Fiche film, série, anime | Statut (pastilles) | pastille pressée, légende, état écrit, note, bloc des avis (titre ajouté ou retiré de la liste) | zones `haut`, `avis` |
| Fiche film, série, anime | Noter (étoiles) | étoiles cochées, « Noté 4 sur 5. », « Ta note » du bloc des avis | zones `haut`, `avis` (phrase gardée par le serveur) |
| Fiche série, anime | Vu de l'épisode suivant (panneau, barre du bas), case d'un épisode | compteur « 12 / 26 épisodes vus » du haut (apparaît au premier), état, pastille En cours, note, épisode suivant du panneau et de la barre, ligne de l'épisode (vu, titre montré, « vu le »), « À suivre », progression et pastille de la saison, bloc des avis (spoilers) | zones `haut`, `episodes`, `prochain`, `avis` ; textes du JSON tout de suite |
| Fiche série, anime | Tout cocher la saison, Tout cocher la série, Je la revois | tout ce qui précède ; la fiche ouvre la saison de l'épisode suivant ; barre du bas retirée quand la série est finie | mêmes zones |
| Saison | Case d'un épisode, Tout cocher la saison | progression du haut, épisodes, pastilles, bloc des avis | zones `progression`, `episodes`, `avis` |
| Fiche, saison | Avis : écrire, modifier, supprimer, j'aime, répondre, note de saison ; Ajouter à mon top | bloc des avis (message, carte, réactions, places du top) | zone `avis`, envoi suivi de la redirection |
| Fiche, saison, accueil, Ma liste | Annuler | retour à l'état d'avant, « Annulé. » à la place du geste | zones de la page |
| Accueil | Vu sur une carte « À cocher » | épisode suivant, progression et temps restant de la carte, chiffres « Tes 7 derniers jours » ; série finie : la carte quitte « À cocher » | JSON (`data-suivi-champ`, `data-suivi-semaine`) ; zones `a-cocher`, `semaine` relues seulement si besoin |
| Ma liste | Vu de l'épisode suivant | code de l'épisode suivant ; série finie : elle quitte « En cours », nombres des onglets | JSON ; zone `liste` relue seulement si besoin |
| Listes par genre | Coche d'un titre | affiche « Vu », progression, paliers, nombres des filtres | JSON et listes.js (inchangé) |
| Recherche | Vu (film), Ajouter | état du titre ; « Ajouter » retiré (le titre est dans la liste), focus sur la phrase | JSON (`data-suivi-si-absent`) |
| Top 10 (`/@pseudo/top/`) | Monter, Descendre, glisser | ordre et rangs | top.js (inchangé) |
| Amis | Demander, accepter, refuser, retirer, bloquer | zone `[data-amis]` relue | amis.js (déjà fait ainsi) |
| Accueil (haut « Pour toi »), Bienvenue, Ce soir, Calendrier, Réglages, Import | Ajouter, Vu, formulaires | page suivante ou rechargée | envoi classique voulu (pas d'action sans rechargement) |

### Poids

`zones.js` : 3,3 Ko compressé (9,5 Ko après allègement), au-delà des 2 Ko : il porte le focus, la hauteur à l'écran, les volets, la saisie en cours, les images gardées, les zones apparues et l'envoi des avis ; chargé seulement sur les fiches, la saison, l'accueil connecté et Ma liste, jamais pour un visiteur.

### Besoin du socle

Sur grand écran, le panneau « Ton suivi » est posé en bas de la scène (`align-content: end`, oeuvres.css) : quand la note apparaît après le premier Vu, il grandit vers le haut et le bouton Vu monte d'environ 280 px ; le défilement le compense tant que la page n'est pas tout en haut. Un panneau ancré en haut, ou une place réservée à la note, supprimerait ce saut. Depuis le 2026-12-08, la note est dans la carte « Ta note et ton avis », sous le haut de fiche : le panneau ne grandit plus que de la ligne « Vu avec ».
