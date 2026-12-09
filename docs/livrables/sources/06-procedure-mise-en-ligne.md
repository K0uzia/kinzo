# Mise en ligne de la V0 de Kinzo sur KouziaHub

Source de la partie « procédure de mise en ligne » du dossier de livraison (livrable 06, skill `livrables`), préparée le 5 décembre 2026 d'après le dépôt de KouziaHub (branche `main`, commit `fd933b8`). Rien n'a été envoyé ni réglé : chaque action ci-dessous est faite par Alexandre, dans le hub ou sur son poste.

## 1. Avant de commencer : deux points tranchés le 6 décembre 2026

1. **E-mails : capturés pour la V0.** Le pare-feu de Proxmox et celui du CT refusent toute sortie SMTP (25, 465, 587) pour les comptes des sites (`scripts/php-ct/firewall.sh`, cadrage du hub § 11.6). Pour la V0 (usage seul pendant un mois) : `MAIL_CATCHER=127.0.0.1:1025` dans les variables, puis l'option du site « Rediriger les e-mails vers mon adresse » ; Alexandre reçoit ses propres e-mails par le compte SMTP du hub. L'envoi réel viendra plus tard, en branchant le compte SMTP et IMAP de l'adresse comme pour l'ERP, une fois la partie publique finie et avec un tableau de bord d'administration (décision du 6 décembre 2026).
2. **Copie des sauvegardes hors du serveur : par Proxmox.** Les sauvegardes chiffrées restent sur le disque du CT (`shared/data/sauvegardes`) ; la commande `copier` de la brique ne fonctionne pas dans le CT (`proc_open` désactivé). Le CT du hub est ajouté aux sauvegardes planifiées de Proxmox vers un autre stockage (disque séparé ou Proxmox Backup Server), au moins une fois par jour après 3 h 30 (décision du 6 décembre 2026).

## 2. Construire le paquet depuis un commit propre

Le paquet est la photo d'un commit de `main`, arbre propre, `make verify` vert (skill `web-release`). Les feuilles de style et les scripts sont servis sans leurs commentaires (décision du 6 décembre 2026) : `make alleger` en fait des copies dans `public/assets/min/` (générées, jamais versionnées), ajoutées au paquet une à une ; le site les sert à la place des sources commentées (`asset()`) et reprend les sources si elles manquent.

```bash
REF=main
DIR="$(mktemp -d)/kinzo"
git worktree add --detach "$DIR" "$REF"
( cd "$DIR" && make verify && make alleger )
C=$(git -C "$DIR" rev-parse --short HEAD)
# Copies sans commentaires, non versionnées : chacune ajoutée à son chemin (git 2.35 ou plus).
AJOUTS=()
for f in $(cd "$DIR" && find public/assets/min -type f | sort); do
  AJOUTS+=("--prefix=$(dirname "$f")/" "--add-file=$DIR/$f")
done
git -C "$DIR" archive --format=zip -o "$HOME/kinzo-$C.zip" "${AJOUTS[@]}" --prefix= HEAD -- \
  app config migrations public scripts templates .claude/kouzia.json LICENSE NOTICE \
  ':(exclude)public/router.php'
unzip -l "$HOME/kinzo-$C.zip" | grep -c 'public/assets/min/'   # autant que de fichiers .css et .js dans public/assets/css et js
unzip -l "$HOME/kinzo-$C.zip" | tail -1
git worktree remove --force "$DIR"
```

Polices : `public/assets/polices/` est versionné et déjà prêt. Seulement après un `make appliquer` (qui repose les polices d'origine de `docs/source/polices/`) : `make polices` (Python 3 et `pip install fonttools brotli`) refait le sous-ensemble d'Oswald (français dans le fichier toujours chargé, reste du latin dans un fichier chargé seulement quand un titre en contient un caractère), puis commit.

| Publié | Raison |
|--------|--------|
| `app/`, `config/`, `migrations/`, `scripts/`, `templates/` | code, réglages sans secret, migrations, tâches et commandes |
| `public/` sauf `router.php` | seul dossier servi ; `router.php` ne sert qu'au serveur de développement |
| `public/assets/min/` (`make alleger`, hors du dépôt) | copies servies des CSS et JS, sans commentaires |
| `.claude/kouzia.json` | source unique de la mention « Design et développement : Kouzia » lue par `config/app.php` (condition de la licence) ; sans lui le crédit disparaît du pied de page |
| `LICENSE`, `NOTICE` | GPL-3.0 et condition additionnelle |

Jamais publiés : `tests/`, `docs/`, le reste de `.claude/`, `data/`, `.env`, `.env.example`, `node_modules/`, `package*.json`, `Makefile`. Le dossier `data/` surtout : le hub copierait dans le dossier persistant les fichiers de la version qui n'y sont pas encore (base de développement, `app.key`).

## 3. Créer le site dans le hub

| Réglage | Valeur |
|---------|--------|
| Identifiant | `kinzo` (adresse `kinzo.kouzia.com`, imposée par le hub : identifiant + domaine des sites) |
| Version de PHP | 8.3 |
| Dossier public | `public` |
| Dossiers persistants | `data` (base SQLite, affiches, sauvegardes, verrous ; hors du dossier public, au seul compte du site) |
| Dossiers persistants publics | aucun |
| Base MariaDB | **ne pas la créer** : elle remplirait `DB_DSN` et Kinzo quitterait SQLite |
| Tâche planifiée | `scripts/cron.php`, toutes les 15 minutes (`15m`) |
| Sortie HTTPS | ouverte (API de TMDB) ; relève IMAP fermée |
| Indexation | coupée au départ (voir § 8) |
| Mémoire, durée d'une requête, taille d'envoi | valeurs par défaut (256 Mo, 30 s, 32 Mo) |

L'enregistrement DNS `kinzo.kouzia.com` (CNAME vers le tunnel, proxifié) est créé par le hub lui-même à la création du site. Ne pas le créer à la main dans Cloudflare : le hub refuse un enregistrement qu'il n'a pas posé.

## 4. Variables du site (noms seulement)

À saisir dans la fiche du site (le hub écrit le `.env` hors du dossier public, `root:php-kinzo`, 440). Valeurs sans guillemet, `\`, `$`, accent grave ni retour à la ligne (refusées par le hub). Aucune valeur dans le chat ni dans le dépôt.

| Variable | Contenu |
|----------|---------|
| `APP_ENV` | `production` |
| `APP_URL` | `https://kinzo.kouzia.com` (liens des e-mails) |
| `APP_KEY` | 64 caractères hexadécimaux, générés sur le poste : `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` ; ne plus la changer (sessions, jetons) |
| `BACKUP_KEY` | 64 caractères hexadécimaux, différente d'`APP_KEY` : `php scripts/sauvegarde.php cle` sur le poste. **Copie dans le gestionnaire de mots de passe, hors du serveur** : sans elle les sauvegardes sont illisibles |
| `TMDB_API_READ` | jeton de lecture de l'API de TMDB |
| `TMDB_API_KEY` | clé d'API de TMDB |
| `MAIL_CATCHER` | `127.0.0.1:1025` (capteur du hub ; prime sur le SMTP) |
| `MAIL_FROM`, `MAIL_FROM_NAME` | facultatives (`kinzo@kouzia.com` et « Kinzo » par défaut, `config/app.php`) |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASSWORD` | seulement le jour où l'envoi réel est ouvert (§ 1) ; inutiles avec `MAIL_CATCHER` |

Non saisies : `DB_DSN`, `DB_USER`, `DB_PASSWORD` (refusées par le hub ; sans elles la base est `data/kinzo.sqlite`, `config/database.php`), `BACKUP_REMOTE` (copie hors serveur impossible dans le CT).

## 5. Première publication

1. Envoyer `kinzo-<commit>.zip` dans le hub, puis publier.
2. Bouton Scripts : `scripts/migrate.php`, sans argument. Attendu : « 10 migration(s) appliquée(s) », code 0 (crée `data/kinzo.sqlite`).
3. Bouton Scripts : `scripts/sauvegarde.php` avec `etat`. Attendu après la première nuit : dernière sauvegarde du jour, vérification réussie.
4. Fiche du site, Tâche planifiée : dernier passage en code 0, sortie qui commence par « sauvegarde de la base : … ».

Publications suivantes : avant d'envoyer la nouvelle version, Scripts `scripts/sauvegarde.php` avec `creer --type=avant-mise-a-jour` (le dump automatique du hub ne couvre que MariaDB), puis publier, puis `scripts/migrate.php`.

## 6. Sauvegardes de la base

- Brique `modules/sauvegarde-chiffree` reprise (`app/Sauvegarde/Sauvegarde.php`, `scripts/sauvegarde.php`, `config/sauvegarde.php`), sans son écran d'administration.
- Copie cohérente par `VACUUM INTO` (jamais une copie du fichier ouvert), gzip, chiffrement authentifié libsodium (XChaCha20-Poly1305 par blocs) : un fichier modifié d'un octet, tronqué ou rallongé est refusé.
- Une sauvegarde par jour, au premier passage de `scripts/cron.php` après 3 h (heure de Paris) ; la trace est le fichier daté lui-même (`kinzo-AAAAMMJJ-HHMMSS-quotidienne.sqlite.gz.enc`), relu à chaque passage. Échec : code 1 dans la fiche, nouvel essai au passage suivant. Vérification complète de la plus récente une fois par semaine.
- Gardées 30 jours, rien de mensuel en plus (mode d'emploi : dump quotidien gardé 30 jours).
- Emplacement : `/srv/sites/kinzo/shared/data/sauvegardes/` (dossier 0700, fichiers 0600, hors du dossier public, jamais servis). Clé : dans le `.env` du site, hors de ce dossier, et dans le gestionnaire de mots de passe.
- Lister : Scripts `scripts/sauvegarde.php` avec `liste`. Vérifier : `verifier [nom]`.
- **Restaurer** : le CT n'a pas l'extension PHP `sqlite3`, la restauration remplace donc le fichier et le site doit être arrêté : couper le site dans le hub ; Scripts `scripts/sauvegarde.php` avec `restaurer <nom> --oui` (vérification, puis sauvegarde de sécurité `avant-restauration` de la base actuelle, puis remplacement) ; Scripts `scripts/migrate.php` si la sauvegarde est plus ancienne que le code ; rallumer le site.

## 7. Ce que faisait le `.htaccess` (non lu par nginx)

| Protection du `.htaccess` | Assurée par | État |
|---------------------------|-------------|------|
| Pas de listing de dossier, signature coupée | nginx (autoindex coupé par défaut ; `server_tokens off` contrôlé par `install.sh`) ; `expose_php = Off` du CT ; `X-Powered-By` retiré par l'application | assuré |
| Redirection HTTP vers HTTPS | Cloudflare (« Always Use HTTPS » de la zone) ; nginx reçoit tout en HTTP du tunnel | à vérifier (§ 9) |
| `www` vers le domaine nu | sans objet : aucun `www.kinzo.kouzia.com` | sans objet |
| Fichiers cachés refusés | nginx `location ~ /\.(?!well-known/)` | assuré |
| `router.php` refusé | exclu du paquet (§ 2) | assuré par le paquet |
| Méthodes : GET, HEAD, OPTIONS, POST seulement sur `/compte/` et `/suivi/` | routeur de l'application : méthode non déclarée sur une adresse connue, 405 avec `Allow` ; adresse inconnue, 404 ; nginx refuse TRACE et POST sur un fichier statique | assuré (405 au lieu de 403) |
| Fichiers sensibles (`.env`, `.ini`, `.log`, `.sqlite`, `.md`…) | nginx refuse `sql, sqlite, db, bak, log, ini, env, md, sh, dist, lock, yml` ; `data/`, `app/`, `config/` sont hors du dossier public | assuré ; `sqlite-wal`, `sqlite-shm`, `sqlite-journal`, `key`, `map`, `tsv`, `orig`, `swp` absents de la liste du hub (aucun dans `public/`, ajout proposé en défense) |
| En-têtes de sécurité des pages | `App\Core\Headers::send()` sur toute réponse PHP : CSP, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, COOP, `X-Frame-Options`, HSTS sur `kinzo.kouzia.com` en HTTPS, `noindex` et `no-store` sur les pages privées | assuré, sauf les redirections 301 de `public/index.php` envoyées avant les en-têtes (P2, sans contenu) |
| En-têtes des fichiers statiques (`nosniff`, `Referrer-Policy`, `Cross-Origin-Resource-Policy`) | rien : nginx sert `public/assets/` sans aucun en-tête | **manque**, bloc proposé ci-dessous |
| Compression (`mod_deflate`) | rien dans le hub ; Cloudflare compresse le texte vers le visiteur | **manque côté serveur**, bloc proposé |
| Cache : CSS et JS 7 jours, images 30 jours, woff2 1 an, HTML sans cache | images des œuvres : l'application (30 jours) ; pages privées : `no-store` ; fichiers de `public/assets/` : aucun `Cache-Control` | **manque**, bloc proposé |
| `.user.ini` | lu par PHP-FPM dans `public/` ; les tailles d'envoi sont fixées par le pool du hub (`php_admin_value`, prioritaire) ; les réglages de session sont déjà dans la configuration du CT | sans effet nuisible |
| Page 404 du site pour un `.php` absent | nginx `try_files $fastcgi_script_name =404` renvoie la page 404 de nginx, pas celle du site | écart (rule `web-code`), correction proposée |
| Aucun jeton dans les journaux (rule `lecons-securite`) | Kinzo n'écrit aucun journal de requêtes ; le `access_log` de nginx du hub est au format par défaut : adresse complète et `Referer` en clair, donc le jeton du lien du récap (`/recap/{jeton}/`, repris dans le `Referer` des fichiers que la page charge) et celui de la désinscription (`/calendrier/desinscription/?jeton=`) | **manque**, masquage proposé ci-dessous (syntaxe non essayée ici) |

### Bloc à demander au hub

À ajouter dans `nginxConf()` (`scripts/php-ct/agent/sites.mjs`), dans le bloc `server`, **après** les `location` qui refusent les fichiers sensibles et avant `location ~ \.php$`. Il vaut pour tous les sites du CT. Au niveau `server`, il remplace sans conflit un éventuel `gzip` déjà posé au niveau `http` par `nginx.conf` d'Alpine (`grep -n gzip /etc/nginx/nginx.conf`). Un `add_header` dans une `location` annule ceux du `server` : la ligne `X-Robots-Tag` (variable `noindex` de `nginxConf()`) y est donc répétée.

```nginx
    # Compression sans perte du texte. Images et polices déjà compressées : non listées.
    gzip on;
    gzip_comp_level 5;
    gzip_min_length 1024;
    gzip_proxied any;
    gzip_vary on;
    gzip_types text/css text/plain text/xml text/markdown text/javascript application/javascript application/json application/xml application/manifest+json image/svg+xml;

    # Fichiers statiques : cache et en-têtes ; absent du disque, la requête va à l'application (images des œuvres, 404 du site).
    location ~* \.(?:css|js)$ {
        expires 7d;
        add_header X-Content-Type-Options "nosniff" always;
        add_header Referrer-Policy "strict-origin-when-cross-origin" always;
        add_header Cross-Origin-Resource-Policy "same-site" always;
        # ${noindex} ici quand l'indexation est coupée : add_header X-Robots-Tag "noindex, nofollow" always;
        try_files $uri /index.php?$query_string;
    }
    location ~* \.(?:webp|avif|png|jpe?g|gif|svg|ico)$ {
        expires 30d;
        add_header X-Content-Type-Options "nosniff" always;
        add_header Referrer-Policy "strict-origin-when-cross-origin" always;
        add_header Cross-Origin-Resource-Policy "same-site" always;
        # ${noindex}
        try_files $uri /index.php?$query_string;
    }
    location ~* \.woff2$ {
        expires 1y;
        add_header X-Content-Type-Options "nosniff" always;
        add_header Cross-Origin-Resource-Policy "same-site" always;
        # ${noindex}
        try_files $uri =404;
    }
```

Et trois retouches des règles existantes :

```nginx
    # Liste des fichiers refusés, complétée :
    location ~* \.(sql|sqlite|sqlite-wal|sqlite-shm|sqlite-journal|db|bak|log|ini|env|md|sh|dist|lock|ya?ml|key|map|tsv|orig|swp)$ { return 403; }

    # Dans location ~ \.php$ : un .php absent passe par l'application (page 404 du site) au lieu de la page de nginx.
        try_files $fastcgi_script_name /index.php?$query_string;

    # Journal sans jeton : les map au niveau http (une fois pour le CT), le format au niveau server à la place du
    # access_log actuel. Segment après /recap/ et toute chaîne de requête remplacés, dans l'adresse comme dans le Referer.
    map $request_uri $kinzo_adresse {
        ~^/recap/[^/?]+(?<suite>/[^?]*)?  /recap/[masqué]$suite;
        ~^(?<chemin>[^?]*)\?              $chemin?[masqué];
        default                           $request_uri;
    }
    map $http_referer $kinzo_referer {
        ~^(?<site>https?://[^/]+)/recap/  $site/recap/[masqué]/;
        ~^(?<debut>[^?]*)\?               $debut?[masqué];
        default                           $http_referer;
    }
    log_format kinzo '$remote_addr - [$time_local] "$request_method $kinzo_adresse $server_protocol" $status $body_bytes_sent "$kinzo_referer" "$http_user_agent"';
    access_log ${paths.sitesDir}/${spec.slug}/logs/nginx-access.log kinzo;
```

Brotli (facultatif) : si le paquet `nginx-mod-http-brotli` existe dans le dépôt community d'Alpine (`apk search nginx-mod-http-brotli`, non vérifié ici), l'ajouter à `install.sh`, puis à côté de `gzip` :

```nginx
    brotli on;
    brotli_comp_level 5;
    brotli_types text/css text/plain text/xml text/markdown text/javascript application/javascript application/json application/xml application/manifest+json image/svg+xml;
```

Demande en plus au hub : l'extension `sqlite3` dans `KP_PHP_EXTENSIONS` (`scripts/php-ct/lib.sh`) ; la restauration se ferait alors par l'API de sauvegarde de SQLite, sans couper le site.

La qualité ne change pas : gzip et Brotli sont des compressions sans perte du texte (HTML, CSS, JS, SVG), le navigateur retrouve exactement les mêmes octets, et les images WebP et les polices woff2, déjà compressées, sont laissées telles quelles.

## 8. Ouvrir la production

1. **Indexation** : option du site « Autoriser l'indexation » dans le hub. nginx cesse alors d'envoyer `X-Robots-Tag: noindex` partout et sert le `robots.txt` de Kinzo (`Content-Signal`, ligne `Sitemap:`) au lieu de `Disallow: /`. Les pages privées gardent leur `noindex` posé par l'application.
2. **E-mails réels** : impossible aujourd'hui (§ 1). Jusque-là : `MAIL_CATCHER` et redirection vers l'adresse d'Alexandre.
3. Après l'ouverture de l'indexation : Search Console et Bing Webmaster Tools, propriété vérifiée par DNS, sitemap soumis (à fournir du mode d'emploi).

## 9. Vérifications après mise en ligne

```bash
H=https://kinzo.kouzia.com
# Pages publiques 200, erreurs au bon statut
for p in / /mentions/ /confidentialite/ /credits/ /accessibilite/ /robots.txt /sitemap.xml /llms.txt /assets/css/site.css; do
  curl -s -o /dev/null -w "%{http_code}  $p\n" "$H$p"; done
curl -s -o /dev/null -w "%{http_code}  404 attendue, page du site\n" "$H/page-qui-n-existe-pas/"
curl -s -o /dev/null -w "%{http_code}  HTTP vers HTTPS : 301 attendu\n" "http://kinzo.kouzia.com/"
for p in /.env /.git/config /data/kinzo.sqlite /router.php /composer.json /README.md; do
  curl -s -o /dev/null -w "%{http_code}  $p (403 ou 404 attendu)\n" "$H$p"; done

# En-têtes
bash .claude/skills/web-audit/scripts/check-headers.sh "$H"
curl -s -D - -o /dev/null "$H/liste/" | grep -i -E '^(x-robots-tag|cache-control)'
curl -s -D - -o /dev/null "$H/assets/css/site.css" | grep -i -E '^(cache-control|expires|x-content-type-options)'
curl -s "$H/robots.txt"   # celui de Kinzo une fois l'indexation ouverte, sinon Disallow: /

# Compression : Content-Encoding (gzip, br ou zstd par Cloudflare) et poids transféré comparé au poids brut
for p in / /credits/ /assets/css/site.css /assets/js/site.js; do
  z=$(curl -s -o /dev/null -H 'Accept-Encoding: br, gzip' -w '%{size_download}' "$H$p")
  b=$(curl -s -o /dev/null -H 'Accept-Encoding: identity' -w '%{size_download}' "$H$p")
  e=$(curl -s -D - -o /dev/null -H 'Accept-Encoding: br, gzip' "$H$p" | tr -d '\r' | grep -i '^content-encoding' | cut -d' ' -f2)
  echo "$p  encodage=${e:-aucun}  transféré=$z o  brut=$b o"; done
```

Sur le CT, pour mesurer nginx seul, sans Cloudflare : `curl -s -D - -o /dev/null -H 'Host: kinzo.kouzia.com' -H 'Accept-Encoding: gzip' http://127.0.0.1:8080/assets/css/site.css | grep -i content-encoding`.

Puis à la main : inscription avec l'adresse d'Alexandre, e-mail de confirmation visible dans « E-mails capturés » (et reçu avec la redirection), connexion, cocher un épisode, parcours P1 à P10 de la V0 sans JavaScript, poids de chaque page sous 100 Ko hors affiches, console sans erreur. Le lendemain : Scripts `scripts/sauvegarde.php` avec `etat`, code 0. Enfin `git tag release-AAAA-MM-JJ <commit>` après accord.

## 10. Retour arrière

- Code : onglet Versions du hub, bascule de `current` sur la version précédente (les 5 dernières sont gardées sur le CT). Garder aussi le zip `kinzo-<commit>.zip` précédent.
- Base : elle ne revient pas avec le code. Si la nouvelle version a migré la base de façon incompatible : couper le site, restaurer la sauvegarde `avant-mise-a-jour` (§ 6), basculer sur la version précédente, rallumer.
- Ne jamais corriger sur le serveur : corriger sur une branche, nouveau paquet, nouvelle publication.
