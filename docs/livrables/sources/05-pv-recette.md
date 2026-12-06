# Synthèse

La recette de la V0 de Kinzo a été jouée les 5 et 6 décembre 2026, sur une copie de la base et sans envoyer aucun e-mail réel. Les 19 fonctions prévues pour la V0 marchent, sur téléphone comme sur ordinateur, avec et sans JavaScript. Les quatre parcours de la V0 se font sans aide.

Sur les sept critères de réception du cahier des charges, cinq sont tenus. Le poids des pages ne se mesure qu'en ligne : il passe sous 100 Ko seulement si le serveur compresse les pages, ce qui est prévu. L'accessibilité est tenue pour tout ce qui a été contrôlé : aucune erreur relevée par l'analyse automatique, et les défauts trouvés à la main ont été corrigés puis mesurés de nouveau ; il reste l'essai avec un lecteur d'écran, pas encore fait. Aucun niveau d'accessibilité n'est donc annoncé sur le site pour l'instant.

Ce procès-verbal demande la validation 4 : l'accord pour mettre la V0 en ligne, avec les réserves listées plus bas.

# Comment la recette a été faite

Le site a tourné sur un poste de travail, avec une copie de la base de données. Les e-mails partaient vers une boîte de test locale (huit reçus, aucun envoyé à l'extérieur) ; les comptes de recette ont été créés par le vrai formulaire d'inscription. Chaque geste a été joué deux fois : sans JavaScript, comme un navigateur qui ne charge que les pages, puis avec JavaScript dans un vrai navigateur, à 390 px (téléphone) et à 1280 px (ordinateur). L'accessibilité a été contrôlée dans Chromium, Firefox et WebKit (le moteur de Safari), dans le thème sombre et dans le thème clair.

Les contrôles automatiques du projet étaient tous verts le 2026-12-06 : les neuf séries de tests, le contrôle du dépôt (aucune erreur) et la mise en page de 21 pages à 390, 800, 1280 et 1920 px. Les journaux et les captures de chaque essai sont gardés par Kouzia et disponibles sur demande.

# Fonctions de la V0

| Fonction attendue | Résultat | Ce qui a été vérifié |
|-------------------|----------|----------------------|
| F1 Inscription, connexion, mot de passe oublié | tenu | E-mail de confirmation reçu ; même message pour un mauvais mot de passe ou un compte inconnu ; lien de nouveau mot de passe à usage unique, autres sessions fermées ; inscriptions limitées par adresse IP |
| F2 Profil | tenu | Pseudo, avatar et visibilité enregistrés ; pseudo pris refusé ; la visibilité s'appliquera aux profils, en V1 |
| F3 Export et suppression du compte | tenu | Export JSON et CSV complets, sans mot de passe ; après suppression, compte et historique effacés, reconnexion refusée |
| F4 Une seule recherche | tenu | Résultats mêlés avec affiche, type et année ; anime reconnus ; recherche ouverte aux visiteurs, non indexée |
| F5 Fiche complète | tenu | Affiche, résumé, durée, genres, saisons et épisodes avec leur durée, pour un film, une série et un anime |
| F6 Les cinq statuts | tenu | Les cinq statuts posés et comptés dans Ma liste ; « En pause » refusé pour un film |
| F7 Cocher un épisode, une saison, une série | tenu | Les trois cas ; avec JavaScript, la coche se fait sans recharger la page |
| F8 Revisionnages, note sur 5, date | tenu | Chaque passage compte dans le temps total ; date passée gardée, date future refusée ; note 4,5 enregistrée, note hors bornes refusée |
| F9 Ma liste par statut et par type, tris | tenu | Onglets avec compteurs, filtre par type, trois tris |
| F10 Statistiques | tenu | Temps total recalculé à part depuis la base : 29 h 25, identique à l'écran ; répartition par type et par genre |
| F21 Bienvenue : remplir son historique d'un geste | tenu | 12 réponses en 5,6 s sans JavaScript ; flèches du clavier avec JavaScript ; « Passer » arrête |
| F26 Anti-spoiler | tenu | Titres et résumés des épisodes non vus cachés, affichés à la demande, avec ou sans JavaScript |
| F27 « Annuler » après chaque coche | tenu | Gardé jusqu'à l'action suivante, sans délai (décision du 2026-12-05) ; annulation par un autre compte refusée |
| F28 Barre « Prochain épisode » | tenu | Barre dans le flux de la page, au-dessus des onglets ; la coche propose l'épisode suivant |
| F29 « Tu l'as revu ? » | tenu | Page de confirmation sans JavaScript, fenêtre avec JavaScript ; rien n'est compté avant « Oui » |
| F31 États vides soignés | tenu | Ma liste, Stats, recherche sans résultat et accueil vides : une bannière et une seule action |
| F33 Grille ou liste, tri « presque fini » | tenu | Les deux affichages ; « Presque fini » par défaut sur En cours |
| F34 État de chaque résultat de recherche | tenu | « Vu », « Vu 2× », « En cours », « À voir », « En pause », « Abandonné », mis à jour sans recharger |
| F35 Temps restant de chaque série en cours | tenu | Sur l'accueil et dans Ma liste, aussi pour les séries en pause ou abandonnées |

# Parcours de la V0

| Parcours | Sans JavaScript | Avec JavaScript |
|----------|-----------------|-----------------|
| P1 Ajouter un film vu | tenu : recherche, « Vu », film dans Ma liste, stats à jour | tenu : « Vu » sans recharger, « Annuler » à côté |
| P2 Avancer dans une série | tenu : l'accueil propose chaque épisode suivant, la série passe en Vu au dernier | tenu : coche depuis l'accueil et depuis la barre du téléphone |
| P6 Revoir une série finie | tenu : épisodes remis à zéro, Vu 2× au dernier | non rejoué : « Je la revois » recharge la page dans les deux cas |
| P7 Remplir son historique | tenu : Bienvenue après la confirmation, liste et stats remplies | tenu : flèches du clavier |

Les parcours P3, P4, P5, P8, P9 et P10 arrivent avec les versions suivantes ; la note privée de P10 est déjà couverte par F8.

# Critères de réception

| Critère du cahier des charges | Résultat | Détail |
|-------------------------------|----------|--------|
| Fonctions indispensables sur téléphone et ordinateur | tenu | 390 et 1280 px, voir les fonctions |
| Parcours sans aide | tenu | P1, P2, P6, P7 |
| Moins de 100 Ko par page hors affiches | à mesurer en ligne | 143 à 223 Ko sans compression ; 76,5 à 89,1 Ko une fois compressées (estimation). La compression par le serveur est décidée et prévue dans la procédure de mise en ligne |
| Utilisable sans JavaScript | tenu | Tous les gestes joués sans JavaScript |
| Aucune erreur bloquante d'accessibilité | tenu pour ce qui a été contrôlé | Aucune erreur à l'analyse automatique ; défauts trouvés à la main corrigés et mesurés de nouveau ; lecteur d'écran non essayé |
| Crédit TMDB visible | tenu | Pied de chaque page et page Crédits, avec la phrase imposée par TMDB |
| Export et suppression du compte | tenu | Voir F3 |

# Accessibilité

L'audit du 2026-12-05 a couvert toutes les pages publiques et celles du compte, fenêtres ouvertes comprises, dans les deux thèmes. L'analyse automatique (axe-core, règles WCAG 2.2 A et AA) n'a relevé aucune erreur sur 128 analyses, ni sur les 130 refaites après les corrections. La passe à la main a suivi : 108 parcours complets au clavier (4 098 arrêts), largeur de 320 px, texte agrandi à 200 %, mouvement réduit, contrastes mesurés au pixel sur les images.

| Défaut trouvé | Gravité | État |
|---------------|---------|------|
| Sur grand écran, les boutons d'une fiche (Vu, statut, note) ne répondaient pas à la souris | bloquant | corrigé : 165 boutons répondent au clic dans les trois navigateurs, de 1024 à 1920 px |
| Lien « Aller au contenu » caché sous le bandeau du haut | bloquant | corrigé, revu sur captures |
| Contour du focus invisible sur le bouton « Vu » (thème sombre) ou trop pâle sur l'épisode suivant (thème clair) | bloquant | corrigé : contraste du contour de 1,03:1 avant, 3,73:1 au plus faible après (3:1 attendu) |
| Accueil qui défile de côté à 320 px, textes du haut qui se chevauchent | bloquant | corrigé : aucune page ne défile de côté à 320 px |
| Page d'une saison qui faisait planter WebKit | gênant | corrigé : la page s'ouvre et ses boutons répondent dans WebKit |
| Phrase « En tendance cette semaine » peu contrastée sur une image | gênant | corrigé : 1 312 mesures de contraste, aucune sous le seuil |
| Bandeau du haut sur deux lignes à 320 px | finition | corrigé, revu sur captures |
| Pages trop larges avec le texte agrandi à 200 % (Ma liste, recherche, épisodes, stats, réglages, confidentialité, Bienvenue) | finition | corrigé : plus rien ne défile de côté à 390, 800 et 1280 px |
| Haut de l'accueil et des fiches avec le texte agrandi : titre coupé, introduction sur l'image | gênant | corrigé : rien de coupé ni recouvert de 320 à 2560 px (576 mesures) |
| Touche Tab qui sortait de « Tu l'as revu ? » | finition | corrigé dans les trois navigateurs |
| Message dans la console de WebKit | finition | venu du moteur, sans effet visible ; à revoir sur un vrai Safari |

La page Accessibilité du site reprend ce constat : WCAG 2.2, niveau « pas encore établi », audit, limites et contact.

# Sécurité et confidentialité

| Contrôle (2026-12-05) | Résultat |
|----------|----------|
| Formulaire envoyé depuis un autre site ou sans jeton de sécurité | refusé, page « Accès refusé », aucune donnée de session renvoyée (revérifié le 2026-12-06) |
| Connexion et mot de passe oublié | même réponse que le compte existe ou non ; connexion suspendue quelques minutes après plusieurs échecs |
| Redirection vers un autre site, fichiers internes (réglages, base, code, journaux) | redirection refusée ; fichiers introuvables depuis le web |
| Export CSV | une cellule qui commence par =, +, - ou @ ne peut pas devenir une formule dans un tableur |
| Données d'un autre compte | export et annulation d'un autre compte refusés |
| Page introuvable, pages du compte | page du site avec un vrai code 404 ; pages non indexées, jamais gardées en cache |

Le HTTPS et la compression se vérifient seulement en ligne.

# Réserves et points non vérifiés

Réserves acceptées en validant ce procès-verbal :

- Le poids des pages passe sous 100 Ko seulement avec la compression : à mesurer dès la mise en ligne, et à corriger avant tout usage si elle manque.
- À 320 px de large avec le texte agrandi à 200 %, au-delà de ce que demande WCAG 2.2, quatre pages défilent encore un peu de côté (recherche, épisodes d'une série, stats, réglages), les libellés des onglets du bas se chevauchent et les mots les plus longs des titres sont coupés en fin de ligne.
- Le site n'a pas été essayé avec un lecteur d'écran (NVDA, VoiceOver) : c'est la dernière étape avant d'annoncer un niveau d'accessibilité.

Non vérifié, avec la raison :

- Safari sur un vrai iPhone ou Mac : seul son moteur (WebKit) a été essayé, sous Windows.
- Envoi réel des e-mails par la messagerie de kouzia.com : en recette, les e-mails restent sur le poste ; l'hébergement prévu bloque l'envoi direct, la solution est décrite dans la procédure de mise en ligne.
- Adresse des liens envoyés par e-mail : elle doit être réglée sur le serveur pour pointer sur kinzo.kouzia.com ; à vérifier sur le premier e-mail reçu en ligne.
- Connexion et recherche depuis leur fenêtre (vérifiées par leur page), formulaires envoyés vides (messages lus dans le code), mode contraste élevé de Windows, zoom réel du navigateur, commande vocale : non essayés.
