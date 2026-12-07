Page : Signalements  ·  URL : /admin/signalements/  ·  public : administrateur seul (l'humain, décision du 2026-12-07)  ·  intention : « traiter ce que les membres signalent »
Action principale : décider (Masquer ou Garder) sur le plus ancien contenu signalé.
Références : file de modération de Discourse (https://meta.discourse.org/t/moderation-guide/63116 : contenu signalé, motifs, décision en un clic) ; obligations du règlement sur les services numériques (DSA, art. 16 : signalement par toute personne, accusé de réception, décision notifiée ; art. 17 : exposé des motifs envoyé à l'auteur, voies de recours). On retient de Discourse un contenu par carte avec ses signalements groupés ; on ajoute la raison obligatoire pour masquer, envoyée à l'auteur et visible sur son contenu, et un journal des décisions en ajout seul.

Point focal : la carte du plus ancien contenu signalé, avec ses deux actions.

1. En-tête, fil d'Ariane (Accueil › Signalements), pied de page : socle commun. Lien « Signalements » dans le menu du compte (menu du téléphone et pied, Mes pages) visible de l'administrateur seul.
2. Accès : compte connecté avec le rôle administrateur (posé par `make admin PSEUDO=...`, jamais par une page) ; tout autre visiteur, connecté ou non : 404 identique à une adresse inconnue. noindex, jamais en cache.
3. Tête : « Signalements », phrase qui résume (« 2 contenus signalés attendent une décision. » ou « Rien à traiter. »).
4. Une carte par contenu signalé, le plus ancien d'abord : sorte (« Liste publique »), nom et lien, auteur (pseudo), description, nombre de titres ; signalements groupés (motif, précision, qui, quand) ; deux formulaires : « Masquer » (raison obligatoire, 500 caractères, envoyée à l'auteur par e-mail et écrite sur son contenu, bouton rouge) et « Garder » (signalement classé, sans e-mail à l'auteur). Les auteurs des signalements reçoivent la décision par e-mail (DSA art. 16, 5).
5. Contenus masqués : liste courte (nom, auteur, date, raison) avec « Rétablir » (raison facultative, l'auteur est prévenu).
6. Journal des décisions : 20 dernières lignes (date, décision, sorte et numéro, raison) ; en ajout seul (la base refuse toute modification et toute suppression avant un an) ; garde des identifiants seulement, jamais un pseudo ni un nom de liste.
7. Conditions de publication (rappel en bas de page, même texte que /mentions/#publier).
Masqué faute de donnée : cartes sans signalement ouvert (état « Rien à traiter. ») ; contenus masqués sans masquage ; journal vide.
Liens entrants : menu du compte de l'administrateur  ·  liens sortants : contenus signalés, profils des auteurs.

## Formulaire « Signaler » (sur chaque contenu public, ici une liste)

Volet « Signaler » replié sous les actions de la liste (jamais sur sa propre liste ni une liste privée) : motif dans une liste (Contenu illégal ; Haine, harcèlement ou menace ; Contenu sexuel ou choquant ; Publicité ou spam ; Données personnelles d'autrui ; Autre raison), précision facultative (300 caractères), phrase « Kinzo regarde chaque signalement. Si la liste est masquée, son auteur reçoit la raison. Tu reçois la décision par e-mail. », bouton « Envoyer le signalement ». Un signalement par compte et par contenu (le deuxième envoi répond « Tu as déjà signalé cette liste. ») ; limite de débit par compte (10 par jour) et par connexion (10 par heure).

## Conditions de publication (config/legal.php, publication)

Texte court, affiché sur /mentions/#publier, rappelé par le volet Signaler, la création d'une liste publique et Explorer : ce qui est interdit (contenu illégal, haine, harcèlement, menace, contenu sexuel ou choquant, publicité, données personnelles d'autrui, usurpation), comment signaler (bouton « Signaler » sur le contenu), ce qui se passe (examen par l'éditeur, contenu masqué avec sa raison envoyée à l'auteur, contestation par e-mail, recours possibles).

## Corrections après la première revue (2026-12-07)

1) Journal des décisions en liste de lignes (date, décision, contenu, signalements, raison) au lieu d'un tableau qui se coupait sur téléphone. 2) Contenu masqué : « Raison du masquage » en lecture seule, puis « Motif du rétablissement (facultatif) » ; chaque décision dit son effet sous son bouton. 3) Conditions de publication : un lien vers /mentions/#publier, l'outil reste au premier plan ; « Masquer » en bouton secondaire rouge (un seul bouton plein par écran).
