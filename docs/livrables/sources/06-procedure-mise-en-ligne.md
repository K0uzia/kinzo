# Mise en ligne de Kinzo chez Hostinger, derrière Cloudflare

Source de la partie « procédure de mise en ligne » du dossier de livraison (livrable 06, skill `livrables`). Réécrite le 12 décembre 2026 pour l'hébergement web d'Hostinger (décision du 12 décembre 2026 : offre mutualisée d'Alexandre, sous-domaine `kinzo.kouzia.com` au départ, Cloudflare gardé devant en mandataire, plus de tunnel ni de KouziaHub). Remplace la procédure KouziaHub du 11 décembre 2026 (dans l'historique Git, avec le bloc nginx retiré le même jour).

Rien n'a été envoyé ni réglé : l'agent prépare le paquet et les contrôles ; **chaque geste marqué « Alexandre » est fait par lui**, dans hPanel, dans Cloudflare, en SSH ou sur son poste, et suivi de sa vérification. Aucun secret ne passe par le chat, un e-mail ou un fichier du dépôt : il va du poste d'Alexandre au gestionnaire de mots de passe, puis dans le `.env` du serveur.

Libellés de hPanel et de Cloudflare relevés le 12 décembre 2026 dans leur documentation : à confirmer à l'écran.

## 1. Déjà tranché, et à trancher

Tranché :

1. **Hostinger, hébergement web** (offre d'Alexandre, Premium ou Business : accès SSH compris, « Premium Web or greater », documentation d'Hostinger relue le 12 décembre 2026). Serveur LiteSpeed qui lit `public/.htaccess`.
2. **Cloudflare devant le site** : DNS de `kouzia.com` chez Cloudflare, enregistrement `kinzo` proxifié. Kinzo lit l'IP du visiteur seulement d'une connexion venue d'une adresse de Cloudflare (`TRUSTED_PROXIES=cloudflare`, § 2).
3. **Envoi des e-mails réglé dans l'administration** (décision du 12 décembre 2026) : serveur, port, sécurité, identifiant, mot de passe et expéditeur se saisissent dans `/admin/e-mails/`, carte « Réglages d'envoi », après la première connexion (§ 4, étape 6). Le mot de passe y est chiffré par une sous-clé d'`APP_KEY`, jamais réaffiché. Les variables `SMTP_*` du `.env` ne servent plus que de repli tant que rien n'est saisi.
4. **Aucune copie des sauvegardes hors d'Hostinger** (décision du 12 décembre 2026) : sauvegarde chiffrée de Kinzo et sauvegardes automatiques d'Hostinger (§ 7). Risque dit : tout est chez un seul prestataire.
3. **SQLite** (`data/kinzo.sqlite`), repli MySQL prévu par le socle si la charge l'exige.

À trancher par Alexandre avant la mise en ligne (rien n'est codé pour l'un ou l'autre) :

1. **Indexation au départ.** Sans le hub, plus rien ne coupe l'indexation : `robots.txt` et `sitemap.xml` de Kinzo sont servis dès la première publication (accueil public et pages légales indexables, le reste en `noindex`). La garder fermée pendant le mois d'usage seul demande une décision (et un petit ajout).
2. **Messagerie.** Il n'y a plus de capteur d'e-mails : tant que les réglages d'envoi ne sont pas saisis dans l'administration (ni `SMTP_*` dans le `.env`), aucun e-mail ne part (mode « aucun »), donc aucune confirmation d'inscription. Le premier compte est donc confirmé en ligne de commande (§ 4, étape 6), puis l'envoi réel par `kinzo@kouzia.com` est réglé tout de suite dans `/admin/e-mails/`.
3. **Centre de données** choisi chez Hostinger pour le site (Union européenne attendu ; à écrire dans la politique de confidentialité s'il est hors de l'Union).

## 2. Variables d'environnement

Toutes vont dans **un seul fichier `.env`, hors de la racine web** (`~/domains/kouzia.com/kinzo-app/shared/.env`, droits 600, § 3), écrit en SSH. Il n'est jamais dans `public_html`, jamais dans le paquet, jamais dans le dépôt. Liste relevée le 12 décembre 2026 (à relire avant chaque mise en ligne : `grep -rhoE "_ENV\['[A-Z_0-9]+|getenv\('[A-Z_0-9]+" app config scripts public | sort -u`).

| Variable | Rôle | Obligatoire | Comment la produire (sur le poste) |
|----------|------|-------------|------------------------------------|
| `APP_ENV` | `production` : aucune erreur à l'écran, base `data/kinzo.sqlite` | oui | valeur fixe `production` |
| `APP_URL` | adresse absolue des liens envoyés par e-mail, jamais tirée de l'en-tête `Host` | oui | `https://kinzo.kouzia.com` (sans barre finale) |
| `APP_KEY` | clé de l'application, sous-clés dérivées (formulaires, liens, second facteur de l'administration) ; ne plus jamais la changer | oui | `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` |
| `BACKUP_KEY` | chiffre les sauvegardes ; 64 caractères hexadécimaux, différente d'`APP_KEY` | oui | `php scripts/sauvegarde.php cle` ; **copie obligatoire dans le gestionnaire de mots de passe** : sans elle, les sauvegardes sont illisibles |
| `TRUSTED_PROXIES` | mandataires de confiance : `cloudflare` (plages officielles de `config/cloudflare.php`, relevées le 12 décembre 2026), et, ou, des IP ou plages CIDR séparées par des virgules | oui | valeur fixe `cloudflare` |
| `TMDB_API_READ` | jeton de lecture (v4) de l'API de TMDB | oui (ou `TMDB_API_KEY`) | compte TMDB, Paramètres, API |
| `TMDB_API_KEY` | clé v3 de TMDB, seulement sans jeton v4 | non | même page |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASS` (ancien nom `SMTP_PASSWORD` accepté) | repli de l'envoi réel tant que rien n'est saisi dans l'administration, mêmes noms que l'ERP Kouzia (`SMTP_SECURE=true` : SSL, port 465 ; `false` : STARTTLS obligatoire, port 587) | **non** : l'envoi se règle dans `/admin/e-mails/` (§ 4, étape 6) | ne pas saisir ; les réglages de l'administration passent devant |
| `SMTP_FROM` (ancien nom `MAIL_FROM`), `MAIL_FROM_NAME` | expéditeur par défaut (proposé dans le formulaire de l'administration) | non (`kinzo@kouzia.com`, « Kinzo ») | rien |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` | notifications de nouveaux épisodes ; sans elles, notifications coupées, le reste marche | oui pour les notifications | `make vapid` dans le dossier du paquet (étape 2 : il n'a pas de `.env`) ; affichées une fois ; ne plus les changer |
| `IMAGES_DIR`, `DB_DSN`, `DB_USER`, `DB_PASSWORD` | autre dossier d'affiches, autre base | non | ne pas saisir |
| `MAIL_CATCHER` | capteur d'e-mails (développement et recette) | non | **ne pas saisir** en ligne : il primerait sur les réglages d'envoi |
| `BACKUP_REMOTE` | copie des sauvegardes par une commande (rclone, scp) | non | **ne pas saisir** : aucune copie hors d'Hostinger (§ 7) |
| `ADMIN_CODE` | développement seulement (serveur intégré de PHP) | non | **ne jamais saisir** : en ligne, le second facteur et le code d'accès de l'administration restent exigés quoi qu'il arrive |

Format : une ligne `NOM=valeur` par variable ; une valeur qui contient une espace ou un `#` se met entre guillemets doubles. Variables internes aux scripts, jamais à saisir : `APP_DEV_RELAUNCHED`, `KINZO_VAPID_RELANCE`.

## 3. Disposition sur le serveur

Hostinger crée le dossier d'un sous-domaine **dans** `public_html` du site principal (`~/domains/kouzia.com/public_html/kinzo`, documentation « How to create a subdomain », relue le 12 décembre 2026). Le code, la base et le `.env` ne doivent jamais y être : ils vont à côté, et le dossier du sous-domaine devient un lien vers le seul dossier `public/` de la version en service (SSH).

```
~/domains/kouzia.com/
├── public_html/
│   └── kinzo  ->  ~/domains/kouzia.com/kinzo-app/current/public   (lien : racine web du sous-domaine)
└── kinzo-app/                                                     (hors web)
    ├── current  ->  releases/<commit>                             (version en service)
    ├── releases/<commit>/   app, config, migrations, public, scripts, templates, LICENSE, NOTICE
    │   ├── .env  ->  ../../shared/.env
    │   └── data  ->  ../../shared/data
    └── shared/
        ├── .env             (600)
        └── data/            (700 : kinzo.sqlite, images, sauvegardes/, journaux, verrous)
```

Seul `public/` est servi : `app/`, `config/`, `data/`, `templates/`, `scripts/` et `.env` ne sont joignables par aucune adresse. `public/.htaccess` refuse en plus les fichiers cachés (`.env`, `.git`, `.user.ini`), les bases, sauvegardes, journaux, clés et archives (`tests/HtaccessTest.php`). Une nouvelle version s'installe à côté, puis `current` bascule d'un coup (retour arrière : § 10).

## 4. Première mise en ligne

### Étape 1. Alexandre : préparer les clés sur son poste

Dans le dossier du paquet de l'étape 2 (sans `.env` : rien n'est lu ni écrit), chaque valeur copiée aussitôt dans le gestionnaire de mots de passe (entrée « Kinzo, production ») :

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"   # APP_KEY
php scripts/sauvegarde.php cle                       # BACKUP_KEY
make vapid                                           # VAPID_PUBLIC_KEY et VAPID_PRIVATE_KEY
```

**Vérifier** : `APP_KEY` et `BACKUP_KEY` font 64 caractères `0-9a-f` et sont différentes ; la clé publique VAPID fait 87 caractères, la privée 43.

### Étape 2. Alexandre ou l'agent : construire le paquet depuis un commit propre

Le paquet est la photo d'un commit de `main`, arbre propre, `make verify` vert (skill `web-release`). Les feuilles et scripts sont servis sans commentaires : `make alleger` en fait des copies dans `public/assets/min/` (générées, non versionnées), ajoutées au paquet.

```bash
REF=main
DIR="$(mktemp -d)/kinzo"
git worktree add --detach "$DIR" "$REF"
test -z "$(git status --porcelain --untracked-files=no)" && test "$(git rev-parse HEAD)" = "$(git -C "$DIR" rev-parse HEAD)" && make verify
( cd "$DIR" && make alleger )
C=$(git -C "$DIR" rev-parse --short HEAD)
AJOUTS=()
for f in $(cd "$DIR" && find public/assets/min -type f | sort); do
  AJOUTS+=("--prefix=$(dirname "$f")/" "--add-file=$DIR/$f")
done
git -C "$DIR" archive --format=zip -o "$HOME/kinzo-$C.zip" "${AJOUTS[@]}" --prefix= HEAD -- \
  app config migrations public scripts templates .claude/kouzia.json LICENSE NOTICE \
  ':(exclude)public/router.php'
# Étape 1 ici si les clés ne sont pas encore faites, puis :
git worktree remove --force "$DIR"
```

**Vérifier** :

```bash
unzip -l "$HOME/kinzo-$C.zip" | grep -c 'public/assets/min/'   # autant que de .css et .js de public/assets (66 le 12/12/2026)
unzip -l "$HOME/kinzo-$C.zip" | awk '{print $4}' | grep -E '^(data|tests|docs|node_modules)/|^\.env|^Makefile$|router\.php$|\.md$'   # aucune ligne
unzip -l "$HOME/kinzo-$C.zip" | grep -c 'public/.htaccess'   # 1
```

| Publié | Raison |
|--------|--------|
| `app/`, `config/`, `migrations/`, `scripts/`, `templates/` | code, réglages sans secret, migrations, tâche planifiée et commandes |
| `public/` sauf `router.php` | seul dossier servi, avec `.htaccess` et `.user.ini` |
| `public/assets/min/` (`make alleger`) | copies servies des CSS et JS, sans commentaires |
| `.claude/kouzia.json` | source de la mention « Design et développement : Kouzia » (condition de la licence) |
| `LICENSE`, `NOTICE` | GPL-3.0, condition additionnelle, crédits |

Jamais publiés : `tests/`, `docs/`, le reste de `.claude/`, `data/`, `.env`, `.env.example`, `node_modules/`, `package*.json`, `Makefile`.

### Étape 3. Alexandre : hPanel, une fois

1. **Sous-domaine** : site `kouzia.com`, Domaines, Sous-domaines : créer `kinzo` avec le dossier proposé (`public_html/kinzo`). Si `kouzia.com` n'est pas un site de ce compte Hostinger, s'arrêter et demander : le sous-domaine s'ajoute alors autrement.
2. **CDN d'Hostinger coupé** pour ce site (Performance, CDN) : Cloudflare est déjà devant ; deux CDN en chaîne retirent l'en-tête de Cloudflare et brouillent l'IP (documentation d'Hostinger « Hostinger CDN: Visitor IP addresses », relue le 12 décembre 2026).
3. **PHP** (Avancé, Configuration PHP) : version 8.3 ; extensions `pdo_sqlite`, `sqlite3`, `sodium`, `openssl`, `curl`, `mbstring`, `fileinfo`, `zlib`, `intl`, et `gd` (conversion des affiches en WebP). Options PHP : `upload_max_filesize` 16M et `post_max_size` 20M (import d'historique) si le `.user.ini` du paquet n'est pas lu ; `display_errors` coupé.
4. **SSH** (Avancé, Accès SSH) : activer, noter l'hôte, le port (65002 en général chez Hostinger) et l'utilisateur (`u` suivi de chiffres). Clé SSH du poste plutôt qu'un mot de passe.
5. **Certificat** pour `kinzo.kouzia.com` (Cloudflare en « Full (strict) » l'exige) : soit le certificat d'origine de Cloudflare (SSL/TLS, Origin Server, 15 ans, reconnu par Cloudflare seul), installé dans hPanel en certificat personnalisé ; soit le SSL gratuit d'Hostinger, émis pendant que l'enregistrement DNS est encore « DNS only » (§ 6), puis renouvelé à travers Cloudflare.

**Vérifier** : `ssh -p <port> <utilisateur>@<hôte>` ouvre une session ; `php -v` affiche 8.3 (sinon : le PHP de la ligne de commande n'est pas celui du site, demander son chemin au support) ; `php -m | grep -E -i 'pdo_sqlite|sodium|openssl|curl|gd|mbstring'` liste les six.

### Étape 4. Alexandre : envoyer le paquet et l'installer (SSH)

Envoi du zip par SFTP (même hôte, même port) ou par le Gestionnaire de fichiers de hPanel dans `~/`. Puis, en SSH, `C` étant le commit du paquet :

```bash
cd ~/domains/kouzia.com
mkdir -p kinzo-app/releases kinzo-app/shared/data && chmod 700 kinzo-app/shared/data
unzip -q ~/kinzo-$C.zip -d kinzo-app/releases/$C
ln -s ../../shared/.env kinzo-app/releases/$C/.env
ln -s ../../shared/data kinzo-app/releases/$C/data
ln -sfn releases/$C kinzo-app/current
ls -A public_html/kinzo          # seulement la page d'attente d'Hostinger (default.php)
rm -r public_html/kinzo && ln -s "$HOME/domains/kouzia.com/kinzo-app/current/public" public_html/kinzo
```

**Vérifier** : `ls -l public_html/kinzo` montre le lien ; `ls kinzo-app/current/public/.htaccess` existe.

### Étape 5. Alexandre : écrire le `.env` (SSH)

```bash
cd ~/domains/kouzia.com/kinzo-app/shared
umask 077 && nano .env           # variables du § 2, copiées du gestionnaire de mots de passe
chmod 600 .env && ls -l .env     # -rw------- : lisible du seul compte
```

**Vérifier** : `cd ../current && php scripts/dev.php info` : PHP 8.3, extensions en `[ok]`, « Environnement prêt. », code 0. Aucune valeur n'est affichée.

### Étape 6. Alexandre : créer la base et son compte (SSH)

```bash
cd ~/domains/kouzia.com/kinzo-app/current
php scripts/migrate.php          # « N migration(s) appliquée(s) ; base à jour (N au total). », N = fichiers de migrations/ (29 le 12/12/2026, avec 610_reglages_envoi.sql)
```

Puis s'inscrire sur `https://kinzo.kouzia.com/compte/inscription/` (après le § 6, Cloudflare). Aucun e-mail ne part encore : confirmer le compte et poser le rôle d'administrateur en une commande, `php scripts/admin.php <pseudo> --confirmer` (« Compte confirmé en ligne de commande », code 0). Se connecter, ouvrir `/admin/` : enrôlement du second facteur (application d'authentification, 10 codes de secours rangés dans le gestionnaire de mots de passe).

Ensuite, **régler l'envoi** dans `/admin/e-mails/`, carte « Réglages d'envoi » (valeurs de la messagerie d'Hostinger, à confirmer dans hPanel, Emails, Configuration) : serveur `smtp.hostinger.com`, port `465`, sécurité SSL, identifiant `kinzo@kouzia.com`, mot de passe de cette boîte (copié du gestionnaire de mots de passe, jamais dans le chat), adresse de l'expéditeur `kinzo@kouzia.com`, nom « Kinzo » ; « Enregistrer », puis « Tester la connexion » (cause du refus en clair s'il échoue : port fermé, identifiant refusé…), puis « M'envoyer un essai ». L'e-mail de confirmation de l'inscription, resté en file, peut être retiré (« Retirer ») : le compte est déjà confirmé.

**Vérifier** : « Connexion réussie » et l'essai reçu dans la boîte du compte administrateur ; bandeau de `/admin/e-mails/` : mode SMTP, « Les e-mails partent avec les réglages ci-dessous » ; une inscription de test reçoit son lien, qui commence par `https://kinzo.kouzia.com/compte/confirmer?jeton=`.

### Étape 7. Alexandre : tâche planifiée (hPanel, Avancé, Tâches Cron)

Tâche personnalisée, toutes les 15 minutes (`*/15 * * * *`) :

```
/usr/bin/php /home/<utilisateur>/domains/kouzia.com/kinzo-app/current/scripts/cron.php
```

Chemin réel du dossier : `pwd` dans `kinzo-app` en SSH ; chemin de PHP : `command -v php` (prendre celui de la version 8.3).

**Vérifier** : 20 minutes plus tard, `/admin/systeme/`, Tâche planifiée : dernier passage récent, toutes les tâches réussies. Le lendemain matin : Sauvegardes, sauvegarde du jour ; en SSH, `php scripts/sauvegarde.php verifier` : « Sauvegarde valide ».

## 5. Publications suivantes (SSH)

1. Paquet construit comme à l'étape 2, sur le nouveau commit, envoyé dans `~/`.
2. Sauvegarde avant mise à jour : `cd ~/domains/kouzia.com/kinzo-app/current && php scripts/sauvegarde.php creer --type=avant-mise-a-jour` (code 0, nom affiché).
3. Installation à côté, puis bascule :

```bash
cd ~/domains/kouzia.com/kinzo-app
unzip -q ~/kinzo-$C.zip -d releases/$C
ln -s ../../shared/.env releases/$C/.env && ln -s ../../shared/data releases/$C/data
( cd releases/$C && php scripts/migrate.php )   # liste des migrations appliquées, ou « Base déjà à jour »
ln -sfn releases/$C current
ls -1t releases | tail -n +6 | while read -r v; do rm -r "releases/$v"; done   # garder les 5 dernières versions
```

4. Vérifications du § 9. Les fichiers à `?v=` changent d'adresse à chaque publication ; `/sw.js` est revalidé par le navigateur. Si l'ancienne version reste servie quelques minutes (cache des chemins de PHP), hPanel, Configuration PHP : enregistrer à nouveau la version pour relancer PHP.

## 6. Cloudflare (Alexandre, zone `kouzia.com`)

| Réglage | Valeur | Raison |
|---------|--------|--------|
| DNS | `A kinzo` vers l'adresse IP du site dans hPanel (et `AAAA` si hPanel en donne une), **proxifié** (nuage orange) | Cloudflare devant le site ; « DNS only » seulement le temps d'émettre le SSL d'Hostinger (étape 3, point 5) |
| SSL/TLS | **Full (strict)** ; version minimale TLS 1.2 | chiffré jusqu'au serveur, certificat vérifié |
| Always Use HTTPS | actif | le `.htaccess` redirige aussi |
| Règles de cache | **aucune « Cache Everything »** ni règle qui touche le HTML de `kinzo.kouzia.com` | pages personnelles ; Cloudflare ne garde par défaut que les fichiers statiques, selon leur `Cache-Control` |
| Rocket Loader, Email Address Obfuscation, Web Analytics (RUM), Zaraz | coupés | ils injectent des scripts (engagement « aucun traceur », CSP) |
| Bot Fight Mode | coupé | il pose le cookie `__cf_bm` (engagement « aucun cookie hors session ») |
| HSTS de Cloudflare | non (Kinzo l'envoie lui-même) | une seule source |

**Vérifier** : `nslookup kinzo.kouzia.com` répond des adresses de Cloudflare ; `https://kinzo.kouzia.com/` répond 200 (une erreur 526 : certificat d'origine absent ou invalide, étape 3 point 5).

## 7. Sauvegardes

- Sauvegarde chiffrée de Kinzo (`modules/sauvegarde-chiffree`) : copie cohérente par `VACUUM INTO`, gzip, chiffrement authentifié libsodium ; une par jour au premier passage de la tâche après 3 h (heure de Paris), gardées 30 jours, vérifiées chaque semaine. Emplacement : `kinzo-app/shared/data/sauvegardes/` (700, fichiers 600, hors web). Clé : `.env` et gestionnaire de mots de passe.
- Sauvegardes d'Hostinger (Fichiers, Sauvegardes de hPanel) : fichiers du compte, rythme et durée selon l'offre ; elles restent chez Hostinger.
- **Aucune copie hors d'Hostinger** (décision du 12 décembre 2026). Risque dit et accepté : un incident chez Hostinger (compte, centre de données) toucherait à la fois le site et ses sauvegardes. Pour y revenir un jour, les fichiers sont chiffrés (n'importe quel stockage convient) ; options étudiées, rien de réglé ni de codé :
  1. *Tirée depuis une machine d'Alexandre* : chaque jour après 3 h 30, `rsync -a -e "ssh -p <port>" <utilisateur>@<hôte>:domains/kouzia.com/kinzo-app/shared/data/sauvegardes/ /sauvegardes/kinzo/`, avec une clé SSH réservée à cela. Rien à coder ; le serveur d'Hostinger ne détient aucun accès au stockage de secours.
  2. *Poussée par Kinzo* (`BACKUP_REMOTE`, commande `copier`) : demande `proc_open` (souvent coupé sur un hébergement mutualisé, à vérifier) et un outil (rclone, scp) installé dans le compte, avec un accès en écriture au stockage distant gardé sur le serveur.
  3. *Téléchargement à la main* (Gestionnaire de fichiers) : sans outil, mais dépend d'un geste régulier.
- **Restaurer** (SSH) : `php scripts/sauvegarde.php liste`, puis `restaurer <nom> --oui` (vérification, sauvegarde de sécurité de la base actuelle, puis remplacement) ; `php scripts/migrate.php` si la sauvegarde est plus ancienne que le code.

## 8. Journaux et jetons : ce qui est garanti, et ce qui ne l'est pas

Garanti par Kinzo (`tests/JournauxTest.php`, dans `make verify`) : aucun journal de requêtes ; aucun appel de journal ne reçoit l'adresse, la requête, le Referer ou un jeton ; jetons gardés en base par leur seule empreinte SHA-256 ; journal d'erreurs de PHP (`data/php-errors.log`) affiché masqué dans l'administration et purgé à 6 mois.

Non garanti, et non réglable chez Hostinger : le **journal d'accès** d'Hostinger (Trafic, Journaux d'accès de hPanel) garde 7 jours, pour chaque requête, l'heure, l'IP complète du visiteur, son pays, **l'adresse demandée**, le statut et le navigateur (documentation d'Hostinger « How long Hostinger keeps website access logs », relue le 12 décembre 2026 ; le Referer n'y figure pas). Les liens à jeton y arrivent donc en clair à leur première ouverture : `/compte/confirmer?jeton=` (48 h, usage unique), `/compte/nouveau-mot-de-passe?jeton=` (1 h, usage unique), `/compte/adresse/confirmer?jeton=` (24 h, usage unique), `/calendrier/desinscription/?jeton=` (60 jours, usage unique) et `/wrapped/{jeton}/` (lien secret du Wrapped, valable jusqu'à ce que son propriétaire le coupe). Le journal n'est lisible que du compte Hostinger d'Alexandre et d'Hostinger ; un lien à usage unique déjà utilisé n'y vaut plus rien. Le lien du Wrapped reste le seul à garder sa valeur : son propriétaire le coupe ou le remplace dans Kinzo. Cette limite s'écarte de la rule `lecons-securite` (« Journaux ») ; elle est dite à Alexandre pour décision.

Cloudflare voit aussi chaque requête (il termine le HTTPS) ; son offre gratuite ne donne pas accès à un journal détaillé des requêtes.

## 9. Vérifications après mise en ligne

L'agent peut lancer ces commandes sur l'adresse publique (aucun accès au serveur) :

```bash
H=https://kinzo.kouzia.com
for p in / /mentions/ /confidentialite/ /credits/ /accessibilite/ /plan-du-site/ /robots.txt /sitemap.xml /llms.txt /manifest.json /sw.js /hors-ligne/ /film/550/; do
  curl -s -o /dev/null -w "%{http_code}  $p\n" "$H$p"; done                                  # 200 partout
curl -s -o /dev/null -w "%{http_code}  404 attendue, page du site\n" "$H/page-qui-n-existe-pas/"
curl -s -o /dev/null -w "%{http_code}  404 attendue, page du site\n" "$H/autre.php"
curl -s -o /dev/null -w "%{http_code}  HTTP vers HTTPS : 301 attendu\n" "http://kinzo.kouzia.com/"
for p in /.env /.htaccess /.user.ini /router.php /app/bootstrap.php /config/app.php /data/kinzo.sqlite /README.md /composer.json; do
  curl -s -o /dev/null -w "%{http_code}  $p (403 ou 404 attendu)\n" "$H$p"; done
curl -s -o /dev/null -w "%{http_code}  POST hors formulaire : 403 attendu\n" -X POST "$H/film/550/"

# En-têtes
bash .claude/skills/web-audit/scripts/check-headers.sh "$H"
curl -s -D - -o /dev/null "$H/liste/" | grep -i -E '^(x-robots-tag|cache-control)'          # noindex, no-store
curl -s -D - -o /dev/null "$H/sw.js" | grep -i '^cache-control'                            # no-cache
curl -s -D - -o /dev/null "$H/manifest.json" | grep -i '^cache-control'                    # max-age=86400
V=$(curl -s "$H/" | grep -o '/assets/[a-z/]*site\.css?v=[0-9]*' | head -1)
curl -s -D - -o /dev/null "$H$V" | grep -i -E '^(cache-control|x-content-type-options|strict-transport)'   # max-age=31536000, immutable ; nosniff ; HSTS
curl -s -D - -o /dev/null "$H/assets/css/site.css" | grep -i '^cache-control'               # max-age=604800 (sans ?v=)
curl -s -D - -o /dev/null "$H/assets/polices/oswald/oswald-400-700-latin.woff2" | grep -i '^cache-control'   # max-age=2592000
curl -s -D - -o /dev/null "$H/" | grep -i -E '^(set-cookie|server|x-powered-by)'             # aucun cookie sans connexion (ni __cf_bm), pas de X-Powered-By

# Compression : Content-Encoding et poids transféré comparé au poids brut
for p in / /credits/ "$V"; do
  z=$(curl -s -o /dev/null -H 'Accept-Encoding: br, gzip' -w '%{size_download}' "$H$p")
  b=$(curl -s -o /dev/null -H 'Accept-Encoding: identity' -w '%{size_download}' "$H$p")
  e=$(curl -s -D - -o /dev/null -H 'Accept-Encoding: br, gzip' "$H$p" | tr -d '\r' | grep -i '^content-encoding' | cut -d' ' -f2)
  echo "$p  encodage=${e:-aucun}  transféré=$z o  brut=$b o"; done

# Aucun script ajouté par Cloudflare : 0 attendu
curl -s "$H/mentions/" | grep -c -E 'cdn-cgi|cloudflareinsights|rocket-loader|email-decode'
```

Puis à la main (Alexandre) :

1. **IP vue par Kinzo** : `/admin/systeme/#connexion` depuis le téléphone en 4G puis depuis la maison. Attendu : « La connexion vient de Cloudflare : Oui », mandataires « Cloudflare », IP retenue masquée qui change entre les deux réseaux et commence comme l'IP publique du réseau utilisé, « lue dans l'en-tête de Cloudflare », HTTPS « Oui ». « Non » avec l'en-tête ignoré : le serveur remet déjà l'adresse du visiteur (IP retenue juste) ou le CDN d'Hostinger est resté actif (étape 3, point 2).
2. **Parcours** P1 à P10 sur téléphone et ordinateur, console sans erreur (aucune ressource bloquée par la CSP), puis sans JavaScript ; poids de chaque page sous 120 Ko hors affiches (objectif 100 Ko), compression comprise.
3. **Liens à jeton dans un vrai navigateur** (rule `lecons-securite`) : mot de passe oublié jusqu'au nouveau mot de passe ; lien du Wrapped créé, ouvert en fenêtre privée, puis coupé (404 ensuite).
4. **Appli et notifications** : installation sur un téléphone, notifications activées ; à la déconnexion, le service worker est retiré.
5. `git tag release-AAAA-MM-JJ <commit>` après accord.

## 10. Retour arrière

- Code : `ln -sfn releases/<commit précédent> current` dans `kinzo-app` (5 versions gardées), puis vérifications du § 9.
- Base : elle ne revient pas avec le code. Migration incompatible : restaurer la sauvegarde `avant-mise-a-jour` (§ 7), puis basculer sur la version précédente.
- Ne jamais corriger sur le serveur : corriger sur une branche, nouveau paquet, nouvelle publication.

## 11. Dépannage

| Symptôme | Cause probable | Correction |
|----------|----------------|------------|
| Erreur 500 sur toutes les pages, journal « Options not allowed » | `Options +FollowSymLinks` refusé par le serveur | retirer `+FollowSymLinks` de la première ligne de `public/.htaccess` (commit, nouveau paquet) |
| 526 chez Cloudflare | certificat d'origine absent ou expiré | étape 3, point 5 |
| Toutes les IP retenues commencent comme celles de Cloudflare | `TRUSTED_PROXIES` absent du `.env` | § 2, puis § 9 point 1 |
| « Extension PHP manquante » | extension non cochée dans hPanel | étape 3, point 3 |
| Pas d'e-mail | réglages d'envoi absents, mot de passe illisible (`APP_KEY` changée) ou sortie SMTP refusée | `/admin/e-mails/` : « Tester la connexion » (cause du refus), réglages saisis de nouveau, puis messagerie de kouzia.com |
| Formulaire refusé en 403 | route POST nouvelle, absente du `.htaccess` | `tests/HtaccessTest.php` le signale avant la livraison |

## 12. Ce qui manque encore

Côté Alexandre, dans l'ordre : décisions du § 1, étape 3 (hPanel), § 6 (Cloudflare), étape 1 (clés), étape 4 (paquet), étape 5 (`.env`), étape 6 (base, compte, administration, réglages d'envoi), étape 7 (tâche), § 9 (vérifications), puis Search Console et Bing Webmaster Tools (propriété vérifiée par DNS, sitemap envoyé).

Côté code : P2, `APP_KEY` n'est pas contrôlée à la lecture (rule `lecons-securite` : `^[0-9a-fA-F]{64}$`) ; la clé produite à l'étape 1 a la bonne forme.
