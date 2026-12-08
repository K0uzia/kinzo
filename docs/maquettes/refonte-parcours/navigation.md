Page : socle commun (en-tête, menu du compte, barre du bas, sous-navigations)  ·  URL : toutes les pages  ·  public : visiteur, nouveau membre, membre habitué  ·  intention : « où est la page que je cherche »
Action principale : atteindre chaque rubrique en un geste depuis n'importe quelle page, à toute largeur, sans ouvrir de volet.
Existant : en-tête de 9 entrées (1280 px), volet « Menu » de 14 entrées à plat (390 et 800 px), onglets du bas à 390 px seulement, avatar « Mon compte » qui mène à Réglages ; profil absent de l'en-tête ; tablette sans navigation visible (audit.md, constats 1 à 5).
Références : maquette validée `docs/maquettes/@pseudo.md` point 1 (5 entrées, menu du compte sur l'avatar) ; Letterboxd et Trakt (menu du compte sous l'avatar : profil, réglages, déconnexion) ; applis de suivi sur téléphone (barre du bas de 5 rubriques, le profil en dernier) ; sites non rouverts pour cette proposition (403 depuis le poste), à revoir par l'humain.

## Principe

Quatre espaces, toujours dans le même ordre, à toute largeur :
- **Mon suivi** : Accueil, Ma liste (avec Calendrier), Ce soir.
- **Découvrir** : Incontournables, Listes des membres (page Explorer), Défis.
- **Amis** : mes amis, leurs profils, la comparaison.
- **Moi** : mon profil (top 10, stats, listes, favoris, badges, récaps), réglages.

Chaque page appartient à un seul espace ; l'entrée de l'espace est marquée comme page courante sur toutes ses pages.

## Zones

1. En-tête, membre, grand écran (dès que les entrées tiennent sur la ligne) : logo (lien vers l'accueil) ; menu « Accueil · Ma liste · Ce soir · Découvrir · Amis » ; à droite thème, loupe (raccourci « / »), avatar. Page courante soulignée en ambre, aucun fond. Avant : 9 entrées (Stats, Calendrier, Incontournables, Explorer, Défis partent dans les sous-navigations et le menu du compte). Brique elements/sections/en-tete-menu ; adaptation : une seule ligne, 5 rem au plus.
2. Menu du compte (avatar) : bouton « Menu du compte » (avatar dessiné), qui ouvre un panneau (`details` sans JavaScript, Échap et clic dehors avec) : en tête l'avatar et le pseudo, lien « Mon profil » ; puis « Mes stats », « Mes listes », « Mes favoris », « Importer mon historique », « Appli et notifications » (vers `/reglages/#notifications`, seulement si les notifications sont réglées), « Réglages » ; « Signalements » (administrateur seulement, sous un filet) ; en bas « Se déconnecter » (formulaire POST, bouton). Même panneau à toutes les largeurs. Avant : l'avatar menait aux Réglages, la déconnexion était en haut de Réglages. Brique elements/composants/menu-deroulant ; adaptation : panneau surface surélevée, cibles de 44 px.
3. Barre du bas, téléphone et tablette (dès que le menu de l'en-tête ne tient plus, jamais une largeur sans l'un ni l'autre) : « Accueil · Ma liste · Découvrir · Amis · Moi » ; « Moi » mène à `/@pseudo/` et porte l'avatar dessiné au lieu d'une icône. Avant : Accueil, Recherche (doublon de la loupe), Ma liste, Incontournables, Stats ; rien à 800 px. Place réservée en bas de page (inchangé).
4. En-tête, membre, téléphone : logo, thème, loupe, avatar (menu du compte). Le bouton « Menu » (volet de 14 entrées) disparaît : tout est dans la barre du bas, les sous-navigations et le menu du compte.
5. Sous-navigation « Découvrir » (onglets sous le h1, même composant que les onglets du profil, vrais liens) : « Incontournables » (`/incontournables/`) · « Listes des membres » (`/explorer/`) · « Défis » (`/defis/`). L'entrée « Découvrir » de l'en-tête et de la barre du bas mène à `/incontournables/` et reste courante sur les trois pages et leurs fiches.
6. Sous-navigation « Ma liste » : « Ma liste » (`/liste/`) · « Calendrier » (`/calendrier/`). Ma liste reste courante sur les deux.
7. Sous-navigation « Moi » : les onglets du profil (voir `@pseudo.md`), posés aussi sur Mes stats et Mes favoris.
8. En-tête, visiteur : logo ; loupe ; « Se connecter » (lien) et « Créer un compte » (bouton secondaire ; le seul bouton plein reste celui du haut de l'accueil). Pas de menu : les pages des membres lui sont fermées. Téléphone, si les deux ne tiennent pas : « Se connecter » seul, la fenêtre du compte proposant déjà « Créer ton compte » (à mesurer à 320 px).
9. Fil d'Ariane : suit l'espace (« Accueil › Découvrir › Incontournables › 100 classiques de l'horreur » ; « Accueil › lea › Listes › Films à ne pas rater » pour la liste d'un ami comme pour la sienne) ; une fiche : « Accueil › titre », sans « Ma liste » (voir `fiches.md`).
10. Pied de page : voir `pied-de-page.md` (plus aucune liste des pages).

## Clics depuis l'accueil, cible (1280 px / 390 px)

| Page | Avant | Après |
|------|-------|-------|
| Ma liste, Amis, Ce soir | 1 / 1 ou 2 | 1 / 1 (Ce soir : lien de l'accueil sur téléphone) |
| Incontournables | 1 / 1 | 1 / 1 |
| Listes des membres, Défis, Calendrier | 1 / 2 | 2 / 2 |
| Mon profil | 3 / 2 | 2 / 1 |
| Mes stats | 1 / 1 | 2 / 2 |
| Mes listes, Mes favoris | 3 à 4 / 2 | 2 / 2 |
| Mon top 10 | 4 / 3 | 3 / 2 |
| Réglages, Importer, Notifications, Se déconnecter | 1 à 2, nom trompeur | 2 / 2, chacun nommé |
| N'importe quelle rubrique à 800 px | 2 (volet) | 1 (barre du bas) |

Masqué faute de donnée : « Appli et notifications » sans clés de notification ; « Signalements » hors administrateur.

## Intégré le 2026-12-08 (réponses A, D, E)

- En-tête d'un membre : « Accueil · Ma liste · Ce soir · Découvrir · Amis », puis « Recherche » (lien direct vers la page de recherche, demandé en plus de la loupe, qui ouvre la fenêtre) ; l'entrée de l'espace reste soulignée sur toutes ses pages (`aria-current="true"`, `"page"` sur la page même). Seule source : `App\Navigation\Navigation`.
- Barre du bas « Accueil · Ma liste · Découvrir · Amis · Moi » sous 56 rem (mesuré dans Chromium : le menu de six liens laisse 246 px à 1 024 px, il tiendrait dès 50 rem environ ; marge pour Firefox, Safari et les polices de repli) : téléphone et tablette (800 px compris), jamais une largeur sans l'un ni l'autre. « Moi » porte l'avatar dessiné. Texte agrandi à 200 % sur 320 px : les cinq onglets gardent leur icône, leur nom est lu sans être affiché (aucun ne disparaît).
- Le bouton « Menu » (volet de 14 entrées) est retiré. Menu du compte gardé tel que validé (Mon profil, Réglages, Se déconnecter ; Signalements pour l'administrateur) : Mes stats, Mes listes et Mes favoris sont des onglets du profil (« Moi » en un clic sur téléphone, deux sur ordinateur).
- Visiteur : « Se connecter » et « Créer un compte » (bouton secondaire) quand la ligne a la place (40 fois la taille du texte), sinon « Se connecter » seul.
- Ma liste et Calendrier : sous-navigation entre le fil d'Ariane et le titre, alignée à gauche comme leurs titres ; fil du calendrier « Accueil › Ma liste › Calendrier ».
- Pied de page (E) : « Plan du site » à la suite de la phrase de Kinzo ; sur la ligne du copyright, il envoyait le crédit à la ligne vers 800 px. Mesuré : 269 px à 800 px (342 avant), 498 px à 390 px (499), 240 px à 1 280 px (241).
Liens entrants : toutes les pages  ·  liens sortants : toutes les rubriques.
