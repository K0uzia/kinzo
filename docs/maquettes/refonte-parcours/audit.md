# Audit des parcours et de la navigation (2026-12-08)

Mesuré dans un vrai navigateur (Chromium, Playwright) sur un banc : copie de la base d'essai riche (compte `essai_plein` : 101 titres suivis, 3 amis, 4 listes perso, 16 favoris, top 10, avis, défis), serveur local, aucun e-mail réel (capteur). Largeurs : 390 px (téléphone), 800 px (tablette), 1280 px (ordinateur), 1920 px pour le pied de page. Arbre de travail du 2026-12-08, avec un changement en cours d'une autre session (« Défis » ajouté à l'en-tête, non commité) : les mesures de l'en-tête le comptent.

Limites du banc : TMDB ne répond pas depuis le banc, donc la recherche affiche « TMDB ne répond pas » et les fiches jamais mises en cache répondent 503 ; les parcours ont été joués sur les fiches en cache (Inception, Star Wars: The Clone Wars, Fool Night). Les sites de référence (Letterboxd, Serializd, AniList, Trakt) n'ont pas pu être rouverts depuis le poste (403) : ce qu'on en dit vient des maquettes déjà validées (`docs/maquettes/profil.md`) et reste à revoir en vrai par l'humain.

Méthode des clics : chemin le plus court depuis l'accueil, un lien visible compte 1 clic, un lien rangé dans un volet fermé (bouton « Menu », menu « … ») compte 2. Le pied de page est exclu (il faut défiler tout en bas d'une page de 2 à 9 écrans pour l'atteindre).

## 1. Inventaire des menus (état actuel)

| Zone | Visiteur | Membre | Largeurs |
|------|----------|--------|----------|
| En-tête | logo, thème, loupe, « Se connecter » | logo, 9 entrées (Accueil, Ma liste, Ce soir, Incontournables, Explorer, Défis, Amis, Calendrier, Stats), thème, loupe, avatar « Mon compte » qui mène à Réglages | 9 entrées visibles à 1280 px seulement |
| Bouton « Menu » (volet) | absent | 14 entrées à plat : Accueil, Ma liste, Ce soir, Incontournables, Explorer, Amis, Calendrier, Stats, Mon profil, Mes listes, Mes favoris, Signalements (administrateur), Défis, Réglages ; ni « Se déconnecter », ni regroupement | 390 et 800 px |
| Onglets du bas | absents | Accueil, Recherche, Ma liste, Incontournables, Stats | 390 px seulement : à 800 px ni menu du haut ni onglets |
| Pied de page | Accueil, Recherche, Créer mon compte, Se connecter ; 4 liens légaux ; TMDB ; crédit | « Mes pages » : 16 liens (tout le menu, plus Recherche, Mon profil, Mes listes, Mes favoris, Signalements, Défis, Réglages) ; 4 liens légaux ; TMDB ; crédit | toutes |
| Onglets du profil | sans objet | chez soi : Mon profil, Mes stats (sort vers /stats/), Mon top 10, Mes listes ; chez un ami : Profil, Stats, Top 10, Listes, Comparer | toutes |

## 2. Constats chiffrés

### Navigation
1. **Le profil n'est pas dans l'en-tête sur ordinateur.** L'avatar s'appelle « Mon compte » et mène aux Réglages. Sans le pied de page, le profil est à 3 clics à 1280 px, par un détour (Incontournables, une liste, son propre nom dans le classement) ; ses favoris à 4 clics, son top 10 à 4 clics. La maquette validée (`docs/maquettes/@pseudo.md`, point 1) prévoyait un menu du compte sur l'avatar (Mon profil, Réglages, Se déconnecter) : il n'a pas été fait.
2. **9 entrées dans l'en-tête, 14 dans le volet, 16 dans le pied de page.** La maquette validée en prévoyait 5 (Accueil, Ma liste, Listes, Stats, Amis). Rien n'est regroupé : Défis vient après Signalements dans le volet, Accueil y est en double du logo.
3. **Tablette (800 px) : aucune navigation visible.** Le menu du haut est masqué et les onglets du bas ne s'affichent pas : chaque rubrique coûte 2 clics (volet).
4. **Téléphone : Amis, Ce soir, Calendrier, Explorer, Défis, Profil, Listes, Favoris à 2 clics** (volet). Les onglets du bas gardent « Recherche » alors que la loupe est déjà dans l'en-tête, et « Stats » alors que le profil n'y est pas.
5. **Pages presque orphelines dans le corps des pages** (liens hors menus) : Amis n'est lié que depuis Mes stats ; Mes favoris que depuis son profil ; Importer que depuis Réglages (et les états vides d'un compte neuf) ; Explorer que depuis Mes listes ; Signalements depuis aucune page.
6. **Mots qui se confondent** : « Ma liste » (statuts), « Mes listes » (listes perso, sous le profil), « Listes » (onglet du profil), « Incontournables » (listes par genre), « Explorer » (listes et défis des membres). Trois pages de stats se recoupent : Mes stats, « En bref » du profil, stats d'un profil.
7. **Fil d'Ariane faux** : toute fiche d'un membre affiche « Accueil › Ma liste › titre », même pour un titre absent de sa liste ; la liste d'un ami passe par « Explorer » (« Accueil › Explorer › liste ») alors que la sienne passe par son profil.
8. **Déconnexion** : seulement en haut de Réglages (2 clics, nulle part dans un menu). **Notifications** : section 6 de Réglages, sans entrée dans un menu ; aucun « installer l'appli » visible ; le récap par e-mail est réglé sur la page Calendrier.

### Pied de page (retour de l'humain : « très haut »)
| Largeur | Visiteur | Membre | Part d'une page courte (Calendrier, membre) |
|---------|----------|--------|------------------------------------------|
| 390 px | 816 px (0,97 écran), 11 liens | 1 160 px (1,37 écran), 22 liens | 41 % |
| 800 px | 358 px | 666 px | 31 % |
| 1280 px | 323 px | 666 px (0,83 écran) | 40 % |
| 1920 px | 323 px | 666 px | 40 % |

La colonne « Mes pages » (16 liens) fait à elle seule environ 340 px de plus sur téléphone. Sur le profil d'un membre à 390 px, le pied de page fait 17 % des 6 810 px de la page.

### Parcours du visiteur (a)
- Accueil : en-tête sans « Créer un compte » (seulement « Se connecter ») ; le haut de page porte « Créer mon compte » et « J'ai déjà un compte ». Rien ne montre ce que Kinzo propose au-delà des tendances (Incontournables, Défis, Explorer sont réservés aux comptes, ce qui est voulu).
- Recherche : la loupe ouvre la fenêtre, qui renvoie vers la page complète ; correct.
- Fiche (Inception) : « Vu », « Ajouter à ma liste », « Noter » ouvrent la fenêtre « Créer ton compte » sans changer de page : bon.
- Après l'inscription : la fenêtre dit « Regarde tes e-mails » ; le lien de l'e-mail ouvre une page qui redemande le mot de passe (sécurité voulue) ; après confirmation, le membre revient sur la fiche **mais le « Vu » qu'il avait demandé n'est pas fait**, et il ne passe jamais par Bienvenue (P7 sauté).

### Parcours du nouveau membre (b)
- Accueil vide : « Par quoi tu commences ? », puis les tendances, puis la carte « Ta liste est vide » avec « Remplir en 2 minutes » : bon, mais la carte est sous le carrousel (environ un écran plus bas).
- L'en-tête lui montre 9 rubriques dont 5 sont vides pour lui (Ce soir et Amis sans amis, Calendrier sans série, Stats, Explorer).
- Mes stats, Ma liste, profil : états vides propres, chacun avec sa phrase et un appel.
- Amis : formulaire « Ajouter un ami » par pseudo, « Copier ton pseudo » : correct ; aucune invitation à inviter un ami ailleurs (accueil, profil).

### Parcours du membre habitué (c)
- **Cocher l'épisode du soir** (action principale n° 1 du mode d'emploi) : le premier bouton « Vu » de l'accueil est à 1 079 px à 390 px (1,39 écran utile), 970 px à 800 px (1,21), 1 078 px à 1280 px (1,35). Il faut toujours défiler. La décision du 2026-12-07 garde le haut en grand ; ce constat est noté pour que l'humain tranche en connaissance (voir `accueil.md`).
- Clics depuis l'accueil, sans pied de page (1280 px / 800 px / 390 px) :

| Page | 1280 | 800 | 390 |
|------|------|-----|-----|
| Ma liste, Incontournables, Stats | 1 | 2 | 1 |
| Ce soir, Calendrier, Amis, Explorer, Défis | 1 | 2 | 2 |
| Mon profil | 3 | 2 | 2 |
| Mes listes | 3 | 2 | 2 |
| Mes favoris | 4 | 2 | 2 |
| Mon top 10 | 4 | 3 | 3 |
| Réglages | 1 (sous le nom « Mon compte ») | 1 | 1 |
| Importer | 2 | 2 | 2 |
| Notifications | 1 et défiler jusqu'à la section 6 | idem | idem |
| Se déconnecter | 2 | 2 | 2 |
| Signalements (administrateur) | pied de page seulement | 2 | 2 |
| Profil d'un ami, comparaison | 2 (Amis) | 3 | 3 |

À 390 et 800 px, compte fait par les menus seuls ; l'accueil ajoute des raccourcis dans la page (Ce soir, Calendrier, récap, Mes stats), qui font gagner un clic à qui les voit en défilant. À 1280 px, le chemin le plus court passe parfois par le contenu (profil : Incontournables, une liste, son nom dans le classement).

## 3. Page de profil : ce qui ne va pas

Mesuré sur `/@essai_plein/` (le sien) et `/@essai_suivi/` (un ami).

1. **Introuvable** : voir constat 1 ; c'est la page la plus mal desservie du site alors qu'elle porte le top 10, les listes, les favoris, les badges et les récaps.
2. **Trop longue, sans priorité** : 8 sections (top 10, derniers vus, En bref, avis, listes, favoris, défis et badges, récap dans le bandeau). Le sien : 4 853 px à 1280 px (6 écrans), 6 810 px à 390 px (8,7 écrans, pied compris) ; les défis arrivent à 4 649 px sur téléphone.
3. **Premier écran perdu sur téléphone** : le bandeau rouge occupe tout l'écran ; les onglets arrivent à 571 px (le sien) et 647 px (un ami) sur 779 px utiles, le premier contenu à 656 et 732 px.
4. **Onglets incohérents** : chez soi, « Mes stats » sort de la famille (vers `/stats/`, autre en-tête, autre fil d'Ariane) ; Favoris et Défis sont des sections sans onglet ; Listes est un onglet ; les avis n'ont ni onglet ni page.
5. **Doublons** : « Mes stats » 3 fois (onglet, « Derniers titres vus », « En bref ») ; « Comparer » 2 fois (bouton et onglet) ; top 10 en onglet, en section et en lien « Ranger mon top » ; « En bref » répète Mes stats.
6. **Ce qu'on cherche sur le profil d'un ami manque** : ce qu'il regarde en ce moment (séries en cours) ; ce qu'on pourrait regarder ensemble (seulement sur la comparaison) ; le pourcentage est là, mais rien ne l'explique sur place.
7. **Voix mêlée** : « Ton top 10 », « Tes derniers avis », mais « Mes listes », « Mes favoris », « Mes défis et badges », onglet « Mon profil ».
8. **« Modifier mon profil »** mène en haut de Réglages, pas à la section Profil.
9. **Top 10 à 4 titres** : vedette à gauche, trois affiches à droite, grand vide sous elles à 1280 px ; « Aussi : Séries 1 » en pastille peu lisible.

## 4. Inventaire des pages : qui la voit, d'où on y arrive (état actuel)

« Menus » : zones de navigation qui y mènent. « Pages » : nombre de pages qui y renvoient dans leur contenu (relevé sur 37 modèles de pages).

| Page | Qui la voit | Menus | Pages | Remarque |
|------|-------------|-------|-------|----------|
| `/` | tous | logo, en-tête, onglets, pied | toutes (fil d'Ariane) | |
| `/recherche/` | tous | loupe, onglet du bas, pied | 1 | |
| `/film/`, `/serie/`, `/anime/` | tous (noindex) | aucun | 14, 12, 3 | fil d'Ariane « Ma liste » faux |
| `/serie/:id/saison/:n/` | tous | aucun | 3 | |
| `/liste/` | membre | en-tête, onglet, volet, pied | 3 | |
| `/incontournables/` | membre | en-tête, onglet, volet, pied | 2 | |
| `/incontournables/:slug/` | membre | aucun | 1 | |
| `/explorer/` | membre | en-tête, volet, pied | 2 | |
| `/defis/`, `/defis/:slug/` | membre | en-tête (changement en cours), volet, pied | 3, 6 | |
| `/ce-soir/` | membre | en-tête, volet, pied | 1 (accueil) | |
| `/calendrier/` | membre | en-tête, volet, pied | 2 | |
| `/stats/` | membre | en-tête, onglet, volet, pied | 6 | onglet du profil qui sort de la famille |
| `/stats/recap/:annee/` | membre | aucun | 3 | |
| `/amis/` | membre | en-tête, volet, pied | 1 (Mes stats) | |
| `/@moi/` | membre | volet, pied | 8 (sous-pages du profil) | absent de l'en-tête |
| `/@moi/top/` | membre | aucun | 3 | |
| `/@moi/listes/` et une liste | membre | volet, pied | 5, 4 | |
| `/favoris/` | membre | volet, pied | 1 | |
| `/@ami/` et sous-pages | amis (selon visibilité) | aucun | 14 | par Amis, la comparaison, les classements |
| `/@ami/vs/` | amis | aucun | 9 | |
| `/@ami/recap/:annee/` | amis | aucun | 1 | |
| `/bienvenue/` | membre | aucun | états vides | sauté après une inscription depuis une fiche |
| `/reglages/` | membre | avatar « Mon compte », volet, pied | 3 | |
| `/reglages/import/` | membre | aucun | 1 + états vides | |
| `/admin/signalements/` | administrateur | volet, pied | 0 | |
| `/hors-ligne/` | appli installée | aucun | 0 | normal |
| Pages légales | tous | pied | 0 à 7 | normal |
