# Synthèse

La recette de la V2 de Kinzo (les anime) a été jouée le 8 décembre 2026, sur une copie de la base et du code au dernier enregistrement, sans envoyer aucun e-mail réel. La V2 tient en une fonction, F17 : relier chaque anime de MyAnimeList à sa fiche TMDB, puis importer l'historique de MyAnimeList en cochant les bons épisodes des bonnes saisons. Depuis la décision du 7 décembre, AniList n'est plus utilisé (ses conditions interdisent les services de suivi) : la correspondance passe par la table libre AnimeAPI, et les fiches des anime restent celles de TMDB.

L'import marche dans les trois moteurs essayés (Chromium, Firefox et WebKit, celui de Safari), avec et sans JavaScript, sur téléphone comme sur ordinateur. Le découpage est juste sur tous les cas essayés : une saison de MyAnimeList coupée en deux parties retombe dans la même saison TMDB, deux saisons de MyAnimeList dans deux saisons TMDB, un épisode en trop chez MyAnimeList est signalé au lieu d'être inventé.

La condition de passage de la V2, « anime bien découpés pour les testeurs », est tenue sur le poste de recette, avec un export réel et un export construit ; il n'y a pas encore de testeurs. Un défaut gênant est relevé sur la fiche d'un anime, commun aux fiches des films et des séries et déjà noté dans le procès-verbal de la V1 : avec le texte agrandi à 200 %, elle défile de côté sur ordinateur. Il a été corrigé le 8 décembre, puis remesuré. Ce procès-verbal est un brouillon : il attend la validation.

# Comment la recette a été faite

Le site a tourné sur un poste de travail, sur une copie de la base de données et une copie du code telle qu'enregistrée le 8 décembre. Chaque essai a commencé par un compte neuf, créé par le vrai formulaire d'inscription et confirmé par le lien reçu dans une boîte de test locale. L'import a été joué dans un vrai navigateur piloté : dans Chromium avec JavaScript à 1280 px, dans WebKit sans JavaScript à 390 px, dans Firefox avec JavaScript à 1280 px.

La table AnimeAPI a été téléchargée par le site lui-même au premier import (7 437 anime reliés). Le poste de recette n'avait pas de clé d'accès à TMDB : les saisons et épisodes des anime essayés venaient de fiches TMDB déjà relues le 7 décembre et gardées sur le poste. Deux entrées de l'export réel n'avaient pas leurs épisodes dans ces fiches : elles ont été retirées de l'envoi pour cet essai (voir les points non vérifiés).

Deux exports ont servi : un export réel de MyAnimeList (sept anime terminés) et un export construit pour la recette, qui réunit les cas difficiles (une série en huit entrées, un film, un épisode spécial, des statuts « en cours », « en pause », « à voir », des dates manquantes ou incomplètes).

# Fonction de la V2

| Fonction attendue | Résultat | Ce qui a été vérifié |
|-------------------|----------|----------------------|
| F17 Correspondance avec TMDB | tenu | Les sept anime de l'export réel reliés à leur fiche TMDB sans appel à TMDB, saison comprise ; film reconnu comme film |
| F17 Import MyAnimeList | tenu | Épisodes cochés dans la bonne saison, statuts repris, notes reprises sauf désaccord entre deux parties, bilan avec la raison de chaque ligne non importée |
| F17 Données AniList | remplacé | Décision du 7 décembre : AniList écarté ; titres japonais et saisons tirés de TMDB (titre d'origine affiché sur la fiche d'un anime) |

# Découpage obtenu

Export construit :

| Entrées de MyAnimeList | Résultat dans Kinzo |
|------------------------|---------------------|
| L'Attaque des Titans, saison 1 (25 épisodes) | saison 1, épisodes 1 à 25 |
| Saison 2 (12) | saison 2, épisodes 1 à 12 |
| Saison 3 et Saison 3 partie 2 (12 + 10) | saison 3, épisodes 1 à 22 |
| Final Season et Final Season partie 2 (16 + 12) | saison 4, épisodes 1 à 28 |
| Épisode spécial de fin (2) et OVA (8) | non importés, raison écrite : épisodes rangés autrement chez TMDB, ou introuvables |
| Cowboy Bebop, terminé, date incomplète | saison 1 entière, datée du jour de l'import, phrase dans le bilan |
| Frieren, en cours, 20 épisodes sur 28 | saison 1, épisodes 1 à 20, statut En cours, épisode suivant 21 |
| Takopi, en pause, 3 épisodes sur 6 | épisodes 1 à 3, statut En pause |
| Les Carnets de l'apothicaire, à voir | statut À voir |
| Notes différentes entre deux parties de la même série | aucune note reprise, raison écrite |

Export réel : Clannad et Clannad After Story retombent dans les saisons 1 et 2 de la même série TMDB ; MyAnimeList y compte un et deux épisodes de plus que TMDB, les deux saisons sont cochées en entier et l'écart est écrit dans le bilan (décision du 7 décembre). Frieren, terminé chez MyAnimeList avec 28 épisodes, passe En cours : chez TMDB, sa saison 1 compte aussi la suite. Le film et les notes sont repris. 79 épisodes sans date dans l'export sont datés du jour de l'import, et le bilan le dit.

Dans les trois moteurs, l'export construit donne le même bilan : 138 lignes importées, 12 non importées avec leur raison ; renvoyé une seconde fois, il ne double rien.

# Critères de réception

| Critère du cahier des charges | Résultat | Détail |
|-------------------------------|----------|--------|
| Fonctions indispensables sur téléphone et ordinateur | tenu | La V2 n'a pas de fonction « Indispensable » ; F17 jouée à 390 et 1280 px |
| Parcours sans aide | tenu | La V2 n'a pas de parcours propre ; l'import suit le parcours P5 (Réglages, Import, bilan, Ma liste) |
| Moins de 100 Ko par page hors affiches | à mesurer en ligne | Page d'import 74,5 Ko, fiche d'un anime 97,2 Ko, Ma liste 77,9 Ko une fois compressées (estimation) |
| Utilisable sans JavaScript | tenu | Import complet joué sans JavaScript dans WebKit |
| Aucune erreur bloquante d'accessibilité | tenu pour ce qui a été contrôlé | Aucune erreur à l'analyse automatique sur la page d'import, la fiche d'un anime et Ma liste après l'import, dans les deux thèmes, à 390 et 1280 px, avec et sans JavaScript ; lecteur d'écran non essayé |
| Crédit TMDB visible | tenu | Pied de chaque page ; AnimeAPI citée sur la page Crédits |
| Export et suppression du compte | tenu | Les imports figurent dans l'export du compte ; après suppression d'un compte qui avait importé son historique, plus aucun import, titre, ligne ni visionnage du compte |

# Sécurité

| Contrôle | Résultat |
|----------|----------|
| Export XML qui contient une déclaration interdite (lecture d'un fichier du serveur) | refusé avec un message, aucun import créé |
| Table AnimeAPI | téléchargée par le serveur seul, aucune donnée du membre envoyée ; échec de téléchargement : l'import attend et le dit, sans rien perdre |

# Écarts relevés

| Écart | Gravité | Où | Suite |
|-------|---------|----|-------|
| Fiche d'un anime, texte agrandi à 200 % à 1280 px : la page défile de côté de 170 à 200 px (rangée de la distribution, choix des saisons) ; même défaut sur les fiches des films et des séries | gênant | Fiches | corrigé le 8 décembre avec la V1 (cause : le bloc « À propos » posé à côté de la bande-annonce), remesuré : aucune fiche ne défile de côté à 320, 390 et 1280 px, texte normal ou agrandi à 200 % |

# Réserves et points non vérifiés

Réserve proposée : aucune. Le défaut des fiches avec le texte agrandi est corrigé (8 décembre).

Non vérifié, avec la raison :

- Deux anime de l'export réel (Kaguya-sama saison 3 et Les Carnets de l'apothicaire) : leurs épisodes n'étaient pas dans les fiches gardées sur le poste de recette, sans clé TMDB ; ils n'ont été que reliés à leur fiche, pas importés. Sans TMDB, l'import attend et le dit (« l'import reprendra tout seul »).
- Exports volumineux (plusieurs milliers d'anime) : non essayés.
- Testeurs : la condition « anime bien découpés pour les testeurs » est vérifiée sur deux exports ; aucun testeur n'a encore importé le sien.
- Safari sur un vrai iPhone ou Mac, lecteur d'écran : non essayés.
