# Synthèse

La recette de la V3 de Kinzo a été jouée le 8 décembre 2026, sur une copie de la base et du code arrêté au dernier enregistrement de la V3, sans envoyer aucun e-mail ni aucune notification réelle. Les fonctions de la V3 marchent dans les trois moteurs essayés (Chromium, Firefox et WebKit, celui de Safari), avec et sans JavaScript, sur téléphone comme sur ordinateur : récap annuel, stats absurdes, badges, listes perso, favoris, votes, signalements et modération, Explorer, défis, appli installable. Une notification a été envoyée de bout en bout vers un faux service de push, signature vérifiée.

Sur les sept critères de réception, six sont tenus ; le poids reste à mesurer en ligne, comme pour la V0, et il est sous l'objectif de 100 Ko sur toutes les pages mesurées. Deux défauts gênants sont relevés : sans JavaScript, le bouton de l'image du récap s'affiche alors qu'il ne fait rien ; dans le WebKit d'essai, la déconnexion échoue une fois l'appli installée en arrière-plan, ce qui reste à vérifier sur un vrai Safari. Le premier est corrigé depuis, le second a été changé et passe maintenant dans le WebKit d'essai ; seul un vrai abonné sur Safari reste à essayer. Les quatre questions posées ont été tranchées le 8 décembre (plus bas).

Ce procès-verbal demande la validation 4 bis : l'accord pour clore la recette de la V3, avec les réserves listées plus bas.

# Comment la recette a été faite

Le site a tourné sur un poste de travail, sur une copie de la base de données et une copie du code de la V3 telle qu'enregistrée : les retouches en cours sur les pages communautaires ne sont donc pas dans ce constat. Les e-mails partaient vers une boîte de test locale (11 reçus, aucun envoyé à l'extérieur). Les données d'essai comptent six comptes, 35 listes perso, des défis publics, privés et masqués, des favoris, des votes et des signalements.

Chaque parcours a été joué dans un vrai navigateur piloté, avec et sans JavaScript, dans Chromium, Firefox et WebKit à 1280 px, et dans Chromium à 390 px : 380 contrôles en tout. L'accessibilité a été analysée dans les deux thèmes, à 390 et 1280 px. Les notifications ont été essayées sans clés réglées, puis avec une paire de clés de test créée pour l'occasion et jamais enregistrée dans le projet.

# Fonctions de la V3

| Fonction attendue | Résultat | Ce qui a été vérifié |
|-------------------|----------|----------------------|
| F18 Stats absurdes | tenu | Bloc « Les absurdes » sur Mes stats, sur l'année comme sur le total ; masqué pour un compte sans visionnage |
| F18 Badges des listes complétées | tenu | Médailles à 25, 50 et 100 % sur la page Défis et sur le profil d'un ami ; palier de 50 % gagné en direct pendant le parcours P9 |
| F19 Récap annuel partageable en image | tenu, avec une réserve | Suite de 15 écrans ; image téléchargée dans les trois moteurs (PNG de 0,5 à 0,7 Mo) ; récap d'un ami ouvert, récap 2027 introuvable, visiteur renvoyé vers la connexion ; sans JavaScript, tous les écrans se lisent à la suite, mais le bouton de l'image reste affiché |
| F20 Listes perso | tenu | Création, ajout d'un titre depuis sa fiche, liste privée, entre amis ou publique, suppression ; liste entre amis refusée au visiteur, liste publique réservée aux membres |
| F20 et F24 Défis entre amis et défis de Kinzo | tenu | Défi créé, rejoint, quitté, supprimé ; défi du mois avec classement entre amis ; calendrier de 12 défis affiché |
| Favoris | tenu | Cœur posé et retiré sur une fiche, page Mes favoris et profil à jour, état relu après rechargement |
| Votes | tenu | Score de +1 à +2 puis retour à +1 ; aucun vote sur son propre contenu |
| Signalements et modération | tenu | Signalement envoyé, décision « Garder » avec sa raison, e-mail de décision reçu par le membre qui a signalé ; page de modération introuvable pour un membre et pour un visiteur |
| Explorer | tenu | 31 listes publiques sur deux pages, défis publics, deux tris ; contenus privés et masqués absents ; réservé aux membres, non indexé |
| Fin de F25 Appli installable | tenu | Manifeste, quatre icônes, service worker actif, page « Pas de réseau » servie hors connexion dans Chromium |
| Fin de F25 Notifications | tenu sur le serveur, non essayé sur un vrai téléphone | Envoi de bout en bout vers un faux service de push : voir plus bas |

# Parcours de la V3

| Parcours | Sans JavaScript | Avec JavaScript |
|----------|-----------------|-----------------|
| P9 Relever un défi | tenu : un film coché depuis sa fiche fait passer le défi du mois de 2 à 3 films sur 6, palier de 50 % atteint | tenu : défi rejoint et quitté sans aide dans les trois moteurs |

La condition de passage de la V3, « récap prêt pour décembre », est tenue : le récap 2026 s'ouvre depuis le 1er décembre.

# Critères de réception

| Critère du cahier des charges | Résultat | Détail |
|-------------------------------|----------|--------|
| Fonctions indispensables sur téléphone et ordinateur | tenu | La V3 n'a pas de fonction « Indispensable » ; toutes ses fonctions ont été jouées à 390 et 1280 px |
| Parcours sans aide | tenu | P9 |
| Moins de 100 Ko par page hors affiches | à mesurer en ligne | 63,9 à 95,2 Ko une fois compressées (estimation, 18 pages), sous l'objectif de 100 Ko et le plafond de 120 Ko |
| Utilisable sans JavaScript | tenu, avec une réserve | Tous les gestes marchent sans JavaScript ; l'image du récap et l'activation des notifications le demandent par nature et le disent ; le bouton de l'image reste affiché sans JavaScript |
| Aucune erreur bloquante d'accessibilité | tenu pour ce qui a été contrôlé | Voir Accessibilité ; lecteur d'écran non essayé |
| Crédit TMDB visible | tenu | Pied de chaque page de la V3 |
| Export et suppression du compte | tenu | L'export contient les listes, favoris, votes, signalements, défis, badges et appareils, sans mot de passe ni secret ; après suppression, plus aucune ligne du compte dans les dix tables concernées |

# Accessibilité

L'analyse automatique (axe-core, règles WCAG 2.2 A et AA) a couvert 18 pages de la V3 dans les deux thèmes, à 390 et 1280 px, plus le récap sans JavaScript : aucune erreur sur 76 analyses. Aucune page ne défile de côté à 320 px, ni avec le texte agrandi à 200 % à 1280 px. Au clavier, 238 arrêts sur cinq pages, tous avec un contour de focus visible ; le récap se parcourt aux flèches et à la touche Entrée.

Au-delà de ce que demande WCAG 2.2, à 320 px avec le texte à 200 % : le récap défile de 6 px de côté et son premier titre passe sous le fil d'Ariane ; les dates sous les affiches du profil et des favoris sont coupées.

# Notifications

| Contrôle | Résultat |
|----------|----------|
| Sans clés réglées | aucune section Notifications dans Réglages, rien d'autre ne change |
| Avec clés, sans JavaScript | section affichée, phrase « ouvre cette page dans un navigateur avec JavaScript », liste des appareils |
| Avec clés, avec JavaScript | « Activer sur cet appareil » proposé ; les navigateurs pilotés n'ont pas de service de push : Firefox répond « L'activation n'a pas abouti », Chromium et WebKit refusent l'autorisation d'office |
| Envoi de bout en bout (jour simulé avec une sortie) | une notification « 12 12 12 : Nouvel épisode aujourd'hui : S01 É06 » ; signature acceptée par le faux service, message vide, durée de vie jusqu'à minuit ; second passage du jour : rien ; à 9 h : rien |
| Relecture par l'appareil | texte rendu à l'appareil abonné ; refus pour un mauvais secret ; adresse hors des services connus refusée ; appareil désabonné chez le service : retiré |
| Déconnexion | cache du navigateur effacé, service worker retiré, thème gardé (Chromium, Firefox) |

# Écarts relevés

| Écart | Gravité | Où | Suite |
|-------|---------|----|-------|
| Sans JavaScript, le bouton « Télécharger l'image » du récap reste affiché et ne fait rien, juste au-dessus de la phrase qui dit qu'il faut JavaScript | gênant | Récap, trois moteurs | corrigé le 8 décembre : le bouton n'apparaît plus sans JavaScript |
| Dans le WebKit d'essai, une fois le service worker actif, « Se déconnecter » recharge Réglages sans déconnecter ; sans service worker, la déconnexion marche | gênant, à confirmer | WebKit piloté sous Windows | corrigé le 8 décembre : le bouton n'attend plus l'appli, et l'appli ne lit l'abonnement qu'avec les notifications autorisées ; déconnexion réussie dans les trois moteurs, à rejouer avec un vrai abonné sur Safari ou iPhone |
| Réglages sans JavaScript, clés réglées : un bloc vide laisse un blanc dans la section Notifications | finition | Réglages | corrigé le 8 décembre |
| Après la décision, le membre qui a signalé lit encore « Tu recevras la décision par e-mail » | finition | Listes et défis signalés | corrigé le 8 décembre : « La décision t'est envoyée par e-mail » |
| À 320 px avec le texte à 200 % : récap qui défile de 6 px, titre sous le fil d'Ariane, dates coupées sous les affiches | finition | Récap, profil, favoris | corrigé le 8 décembre : titres et dates entiers, plus aucun défilement de côté (remesuré dans Chromium) |
| Message de sécurité dans la console de WebKit (« Refused to apply a stylesheet ») sur Défis et Réglages, sans effet visible relevé | finition | WebKit seulement, comme en V0 | expliqué le 8 décembre : le WebKit d'essai le produit pour toute liste déroulante sous cette règle de sécurité, même sur une page vide de Kinzo, sans effet visible ; à confirmer sur un vrai Safari |

# Réserves et points non vérifiés

Réserves acceptées en validant ce procès-verbal (décisions du 8 décembre) :

- Calendrier des 12 défis de Kinzo, de décembre 2026 à novembre 2027 (thèmes, objectifs) : accepté tel quel.
- « Défis » n'est pas dans le menu du haut (la page s'atteint par le pied de page, le profil et Explorer) ; à faire : l'ajouter au menu du haut.
- Badge d'une liste perso (la sienne ou une liste en favori) à partir de 10 titres : seuil confirmé.
- Un défi compte aujourd'hui les visionnages depuis son premier jour, même ceux faits avant de l'avoir rejoint (constat de P9 : deux films vus le 3 et le 4 décembre comptés pour un défi rejoint le 8) ; à faire : ne compter un visionnage qu'à partir du jour où l'on a rejoint le défi.
- Depuis la page d'un défi, à faire : chaque affiche mène à la fiche de son titre.
- Votes sur les listes et les défis : à faire, reprendre l'interface du vote, avec celles de la note et de l'avis de la V1.
- Poids et compression : à mesurer dès la mise en ligne (estimation sous l'objectif de 100 Ko sur les 18 pages mesurées).

Non vérifié, avec la raison :

- Notifications reçues sur un vrai téléphone ou ordinateur : les navigateurs pilotés n'ont pas de service de push ; l'envoi a été vérifié jusqu'à un faux service local.
- Safari sur un vrai iPhone ou Mac, appli installée sur l'écran d'accueil : seul son moteur a été essayé, sous Windows.
- Page « Pas de réseau » dans Firefox : la coupure du réseau simulée n'a pas coupé le serveur local, essai non concluant.
- Lecteur d'écran (NVDA, VoiceOver) : non essayé ; aucun niveau d'accessibilité n'est donc annoncé.
- Les retouches en cours sur les pages communautaires (Explorer, listes, favoris, profil, modération) : faites après le code recetté, elles demandent un nouveau passage sur ces pages.
