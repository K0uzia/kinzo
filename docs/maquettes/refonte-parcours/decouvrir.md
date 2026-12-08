Pages : espace « Découvrir »  ·  URL : /incontournables/, /incontournables/:slug/, /explorer/, /defis/, /defis/:slug/  ·  public : membre  ·  intention : « quoi regarder ensuite, quelles listes compléter, quels défis relever »
Action principale : choisir une liste ou un défi et commencer à cocher (P3, P9).
Existant (mesuré, audit.md) : trois entrées séparées dans l'en-tête (Incontournables, Explorer, Défis) à 1280 px, deux dans le volet sur téléphone (Incontournables est aussi un onglet du bas) ; « Explorer » n'est lié dans les pages que depuis Mes listes et une liste d'un ami ; les noms se confondent avec « Ma liste », « Mes listes » et l'onglet « Listes » du profil.
Références : Letterboxd (« Lists » et « Members » regroupés sous une même entrée de découverte) ; sites non rouverts pour cette proposition, à revoir par l'humain.

1. En-tête et barre du bas : une seule entrée « Découvrir » (vers `/incontournables/`), courante sur les cinq adresses.
2. Sous-navigation sous le h1 (même composant que les onglets du profil) : « Incontournables » · « Listes des membres » · « Défis ». Vrais liens, trait ambre, retour à la ligne si besoin.
3. Incontournables (`/incontournables/`) : corps inchangé (Mes listes commencées, Les autres listes).
4. Listes des membres (`/explorer/`, adresse inchangée) : h1 « Listes des membres » au lieu de « Explorer » ; corps inchangé (classement, défis publics) ; le bloc « Défis publics » renvoie vers l'onglet Défis.
5. Défis (`/defis/`) : corps inchangé (défi du mois, Mes défis, Mes badges, Défis des membres, calendrier de Kinzo).
6. Fiches (une liste, un défi) : fil d'Ariane « Accueil › Découvrir › Incontournables › 100 classiques de l'horreur » et « Accueil › Découvrir › Défis › Marathon Ghibli » ; une liste perso garde le fil de son auteur (« Accueil › lea › Listes › … », navigation.md point 9).

Note : une autre session ajoute en ce moment « Défis » à l'en-tête ; cette proposition le range sous « Découvrir » (question B du README).

## Intégré le 2026-12-08 (réponses B et I)

- « Défis » est sous Découvrir ; la sous-navigation est posée entre le fil d'Ariane et le h1 (l'espace d'abord, puis la page et ses propres filtres : « Les mieux notées », « Les plus récentes »), centrée comme les titres de ces trois pages.
- Fils d'Ariane : « Découvrir » n'y figure pas. C'est un groupe du menu, pas une page : l'étape mènerait à `/incontournables/`, doublon de l'étape suivante. Fil gardé : « Accueil › Incontournables › 100 classiques de l'horreur », « Accueil › Défis › Marathon Ghibli » ; une liste perso sans auteur visible : « Accueil › Listes des membres › … ».
- Nom de la page `/explorer/` : **« Listes des membres »**. Raison : la page ne montre que des listes faites par des membres (et leurs défis publics, qui ont aussi leur onglet) ; « Explorer » ne dit pas ce qu'on y trouve et se confond avec « Découvrir », son espace ; « Listes des membres » se distingue de « Ma liste » (son suivi), de « Mes listes » (ses listes perso) et d'« Incontournables » (listes de Kinzo par genre), qui sont ses voisines. Adresse gardée (`/explorer/`, aucune redirection) : elle ne se lit nulle part à l'écran et ne change pas les liens déjà partagés.
- Limite : la référence demandée, movix.ninja, n'a pas pu être ouverte depuis le poste (accès refusé à l'outil de navigation). Le nom est celui de cette maquette, à confirmer par l'humain après un coup d'œil à la façon dont movix.ninja nomme ses listes de membres ; s'il en retient un autre, une seule constante le porte (`App\Navigation\Navigation::LISTES_MEMBRES`).
Masqué faute de donnée : onglet Listes des membres et Défis seulement une fois la migration de la communauté appliquée (inchangé).
Liens entrants : en-tête, barre du bas, accueil (« Et aussi »), profil (badges)  ·  liens sortants : listes, défis, fiches.
