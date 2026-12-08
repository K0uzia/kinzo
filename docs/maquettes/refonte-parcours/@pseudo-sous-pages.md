Pages : sous-pages du profil  ·  URL : /stats/ (Mes stats), /@pseudo/stats/, /@pseudo/top/, /@pseudo/listes/, /@pseudo/vs/, /favoris/ (Mes favoris), et en gros changement /@pseudo/favoris/  ·  public : le propriétaire, ses amis (selon la visibilité)  ·  intention : « ses chiffres, son top, ses listes, ce qu'on a en commun »
Action principale : passer d'une collection à l'autre sans quitter le profil.
Existant (mesuré, audit.md) : Mes stats (`/stats/`) a son propre haut et son fil d'Ariane « Accueil › Mes stats », alors que l'onglet « Mes stats » du profil y mène : on sort de la famille ; Mes favoris (`/favoris/`) n'a ni onglet ni tête de profil, et n'est lié que depuis le profil ; les favoris d'un ami ne sont visibles que dans un bloc de son profil ; la liste d'un ami a pour fil d'Ariane « Accueil › Explorer › … ».
Références : maquette validée `docs/maquettes/profil.md` point 9 (tête compacte des sous-pages, mêmes onglets) ; Letterboxd et AniList (chaque collection est un onglet du profil, même tête partout).

1. Tête compacte commune (inchangée dans son dessin, étendue à deux pages) : avatar, titre de la page en h1, ligne du lien et pourcentage, action utile ; puis les onglets du profil (`@pseudo.md`, point 4). Posée désormais aussi sur `/stats/` (h1 « Mes stats ») et `/favoris/` (h1 « Mes favoris »). Les adresses ne changent pas.
2. Fil d'Ariane : « Accueil › essai_plein › Stats », « Accueil › essai_plein › Favoris », « Accueil › lea › Listes › Films à ne pas rater » (au lieu de « Explorer » pour la liste d'un ami).
3. Mes stats (`/stats/`) : corps inchangé ; en tête de page, les genres et la répartition par type qui étaient dans « En bref » du profil (déjà présents plus bas : ils remontent, sans doublon) ; le lien « Ton récap 2026 » reste.
4. Top 10, Listes, Comparer : corps inchangés.
5. Favoris : corps inchangé (vedette, autres favoris, listes et défis en favori).

Gros changement (question F du README) : `/@pseudo/favoris/` pour tout profil visible (« Favoris de lea »), `/favoris/` redirigé en 301 vers `/@pseudo/favoris/` du compte connecté ; l'onglet « Favoris » apparaît alors aussi chez un ami. Sans validation, les favoris d'un ami restent une rangée de 6 en bas de son profil (`@pseudo.md`).

Masqué faute de donnée : onglet Listes sans liste visible ; onglet Favoris vide chez un ami (gros changement).
Liens entrants : onglets du profil, menu du compte (Mes stats, Mes listes, Mes favoris)  ·  liens sortants : onglets, fiches, listes, défis.
