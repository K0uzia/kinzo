# Tableau de bord d'administration : proposition (2026-12-11)

Demande : décision du 2026-12-06, « on fera ça quand toute la partie publique sera finie et qu'on ajoutera un dashboard admin » (envoi réel des e-mails par le compte SMTP et IMAP de kinzo@kouzia.com), puis « lancer ce chantier ». C'est une **nouvelle section**, absente du cahier des charges : ceci est une **proposition**, rien n'est codé. Elle se décide par les questions de la fin ; ensuite la ligne du cahier des charges, puis l'intégration.

## Pour qui

Une seule personne : l'éditeur (toi), sur ton compte membre qui porte le rôle administrateur (`membres.admin = 1`, posé par `make admin PSEUDO=...`, jamais par une page). Pas d'équipe, pas de rôle éditeur, pas de second compte. Usage : quelques minutes par semaine, et tout de suite quand quelque chose casse (« un membre dit qu'il n'a pas reçu l'e-mail »).

Action principale : **voir en un écran si Kinzo tourne bien** (e-mails, tâches planifiées, sauvegardes, signalements) et agir sur ce qui est en rouge.

## Ce qui existe déjà (relevé dans le code, sans le modifier)

| Sujet | Ce qui existe | Ce qui manque pour un tableau de bord |
|-------|---------------|---------------------------------------|
| Rôle administrateur | colonne `membres.admin` (migration 490), `Moderation::estAdmin()`, `scripts/admin.php` ; tout non-administrateur reçoit la 404 d'une adresse inconnue | aucun second facteur : le mot de passe du compte suffit (session de 2 h d'inactivité, 24 h au plus) |
| Façade `App\Admin\Admin` | garde générique du socle, `config('admin.guard')` **vide** : inutilisée | à brancher sur le rôle du membre, ou à retirer |
| Modération | `/admin/signalements/` (DSA art. 16 et 17) : file, masquer, garder, rétablir, journal `moderation_journal` en ajout seul (1 an), purge des traités à 6 mois | rien : elle rejoint l'administration telle quelle |
| File d'e-mails | table `outbox`, `Outbox::flush()` (prise conditionnelle, 5 essais espacés de 10 min x n), `Outbox::failed()` et `Outbox::retry()` **déjà écrits pour un tableau de bord** mais jamais appelés | aucun écran ; les messages abandonnés sont gardés **sans limite de durée**, avec l'adresse et le corps (qui contient des liens à jeton) ; aucun compteur des envois réussis (la ligne est supprimée) |
| Envoi | `Mailer` : capteur local prioritaire (`MAIL_CATCHER`), SMTP du `.env`, sinon `data/mail.log` ; `Mailer::check()` teste une connexion | aucun moyen de voir le mode d'envoi actif ni de tester sans console |
| E-mails envoyés | confirmation, mot de passe oublié, nouvelle adresse (`MembreMails`) ; récap hebdo du calendrier (`Calendrier\Recap`) ; décisions de modération (`Communaute\Mails`) ; avertissement et suppression des comptes inactifs | aucune sorte notée sur le message (on ne sait pas si un lien qu'il contient est encore valable) |
| Tâche planifiée | `scripts/cron.php` : 16 tâches (sauvegarde, calendrier, notifications, inactifs, e-mails, purges, fiches TMDB, correspondances anime, imports, listes, signalements, tendances, journal PHP), verrou, compte rendu sur la sortie standard, échec dans le journal PHP | le compte rendu n'est gardé nulle part : impossible de savoir quand elle est passée pour la dernière fois ni ce qui a échoué |
| Sauvegardes | `Sauvegarde` : liste, plus récente, dernière vérification, seuils `alerte_sauvegarde_jours` (2) et `alerte_verification_jours` (8) déjà en configuration ; `web_actions` et `web_restauration` à `false` | aucun écran ne lit ces seuils |
| Journal PHP | `data/php-errors.log`, gardé sous 5 Mo et 6 mois (`Journaux::purger`) | lisible seulement sur le serveur |
| Cache TMDB | `oeuvres.recupere_le` ; rafraîchi par lots de 40 à partir de 150 jours, supprimé à 180 (rule du projet, API Terms §1.C) | aucune preuve visible que rien ne dépasse 180 jours |
| Comptes | non confirmés supprimés à 7 jours ; inactifs avertis à 3 ans moins 30 jours puis supprimés (`Inactifs`) ; blocage court après échecs | aucun moyen d'aider un membre (« je n'ai pas reçu le lien ») sans ouvrir la base |
| Notifications | `notifications_abonnements` (échecs comptés, retrait à 404 et 410), clés VAPID dans le `.env` | état invisible (clés présentes ? envois en échec ?) |
| Imports | `imports` (en cours, terminé, arrêté ; verrou repris ; abandon après N jours) | imports bloqués invisibles |
| Wrapped partagé | `recap_liens` : empreinte du jeton seule, coupé par son propriétaire | rien à faire côté administration (contenu personnel) |
| Listes et défis publics | visibilité, masquage par la modération | rien de plus que les signalements |

Contraintes de l'hébergement (mode d'emploi, constaté dans le hub) : ports SMTP 25, 465 et 587 **fermés** par le pare-feu du CT, `proc_open` désactivé, une seule tâche planifiée par site. L'envoi réel demande donc une ouverture du port de sortie (465 ou 587, et 993 pour l'IMAP) vers le serveur de messagerie de kouzia.com, côté hub : le tableau de bord le montrera, il ne peut pas le régler.

## Ce que le tableau de bord doit permettre

### Indispensable avant l'envoi réel des e-mails

1. **Entrer en sûreté** : rôle vérifié sur chaque route, plus un second facteur (code d'une application d'authentification) demandé en entrant dans l'administration, gardé par la session, valable peu de temps. Raison : avec l'envoi réel, un compte administrateur volé enverrait des e-mails depuis kinzo@kouzia.com et toucherait aux comptes.
2. **Accueil `/admin/`** : ce qui demande une action, en tête (e-mails abandonnés, tâche planifiée absente ou en échec, sauvegarde trop vieille, signalements ouverts, fiche TMDB de plus de 180 jours), puis l'état de chaque domaine en une ligne.
3. **E-mails `/admin/e-mails/`** : mode d'envoi actif (capteur, SMTP réel, fichier local, aucun), test de la connexion SMTP, e-mail d'essai vers ta propre adresse, file en attente, messages abandonnés avec leur cause, Relancer et Retirer, envois du jour et de la semaine (compteur, sans adresse), plafond horaire. Messages abandonnés effacés après 30 jours.
4. **Système `/admin/systeme/`** (partie indispensable) : dernier passage de la tâche planifiée et résultat de chacune des 16 tâches ; état des sauvegardes (dernière, dernière vérification, alertes déjà réglées), en lecture seule comme aujourd'hui.
5. **Journal `/admin/journal/`** : chaque action de l'administration notée en ajout seul (relance, essai, retrait, connexion à l'administration, code refusé), avec les décisions de modération déjà journalisées.
6. **Sécurité `/admin/securite/`** : enrôlement du second facteur (QR code), codes de secours, dernière entrée dans l'administration.

### Utile (après l'envoi réel, avant l'ouverture à d'autres membres)

7. **Membres `/admin/membres/`** : totaux (comptes, confirmés, actifs sur 7 et 30 jours, inscriptions de la semaine), recherche d'un compte par pseudo ou par adresse exacte, état du compte (confirmé, bloqué, dernière connexion au mois près, averti pour inactivité), renvoyer le lien de confirmation, envoyer un lien de nouveau mot de passe, supprimer un compte à la demande écrite du membre.
8. **Système** (partie utile) : cache TMDB (nombre de fiches, plus ancienne, à rafraîchir, au-delà de 180 jours), tendances et correspondances anime (âge, dernier échec), imports en cours ou bloqués (nombres), notifications (clés présentes, appareils abonnés, en échec), espace disque des affiches et de la base, migrations appliquées, dernières erreurs du journal PHP (jetons masqués), vérification SPF, DKIM et DMARC de kouzia.com.
9. **Alerte par e-mail** à l'administrateur, une fois par jour au plus, seulement s'il y a une alerte.

### Plus tard

10. **Messagerie IMAP** (`/admin/messagerie/`) : lire dans Kinzo les réponses des membres, les contestations de modération (DSA art. 20), les signalements envoyés par e-mail et les retours d'erreur de livraison, avec rapprochement des adresses en échec. D'ici là, kinzo@kouzia.com se lit dans ta messagerie habituelle.
11. **Statistiques d'usage** en graphiques (inscriptions, coches, imports par semaine), sans donnée par membre.
12. **Contenus publics** : liste des listes, défis et avis publics récents, masquage sans attendre un signalement.
13. **Bandeau d'annonce** (maintenance, nouveauté) posé depuis l'administration.

### Exclu (jamais, sauf décision écrite)

- Voir le journal, les notes, les avis privés, les amis ou le Wrapped d'un membre ; se connecter à sa place.
- Afficher une adresse e-mail en entier, exporter la liste des adresses, écrire à tous les membres depuis l'administration.
- Fixer le mot de passe d'un membre (rule `lecons-securite` : lien de réinitialisation seulement).
- Régler le SMTP depuis une page (mot de passe en base) : il reste dans les variables du site, saisies dans le hub.
- Restaurer ou télécharger une sauvegarde par le web (reste en ligne de commande, `web_actions` et `web_restauration` à `false`).

## Pages et adresses

Toutes sous `/admin/` (déjà dans `security.private_prefixes` : `noindex`, `no-store`), exclues du préchargement (`config/prechargement.php`). Adresses avec barre finale.

| Page | Adresse | Classement |
|------|---------|------------|
| Tableau de bord | `/admin/` | indispensable |
| Code d'accès | `/admin/code/` | indispensable |
| E-mails | `/admin/e-mails/` | indispensable |
| Système | `/admin/systeme/` | indispensable (tâches, sauvegardes), utile (le reste) |
| Signalements | `/admin/signalements/` | existe |
| Journal | `/admin/journal/` | indispensable |
| Sécurité | `/admin/securite/` | indispensable |
| Membres | `/admin/membres/` et `/admin/membres/:pseudo/` | utile |
| Messagerie | `/admin/messagerie/` | plus tard |

Accès, sur chaque route (une seule garde, appelée en premier par chaque contrôleur) :

1. Pas connecté, ou connecté sans le rôle : **404** du site, identique à une adresse inconnue (comme Signalements : rien ne dit que l'administration existe).
2. Administrateur sans code valide dans cette session : page **Code d'accès** (`/admin/code/?retour=<chemin>`, retour limité à un chemin local sous `/admin/`, rule `lecons-securite`).
3. Envoi POST : origine, jeton CSRF, rôle, code valide, dans cet ordre ; refus CSRF en 403 générique.

Navigation : dans le menu du compte de l'administrateur, « Signalements » devient « Administration » (vers `/admin/`), avec le nombre d'alertes. Dans l'administration, une sous-navigation (`partials/sous-nav.php`, nouvel espace « admin ») : Tableau de bord, E-mails, Système, Signalements, Membres, Journal, Sécurité. Fil d'Ariane : Accueil › Administration › page. Gabarit : celui du site, comme Signalements (question 3).

## Maquettes en texte

### Tableau de bord

Page : Tableau de bord · URL : /admin/ · public : administrateur seul · intention : « est-ce que Kinzo tourne bien ? »
Action principale : traiter la première alerte.
Références : tableau de bord d'administration de Mastodon (avertissements en tête quand la file de tâches ne tourne pas, chiffres ensuite) et de Discourse (liste « problèmes » au-dessus des chiffres) ; brique `sections/admin-accueil` (alerte à action, indicateurs en `dl`, activité récente). On retient l'ordre « ce qui est cassé, puis l'état, puis l'activité », sans graphique.
Point focal : le bloc « À faire », ou la phrase « Tout va bien » en grand quand il est vide.

1. En-tête, fil d'Ariane, sous-navigation, pied de page : socle commun.
2. Tête : « Administration », phrase qui résume (« 2 choses demandent ton attention. » ou « Tout va bien. Dernier passage de la tâche planifiée il y a 6 min. »).
3. **À faire** : une ligne par alerte, la plus grave d'abord, chacune avec sa pastille (Erreur, Attention : texte et icône, jamais la couleur seule), une phrase et un lien vers la page qui la règle. Alertes : aucun passage de la tâche planifiée depuis 30 min ; tâche en échec au dernier passage ; e-mails abandonnés (nombre) ; aucun mode d'envoi réglé ; plafond horaire atteint ; sauvegarde de plus de 2 jours, vérification de plus de 8 jours ; signalements ouverts (nombre, plus ancien) ; fiches TMDB au-delà de 180 jours ; second facteur non enrôlé (avant l'enrôlement, seule la page Sécurité est ouverte).
4. **État** : quatre cartes de même poids, chacune un chiffre et une phrase, lien vers sa page : E-mails (« SMTP réel · 14 envoyés aujourd'hui · 0 en attente ») ; Tâche planifiée (« passée à 14 h 15 · 16 tâches réussies ») ; Sauvegardes (« dernière cette nuit à 3 h 02 · vérifiée lundi ») ; Signalements (« rien à traiter »).
5. **Membres** (utile, masqué tant que la page Membres n'existe pas) : comptes confirmés, actifs sur 7 jours, inscriptions de la semaine ; totaux seulement.
6. **Dernières actions** : 5 dernières lignes du journal (date, action, résultat), lien « Tout le journal ».
Vide et erreur : « À faire » vide devient la phrase « Tout va bien. » ; une source illisible (fichier d'état de la tâche absent, base des sauvegardes illisible) devient elle-même une alerte, jamais un bloc vide.
Liens entrants : menu du compte · liens sortants : chaque page de l'administration.

### Code d'accès

Page : Code d'accès · URL : /admin/code/ · public : administrateur déjà connecté à son compte · intention : « entrer dans l'administration »
Action principale : saisir le code à 6 chiffres.
Point focal : le champ du code.

1. Page isolée, centrée (rule `web-design`, Centrage) : titre « Code d'accès », phrase « Ouvre ton application d'authentification et saisis le code de Kinzo. »
2. Champ unique `one-time-code` (brique `composants/saisie-code`, cases dessinées, un seul vrai champ, `autocomplete="one-time-code"`), bouton « Entrer ».
3. Lien « Utiliser un code de secours » (même page, champ texte, chaque code ne sert qu'une fois).
4. Erreur : « Ce code ne marche pas. Attends le suivant et réessaie. » reliée au champ (`aria-describedby`, `aria-invalid`). Après 5 essais faux : « Trop d'essais. Réessaie dans 15 minutes. » (délai, pas de blocage du compte membre).
5. Pas encore enrôlé : la page mène à Sécurité (enrôlement) après une nouvelle saisie du mot de passe du compte.
Retour : la page demandée au départ.

### E-mails

Page : E-mails · URL : /admin/e-mails/ · public : administrateur seul · intention : « mes e-mails partent-ils ? »
Action principale : relancer un e-mail abandonné, ou envoyer un essai.
Références : écran « Échecs d'envoi » de la brique `sections/admin-messagerie` ; file de `modules/envoi-email` et `modules/file-envoi` (abandon gardé avec sa cause, relance).
Point focal : le mode d'envoi, en grand, avec sa pastille.

1. Tête : « E-mails », phrase (« Les e-mails partent par le serveur de kouzia.com. » ; « Les e-mails sont capturés : aucun ne part vraiment. » ; « Aucun envoi réglé : les e-mails restent dans un fichier du serveur. »).
2. **Mode d'envoi** : capteur, SMTP réel ou fichier local ; serveur et port (pas secrets) ; expéditeur ; identifiant masqué (`ki•••@kouzia.com`) ; jamais le mot de passe. Bouton secondaire « Tester la connexion » (`Mailer::check`, cause du refus en clair si elle échoue : « Port fermé : le pare-feu du serveur bloque la sortie vers le port 465. »).
3. **E-mail d'essai** : bouton « M'envoyer un essai » vers l'adresse de ton compte, jamais une adresse saisie (pas de relais de spam) ; une fois par minute au plus ; résultat dans la page.
4. **Envois** : aujourd'hui, 7 derniers jours, abandonnés ; plafond horaire réglé et nombre de l'heure en cours (le récap hebdomadaire du calendrier part pour tous les membres d'un coup : le plafond l'étale sur plusieurs passages).
5. **En attente** : une ligne par message (sorte : « Confirmation d'inscription », « Récap de la semaine »… ; destinataire masqué `a•••@g•••.com` ; prévu à ; essais). Bouton « Retirer » confirmé dans une fenêtre (`dialog`, repli sur une page de confirmation sans JavaScript).
6. **Abandonnés** : une carte par message (sorte, destinataire masqué, abandonné le, essais, cause en clair avec l'adresse masquée). « Relancer » (une fois par message, et seulement si le lien qu'il contient est encore valable : sinon « Lien périmé : le membre doit redemander un e-mail. ») et « Retirer ». Phrase : « Effacés 30 jours après l'abandon. »
Jamais montré : le corps d'un message (il contient des liens à jeton), une adresse entière.
Vide : « Aucun e-mail en attente. », « Aucun e-mail abandonné. »

### Système

Page : Système · URL : /admin/systeme/ · public : administrateur seul · intention : « les tâches de fond font-elles leur travail ? »
Action principale : aucune (lecture) ; lire la tâche en échec.
Point focal : le dernier passage de la tâche planifiée.

1. Tête : « Système », phrase (« Tâche planifiée passée il y a 6 min, tout a réussi. »).
2. **Tâche planifiée** (indispensable) : dernier passage, durée ; tableau des 16 tâches (nom en français tel que dans `cron.php`, résultat du dernier passage, compte rendu court, dernière réussite) ; une tâche en échec en tête, pastille Erreur, « Voir le journal PHP ». Cartes sur téléphone (brique `composants/tableau-cartes-mobile`).
3. **Sauvegardes** (indispensable) : dernière sauvegarde (date, taille), dernière vérification (résultat), nombre gardé (30 jours), chiffrement actif ; rappel « Restauration en ligne de commande seulement : `php scripts/sauvegarde.php restaurer` » et « Copie hors du serveur : sauvegarde planifiée de Proxmox ». Aucun bouton.
4. **Données de TMDB** (utile) : fiches en cache, plus ancienne (jours), à rafraîchir (plus de 150 jours), au-delà de 180 jours (doit être 0 : sinon alerte), tendances (âge, dernier échec), correspondances anime (âge).
5. **Imports** (utile) : en cours, bloqués (verrou plus vieux que prévu), arrêtés cette semaine ; nombres seulement.
6. **Notifications** (utile) : clés VAPID présentes ou absentes (jamais leur valeur), appareils abonnés, en échec.
7. **Serveur** (utile) : version de PHP, migrations appliquées et en attente, taille de la base et du dossier des images, place libre.
8. **Messagerie de kouzia.com** (utile) : SPF, DKIM et DMARC lus dans le DNS par le serveur, en lecture seule (« présent », « absent », « à vérifier »).
9. **Journal PHP** (utile) : 20 dernières entrées, date et message, tout segment qui ressemble à un jeton masqué, adresses IP masquées ; dépliant « Afficher ».
Vide et erreur : chaque bloc dont la source manque le dit (« La tâche planifiée n'est jamais passée sur ce serveur. »).

### Signalements

Existe (`docs/maquettes/admin-signalements.md`). Seuls changements : la sous-navigation de l'administration au-dessus du titre, le fil d'Ariane Accueil › Administration › Signalements, la garde commune (code d'accès), et le journal des décisions lisible aussi depuis Journal.

### Journal

Page : Journal · URL : /admin/journal/ · public : administrateur seul · intention : « qu'est-ce qui a été fait, et quand ? »
Action principale : filtrer.
Références : brique `sections/admin-journal` (filtres dans l'adresse, une carte par jour, frise, résultat en pastille) ; frise du journal de modération existant.
Point focal : la frise du jour.

1. Tête : « Journal », phrase « Chaque action de l'administration, gardée un an. Rien ne s'y modifie ni ne s'y efface avant. »
2. Filtres en liens (moins de 7 : boutons visibles) : Tout, Accès, E-mails, Membres, Modération ; période (7 jours, 30 jours, tout).
3. Une carte par jour (Aujourd'hui, Hier, date), frise : heure, action en français (« E-mail relancé », « Code refusé », « Lien de mot de passe envoyé »), objet par son numéro (« message 412 », « compte 37 »), résultat (Réussi, Échec avec la cause), IP masquée pour les entrées dans l'administration. Le pseudo d'un compte est rappelé à côté de son numéro tant qu'il existe (le journal, lui, ne garde que le numéro).
4. Pagination par 50.
Vide : « Rien dans cette période. »

### Sécurité

Page : Sécurité · URL : /admin/securite/ · public : administrateur seul · intention : « protéger l'accès à l'administration »
Action principale : enrôler le second facteur (une fois), sinon rien.

1. Tête : « Sécurité ».
2. **Second facteur** : état (« Activé depuis le 12 décembre 2026 ») ; non enrôlé : nouvelle saisie du mot de passe, QR code dessiné par le serveur en SVG (brique `modules/qr-code-svg`, sombre sur clair dans les deux thèmes), clé en texte à recopier, champ du premier code pour confirmer.
3. **Codes de secours** : 10 codes montrés une seule fois à l'enrôlement, nombre restant ensuite, « Créer de nouveaux codes » (les anciens ne marchent plus) confirmé dans une fenêtre.
4. **Dernières entrées** : 5 dernières (date, IP masquée), lien vers Journal filtré sur Accès.
5. Rappel : « Téléphone perdu sans code de secours : sur le serveur, `php scripts/admin.php <pseudo> --nouveau-code`. »

### Membres (utile)

Page : Membres · URL : /admin/membres/ · public : administrateur seul · intention : « aider un membre qui me l'a demandé »
Action principale : trouver un compte.
Point focal : le champ de recherche.

1. Tête : « Membres », chiffres en `dl` : comptes confirmés, en attente de confirmation (supprimés à 7 jours), actifs sur 7 et 30 jours, inscriptions de la semaine, avertis pour inactivité, à supprimer ce mois.
2. Recherche : un champ « Pseudo ou adresse e-mail exacte » (GET, `noindex`). Une adresse ne trouve que l'adresse entière et exacte ; aucune liste de comptes n'est affichée, ni triable, ni exportable.
3. Fiche `/admin/membres/:pseudo/` : pseudo, avatar, adresse masquée, inscrit le (mois), confirmé ou non, dernière connexion (mois), bloqué jusqu'à (si oui), averti pour inactivité le, administrateur ou non. Rien du journal, des listes, des amis.
4. Actions, chacune notée au journal : « Renvoyer le lien de confirmation » (compte non confirmé) ; « Envoyer un lien de nouveau mot de passe » (le membre choisit son mot de passe, rule `lecons-securite`) ; « Supprimer ce compte » en zone séparée, contour rouge, fenêtre qui demande de taper le pseudo et la date de la demande écrite du membre, même chemin que la suppression par le membre (`MembreAuth::effacer`). Jamais sur un compte administrateur.
Vide : « Aucun compte ne correspond. » (même phrase qu'un compte existe ou non pour une adresse mal tapée).

## Sécurité (rule `lecons-securite`, type espace-client)

- **Une garde, chaque route** : 404 pour tout non-administrateur, code d'accès pour l'administrateur sans code valide ; tests : non connecté, membre, administrateur sans code, administrateur avec code périmé, pour chaque route GET et POST.
- **Second facteur** : code TOTP (RFC 6238) repris de `modules/authentification-admin` (`Totp.php`), lié au compte membre administrateur, pas de table `admins`. Secret chiffré par une sous-clé dérivée (HKDF) d'`APP_KEY`, jamais la clé elle-même (une clé, un usage) ; codes de secours stockés hachés ; un code déjà utilisé est refusé (pas de rejeu) ; essai réservé par une écriture atomique **avant** la vérification ; 5 essais puis délai de 15 minutes, par compte et par IP.
- **Session** : l'état « code vérifié » est porté par la session (identifiant régénéré à l'entrée), avec deux dates : dernière activité dans l'administration et entrée. Proposé : 15 minutes d'inactivité, 1 heure au plus, puis le code est redemandé ; avertissement 2 minutes avant par la brique `composants/minuteur-session` (WCAG 2.2.1), saisie en cours gardée. Déconnexion du compte ou changement de mot de passe : état effacé.
- **Actions** : POST avec origine et jeton CSRF ; retrait et suppression confirmés ; relance et essai à effet unique (écriture conditionnelle : un double clic ne relance qu'une fois) ; limites (essai : 1 par minute ; relance : 1 par message).
- **Journal de l'administration** en ajout seul (déclencheurs qui refusent UPDATE, et DELETE avant un an, comme `moderation_journal`) : date, action, objet (sorte et numéro), résultat, cause d'un échec, IP masquée ; identifiants seulement, jamais d'adresse, de pseudo, de jeton ni de corps d'e-mail ; gardé un an, purge par `scripts/cron.php`.
- **Journaux** : causes d'erreur SMTP et lignes du journal PHP affichées avec adresses, jetons et IP masqués.
- **En-têtes** : `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: same-origin` (déjà dans `Admin::privateHeaders`) ; `/admin/` hors des règles de préchargement.
- **Secrets** : aucun affiché (mot de passe SMTP, clés VAPID, `BACKUP_KEY`) ; seule leur présence.

## Données personnelles (RGPD art. 5, 1, c et 25)

- Aucune adresse e-mail en clair : masquée partout (`a•••@g•••.com`), la recherche ne compare qu'une adresse entière saisie.
- Corps des e-mails jamais affichés ; messages abandonnés effacés à 30 jours (aujourd'hui gardés sans limite : à corriger dans tous les cas).
- Compteurs d'envois par jour sans adresse (petite table jour, envoyés, abandonnés).
- Dates de connexion au mois près, pas à l'heure.
- Aucun accès au contenu d'un membre (journal, notes, avis privés, amis, Wrapped).
- `/confidentialite/` à compléter : traitement « Administration » (journal des actions de l'administration : numéro du compte concerné, action, date, gardé un an ; finalité : sécurité et preuve des actions faites sur un compte ; base : intérêt légitime, art. 6, 1, f).

## Briques reprises (lecture de `INDEX.md`, fiches ouvertes : `gabarits/tableau-de-bord-php`, `modules/authentification-admin`, `modules/roles-et-journal`, `modules/sauvegarde-chiffree`)

| Brique | Ce qui est repris | Ce qui ne l'est pas |
|--------|-------------------|---------------------|
| `modules/authentification-admin` | `Totp.php`, codes de secours, chiffrement du secret, limites et messages | table `admins`, écrans de connexion par mot de passe (le compte membre fait la première étape), `qrcode.min.js` |
| `modules/qr-code-svg` | QR code d'enrôlement en SVG, sans JavaScript | |
| `composants/saisie-code` | champ du code à 6 chiffres | |
| `composants/minuteur-session` | avertissement avant la fin de la zone d'administration | |
| `sections/admin-accueil` | ordre et contenu de l'accueil (alerte à action, indicateurs en `dl`, activité récente) | graphique, tâches à cocher |
| `sections/admin-journal` | lecture filtrée par l'adresse, carte par jour, frise | export CSV (inutile pour un seul administrateur) |
| `modules/journal-ajout-seul` | déclencheurs et filtre à l'écriture (pas d'e-mail, IP masquée) | option journal des paiements |
| `modules/sauvegarde-chiffree` | carte d'état de l'écran `/admin/sauvegardes/` (déjà dans Kinzo pour la partie moteur) | actions web (Lancer, Vérifier, Restaurer) |
| `modules/envoi-email` | `Mailer::check`, `Outbox::failed`, `Outbox::retry` (déjà dans Kinzo) | réglages SMTP en base (`configProvider`) |
| `composants/pastille-statut`, `composants/etat-vide-chargement`, `composants/tableau-cartes-mobile`, `composants/dialogue` | statuts, états vides, tableaux en cartes, confirmations | |
| `sections/admin-messagerie` | plus tard (messagerie IMAP) | |
| `gabarits/admin-coquille`, `gabarits/tableau-de-bord-php` | non repris si la question 3 garde le gabarit du site | barre latérale, messages qui disparaissent seuls (contraire à la décision du 2026-12-05 : messages dans la page) |
| `modules/roles-et-journal`, `modules/comptes-admin-invitation` | non repris : un seul administrateur, rôle posé en ligne de commande | |

Chaque brique reprise est adaptée à l'univers de Kinzo (tokens de la piste 10, ton tutoyé, aucune couleur de la charte de Kouzia).

## Poids et accessibilité

- **Poids** : objectif 100 Ko par page, plafond 120 Ko ; aucune affiche ; une feuille `admin.css` chargée seulement sous `/admin/` (quelques Ko) ; aucun JavaScript nécessaire (fenêtres de confirmation et minuteur en amélioration progressive, chacun moins de 3 Ko).
- **Sans JavaScript** : tout marche (formulaires POST, confirmation sur une page, filtres en liens).
- **Accessibilité** (WCAG 2.2 AA) : un `h1` par page, sous-navigation nommée avec `aria-current`, statuts en pastille avec icône et texte, tableaux en cartes sous 45 em, messages dans la page sous le titre (pas de bulle flottante, décision du 2026-12-05) en `role="status"` ou `role="alert"`, champ du code étiqueté et erreur reliée, fenêtres `dialog` avec focus rendu, cibles de 44 px, 320 px et texte à 200 % sans défilement horizontal, contraste mesuré dans les deux thèmes.
- **Contrôles à la livraison** : `make verify`, scan axe-core des pages admin (connecté avec code), tests de la garde (404 et code pour chaque route), tests du journal (UPDATE et DELETE refusés), test du masquage (aucune adresse entière dans le HTML des pages admin), test de la relance unique (deux POST simultanés).

## Ce qui sera à coder (choix techniques internes, pour mémoire)

- Compte rendu de chaque passage de `scripts/cron.php` gardé dans `data/cron-etat.json` (date, durée, résultat par tâche), écrit en fin de passage.
- `outbox` : colonne `sorte` (pour le nom affiché et la validité du lien), compteurs par jour, purge des abandonnés à 30 jours, plafond horaire dans `Outbox::flush`.
- Table du journal de l'administration et colonnes du second facteur (secret chiffré, codes de secours hachés, dernier pas de temps utilisé) sur le compte administrateur.
- `scripts/admin.php <pseudo> --nouveau-code` (téléphone perdu).
- Côté hub (toi) : sortie vers le port SMTP (465 ou 587) et IMAP (993, plus tard) du serveur de messagerie de kouzia.com.

## Questions

1. **Second facteur** : un code d'une application d'authentification demandé en entrant dans l'administration, sur ton compte membre (pas de second compte) ? *Recommandation : oui, avec 10 codes de secours et une remise à zéro en ligne de commande.*
2. **Durée** : code redemandé après 15 minutes sans action dans l'administration, et au plus 1 heure après l'avoir saisi ? *Recommandation : oui, avec l'avertissement 2 minutes avant.*
3. **Apparence** : l'administration dans le gabarit du site Kinzo (comme Signalements, une sous-navigation) ou dans la coquille d'administration de la boîte (barre latérale, autre style) ? *Recommandation : le gabarit de Kinzo : un seul style, plus léger, et les messages restent dans la page comme ailleurs.*
4. **Périmètre** : indispensable avant l'envoi réel = Tableau de bord, Code d'accès, E-mails, Système (tâches et sauvegardes), Journal, Sécurité ; Membres et le reste de Système ensuite ; messagerie IMAP, graphiques, contenus publics et bandeau plus tard ? *Recommandation : oui.*
5. **E-mails abandonnés** : effacés 30 jours après l'abandon (aujourd'hui, gardés sans limite) ? *Recommandation : oui.*
6. **Relancer** : une fois par message, et seulement si le lien qu'il contient est encore valable ? *Recommandation : oui.*
7. **E-mail d'essai** : seulement vers l'adresse de ton compte, jamais une adresse saisie ? *Recommandation : oui.*
8. **Plafond d'envoi** : connais-tu la limite par heure et par jour de la messagerie de kouzia.com ? *À fournir ; recommandation en attendant : 50 par heure, réglable.*
9. **Alerte par e-mail** : un résumé envoyé à ton adresse, une fois par jour au plus, seulement s'il y a une alerte ? *Recommandation : oui (l'accueil de l'administration reste la source).*
10. **Membres** : recherche par pseudo ou adresse exacte, fiche sans contenu du membre, renvoi du lien de confirmation, lien de nouveau mot de passe, suppression sur demande écrite ; jamais d'adresse en clair, jamais son journal, jamais connecté à sa place ? *Recommandation : oui, après l'envoi réel.*
11. **Messagerie IMAP** dans l'administration (réponses, contestations, retours d'erreur) : maintenant ou plus tard ? *Recommandation : plus tard ; d'ici là kinzo@kouzia.com se lit dans ta messagerie.*
12. **SPF, DKIM, DMARC** de kouzia.com pour kinzo@ : déjà en place ? *Recommandation : vérifiés par Système en lecture seule ; à régler chez Cloudflare et chez l'hébergeur de la messagerie avant l'envoi réel s'ils manquent.*
13. **Menu** : « Signalements » remplacé par « Administration » dans le menu du compte, avec le nombre d'alertes ? *Recommandation : oui.*
14. **Journal de l'administration** gardé un an, comme celui de la modération, et `/confidentialite/` complétée ? *Recommandation : oui.*
15. **Cahier des charges** : ajouter la ligne proposée (tableau de bord d'administration) au livrable 02 et l'arborescence au mode d'emploi ? *Recommandation : oui, une fois les réponses 1 à 14 données.*

## Refonte en back-office (maquette du 2026-12-12)

Demande : « Tu appelles ça un dashboard administrateur ? ». L'administration intégrée le 2026-12-11 reprend le gabarit du site public (grand titre, menu du site, pied de page TMDB, sous-navigation en pastilles, sections empilées, colonne étroite à gauche sur Système) : c'est une page de contenu, pas un outil. Cette maquette la refait en vrai back-office, sur la coquille de la boîte, aux couleurs et polices de Kinzo. **Rien n'est intégré** : ni `app/`, ni `templates/`, ni `public/` ne changent.

Maquette : `maquette/index.html` (tableau de bord), `systeme.html`, `e-mails.html`, `journal.html`, `signalements.html`, `membres.html`, `membre.html` (fiche d'un membre), `securite.html`. Pages générées par `node maquette/generer.mjs` (ne pas les modifier à la main). Captures dans `maquette/captures/` : chaque page à 1280 et 390 px, tableau de bord et Système aussi à 1920 px, sombre et clair ; téléphone : écran et tiroir ouvert (`index-390-ecran-*`, `index-390-tiroir-*`).

### Décision à faire valider

**Abandonner le gabarit du site pour l'administration au profit de la coquille d'administration** (`gabarits/admin-coquille`) : barre latérale par rubriques, barre du haut compacte, aucun menu ni pied de page du site public sous `/admin/`. Cela remplace la réponse à la question 3 (« le gabarit de Kinzo »), validée le 2026-12-11. Ce qui reste du site : les tokens de la charte (couleurs des deux thèmes, Oswald et Source Sans 3, squircles), le logo, le tutoiement, les messages dans la page (aucune bulle). Le crédit TMDB et la ligne de Kouzia ne sont pas répétés dans l'administration (pages réservées à l'administrateur, `noindex` ; ils restent sur chaque page du site).

### Ce qui change

| Avant (gabarit du site) | Après (coquille) |
|-------------------------|------------------|
| Menu public en haut, pied de page TMDB | Barre latérale : Tableau de bord ; Surveillance (Système, E-mails, Journal) ; Communauté (Membres, Signalements) ; Accès (Sécurité) ; compteurs d'alertes doublés d'un texte (« 6 à décider ») ; « Retour au site » et « Réduire le menu » au pied |
| Sous-navigation en pastilles, grand titre Oswald | Barre du haut : fil d'Ariane (Administration › page), recherche d'un membre (touche « / »), minuteur de la zone (« Zone ouverte encore 13 min »), Sortir ; titre de page en Oswald à la taille d'un outil |
| « À faire » en grandes cartes, « État » en quatre cartes | Carte « À traiter » : une ligne par alerte, pastille (texte et icône), phrase, action ; un seul bouton principal (la plus grave) |
| Chiffres en cartes isolées | Bandeau de six indicateurs avec évolution écrite (membres, actifs 7 jours, inscriptions, coches, e-mails envoyés, signalements) |
| Pas de graphique | Deux graphiques SVG sans bibliothèque, rendus par le serveur, chacun avec son tableau de données (« Voir les données ») : inscriptions et membres actifs par jour ; visionnages cochés par jour, sur 30 jours |
| Système : blocs empilés, colonne étroite à gauche | Grille de tuiles d'état sur toute la largeur (1, 2 puis 3 colonnes ; la tuile en erreur et la dernière sur deux), détails dépliables, tableau des 18 tâches, journal PHP en tableau filtrable (niveau, source, texte) |
| Journal en frise par jour | Tableau dense filtrable (sujet, résultat, période, objet), une rangée de titre par jour, IP masquée |
| E-mails en cartes | Bandeau (mode, envoyés, en attente, abandonnés), file en tableau avec onglets (Tout, En attente, Abandonnés), cause sous la sorte, Relancer seulement si le lien est encore valable |
| Signalements au style du site | File de modération de la boîte : onglets À décider, Masqués, Gardés ; filtres type et motif ; une carte par contenu (auteur, repère « Nouveau compte », motif écrit), Masquer, Garder, Voir |
| Membres et fiche en page de contenu | Recherche en tête, bandeau de six chiffres, fiche en mise en page de fiche admin (en-tête, actions, carte Compte, frise des actions de l'administration, zone de suppression à part) |
| Téléphone : le site | Onglets du bas (Tableau, Système, Membres, Signalés, Menu) et tiroir (focus sur l'entrée courante, Échap rend le focus à « Menu », reste de la page inerte) ; sans JavaScript, la navigation suit le contenu |

### Briques reprises (boîte à outils, fiches lues)

| Brique | Repris | Adapté ou laissé |
|--------|--------|------------------|
| `gabarits/admin-coquille` | coquille entière, primitives `.adm-*`, script (tiroir, menus, menu replié) | **cookie `adm_menu_replie` retiré** du script (engagement « aucun cookie hors session ») : préférence dans le navigateur seulement ; ni menu Créer ni cloche de notifications ; recherche limitée aux membres |
| `sections/admin-accueil` | ordre (alerte à action, bandeau d'indicateurs, graphique avec tableau de données, activité récente) | graphique rendu par le serveur (pas de script), tâches à cocher laissées |
| `sections/admin-statistiques` | règles des graphiques (un seul axe, deux grandeurs font deux graphiques, tableau équivalent, couleur jamais seule) | page Bilan non reprise (inutile pour un administrateur seul) |
| `sections/admin-journal` | filtres dans l'adresse, résumé en `role="status"` | frise par jour remplacée par un tableau dense groupé par jour ; pas d'export CSV |
| `sections/admin-liste` | structure de la file d'e-mails (onglets à compteur, tableau qui devient des cartes sous 40 em) | sans sélection multiple ni tri (trois messages au plus d'ordinaire) ; tableau de la coquille plutôt que la feuille de la brique |
| `sections/admin-fiche` | fiche compacte avec avatar, actions, menu « Plus », frise, panneau latéral | articles et totaux laissés ; zone de suppression en carte à part |
| `sections/admin-moderation` | onglets, filtres, carte par contenu, signalement écrit | décisions de Kinzo (Masquer, Garder) au lieu d'Approuver et Refuser ; ni raccourcis clavier ni bannissement |
| `composants/bouton`, `composants/pastille-statut` | tels quels | |

Tokens : `charte.css` de Kinzo telle quelle ; `kinzo-admin.css` porte les tokens structurels de `site.css` (que l'administration ne chargerait plus) et ceux que la coquille attend (`--gutter`, `--z-*`, `--font-mono`, `--color-*-soft`, `--color-serie-1` : ambre de la marque, `--color-serie-2` : bleu d'information), tous dérivés de la charte : aucune valeur de la charte de Kouzia.

### Requêtes qui alimentent les chiffres (SQLite, relevées sur une copie de `data/dev.sqlite` le 2026-12-12)

| Bloc | Requête | Valeur relevée |
|------|---------|----------------|
| Membres | `SELECT COUNT(*), SUM(confirme_le IS NOT NULL), SUM(confirme_le IS NULL) FROM membres` | 16, dont 14 confirmés et 2 en attente |
| Actifs sur 7 et 30 jours | `SELECT SUM(derniere_connexion >= datetime('now', '-7 days')), SUM(derniere_connexion >= datetime('now', '-30 days')) FROM membres` | 12 et 14 |
| Inscriptions, 7 jours et la semaine d'avant | `SELECT SUM(cree_le >= datetime('now', '-7 days')), SUM(cree_le >= datetime('now', '-14 days') AND cree_le < datetime('now', '-7 days')) FROM membres` | 1 contre 9 |
| Avertis pour inactivité | `SELECT SUM(inactif_averti_le IS NOT NULL) FROM membres` | 0 |
| Coches, 7 jours, semaine d'avant, aujourd'hui | `SELECT COUNT(*) FROM visionnages WHERE date_inconnue = 0 AND vu_le >= date('now', '-7 days')` (puis les bornes `-14 days` à `-7 days`, et `vu_le >= date('now')`) | 181, 52 et 0 |
| E-mails envoyés et abandonnés | `SELECT SUM(envoyes), SUM(abandonnes) FROM outbox_compteurs WHERE heure >= strftime('%Y-%m-%d %H', 'now', '-7 days')` (aujourd'hui : `heure LIKE date('now') || '%'`) | table vide sur le poste : chiffres de la maquette **inventés à l'échelle** (14 sur 7 jours) |
| File d'envoi | `SELECT id, to_email, sorte, attempts, send_after, failed_at, last_error, relance_le, lien_jeton FROM outbox ORDER BY failed_at IS NOT NULL, send_after` (adresse masquée par `Masque::email`) | vide : trois messages d'exemple |
| Signalements à décider | `SELECT COUNT(DISTINCT sorte || ':' || objet_id), MIN(cree_le) FROM signalements WHERE etat = 'ouvert'` | 6, le plus ancien le 1er décembre |
| Graphique 1, inscriptions par jour | `SELECT date(cree_le) AS j, COUNT(*) FROM membres WHERE cree_le >= date('now', '-29 days') GROUP BY j` | 10 sur 30 jours |
| Graphique 1, membres actifs par jour | `SELECT date(vu_le) AS j, COUNT(DISTINCT membre_id) FROM visionnages WHERE date_inconnue = 0 AND vu_le >= date('now', '-29 days') GROUP BY j` | 0 à 5 par jour |
| Graphique 2, coches par jour | `SELECT date(vu_le) AS j, COUNT(*) FROM visionnages WHERE date_inconnue = 0 AND vu_le >= date('now', '-29 days') GROUP BY j` | 287 sur 30 jours, pic de 121 le 5 décembre |
| Données de TMDB | `SELECT COUNT(*), MIN(recupere_le), SUM(recupere_le < datetime('now', '-150 days')), SUM(recupere_le < datetime('now', '-180 days')) FROM oeuvres` | 5 472 fiches, plus ancienne de 14 jours, 0 et 0 |
| Imports | `SELECT etat, COUNT(*) FROM imports GROUP BY etat` | aucun |
| Notifications | `SELECT COUNT(*), SUM(echecs > 0) FROM notifications_abonnements` | 0 et 0 |

À l'intégration : les jours sans ligne valent 0 (complétés en PHP sur les 30 jours) ; jours comptés au fuseau Europe/Paris (SQLite groupe en UTC : décalage à appliquer, ou regroupement en PHP). « Connexions par jour » n'existe pas en base (seule la dernière connexion est gardée) : la maquette montre les **membres actifs** (au moins une coche datée ce jour-là) ; un vrai compte des connexions demanderait un compteur par jour (table jour et nombre, sans identifiant), à décider. Index : `idx_visionnages_date` commence par `membre_id` et ne sert pas une plage de dates sur tous les membres ; sans gêne à 1 714 visionnages, un index sur `vu_le` ou le même compteur par jour quand la base grandira. Journal, journal PHP, décisions et pseudos de la maquette sont des exemples (pseudos inventés, adresses et IP de documentation masquées) : aucune donnée réelle.

### Poids (gzip, mesuré)

Commun à toutes les pages : feuilles et script 34,2 Ko (dont coquille 11,8 Ko), polices 43,7 Ko (déjà en cache depuis le site) ; HTML de 2,9 à 5,7 Ko. Total par page : **80,8 à 83,6 Ko**, sous l'objectif de 100 Ko. À l'intégration, les feuilles de la boîte et `kinzo-admin.css` se réunissent en une `admin.css` chargée seulement sous `/admin/`, et `site.css` (60 Ko brut) n'y est plus chargée.

### Accessibilité (WCAG 2.2 AA)

- axe-core (`wcag2a`, `wcag2aa`, `wcag21aa`, `wcag22aa`) sur les 8 pages, à 1280 px (Chromium, sombre et clair), 1920 px (tableau de bord et Système) et 390 px (Firefox) : **aucun écart `serious` ni `critical`**, sauf un faux positif à 390 px sur Signalements : `target-size` sur deux boutons de 44 px recouverts, au chargement, par les onglets du bas collants de la coquille (vérifié : l'écart disparaît quand les onglets sont masqués ; en défilant, les boutons passent au-dessus). À l'intégration : `scroll-padding-bottom` de la hauteur des onglets.
- Aucun défilement horizontal à 390, 1280 et 1920 px ; sans JavaScript, la navigation suit le contenu et rien ne déborde (Firefox 390, Chromium 1280).
- Tiroir : focus sur l'entrée courante à l'ouverture, Échap le ferme et rend le focus au bouton Menu.
- Graphiques : SVG `aria-hidden`, légende et total en texte, tableau de données (`caption`, `th scope`) dans un dépliant ; statuts en pastille avec icône et texte ; compteurs de la barre latérale doublés d'un texte ; un seul `h1` par page ; cibles de 44 px.
- Séries des graphiques contre la surface des cartes (calculé) : ambre 9,5:1 et bleu 8,9:1 en sombre, 5,3:1 et 6,1:1 en clair. Entre elles, même clarté (1,1:1) : elles se distinguent par la teinte (orange et bleu, paire lisible en vision des couleurs altérée), par la légende écrite et par le tableau de données.
- Non vérifié : lecteur d'écran, texte agrandi à 200 % sur 320 px.
