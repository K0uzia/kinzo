Page : Explorer  ·  URL : /explorer/  ·  public : spectateur connecté (V3, décision du 2026-12-07)  ·  intention : « des listes de films faites par d'autres »
Action principale : ouvrir une liste publique.
Références : https://letterboxd.com/lists/popular/ (listes populaires en éventail d'affiches, auteur, nombre de films, j'aime) ; https://www.reddit.com/r/movies/top/ (classement par score, onglets Top et Nouveaux). On retient de Letterboxd la carte de liste et l'auteur, de Reddit les deux classements en onglets ; on ajoute la progression du lecteur sur chaque liste et le renvoi aux conditions de publication.

Point focal : la liste la mieux notée, en grand (mosaïque de quatre affiches, nom, auteur, score, ta progression), puis la grille des suivantes.

1. En-tête (« Explorer » dans le menu du haut, page courante soulignée), fil d'Ariane (Accueil › Explorer), onglets du bas, pied de page : socle commun.
2. Tête centrée : « Explorer », phrase « Les listes publiques des membres de Kinzo. Vote pour celles qui te plaisent, signale ce qui n'a rien à faire ici. », lien vers les conditions de publication (/mentions/#publier).
3. Classement : deux onglets en vrais liens, « Les mieux notées » (score, puis la plus récente) et « Les plus récentes » ; page courante soulignée en ambre (aria-current).
4. Cartes : mosaïque de quatre affiches, nom (lien vers la liste), « de pseudo » avec son avatar, nombre de titres, score (« +12 ») écrit en chiffres, ta progression (« 3 / 20 vus ») si tu en as vu au moins un ; la première carte de la page en largeur.
5. Ce qui entre : listes publiques, non masquées par la modération, d'au moins un titre, d'un membre qui ne t'a pas bloqué et que tu n'as pas bloqué ; tes propres listes publiques y sont aussi (« Ta liste »).
6. Volumes : 0 liste, état vide centré (« Aucune liste publique pour l'instant. Rends une de tes listes publique pour ouvrir le bal. », lien « Mes listes ») ; 1 liste, sa carte en largeur ; quelques-unes, grille de deux colonnes ; beaucoup, 24 par page puis « Listes suivantes » (vrai lien, ?page=2), jamais de défilement infini.
7. Page réservée aux comptes (visiteur renvoyé vers la connexion), noindex, jamais en cache.
8. Mouvement : survol des cartes (mosaïque qui monte de 3 px), coupé en mouvement réduit.
Masqué faute de donnée : progression d'une liste sans titre vu ; « Listes suivantes » sur la dernière page.
Liens entrants : menu du haut et du téléphone, pied (Mes pages), Mes listes (« Explorer les listes des autres »)  ·  liens sortants : listes, profils, conditions de publication.

## Corrections après la première revue (2026-12-07)

1) Seule la première liste de la première page est en vedette (« En tête du classement », ou « La plus récente ») ; les suivantes en grille régulière de 3 colonnes à 1280 px. 2) Progression écrite à la deuxième personne (« Tu en as vu 3 sur 20 »), gardée à 0 : cartes de même hauteur. 3) Score en pastille ambre (flèche pleine et nombre). 4) « par pseudo » au lieu de « de pseudo ». Non retenu pour l'instant : filtre par type (une liste mêle films, séries et anime).

## Reprise visuelle (2026-12-08)

1) Page 1 : la vedette (sur l'image de fond d'un de ses titres, scène sombre), puis « Juste derrière » (« Arrivées juste avant » pour les plus récentes) : les deux suivantes en grandes cartes, grandes affiches ; puis « La suite du classement » (« Les précédentes ») en grille de deux colonnes de cartes en ligne. Pages suivantes : la grille seule. Le podium seulement s'il reste au moins quatre listes (jamais une carte seule sur sa rangée). 2) La place au classement en grand chiffre ambre, seulement sur la vedette et le podium, et seulement pour une liste au score positif (un classement à 0 vote ne classe rien). 3) Score en pastille seulement s'il n'est pas nul (« 0 vote » répété retiré). 4) Bande de quatre affiches entières dans chaque carte ; titre de page à la taille de celui des Incontournables ; décompte collé aux onglets ; numéros de page en pavés de même forme.

Deuxième et troisième passages (2026-12-08) : grand chiffre de la place sur le podium (et sur la vedette quand elle a un score positif), « N° 4 » en sur-titre dans la grille ; « Les plus récentes » : « Publiée le … » en sur-titre ; places couvertes écrites à côté de « La suite du classement » (« 4 à 25 ») ; la suite en grille plus serrée de trois colonnes ; barre de progression toujours dessinée.
Quatrième passage (2026-12-08) : la suite en cartes légères (sans cadre, affiches entières) à toute page, la taille suivant le rang (vedette, podium, suite) ; nombre impair : la dernière carte prend la rangée, en ligne (règle « grille sans orphelin » de web-ui-states) ; podium en trois grandes affiches, la place au-dessus ; nombre de titres retiré quand la progression le dit ; compteur à 0 en gris.
Défis publics (F24, 2026-12-08) : en page 1, section « Défis publics » après tout le classement des listes, avant les numéros de page (après l'état vide s'il n'y a aucune liste), annoncée par un lien dans le décompte du haut : 12 défis au plus, en cours ou à venir, les mieux votés d'abord, cartes de /defis/ (auteur, objectif, temps, score, participants), lien « Tous les défis » ; mêmes exclusions que les listes (privés, entre amis, masqués, blocages, finis), absente sans défi.
