# Synthèse

La recette de la V1 de Kinzo a été jouée le 8 décembre 2026, sur une copie de la base et du code au dernier enregistrement, sans envoyer aucun e-mail réel. Les fonctions de la V1 marchent dans les trois moteurs essayés (Chromium, Firefox et WebKit, celui de Safari), avec et sans JavaScript, sur téléphone comme sur ordinateur. Les cinq parcours de la V1 (P3, P4, P5, P8, P10) se font sans aide.

Sur les sept critères de réception, six sont tenus ; le poids reste à mesurer en ligne, et il est sous l'objectif de 100 Ko sur les 24 pages mesurées. Aucun défaut bloquant. Un défaut gênant : avec le texte agrandi à 200 %, les fiches défilent de côté sur ordinateur. S'y ajoutent quatre finitions. Le défaut gênant et trois des finitions ont été corrigés le 8 décembre, puis remesurés ; la quatrième, le glisser du top 10, reste en réserve et sera revue avec la refonte des parcours. La condition de passage à la version suivante, « 20 comptes actifs », ne peut pas être vérifiée : le site n'est pas encore en ligne.

Les questions posées ont été tranchées le 8 décembre (plus bas). Ce procès-verbal demande la validation 4 bis : l'accord pour clore la recette de la V1, avec les réserves listées plus bas.

# Comment la recette a été faite

Le site a tourné sur un poste de travail, sur une copie de la base et du code de la V1 telle qu'enregistrée le 8 décembre. Les e-mails partaient vers une boîte de test locale. Les comptes des imports ont été créés par le vrai formulaire d'inscription et confirmés par le lien reçu ; cinq comptes d'essai, amis entre eux ou non, portaient des titres en commun, des notes, des avis, un top 10 et des « vu avec ».

Chaque fonction et chaque parcours a été joué dans un vrai navigateur piloté : avec et sans JavaScript dans Chromium (390 et 1280 px), Firefox et WebKit (1280 px), et avec JavaScript à 390 px dans Firefox et WebKit. La base était remise dans le même état avant chaque passage : 644 contrôles en dix passages, aucun écart.

Le poste de recette n'avait pas de clé d'accès à TMDB. Les fiches déjà gardées dans la copie de la base ont servi ; pour les imports, la recherche des titres chez TMDB a été remplacée par une recherche dans ces mêmes fiches. Les affiches absentes de la copie ne s'affichaient pas : c'est une limite du poste de recette, pas du site.

# Fonctions de la V1

| Fonction attendue | Résultat | Ce qui a été vérifié |
|-------------------|----------|----------------------|
| F11 Amis | tenu | Demande envoyée, reçue, acceptée, refusée ; même réponse pour un pseudo inconnu |
| F12 Compatibilité | tenu | 41 % pour 9 titres vus tous les deux sur 22, comme le calcul refait à part ; vus par l'un seulement |
| F13 À regarder ensemble | tenu | Les cinq titres des deux listes À voir, lien vers « Ce soir » |
| F14 Incontournables | tenu | Grille, coche, progression (sans recharger avec JavaScript), « Annuler » ; ancienne adresse redirigée |
| F15 Classement entre amis | tenu, avec une finition | Rang de chacun sur la liste |
| F16 Import TV Time, Letterboxd | tenu | Voir l'import plus bas |
| F22 Ce soir | tenu | Trois idées en 2 h tirées des deux listes, films plus longs écartés ; « On lance » note l'ami en « vu avec » sans toucher sa liste (décision du 6 décembre) |
| F23 Vu avec | tenu | Ami noté depuis la fiche ; « Ton binôme de canapé » dans Mes stats |
| F25 Calendrier, récap | tenu | Sorties de la semaine jour par jour, état vide ; récap choisi, reçu, désinscription (plus bas) |
| F30 Explication du % | tenu | Phrase « Sur 22 titres vus par l'un de vous, vous en avez vu 9 tous les deux » et « Comment c'est calculé » |
| F32 Raccourcis clavier | tenu | « / », « V » et flèches sur ordinateur, dans les trois moteurs ; coupés par la case des Réglages |
| F36 Thème clair | tenu | Bouton de l'en-tête, choix gardé et repris dans Réglages ; absent sans JavaScript (décision du 4 décembre) |
| F37 Top 10 | tenu, avec une finition | Ajout depuis la fiche, 3e place (clavier, ou boutons sans JavaScript), phrase, retrait ; visible des amis seulement |
| F38 Notes entre amis | tenu | Note 4,5 ; moyenne des amis (3,8) et leurs notes sur la fiche ; note de saison ; moyenne par genre et « Toi vs tes amis » |
| F39 Avis court | tenu | Publié, modifié, supprimé ; 501 caractères refusés ; spoilers masqués pour un ami qui n'a pas vu le film, lisibles à la demande |
| F40 Réactions, blocage | tenu | « J'aime » et réponse d'un ami, réponse supprimée par l'auteur ; ami bloqué qui ne voit plus le profil, puis débloqué |

La visibilité du profil réglée en V0 s'applique : « amis », « public » (membres connectés), « privé » ; la comparaison reste réservée aux amis, un visiteur est renvoyé vers la connexion.

# Parcours de la V1

| Parcours | Sans JavaScript | Avec JavaScript |
|----------|-----------------|-----------------|
| P3 Compléter une liste | tenu : liste de l'horreur proposée, coche, progression, classement entre amis | tenu, sans recharger, « Annuler » à côté |
| P4 Se comparer à un ami | tenu : « Comparer », pourcentage, genres, titres en commun, idées | tenu, trois moteurs |
| P5 Arriver de TV Time | tenu : compte créé, Réglages puis Import, titres reconnus, un titre à vérifier, puis Ma liste | tenu, Chromium et Firefox |
| P8 Ce soir | tenu : ami et durée choisis, trois idées, « On lance » | tenu, trois moteurs |
| P10 Noter, commenter, top 10 | tenu : « Vu », « Tu lui mets combien ? », 4,5, avis à spoilers, réaction et réponse d'un ami, 3e place du top | tenu, top réordonné au clavier |

Sur le poste de recette, la coche de P3 a été jouée sur la liste de science-fiction : celle de l'horreur n'avait aucune fiche complète dans la copie de la base.

# Import et récap par e-mail

Exports d'essai construits pour la recette. TV Time (deux fichiers CSV, 11 lignes) : 9 importées, épisodes de deux séries, revisionnage, films vus et à voir ; « Dune » sans année proposé en deux candidats, au choix du membre ; un film sans date et une série inconnue non importés, avec leur raison. Letterboxd (archive ZIP) : 5 lignes importées, journal, revisionnage, note, film à voir. Le même fichier renvoyé ne double rien. Joué dans les trois moteurs, avec et sans JavaScript. Sans accès à TMDB, l'import dit « TMDB ne répond pas pour le moment : l'import reprendra tout seul » et ne perd rien.

Récap du calendrier : pour une inscription faite le jour même, il part le lundi suivant. Envoyé comme par la tâche planifiée, il arrive dans la boîte de test avec les sorties de la semaine et leurs liens ; un second passage la même semaine n'envoie rien. Le lien « Ne plus le recevoir » marche sans être connecté, coupe le récap, puis ne sert plus.

# Critères de réception

| Critère du cahier des charges | Résultat | Détail |
|-------------------------------|----------|--------|
| Fonctions indispensables sur téléphone et ordinateur | tenu | F11, F12, F14 à 390 et 1280 px, avec et sans JavaScript |
| Parcours sans aide | tenu | P3, P4, P5, P8, P10 |
| Moins de 100 Ko par page hors affiches | à mesurer en ligne | 70,4 à 97,2 Ko une fois compressées (estimation, 24 pages) |
| Utilisable sans JavaScript | tenu | Seuls le thème clair et les raccourcis demandent JavaScript, par décision ou par nature |
| Aucune erreur bloquante d'accessibilité | tenu pour ce qui a été contrôlé | Voir Accessibilité ; lecteur d'écran non essayé |
| Crédit TMDB visible | tenu | Pied de chaque page |
| Export et suppression du compte | tenu | Export : amis, blocages, « vu avec », notes, avis, réponses, top, imports, récap, sans mot de passe ni adresse d'un autre membre ; suppression : plus aucune ligne du compte dans les treize tables concernées |

# Accessibilité et sécurité

L'analyse automatique (axe-core, WCAG 2.2 A et AA) a couvert 24 pages dans les deux thèmes, à 390 et 1280 px, avec et sans JavaScript : aucune erreur sur 144 analyses. À 320 px, aucune page ne défile de côté ; avec le texte agrandi à 200 %, seules les fiches défilaient à 1280 px (corrigé le 8 décembre, voir les écarts). Au clavier, dans Chromium, 495 arrêts sur huit pages, tous avec un contour de focus visible.

Refusés, rien en base : demande d'ami sans jeton ou depuis un autre site (403) ; « j'aime » ou réponse sur l'avis d'un non-ami ; réponse supprimée par un tiers ; « vu avec » et « On lance » avec un non-ami ; fichier XML piégé à l'import. Comparaison, top ou profil d'un non-ami ou d'un membre bloqué : même page introuvable qu'un pseudo inconnu. Inscriptions et confirmations répétées depuis une même adresse : freinées.

# Écarts relevés

| Écart | Gravité | Où | Suite |
|-------|---------|----|-------|
| Texte agrandi à 200 % à 1280 px : la page défile de côté de 170 à 230 px (rangée de la distribution, choix des saisons) ; la V0 avait supprimé ce défilement | gênant | Fiches, où se lisent notes et avis | corrigé le 8 décembre (cause : le bloc « À propos » posé à côté de la bande-annonce), remesuré : aucune page ne défile de côté à 320, 390 et 1280 px, texte normal ou agrandi à 200 % (14 pages, dont 7 fiches) |
| Texte agrandi à 200 % : « Vu une fois chacun » coupé (Comparaison, 1280 px), durée coupée (Ce soir, 320 px) | finition | Comparaison, Ce soir | corrigé le 8 décembre, remesuré : le texte passe à la ligne, plus aucun texte coupé à 320, 390 et 1280 px |
| Avec JavaScript, après une coche, le tableau « Entre amis » garde l'ancien nombre jusqu'au rechargement | finition | Incontournables | corrigé le 8 décembre, remesuré : nombre, rang et ordre suivent la coche sans recharger, identiques à la page rechargée |
| Phrase périmée sous « Qui voit ton profil » : « Les pages de profil arrivent avec les amis » | finition | Réglages | corrigé le 8 décembre : la phrase dit ce que montre le profil et que le choix s'applique tout de suite |
| À la souris, la page ne défile pas pendant le glisser ; à 1280 × 800, un titre ne se glisse que vers une place visible | finition | Mon top 10 | en réserve (décision du 8 décembre) : à revoir avec la refonte des parcours ; clavier et boutons restent possibles |

# Réserves et points non vérifiés

Réserves acceptées en validant ce procès-verbal (décisions du 8 décembre) :

- « 20 comptes actifs » : condition de passage à mesurer une fois le site en ligne ; elle ne peut pas l'être tant qu'il reste en local.
- Poids et compression : à mesurer dès la mise en ligne (estimation sous l'objectif de 100 Ko sur les 24 pages).
- Glisser du top 10 à la souris sans défilement : à essayer sur un vrai compte ; à faire : le revoir avec la refonte des parcours. D'ici là, le clavier et les boutons restent possibles.
- Note et avis : le lien « Écrire ton avis » est gardé ; à faire : reprendre l'interface de la note et de l'avis, avec celle du vote de la V3.

Non vérifié, avec la raison :

- Titres absents de la copie de la base, recherche réelle chez TMDB : pas de clé TMDB sur le poste de recette.
- Envoi réel du récap par la messagerie de kouzia.com : en recette, les e-mails restent sur le poste.
- Safari sur un vrai iPhone ou Mac, glisser au doigt sur un vrai téléphone : non essayés.
- Lecteur d'écran (NVDA, VoiceOver) : non essayé ; aucun niveau d'accessibilité n'est annoncé.
