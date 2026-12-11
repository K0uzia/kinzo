# Mise en ligne de Kinzo sur KouziaHub

Source de la partie « procédure de mise en ligne » du dossier de livraison (livrable 06, skill `livrables`). Préparée le 5 décembre 2026 pour la V0, mise à jour le 11 décembre 2026 pour l'état du dépôt à ce jour (V0 à V3 en local : appli installable et notifications, Wrapped et ses sons, liens secrets `/wrapped/{jeton}/`, défis, modération) d'après le dépôt de KouziaHub (branche `main`, commit `fd933b8`).

Rien n'a été envoyé ni réglé : l'agent prépare le paquet, la configuration et les contrôles ; **chaque geste marqué « Alexandre » est fait par lui**, dans le hub, sur le CT ou sur son poste, et chaque geste est suivi de sa vérification. Aucun secret ne passe par le chat, un e-mail ou un fichier du dépôt : il va du poste d'Alexandre au gestionnaire de mots de passe, puis dans la fiche du site du hub.

## 1. Déjà tranché

1. **E-mails capturés** (décision du 6 décembre 2026). Le pare-feu du CT refuse toute sortie SMTP (25, 465, 587) aux comptes des sites. `MAIL_CATCHER=127.0.0.1:1025` envoie chaque e-mail au capteur du hub ; l'option du site « Rediriger les e-mails vers mon adresse » les fait suivre à Alexandre. L'envoi réel viendra avec le compte SMTP et IMAP de kinzo@kouzia.com, une fois la partie publique finie et avec un tableau de bord d'administration (à ajouter d'abord au cahier des charges).
2. **Copie des sauvegardes hors du serveur par Proxmox** (décision du 6 décembre 2026) : la commande `copier` de la brique de sauvegarde ne marche pas dans le CT (`proc_open` coupé).
3. **Date de mise en ligne** : reportée le 6 décembre 2026 (« on continue en local »). Cette procédure est prête pour le jour où Alexandre la décide.

## 2. Variables d'environnement

Liste complète des variables lues par le code (`app/`, `config/`, `scripts/`, `public/`, relevé du 11 décembre 2026 sur le commit `b22a079` ; à relire avant chaque mise en ligne : `grep -rhoE "_ENV\['[A-Z_0-9]+|getenv\('[A-Z_0-9]+" app config scripts public | sort -u`). Toutes se saisissent dans la fiche du site du hub (onglet Variables) : le hub écrit le `.env` hors du dossier public (`root:php-kinzo`, 440) et le relie à chaque version. Le hub refuse dans une valeur les guillemets, `\`, `$`, l'accent grave et le retour à la ligne : les clés produites ci-dessous n'en contiennent jamais ; un mot de passe SMTP doit les éviter aussi.

| Variable | Rôle | Obligatoire | Comment la produire (sur le poste) |
|----------|------|-------------|------------------------------------|
| `APP_ENV` | `production` : aucune erreur à l'écran, base `data/kinzo.sqlite`, e-mails par le capteur ou le SMTP | oui | valeur fixe `production` |
| `APP_URL` | adresse absolue des liens envoyés (confirmation, nouveau mot de passe, nouvelle adresse, désinscription du récap, lien secret du Wrapped), jamais tirée de l'en-tête `Host` | oui | valeur fixe `https://kinzo.kouzia.com` (sans barre finale) |
| `APP_KEY` | clé de l'application, dont sont dérivées les sous-clés (formulaires, liens) ; ne plus jamais la changer | oui (sans elle : clé locale `data/app.key` et message au journal) | `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` |
| `BACKUP_KEY` | chiffre les sauvegardes ; 64 caractères hexadécimaux en minuscules, différente d'`APP_KEY` | oui (sans elle la sauvegarde du jour échoue, code 1) | `php scripts/sauvegarde.php cle` ; **copie obligatoire dans le gestionnaire de mots de passe** : sans elle, les sauvegardes sont illisibles |
| `TMDB_API_READ` | jeton de lecture (v4) de l'API de TMDB, envoyé en en-tête | oui (ou `TMDB_API_KEY`) | compte TMDB, Paramètres, API, « Jeton d'accès en lecture à l'API » |
| `TMDB_API_KEY` | clé v3 de TMDB, seulement sans jeton v4 (elle passe dans l'adresse appelée) | non | même page de TMDB |
| `MAIL_CATCHER` | capteur d'e-mails du hub ; prime sur le SMTP | oui tant que l'envoi réel n'est pas ouvert | valeur fixe `127.0.0.1:1025` |
| `SMTP_FROM` (ancien nom `MAIL_FROM` accepté), `MAIL_FROM_NAME` | expéditeur | non (`kinzo@kouzia.com` et « Kinzo » par défaut) | rien à produire |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASS` (ancien nom `SMTP_PASSWORD` accepté) | envoi réel, mêmes noms que l'ERP Kouzia (`SMTP_SECURE=true` : SSL, port 465 par défaut ; `false` : STARTTLS obligatoire, port 587 par défaut) | non, seulement le jour où l'envoi réel est ouvert | messagerie de kouzia.com (mot de passe de la boîte mail, pas celui du panneau) |
| `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` | signature des notifications de nouveaux épisodes (Web Push). Sans elles : notifications coupées (message au journal), le reste du site marche | oui pour les notifications (V3) | `make vapid` dans le dossier du paquet (étape 2 : il n'a pas de `.env`, la commande ne refuse donc pas) ; affichées une fois. Ne plus les changer : tous les appareils devraient se réabonner |
| `IMAGES_DIR` | dossier des affiches converties | non : `data/images` par défaut (dossier persistant) | ne pas saisir |
| `DB_DSN`, `DB_USER`, `DB_PASSWORD` | autre base que SQLite | non : refusées par le hub ; vides, la base est `data/kinzo.sqlite` | ne pas saisir, ne pas créer de base MariaDB |
| `BACKUP_REMOTE` | copie des sauvegardes hors du serveur | non : impossible dans le CT (copie par Proxmox, § 1) | ne pas saisir |

Variables internes aux scripts, jamais à saisir : `APP_DEV_RELAUNCHED` (`scripts/dev.php`), `KINZO_VAPID_RELANCE` (`scripts/vapid.php`).

## 3. Étapes

### Étape 1. Alexandre : préparer les clés sur son poste

Dans le dossier du paquet créé à l'étape 2 (aucun `.env` : rien n'est lu ni écrit), une commande par clé, chaque valeur copiée aussitôt dans le gestionnaire de mots de passe (entrée « Kinzo, production ») :

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"   # APP_KEY
php scripts/sauvegarde.php cle                       # BACKUP_KEY
make vapid                                           # VAPID_PUBLIC_KEY et VAPID_PRIVATE_KEY
```

**Vérifier** : quatre entrées dans le gestionnaire ; `APP_KEY` et `BACKUP_KEY` font 64 caractères `0-9a-f` et sont différentes ; la clé publique VAPID fait 87 caractères, la privée 43. Le jeton TMDB est déjà dans le gestionnaire (sinon le copier depuis le compte TMDB).

### Étape 2. Alexandre ou l'agent : construire le paquet depuis un commit propre

Le paquet est la photo d'un commit de `main`, arbre propre, `make verify` vert (skill `web-release`). Les feuilles de style et les scripts sont servis sans leurs commentaires (décision du 6 décembre 2026) : `make alleger` en fait des copies dans `public/assets/min/` (générées, jamais versionnées), ajoutées au paquet une à une ; le site les sert à la place des sources commentées (`asset()`) et reprend les sources si elles manquent.

```bash
REF=main
DIR="$(mktemp -d)/kinzo"
git worktree add --detach "$DIR" "$REF"
# Contrôles : dans le dépôt principal, arbre propre et sur le même commit (le dossier du paquet n'a ni node_modules
# ni base de développement ; sinon : cd "$DIR" && npm ci && APP_ENV=local make verify).
test -z "$(git status --porcelain --untracked-files=no)" && test "$(git rev-parse HEAD)" = "$(git -C "$DIR" rev-parse HEAD)" && make verify
( cd "$DIR" && make alleger )
C=$(git -C "$DIR" rev-parse --short HEAD)
# Copies sans commentaires, non versionnées : chacune ajoutée à son chemin (git 2.35 ou plus).
AJOUTS=()
for f in $(cd "$DIR" && find public/assets/min -type f | sort); do
  AJOUTS+=("--prefix=$(dirname "$f")/" "--add-file=$DIR/$f")
done
git -C "$DIR" archive --format=zip -o "$HOME/kinzo-$C.zip" "${AJOUTS[@]}" --prefix= HEAD -- \
  app config migrations public scripts templates .claude/kouzia.json LICENSE NOTICE \
  ':(exclude)public/router.php'
# Étape 1 ici, avant de retirer le dossier, si les clés ne sont pas encore faites.
git worktree remove --force "$DIR"
```

**Vérifier** :

```bash
unzip -l "$HOME/kinzo-$C.zip" | grep -c 'public/assets/min/'   # autant que de .css et .js dans public/assets/css et js (64 le 11/12/2026)
unzip -l "$HOME/kinzo-$C.zip" | awk '{print $4}' | grep -E '^(data|tests|docs|node_modules)/|^\.env|^Makefile$|router\.php$|\.md$'   # aucune ligne
unzip -l "$HOME/kinzo-$C.zip" | tail -1   # 537 fichiers, 4,7 Mo le 11/12/2026
```

Essai du 11 décembre 2026 (commit `b22a079`, dossier temporaire, rien envoyé) : `make alleger` refait 64 copies (174 Ko compressés au lieu de 288 Ko), archive de 537 fichiers, sans `data/`, `tests/`, `docs/`, `.env`, `router.php` ni `.md` ; `scripts/migrate.php` sur une base neuve : « 27 migration(s) appliquée(s) ; base à jour (27 au total). », code 0. Dans le dossier du paquet, `make verify` donne les tests et le dépôt verts mais le contrôle de mise en page s'arrête (pas de `node_modules`, pas d'`APP_ENV=local`) : d'où la commande ci-dessus.

Polices : `public/assets/polices/` est versionné et prêt. Seulement après un `make appliquer` (qui repose les polices d'origine de `docs/source/polices/`) : `make polices` (Python 3 et `pip install fonttools brotli`), puis commit.

| Publié | Raison |
|--------|--------|
| `app/`, `config/`, `migrations/`, `scripts/`, `templates/` | code, réglages sans secret, migrations, tâche planifiée et commandes |
| `public/` sauf `router.php` | seul dossier servi (dont `assets/son/`, sons du Wrapped) ; `router.php` ne sert qu'au serveur de développement |
| `public/assets/min/` (`make alleger`, hors du dépôt) | copies servies des CSS et JS, sans commentaires |
| `.claude/kouzia.json` | source unique de la mention « Design et développement : Kouzia » lue par `config/app.php` (condition de la licence) |
| `LICENSE`, `NOTICE` | GPL-3.0, condition additionnelle, crédits (TMDB, animeApi, sons du Wrapped) |

Jamais publiés : `tests/`, `docs/`, le reste de `.claude/`, `data/`, `.env`, `.env.example`, `node_modules/`, `package*.json`, `Makefile`. Le dossier `data/` surtout : le hub copierait dans le dossier persistant les fichiers de la version qui n'y sont pas encore (base de développement, `app.key`).

### Étape 3. Alexandre : retouches du hub (nginx et journaux)

Le bloc nginx d'un site est réécrit par le hub à chaque réglage (`nginxConf()`, `scripts/php-ct/agent/sites.mjs`) : ce qui est propre à Kinzo passe donc par une ligne `include` ajoutée une fois au hub. Texte exact et explications : `docs/livrables/sources/nginx-kinzo.conf` (§ 5 ci-dessous).

1. Sur le CT : partie 1 du fichier dans `/etc/nginx/http.d/10-journal-masque.conf` (journal d'accès sans jeton ni IP complète), à reprendre aussi dans `install.sh` du hub.
2. Dans le hub, `nginxConf()` : les trois retouches écrites en fin de fichier (format `masq_journal`, journal d'erreurs au niveau `error`, `include /etc/nginx/kouziaphp-extra/${spec.slug}/*.conf;`), puis mise à jour du CT par le hub.
3. Sur le CT : partie 2 du fichier dans `/etc/nginx/kouziaphp-extra/kinzo/kinzo.conf` (`root:root`, 644).
4. Sur le CT : rotation des journaux des sites (le hub ne la pose pas ; « Journaux techniques : 6 mois » de la politique de confidentialité), fichier `/etc/logrotate.d/kouziaphp-sites` :

```
/srv/sites/*/logs/nginx-access.log /srv/sites/*/logs/nginx-error.log /srv/sites/*/logs/php-errors.log /srv/sites/*/logs/php-fpm.log /srv/sites/*/logs/php-slow.log {
    weekly
    rotate 26
    missingok
    notifempty
    compress
    delaycompress
    copytruncate
}
```

5. Facultatif : Brotli (`apk search nginx-mod-http-brotli`, non vérifié d'ici ; si le paquet existe, l'ajouter à `install.sh` et décommenter les trois lignes `brotli` de la partie 2) ; extension `sqlite3` dans `KP_PHP_EXTENSIONS` (`scripts/php-ct/lib.sh`) pour une restauration sans couper le site (§ 6).

**Vérifier**, sur le CT (le site kinzo existe après l'étape 4 ; refaire ces lignes après elle) :

```bash
nginx -t                                  # « syntax is ok » et « test is successful »
logrotate -d /etc/logrotate.d/kouziaphp-sites 2>&1 | grep -i error   # aucune ligne
rc-service nginx reload
# Faux jetons (jamais un vrai) : adresse, adresse mal tapée, requête, Referer
F=AAAAbbbbCCCCdddd1111_-zz; H=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef
for u in "/wrapped/$F/" "/wrapprd/$F/" "/compte/confirmer?jeton=$H" "/calendrier/desinscription/?jeton=$H"; do
  curl -s -o /dev/null -H 'Host: kinzo.kouzia.com' -e "https://kinzo.kouzia.com/wrapped/$F/" "http://127.0.0.1:8080$u"; done
grep -c -e "$F" -e "$H" /srv/sites/kinzo/logs/nginx-access.log /srv/sites/kinzo/logs/nginx-error.log   # 0 et 0
tail -4 /srv/sites/kinzo/logs/nginx-access.log   # [masque] à la place des jetons, IP terminée par .0
```

### Étape 4. Alexandre : créer le site dans le hub

| Réglage | Valeur |
|---------|--------|
| Identifiant | `kinzo` (adresse `kinzo.kouzia.com`, imposée par le hub : identifiant + domaine des sites) |
| Version de PHP | 8.3 |
| Dossier public | `public` |
| Dossiers persistants | `data` (base SQLite, affiches, sauvegardes, verrous ; hors du dossier public, au seul compte du site) |
| Dossiers persistants publics | aucun |
| Base MariaDB | **ne pas la créer** : elle remplirait `DB_DSN` et Kinzo quitterait SQLite |
| Tâche planifiée | `scripts/cron.php`, toutes les 15 minutes (`15m`) |
| Sortie HTTPS | ouverte : TMDB (`api.themoviedb.org`, `image.tmdb.org`), table animeApi (`raw.githubusercontent.com`), services de push des navigateurs (`fcm.googleapis.com`, `updates.push.services.mozilla.com`, `web.push.apple.com`, `*.notify.windows.com`) ; relève IMAP fermée |
| Indexation | coupée au départ (étape 12) |
| Mémoire, durée d'une requête, taille d'envoi | valeurs par défaut (256 Mo, 30 s, 32 Mo ; l'import d'historique accepte 16 Mo) |

L'enregistrement DNS `kinzo.kouzia.com` (CNAME vers le tunnel, proxifié) est créé par le hub à la création du site. Ne pas le créer à la main dans Cloudflare : le hub refuse un enregistrement qu'il n'a pas posé.

**Vérifier** : la fiche du site est en ligne ; `nslookup kinzo.kouzia.com` répond (adresses de Cloudflare) ; le contrôle anti-fuite du hub est vert.

### Étape 5. Alexandre : saisir les variables

Dans la fiche du site, onglet Variables, les variables du § 2 marquées « oui » : `APP_ENV`, `APP_URL`, `APP_KEY`, `BACKUP_KEY`, `TMDB_API_READ`, `MAIL_CATCHER`, `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, copiées depuis le gestionnaire de mots de passe. Puis l'option « Rediriger les e-mails vers mon adresse ».

**Vérifier** : le hub affiche les huit noms, valeurs masquées ; aucune refusée.

### Étape 6. Alexandre : envoyer le paquet et publier

Envoyer `kinzo-<commit>.zip` dans le hub, puis publier.

**Vérifier** : Scripts, `scripts/dev.php` avec `info` : PHP 8.3, extensions `pdo_sqlite`, `openssl`, `sodium`, `mbstring` en `[ok]`, `gd` en `[ok]`, « Environnement prêt. », code 0.

### Étape 7. Alexandre : créer la base

Scripts, `scripts/migrate.php`, sans argument.

**Vérifier** : « N migration(s) appliquée(s) ; base à jour (N au total). », N étant le nombre de fichiers de `migrations/` du paquet (28 au commit `a175abc`, dont `600_administration.sql`), code 0. Puis `https://kinzo.kouzia.com/` répond 200 avec le titre de l'accueil.

### Étape 8. Alexandre : son compte et le rôle d'administrateur

S'inscrire sur `https://kinzo.kouzia.com/compte/inscription/` avec son adresse ; ouvrir l'e-mail de confirmation (« E-mails capturés » du hub, et reçu par la redirection) ; puis Scripts, `scripts/admin.php` avec son pseudo (modération des signalements, `/admin/signalements/`).

**Vérifier** : l'e-mail arrive, son lien commence par `https://kinzo.kouzia.com/compte/confirmer?jeton=` (jamais une autre adresse) ; après confirmation, la connexion marche ; `scripts/admin.php` répond code 0 et `/admin/signalements/` s'ouvre.

### Étape 9. Alexandre : tâche planifiée et sauvegarde

**Vérifier**, fiche du site, Tâche planifiée : dernier passage en code 0, sortie qui donne la date puis « sauvegarde de la base : », et ensuite le calendrier, les notifications, les comptes sans connexion, les e-mails différés, les purges (comptes et liens, débit, suivi, signalements), les fiches TMDB, la table des anime, les imports, les listes par genre, les tendances et le journal PHP. Le lendemain matin : Scripts, `scripts/sauvegarde.php` avec `etat` : sauvegarde du jour, code 0 ; puis `verifier` : « Sauvegarde valide ».

### Étape 10. Alexandre : sauvegarde planifiée du CT dans Proxmox

Ajouter le CT du hub aux sauvegardes planifiées de Proxmox vers un autre stockage (disque séparé ou Proxmox Backup Server), chaque jour après 3 h 30 (la sauvegarde chiffrée de Kinzo est faite au premier passage après 3 h).

**Vérifier** : après la première nuit, la sauvegarde du CT apparaît dans le stockage, sans erreur dans les tâches de Proxmox.

### Étape 11. Vérifications après mise en ligne

L'agent peut lancer les commandes ci-dessous sur l'adresse publique une fois le site publié (aucun accès au serveur).

```bash
H=https://kinzo.kouzia.com
# Pages publiques 200, erreurs au bon statut
for p in / /mentions/ /confidentialite/ /credits/ /accessibilite/ /plan-du-site/ /robots.txt /sitemap.xml /llms.txt /manifest.json /sw.js /hors-ligne/ /film/550/; do
  curl -s -o /dev/null -w "%{http_code}  $p\n" "$H$p"; done
curl -s -o /dev/null -w "%{http_code}  404 attendue, page du site\n" "$H/page-qui-n-existe-pas/"
curl -s -o /dev/null -w "%{http_code}  404 attendue, page du site (pas celle de nginx)\n" "$H/autre.php"
curl -s -o /dev/null -w "%{http_code}  404 attendue, lien secret inconnu\n" "$H/wrapped/AAAAbbbbCCCCdddd1111_-zz/"
curl -s -o /dev/null -w "%{http_code}  HTTP vers HTTPS : 301 attendu\n" "http://kinzo.kouzia.com/"
for p in /.env /.git/config /data/kinzo.sqlite /router.php /composer.json /README.md /app/bootstrap.php /config/app.php; do
  curl -s -o /dev/null -w "%{http_code}  $p (403 ou 404 attendu)\n" "$H$p"; done

# En-têtes
bash .claude/skills/web-audit/scripts/check-headers.sh "$H"
curl -s -D - -o /dev/null "$H/liste/" | grep -i -E '^(x-robots-tag|cache-control)'          # noindex, no-store
curl -s -D - -o /dev/null "$H/sw.js" | grep -i '^cache-control'                            # no-cache
curl -s -D - -o /dev/null "$H/manifest.json" | grep -i '^cache-control'                    # max-age=86400
V=$(curl -s "$H/" | grep -o '/assets/[a-z/]*site\.css?v=[0-9]*' | head -1)
curl -s -D - -o /dev/null "$H$V" | grep -i -E '^(cache-control|x-content-type-options)'    # max-age=31536000, immutable ; nosniff
curl -s -D - -o /dev/null "$H/assets/polices/oswald/oswald-400-700-latin.woff2" | grep -i '^cache-control'   # max-age=2592000
curl -s "$H/robots.txt"   # Disallow: / tant que l'indexation est coupée

# Compression : Content-Encoding (gzip, br ou zstd par Cloudflare) et poids transféré comparé au poids brut
for p in / /credits/ "$V"; do
  z=$(curl -s -o /dev/null -H 'Accept-Encoding: br, gzip' -w '%{size_download}' "$H$p")
  b=$(curl -s -o /dev/null -H 'Accept-Encoding: identity' -w '%{size_download}' "$H$p")
  e=$(curl -s -D - -o /dev/null -H 'Accept-Encoding: br, gzip' "$H$p" | tr -d '\r' | grep -i '^content-encoding' | cut -d' ' -f2)
  echo "$p  encodage=${e:-aucun}  transféré=$z o  brut=$b o"; done

# Aucun script ajouté par Cloudflare (engagement « aucun traceur ») : 0 attendu
curl -s "$H/mentions/" | grep -c -E 'cdn-cgi|cloudflareinsights|rocket-loader|email-decode'
```

Sur le CT, nginx seul, sans Cloudflare : `curl -s -D - -o /dev/null -H 'Host: kinzo.kouzia.com' -H 'Accept-Encoding: gzip' http://127.0.0.1:8080/assets/css/site.css | grep -i content-encoding`.

Puis à la main (Alexandre) :

1. **Cloudflare**, zone kouzia.com : « Always Use HTTPS » actif ; aucune règle « Cache Everything » qui toucherait `kinzo.kouzia.com` (elle mettrait en cache des pages personnelles) ; Web Analytics, Rocket Loader et Email Address Obfuscation coupés pour ce nom (ils injectent des scripts).
2. **Parcours** P1 à P10 sur téléphone et ordinateur, console sans erreur, puis sans JavaScript ; poids de chaque page sous 120 Ko hors affiches (objectif 100 Ko), mesuré avec la compression.
3. **Liens à jeton dans un vrai navigateur** (rule `lecons-securite`) : « Mot de passe oublié », lien de l'e-mail capturé ouvert, nouveau mot de passe enregistré ; lien secret du Wrapped créé, ouvert dans une fenêtre privée, puis coupé (404 ensuite).
4. **Appli et notifications** : installer l'appli sur un téléphone, activer les notifications dans les réglages, vérifier l'abonnement ; à la déconnexion, le service worker est retiré.
5. **Journaux** : refaire le contrôle des faux jetons de l'étape 3 sur l'adresse publique, puis `grep` dans `nginx-access.log` (0 ligne).
6. `git tag release-AAAA-MM-JJ <commit>` après accord.

### Étape 12. Plus tard : ouvrir la production

1. **Indexation** : option du site « Autoriser l'indexation ». nginx cesse d'envoyer `X-Robots-Tag: noindex` sur les pages et sert le `robots.txt` de Kinzo (`Content-Signal`, ligne `Sitemap:`). Dans `/etc/nginx/kouziaphp-extra/kinzo/kinzo.conf`, remplacer `set $kinzo_robots "noindex, nofollow";` par `set $kinzo_robots "";`, puis `nginx -t` et rechargement. Les pages privées gardent le `noindex` posé par l'application.
2. **E-mails réels** : après le tableau de bord d'administration (§ 1) ; `SMTP_*` saisies, `MAIL_CATCHER` retirée, sortie SMTP ouverte pour le site dans le hub.
3. **Search Console et Bing Webmaster Tools** : propriété vérifiée par DNS, sitemap envoyé.

## 4. Publications suivantes

1. Paquet construit comme à l'étape 2, sur le nouveau commit.
2. Scripts, `scripts/sauvegarde.php` avec `creer --type=avant-mise-a-jour` (le dump automatique du hub ne couvre que MariaDB). Vérifier : code 0, nom du fichier affiché.
3. Envoyer et publier.
4. Scripts, `scripts/migrate.php`. Vérifier : liste des migrations appliquées (ou « Base déjà à jour »), code 0.
5. Vérifications de l'étape 11. Le service worker change de version tout seul (`/sw.js` est revalidé à chaque contrôle du navigateur) ; les fichiers à `?v=` changent d'adresse à chaque publication.

## 5. Bloc nginx (`docs/livrables/sources/nginx-kinzo.conf`)

Ce qu'il couvre :

| Sujet | Réglage |
|-------|---------|
| Compression | gzip (niveau 5, dès 512 octets) des types texte : HTML, CSS, JS, JSON, manifeste, XML, SVG, texte et Markdown. Images, polices woff2 et sons absents de la liste : jamais recompressés. Brotli en commentaire, seulement si le module existe sur le CT. Compression sans perte : le navigateur retrouve exactement les mêmes octets. Cloudflare recompresse de toute façon vers le visiteur |
| Cache des fichiers statiques | `asset()` ajoute `?v=<date du fichier>` aux feuilles, scripts et icônes qu'il sert : avec `?v=`, un an `immutable` ; sans (polices, décor des feuilles, avatars, sons, cités sans `?v=`) : CSS et JS 7 jours, images, polices et sons 30 jours (rule `web-perf-eco`). Affiches (`/images/...`) : cache posé par l'application |
| `/sw.js` et `/manifest.json` | toujours rendus par l'application (`no-cache` et 1 jour), jamais de cache long |
| Fichiers de développement | 403 pour `.sqlite-wal`, `.sqlite-shm`, `.key`, `.pem`, `.map`, `.tsv`, `.enc`, archives, journaux tournés, et pour `/data/`, `/app/`, `/config/`, `/scripts/`, `/templates/`, `/migrations/`, `/tests/`, `/docs/`, `/router.php` ; le hub refuse déjà les fichiers cachés, `.env`, `.md`, `.sqlite`, `.log`, `.ini`, `.sh`, `.lock`, `.yml`, `.bak`, `vendor/` et `node_modules/` |
| Un `.php` autre que `index.php` | passe par l'application : page 404 du site au lieu de celle de nginx |
| En-têtes des statiques | `nosniff`, `Referrer-Policy`, `Cross-Origin-Resource-Policy: same-origin`, `X-Robots-Tag` tant que l'indexation est coupée |
| Journal d'accès | format `masq_journal` : segment après `/wrapped/` et `/recap/` toujours masqué (même mal tapé ou tronqué) ; tout segment qui ressemble à un jeton (32 hexadécimaux et plus, ou 20 caractères base64url et plus avec une majuscule) masqué, y compris sur une adresse inconnue ; requête entière masquée si elle porte `jeton=`, `token=`, `cle=`, `key=`, `code=`, `sig=`... ou une valeur qui ressemble à un jeton ; Referer traité de même (origine gardée) ; IPv4 sans son dernier octet, IPv6 réduite à son /48. Les adresses ordinaires restent lisibles (`/film/550/`, `/stats/wrapped/2026/`, `?q=alien`, `?v=`) |
| Journal d'erreurs | son format ne se règle pas et il recopie l'adresse et le Referer : niveau `error` au lieu de `warn`, et réponses de PHP gardées en mémoire jusqu'à 512 Ko (aucune ligne « buffered to a temporary file ») |

Liens à jeton du code, tous couverts : `/compte/confirmer?jeton=`, `/compte/nouveau-mot-de-passe?jeton=`, `/compte/adresse/confirmer?jeton=`, `/calendrier/desinscription/?jeton=`, `/wrapped/{jeton}/` et l'ancienne forme `/recap/{jeton}/`. Les notifications ne mettent aucun secret dans l'adresse (`/notifications/dernieres/` lit l'abonnement dans des en-têtes, absents du journal). Pas d'invitation ni de désabonnement par e-mail ailleurs dans le code.

Côté Kinzo : aucun journal de requêtes ; aucun appel de journal ne reçoit l'adresse, la requête, le Referer ou un jeton ; les jetons ne sont gardés en base que par leur empreinte SHA-256. Preuve : `tests/JournauxTest.php` (dans `make verify`) sert chaque lien à jeton, en GET et en POST, valide, inconnu et mal tapé, avec un Referer à jeton, puis relit le journal d'erreurs et toute la base ; il rejoue aussi les `map` de `nginx-kinzo.conf` (mêmes expressions, même ordre de choix que nginx) sur les adresses à masquer et sur des adresses qui doivent rester lisibles. La syntaxe du fichier n'a pas pu être essayée par nginx sur le poste (nginx absent) : `nginx -t` à l'étape 3.

Sur le hub, le journal d'erreurs de PHP est `/srv/sites/kinzo/logs/php-errors.log` (fixé par le pool, `php_admin_value`, prioritaire sur le réglage de Kinzo) : il est tourné par le fichier `logrotate` de l'étape 3 ; la tâche « journal PHP » de `scripts/cron.php`, qui purge `data/php-errors.log`, n'a rien à faire sur le hub.

## 6. Sauvegardes de la base

- Brique `modules/sauvegarde-chiffree` reprise (`app/Sauvegarde/Sauvegarde.php`, `scripts/sauvegarde.php`, `config/sauvegarde.php`), sans écran d'administration.
- Copie cohérente par `VACUUM INTO` (jamais une copie du fichier ouvert), gzip, chiffrement authentifié libsodium (XChaCha20-Poly1305 par blocs) : un fichier modifié d'un octet, tronqué ou rallongé est refusé.
- Une sauvegarde par jour, au premier passage de `scripts/cron.php` après 3 h (heure de Paris) ; la trace est le fichier daté lui-même (`kinzo-AAAAMMJJ-HHMMSS-quotidienne.sqlite.gz.enc`). Échec : code 1 dans la fiche, nouvel essai au passage suivant. Vérification complète de la plus récente une fois par semaine.
- Gardées 30 jours, rien de mensuel en plus (un compte supprimé ne survit pas plus de 30 jours dans les sauvegardes).
- Emplacement : `/srv/sites/kinzo/shared/data/sauvegardes/` (dossier 0700, fichiers 0600, hors du dossier public). Clé : dans le `.env` du site, hors de ce dossier, et dans le gestionnaire de mots de passe. Copie hors du serveur : sauvegarde du CT par Proxmox (étape 10).
- Lister : Scripts `scripts/sauvegarde.php` avec `liste`. Vérifier : `verifier [nom]`. État : `etat`.
- **Restaurer** : le CT n'a pas l'extension PHP `sqlite3`, la restauration remplace donc le fichier et le site doit être arrêté : couper le site dans le hub ; Scripts `scripts/sauvegarde.php` avec `restaurer <nom> --oui` (vérification, puis sauvegarde de sécurité `avant-restauration` de la base actuelle, puis remplacement) ; Scripts `scripts/migrate.php` si la sauvegarde est plus ancienne que le code ; rallumer le site.

## 7. Ce que faisait le `.htaccess` (non lu par nginx)

| Protection du `.htaccess` | Assurée par | État |
|---------------------------|-------------|------|
| Pas de listing de dossier, signature coupée | nginx (autoindex coupé par défaut ; `server_tokens off` contrôlé par `install.sh`) ; `expose_php = Off` du CT ; `X-Powered-By` retiré par l'application | assuré |
| Redirection HTTP vers HTTPS | Cloudflare (« Always Use HTTPS ») ; nginx reçoit tout en HTTP du tunnel, `fastcgi_param HTTPS on` | à vérifier (étape 11) |
| `www` vers le domaine nu | aucun `www.kinzo.kouzia.com` | sans objet |
| Fichiers cachés refusés | nginx du hub, `location ~ /\.(?!well-known/)` | assuré |
| `router.php` refusé | exclu du paquet, et 403 dans le bloc de Kinzo | assuré |
| Méthodes | routeur de l'application : méthode non déclarée sur une adresse connue, 405 avec `Allow` ; adresse inconnue, 404 | assuré (405 au lieu de 403) |
| Fichiers sensibles | nginx du hub et bloc de Kinzo (§ 5) ; `data/`, `app/`, `config/` hors du dossier public | assuré |
| En-têtes de sécurité des pages | `App\Core\Headers::send()` sur toute réponse PHP : CSP, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP, `X-Frame-Options`, HSTS sur `kinzo.kouzia.com` en HTTPS, `noindex` et `no-store` sur les pages privées | assuré, sauf les redirections 301 de `public/index.php` envoyées avant les en-têtes (P2, sans contenu) |
| En-têtes et cache des fichiers statiques | bloc de Kinzo (§ 5) | assuré après l'étape 3 |
| Compression (`mod_deflate`) | bloc de Kinzo (§ 5) ; Cloudflare vers le visiteur | assuré après l'étape 3 |
| `.user.ini` | lu par PHP-FPM dans `public/` ; tailles d'envoi et journal d'erreurs fixés par le pool du hub (`php_admin_value`, prioritaire) | sans effet nuisible |
| Page 404 du site pour un `.php` absent | bloc de Kinzo (§ 5) | assuré après l'étape 3 |
| Aucun jeton dans les journaux | Kinzo n'écrit aucun journal de requêtes ; format `masq_journal` du journal d'accès (§ 5) | assuré après l'étape 3 |

## 8. Retour arrière

- Code : onglet Versions du hub, bascule de `current` sur la version précédente (les 5 dernières sont gardées sur le CT). Garder aussi le zip `kinzo-<commit>.zip` précédent.
- Base : elle ne revient pas avec le code. Si la nouvelle version a migré la base de façon incompatible : couper le site, restaurer la sauvegarde `avant-mise-a-jour` (§ 6), basculer sur la version précédente, rallumer.
- Ne jamais corriger sur le serveur : corriger sur une branche, nouveau paquet, nouvelle publication.

## 9. Ce qui manque encore

Côté code, avant la mise en ligne :

1. Rien de bloquant pour une mise en ligne en e-mails capturés (V0 à V3).
2. Avant l'envoi réel des e-mails : le tableau de bord d'administration (décision du 6 décembre 2026), à ajouter d'abord au cahier des charges.
3. P2 : `APP_KEY` n'est pas contrôlée à la lecture (rule `lecons-securite` : `^[0-9a-fA-F]{64}$`) ; `BACKUP_KEY` et les clés VAPID le sont. La clé produite à l'étape 1 a la bonne forme.
4. P2 : la tâche « journal PHP » purge `data/php-errors.log`, alors que sur le hub le journal est dans `logs/` (fixé par le pool) ; couvert par la rotation de l'étape 3.

Côté Alexandre, dans l'ordre : étape 1 (clés), étape 3 (retouches du hub, `nginx -t`), étape 4 (site), étape 5 (variables), étape 6 (paquet), étape 7 (migrations), étape 8 (compte et rôle), étape 9 (tâche et sauvegarde), étape 10 (Proxmox), étape 11 (vérifications, Cloudflare), puis, plus tard, étape 12.
