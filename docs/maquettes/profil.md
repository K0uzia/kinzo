Pages : famille du profil  ·  URL : /@pseudo/, /@pseudo/stats/, /@pseudo/top/, /@pseudo/vs/  ·  public : spectateur connecté (son profil), ami, membre (profil public)  ·  intention : « ce que mon ami regarde, ce qu'il aime, ce qu'on a en commun »
Maquettes d'origine : docs/maquettes/@pseudo.md, @pseudo-stats.md, @pseudo-top.md, @pseudo-vs.md (structure validée, inchangée : mêmes pages, mêmes adresses, mêmes règles d'accès).

## Refonte 2026-12-06

Demande de l'humain : « revoir le visuel, la mise en page du profil complet » ; il trouve qu'« il y a eu peu de modernisation du site ». Refonte faite à la main (HTML, CSS, JavaScript natifs), sur le socle modernisé le même jour (docs/maquettes/modernisation.md : transitions, entrées au défilement, états des boutons) et dans la famille sociale de la page Amis refaite le même jour (anneau de compatibilité, menu « … » de carte).

Références à dépasser :
- Letterboxd (profil) : quatre favoris en tête, activité récente en affiches, chiffres en haut à droite, onglets du profil. On retient les favoris en vitrine et les onglets ; on ajoute ce qu'il n'a pas : le lien avec toi (ami, demande, pourcentage en commun) dans le haut, et un vrai numéro 1.
- Serializd : pourcentage de goûts communs en anneau. On le reprend tel que sur la page Amis (même dessin, même calcul).
- Trakt : statistiques résumées sur le profil, renvoi vers la page complète. On retient le résumé (genres, types) avec des valeurs écrites.
- Spotify (en-tête de profil) : un grand bandeau, avatar large, nom en très grand, chiffres en une ligne sous le nom. On le reprend en aplat rouge fauteuil (signe de Kinzo déjà porté par la comparaison et le binôme de canapé), sans dégradé (charte).

Règles d'accès inchangées (aucune donnée de plus ne devient visible) : la page n'existe que pour qui peut la voir (Profils::visible, sinon la même 404 qu'un pseudo inconnu) ; notes et avis lus seulement par le propriétaire et ses amis, profil non privé (Avis::peutLire) ; la comparaison et l'onglet « Comparer » seulement entre amis. Ce qui s'ajoute vient de ce que la page montrait déjà ailleurs : épisodes vus et genres (déjà sur ses stats), date d'amitié (déjà sur ta page Amis), notes des titres (déjà sur les fiches, pour ses amis).

### 1. Socle commun
En-tête, fil d'Ariane, barre d'onglets du bas, pied de page : inchangés (socle modernisé).

### 2. Bandeau du profil (/@pseudo/) : le point focal
Aplat rouge fauteuil sur toute la largeur du conteneur, coins en squircle, texte crème.
- À gauche, l'avatar dessiné en grand (7 à 11 rem), sur fond crème.
- Au milieu : pastille de visibilité (« Profil public », « Réservé aux amis » avec un cadenas, « Profil privé » avec un cadenas) ; le pseudo en Oswald, la plus grande taille de la page (4 rem au plus) ; la ligne du lien (« C'est toi », « Ami depuis nov. 2026 », « Pas dans tes amis », « Veut être ton ami », « Demande envoyée ») ; puis les chiffres en une ligne, séparés d'un petit rond plein : jours devant l'écran, films, séries, épisodes (nombre en gras, libellé dessous sur téléphone).
- À droite (dessous sur téléphone), le lien avec toi :
  - toi : « Modifier mon profil » (bouton secondaire crème) ;
  - ami : l'anneau « 33 % en commun » (dessin crème sur le rouge, pourcentage écrit au centre), le bouton « Comparer » (le seul bouton plein de l'écran) et le menu « … » de la page Amis (Retirer de mes amis, Bloquer, conséquences en une phrase) ;
  - demande reçue : « Accepter » (plein) et « Refuser » (secondaire) ;
  - demande envoyée : « Demande envoyée » en pastille pointillée ;
  - aucun lien (profil public) : « Ajouter en ami » (plein) ; le pourcentage en commun s'affiche aussi (déjà le cas avant).
Téléphone : tout centré, avatar au-dessus, actions sur une ligne sous les chiffres.

### 3. Onglets du profil (les quatre pages)
Juste sous le bandeau (ou sous la tête compacte des sous-pages) : « Profil », « Stats », « Top 10 », « Comparer » (ami seulement). Chez toi : « Profil », « Mes stats » (/stats/, la page complète), « Mon top 10 ». Vrais liens, page courante soulignée en ambre (aucun fond derrière le lien, règle du menu), le glissement du trait d'un onglet à l'autre au changement de page est demandé au socle (nom de transition de vue commun). Les onglets passent à la ligne s'ils ne tiennent pas (jamais de défilement horizontal).

### 4. Son top 10 : les favoris en vitrine
Titre « Son top 10 » (ou « Ton top 10 »), nom de la liste (Films, Séries, Anime, Mixte) et, si d'autres listes ont des titres, des liens vers elles (« Séries 3 »).
- Numéro 1 en vedette : grande affiche (12 à 15 rem), « 1 » en grand chiffre ambre plein, titre en Oswald, type et année, sa phrase entre guillemets si elle existe.
- Numéros 2 à 5 en grille d'affiches à côté (2 × 2 sur grand écran, à droite de la vedette ; en dessous sur téléphone), rang en pastille ambre posée sur le coin de l'affiche, titre dessous.
- Lien « Voir les 10 » vers la page du top.
Volumes : 1 titre, la vedette seule ; 2 à 4, la vedette et les autres ; vide : chez toi une carte d'invitation (« Ton top 10 est vide », « Chercher un titre » en secondaire), chez un autre la section disparaît.

### 5. Activité récente
Les six derniers titres vus (un titre une fois), affiche, titre, date ; pour un ami (et pour toi), sa note en étoiles et en chiffre sous l'affiche quand il en a mis une. Lien « Ses stats » en bout de titre.
Volumes : 1 ou 2 titres, cartes en largeur (affiche à gauche) ; 3 à 5, rangée d'affiches centrée sans case vide ; 6, rangée pleine.

### 6. En bref (stats résumées)
Deux colonnes sur grand écran : « Ses genres » (les quatre genres les plus regardés, barres et heures écrites) et « Par type » (une barre partagée films, séries, anime, chaque part écrite dans la légende avec ses heures). Lien « Toutes ses stats ». Masqué sans visionnage.

### 7. Ses derniers avis (amis et toi seulement)
Liste sans cadre de carte (un avis peut dépasser trois lignes) : petite affiche à gauche, titre (et saison), note en étoiles et en chiffre, date, texte ; avis à spoilers replié pour qui n'a pas tout vu. Filet fin entre deux avis. Chez toi, la phrase qui dit qui les voit.

### 8. États de visibilité et de volume
- Ton profil privé : sous le bandeau, une phrase dans la page « Ton profil est privé : personne d'autre ne le voit. » et le lien « Changer dans les réglages ». Réservé aux amis : « Visible de tes amis » dans la pastille. Les autres ne voient jamais un profil fermé : la même 404 qu'un pseudo inconnu.
- Rien de coché : sous les onglets, état vide centré (« Ton profil se remplit à chaque titre coché. » avec « Remplir en 2 minutes » et « Chercher un titre » ; chez un autre : « essai_vide n'a encore rien coché. ») ; chiffres du bandeau remplacés par cette phrase courte.
- Peu, beaucoup : voir 4 et 5.

### 9. Sous-pages : tête compacte, même famille
/@pseudo/stats/ et /@pseudo/top/ : tête compacte (avatar 4 rem, titre de la page en h1 « Stats de lea », « Top 10 de lea », ligne du lien et pourcentage, action utile : Ajouter en ami, Comparer), puis les onglets. Corps des pages inchangé dans sa structure ; galeries d'affiches (« Vos titres en commun ») reprises du rail du profil (même dessin à tout volume). Top 10 vu d'un ami : lignes plus basses sans outils, affiche du numéro 1 nettement plus grande.
/@pseudo/vs/ : la bande rouge reste (jugée meilleure) ; les onglets passent au-dessus d'elle ; les deux avatars portent la couleur de leur camp (anneau ambre pour toi, crème pour l'ami, comme les barres du duel) ; le chiffre « vous deux » du billet est agrandi ; « Vus tous les deux » et « À regarder ensemble » prennent le rail du profil.

### 10. Mouvement (coupé en mouvement réduit)
Survol des affiches (montée et ombre du socle), entrées au défilement du socle (titres de section, cartes), menu « … » en fondu. Rien au chargement de ce qui est déjà à l'écran.

Masqué faute de donnée : anneau sans titre vu de part et d'autre ; top chez un autre quand il est vide ; avis sans avis lisible ; « En bref » sans visionnage ; notes sur l'activité quand le lecteur ne peut pas les lire.
Non retenu : nombre d'amis du profil et date d'inscription (données jamais montrées jusqu'ici) ; mur d'activité sans fin (on garde six titres) ; dégradé derrière l'avatar à la Spotify (charte : aucun dégradé hors image) ; carrousel horizontal des derniers vus (rangée fixe de six, lisible sans geste).
Liens entrants : Amis, accueil, fiches (avis des amis), menu du compte  ·  liens sortants : sous-pages du profil, comparaison, fiches, réglages.

### Ajustements après les revues indépendantes (2026-12-06)
- Sous-pages : la tête compacte devient le bandeau rouge en version basse (avatar crème, titre, lien et pourcentage, action), sans sur-titre ni puce ; onglets dessous, comme sur le profil. Sur la comparaison, les onglets passent sous la bande.
- Rail d'affiches selon le volume : 1 à 3 titres en cartes en largeur (26 rem au plus, affiche à gauche, titre, type ou date, note ou visionnages) ; 4 ou 5 en rangée pleine ; 6 en rangée de six ; 4 en 2 × 2 sur téléphone. « Vus tous les deux » dit les visionnages de chacun (« Vu une fois chacun », « Toi 1×, lea 4× »).
- Top 10 du profil calé en haut, texte de la vedette contre son affiche ; page du top : élision (« Top 10 d'essai_suivi »), choix de la liste en contrôle segmenté sur une ligne, caché chez un autre quand une seule liste a des titres ; rangs 2 à 10 plus grands en lecture ; encart collant.
- Téléphone : bandeau du profil plus bas (avatar 4 rem, chiffres sur une rangée, anneau réduit à côté de son libellé) pour que les onglets restent dans le premier écran.
- Comparaison : légende de camp (carré ambre pour toi, couleur du texte pour l'ami) sous les avatars, chiffres du billet sur une même ligne.
- Poids : la famille du profil a sa feuille, profil.css (anneau et menu « … » partagés avec la page Amis) ; le profil et ses stats ne chargent ni social.css, ni oeuvres.css, ni espace-membre.css, ni avis.css, ni stats.css.

## Lien vers le récap annuel (2026-12-08)

- Dans le bandeau du profil, sous les chiffres : « Son récap 2026 » (chez soi « Ton récap 2026 », vers /stats/recap/2026/), lien vers /@pseudo/recap/2026/, puis les années passées en petits liens (trois au plus). Années tirées du récap (App\Recap\Recap::annees : l'année en cours à partir du 1er décembre, une année passée dès qu'elle a des visionnages) ; rien sans année ouverte. Même règle de visibilité que le profil (Profils::visible) : qui voit le profil voit le lien, la page du récap vérifie de nouveau. Couleur du bandeau, souligné.
