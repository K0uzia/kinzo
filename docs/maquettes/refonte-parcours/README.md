# Refonte des parcours, de la navigation et du profil : proposition (2026-12-08)

Demande : « revoir tout l'userflow et l'UX […] des accès aux pages illogiques, compliqués, cachés, mal indiqués […] revoir toute la page de profil », puis « revoir le footer aussi, car avec la liste des pages il est très haut ». Ceci est une **proposition** : rien n'est intégré. La structure des pages a été validée (validation 2) ; ce qui la change attend ton accord.

Détail : `audit.md` (mesures, inventaire des menus et des pages), `parcours.md` (avant, après), et une maquette en texte par zone qui change : `navigation.md`, `pied-de-page.md`, `accueil.md`, `@pseudo.md`, `@pseudo-sous-pages.md`, `decouvrir.md`, `liste-calendrier.md`, `fiches.md`.

## Ce qui ne va pas (mesuré dans un navigateur, 390, 800, 1280 px)

1. **Ton profil est caché** : absent de l'en-tête sur ordinateur, l'avatar « Mon compte » mène aux Réglages ; 3 clics par un détour, 4 pour tes favoris et ton top 10. Le menu du compte prévu dans les wireframes validés n'a pas été fait.
2. **Trop d'entrées, aucun ordre** : 9 dans l'en-tête (5 prévues), 14 à plat dans le volet « Menu », 16 dans le pied de page. « Ma liste », « Mes listes », « Listes », « Incontournables », « Explorer » se confondent.
3. **Tablette sans navigation** : à 800 px, ni menu ni barre du bas ; tout est à 2 clics.
4. **Pied de page trop haut** : 1 160 px sur téléphone (1,37 écran) et 666 px sur ordinateur pour un membre, jusqu'à 41 % d'une page courte, à cause de la liste de 16 pages.
5. **L'action n° 1 n'est pas à l'écran** : le premier « Vu » de l'accueil est à 1,2 à 1,4 écran.
6. **Profil** : 6 écrans sur ordinateur, 8,7 sur téléphone ; le bandeau remplit tout le premier écran du téléphone ; « Mes stats » 3 fois, « Comparer » 2 fois ; l'onglet Mes stats sort du profil ; ce que regarde ton ami en ce moment n'y est pas.
7. **Inscription depuis une fiche** : le « Vu » demandé est perdu, Bienvenue est sautée. Fil d'Ariane des fiches toujours « Ma liste », même pour un titre absent de ta liste.

## Ce que je propose

- **Quatre espaces** : Mon suivi, Découvrir, Amis, Moi. En-tête de 5 entrées (Accueil, Ma liste, Ce soir, Découvrir, Amis) ; barre du bas sur téléphone et tablette (Accueil, Ma liste, Découvrir, Amis, Moi) ; menu du compte sur l'avatar (Mon profil, Mes stats, Mes listes, Mes favoris, Importer, Appli et notifications, Réglages, Se déconnecter). Sous-onglets : Découvrir (Incontournables, Listes des membres, Défis), Ma liste (Ma liste, Calendrier), Moi (onglets du profil). Le volet « Menu » disparaît.
- **Profil** : haut compact (onglets dans le premier écran), puis « En ce moment », top 10, « Vous deux » chez un ami, avis, listes, badges ; stats détaillées et favoris en onglets. 3 écrans au plus sur ordinateur.
- **Pied de page** : sans la liste des pages ; Kinzo, Légal (en ligne), TMDB et sa phrase, crédit Kouzia. Cible 240 px sur ordinateur, 520 px sur téléphone, 7 liens.
- **Accueil** : la ligne « Reprendre » avec son bouton « Vu » dans le haut plein cadre, l'image reste en grand.

## Ordre de travail

**Petits changements (sans toucher à la structure validée)**, dans cet ordre :
1. Menu du compte sur l'avatar (prévu par les wireframes validés), avec « Se déconnecter ».
2. Pied de page court (`pied-de-page.md`).
3. Barre du bas visible dès que le menu de l'en-tête ne tient plus (fin du trou à 800 px) ; « Moi » à la place de « Recherche ».
4. Fils d'Ariane justes (fiches, liste d'un ami, calendrier).
5. Profil sans doublons (un seul lien vers les stats, « Modifier mon profil » vers la section Profil, voix « Ton » partout) ; Mes stats et Mes favoris avec la tête et les onglets du profil.

**Gros changements (validation 2 à rouvrir pour ces pages)** :
6. En-tête à 5 entrées et sous-onglets Découvrir et Ma liste.
7. Profil refait (`@pseudo.md`).
8. « Vu » dans le haut de l'accueil ; premiers pas du nouveau membre.
9. Geste gardé après l'inscription.
10. Page des favoris d'un profil.

Chaque étape : maquette validée, intégration, contrôles (`make verify`, poids, 320 px et texte à 200 %, parcours sans JavaScript), nouvelle mesure des clics.

## Ce que ça change à l'arborescence de `projet.md`

- Petits changements : rien (aucune adresse ne change).
- Gros changements : page « Explorer » renommée « Listes des membres » (adresse `/explorer/` gardée) ; si F est accepté, ligne « Favoris d'un profil » `/@pseudo/favoris/` (selon visibilité, noindex), « Mes favoris » `/favoris/` en 301 vers elle. « Découvrir » est un groupe du menu, pas une page.
- Décisions à inscrire une fois tranchées (une ligne par question ci-dessous).

## Questions à trancher

- **A.** En-tête de 5 entrées (Accueil, Ma liste, Ce soir, Découvrir, Amis) au lieu de 9 ? Calendrier, Stats, Incontournables, Explorer, Défis passent d'1 à 2 clics sur ordinateur.
- **B.** Une autre session ajoute « Défis » à l'en-tête en ce moment : le garder là, ou le ranger sous Découvrir comme proposé ?
- **C.** Bouton « Vu » de l'épisode suivant dans le haut de l'accueil (l'image reste en grand) : ça revient sur « la carte Reprendre reste juste dessous » du 2026-12-07.
- **D.** Barre du bas sans « Recherche » (la loupe reste en haut et dans Découvrir) mais avec « Moi » ?
- **E.** Pied de page sans colonne de pages : la règle de mise en page cite « pages » parmi les colonnes habituelles ; je propose de l'écarter puisque la navigation couvre tout.
- **F.** Créer `/@pseudo/favoris/` (favoris d'un ami consultables, `/favoris/` redirigé) ?
- **G.** Montrer aux amis tes séries en cours (« En ce moment » du profil) : donnée jamais montrée jusqu'ici, sous la même visibilité que le profil.
- **H.** Appliquer le « Vu », « Ajouter » ou « Noter » demandé par un visiteur une fois son compte confirmé ?
- **I.** Renommer « Explorer » en « Listes des membres » ?

Limites : recherche et fiches non mises en cache hors service sur le banc (TMDB injoignable) ; références (Letterboxd, Serializd, AniList, Trakt) non rouvertes, refusées depuis le poste, à regarder par toi.

## Réponses (2026-12-08) et intégration

Réponses de l'humain : A ok, avec un lien direct vers la recherche ; B ranger sous Découvrir ; C ok ; D ok ; E plan du site ; F ok ; G oui ; H oui ; I d'après movix.ninja. Intégré le jour même, un commit par lot : A et D, B, C, E, F, G, H, I (détails à la fin de `navigation.md` et `decouvrir.md`).
- C : ligne « Reprendre » sous le h1 du haut plein cadre (petite affiche, épisode suivant, temps restant, bouton plein « Vu », « Annuler » à côté) ; la série n'est plus répétée dans « À cocher » ; l'image reste en grand.
- F : `/@pseudo/favoris/` (tête et onglets du profil, onglet Favoris chez soi comme chez un ami, même 404 qu'un profil fermé) ; `/favoris/` en 301.
- G : « En ce moment » montre les séries en cours à qui voit le profil.
- H : geste gardé pendant l'inscription (`App\Suivi\GesteAttente`), fait à la confirmation.
- I : « Listes des membres », adresse `/explorer/` gardée ; movix.ninja pas consulté (accès refusé), nom à confirmer.
- Pas repris : premiers pas du nouveau membre (accueil et profil vides), carte « Ajoute un ami » de l'accueil, « Comparer » plein et anneau dans le haut du profil d'un ami : hors des réponses A à I, à demander.
