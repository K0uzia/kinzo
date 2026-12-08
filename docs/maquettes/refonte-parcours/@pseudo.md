Page : Profil  ·  URL : /@pseudo/  ·  public : le propriétaire, ses amis (selon la visibilité), les membres (profil public)  ·  intention : « ce que mon ami regarde, ce qu'il aime, ce qu'on a en commun » ; chez soi « à quoi ressemble mon profil, où sont mes collections »
Action principale : un ami : voir en un écran ce qu'il regarde et ce que vous avez en commun, et comparer (P4) ; le propriétaire : retrouver son top 10, ses listes, ses favoris, ses badges.
Existant (mesuré, audit.md section 3) : introuvable sur ordinateur (3 clics par un détour) ; 8 sections, 4 853 px à 1280 px et 6 810 px à 390 px pour le sien ; bandeau rouge qui prend tout le premier écran sur téléphone (onglets à 571 et 647 px sur 779) ; « Mes stats » en triple, « Comparer » en double, « En bref » qui répète Mes stats ; onglet « Mes stats » qui sort de la famille ; Favoris et Défis sans onglet ; rien sur ce que l'ami regarde en ce moment ; voix mêlée (Ton, Mes).
Références : Letterboxd (profil : 4 favoris en tête, activité récente, onglets qui reprennent les sections) ; Serializd (séries « en cours » et favoris en tête, pourcentage de goûts communs) ; Trakt (en cours en tête, stats résumées vers une page à part) ; AniList (vue d'ensemble courte, tout le reste en onglets). On retient : un haut compact, ce qu'il regarde maintenant avant le reste, une vue d'ensemble courte et des onglets qui portent les collections. Sites non rouverts pour cette proposition (403 depuis le poste), à revoir par l'humain.

1. En-tête, barre du bas, pied de page : socle (navigation.md, pied-de-page.md) ; « Moi » courant chez soi, « Amis » courant chez un ami.
2. Fil d'Ariane : « Accueil › lea » (chez un ami « Accueil › Amis › lea »).
3. Haut du profil (compact, toujours le point focal mais plus bas) : aplat rouge fauteuil gardé ; avatar 5 rem (4 rem sur téléphone) à gauche ; pseudo en Oswald ; ligne du lien (« C'est toi, tel que tes amis te voient », « Ami depuis déc. 2026 », « Veut être ton ami », « Demande envoyée », « Pas dans tes amis ») ; chiffres sur une ligne (jours devant l'écran, films, séries, épisodes), la ligne entière est un lien vers l'onglet Stats ; « Son récap 2026 » en petit lien s'il existe. À droite (dessous sur téléphone) :
   - ami : anneau « 25 % en commun », bouton plein « Comparer », menu « … » (Retirer, Bloquer) ;
   - demande reçue : « Accepter » (plein), « Refuser » ;
   - aucun lien (profil public) : « Ajouter en ami » (plein) ;
   - toi : « Modifier mon profil » (secondaire, vers `/reglages/#profil`).
   Hauteur cible : 200 px à 1280 px, 300 px à 390 px (onglets visibles dans le premier écran avec la première section). Avant : onglets à 503 px du haut de la page à 1280 px, à 571 px (le sien) et 647 px (un ami) à 390 px.
4. Onglets du profil (vrais liens, trait ambre, retour à la ligne plutôt que défilement) :
   - toi : « Profil · Stats · Top 10 · Listes · Favoris » ; « Stats » mène à `/stats/` qui porte la même tête et les mêmes onglets (on reste dans la famille) ; « Favoris » mène à `/favoris/` avec la même tête ;
   - ami : « Profil · Stats · Top 10 · Listes · Comparer » ; Favoris d'un ami : voir la question F dans README (page `/@pseudo/favoris/`, gros changement).
5. En ce moment (nouvelle section, première sous les onglets) : une rangée de 6 affiches au plus, d'abord ses titres en cours (pastille « En cours » et où il en est, « S02 É05 »), puis ses derniers titres vus (date, sa note s'il en a mis une et que le lecteur peut la lire). Titre « En ce moment », lien « Ma liste » chez soi. Remplace « Derniers titres vus ». Donnée nouvelle pour un ami : la liste de ses séries en cours, jamais montrée jusqu'ici hors de la comparaison (question G du README).
6. Top 10 : « Son top 10 » (chez toi « Ton top 10 ») ; vedette (numéro 1, grande affiche, sa phrase) et 2 à 5 en grille ; lien « Voir les 10 » (chez toi « Ranger mon top ») ; changer de liste (Films, Séries, Anime) en contrôle segmenté sur une ligne, caché quand une seule liste a des titres. Avec 2 à 4 titres, la grille se resserre contre la vedette (plus de vide à droite).
7. Vous deux (ami seulement) : une phrase qui explique le pourcentage (« Vous avez 6 titres en commun et des goûts proches en science-fiction ») ; trois affiches « À regarder ensemble » ; lien « Voir la comparaison ». Données déjà visibles sur `/@pseudo/vs/`. Absent chez toi.
8. Ses derniers avis (amis et toi) : trois au plus, inchangés (spoilers repliés) ; chez toi la phrase « Visibles de tes amis ».
9. Listes : trois cartes au plus (« Ses listes » ou « Tes listes »), lien « Voir ses listes » (chez toi « Gérer mes listes », vers l'onglet Listes).
10. Badges : une rangée de pastilles de badges (défis et listes complétés), lien « Défis » vers `/defis/`. Les défis en cours détaillés partent sur la page Défis.

Retiré de la vue d'ensemble : « En bref » (genres et types : déjà en tête de l'onglet Stats), « Mes favoris » chez toi (onglet Favoris ; chez un ami, une rangée de 6 favoris reste en bas de la vue d'ensemble tant que la question F n'est pas tranchée), défis détaillés (page Défis), les liens « Mes stats » en double. Hauteur cible : 3 écrans au plus à 1280 px (contre 6), 4,5 à 390 px sans le pied de page (contre 7,3).

## Propriétaire et ami côte à côte

| Bloc | Le propriétaire voit | Un ami voit |
|------|----------------------|-------------|
| Haut | « C'est toi, tel que tes amis te voient », Modifier mon profil | « Ami depuis… », anneau, Comparer, menu « … » |
| Onglets | Profil, Stats, Top 10, Listes, Favoris | Profil, Stats, Top 10, Listes, Comparer |
| En ce moment | ses titres en cours et vus, lien Ma liste | les mêmes, sans lien de gestion |
| Top 10 | Ranger mon top | Voir les 10 |
| Vous deux | absent | phrase, À regarder ensemble, Voir la comparaison |
| Avis | les siens, « Visibles de tes amis » | les siens |
| Listes | toutes (privées marquées d'un cadenas), Gérer mes listes | celles qu'il peut voir |
| Badges | les siens, lien Défis | les siens |

## États
- Profil vide (nouveau membre) : haut sans chiffres (« Ton profil se remplit à chaque titre coché ») ; sous les onglets, trois premiers pas en cartes : « Remplir en 2 minutes » (bouton plein, `/bienvenue/`), « Ajouter un ami » (`/amis/`), « Importer mon historique » (`/reglages/import/`) ; aucune autre section affichée tant qu'elle est vide.
- Ami sans rien coché : « lea n'a encore rien coché », seulement le haut et les onglets.
- Profil privé, chez toi : phrase sous le haut « Ton profil est privé : personne d'autre ne le voit. » et lien « Changer dans les réglages » (inchangé).
- Profil fermé pour le lecteur : la même 404 qu'un pseudo inconnu (inchangé).

Masqué faute de donnée : chaque section vide (sauf l'état du profil vide) ; « Vous deux » sans titre en commun ni À voir commun ; récap sans année ouverte.
Liens entrants : menu du compte, barre du bas « Moi », Amis, comparaison, classements des listes, avis sur les fiches  ·  liens sortants : onglets, fiches, comparaison, Ma liste, Défis, réglages.
