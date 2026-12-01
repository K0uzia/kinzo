#!/usr/bin/env bash
# SPDX-License-Identifier: GPL-3.0-or-later
# Outils dont le kit a besoin pour travailler sans aide. Une seule liste, deux usages :
#   bash check-outils.sh               état : présent ou absent (code 1 si un outil obligatoire manque)
#   bash check-outils.sh --installer   installe tout ce qui manque en une fois (sudo demandé une fois),
#                                      puis l'outillage npm verrouillé du projet (npm ci) et, sans Chrome,
#                                      le Chromium de Playwright ; active Git LFS et récupère ses fichiers
#   bash check-outils.sh --simuler     affiche les commandes d'installation sans rien lancer
# Dans un projet : make deps (installer) et make outils (état).
# Windows (Git Bash) : paquets par winget, fonttools par pip, extensions PHP activées dans le php.ini chargé.
set -uo pipefail

windows=0
[[ "${OS:-}" == Windows_NT ]] && windows=1
if ((windows)); then
    # winget pose ses commandes dans WinGet/Links ou ajoute leur dossier au PATH utilisateur (registre) :
    # ni l'un ni l'autre n'est vu par le shell qui vient de les installer.
    PATH="$PATH:$(cygpath -u "${LOCALAPPDATA:-$HOME/AppData/Local}")/Microsoft/WinGet/Links"
    path_utilisateur="$(powershell.exe -NoProfile -Command "[Environment]::GetEnvironmentVariable('Path','User')" 2>/dev/null | tr -d '\r')"
    [[ -n "$path_utilisateur" ]] && PATH="$PATH:$(cygpath -u -p "$path_utilisateur")"
fi

# Active des extensions déjà livrées avec PHP (Windows : les DLL sont dans ext/, le php.ini les laisse en commentaire).
activer_extensions() {
    local ini ext motif
    ini="$(php -r 'echo (string) php_ini_loaded_file();')"
    [[ -n "$ini" ]] || { echo "Aucun php.ini chargé : copier php.ini-development en php.ini à côté de php, puis relancer." >&2; return 1; }
    ((windows)) && ini="$(cygpath -u "$ini")"
    [[ -f "$ini.avant-make-deps" ]] || cp "$ini" "$ini.avant-make-deps"
    for ext in "$@"; do
        motif="^[[:space:]]*;[[:space:]]*extension[[:space:]]*=[[:space:]]*(php_)?$ext(\.dll)?[[:space:]]*$"
        if grep -qE "$motif" "$ini"; then
            sed -i -E "s/$motif/extension=$ext/" "$ini"
        else
            printf 'extension=%s\n' "$ext" >>"$ini"
        fi
        echo "Extension $ext activée dans $ini (copie d'origine : $ini.avant-make-deps)"
    done
}

mode=etat
case "${1:-}" in
    --installer) mode=installer ;;
    --simuler) mode=simuler ;;
    --activer-extensions) shift; activer_extensions "$@"; exit $? ;;
    "") ;;
    *) echo "Usage : $0 [--installer|--simuler]" >&2; exit 2 ;;
esac

gestionnaire=""
command -v apt-get >/dev/null && gestionnaire=apt
command -v dnf >/dev/null && gestionnaire=dnf
((windows)) && command -v winget >/dev/null && gestionnaire=winget

# nom | commandes acceptées | obligatoire (1) ou conseillé (0) | paquets apt | paquets dnf | paquet winget (pip:… par pip, - sans paquet) | usage
outils=(
    "PHP 8.2+|php|1|php-cli php-mbstring|php-cli php-mbstring|PHP.PHP.8.4|build et serveurs du socle statique"
    "Node.js 20+|node|1|nodejs|nodejs|OpenJS.NodeJS.LTS|scripts de contrôle du kit"
    "npm|npm|1|npm|npm|OpenJS.NodeJS.LTS|outillage verrouillé du projet"
    "Git|git|1|git|git|Git.Git|historique, lastmod du sitemap"
    "Git LFS|git-lfs|1|git-lfs|git-lfs|GitHub.GitLFS|fichiers lourds du dépôt (images, vidéos, polices) suivis par LFS"
    "make|make|1|make|make|ezwinports.make|commandes du projet"
    "curl|curl|1|curl|curl|cURL.cURL|contrôle des en-têtes et des pages servies"
    "Firefox|firefox|0|firefox|firefox|Mozilla.Firefox|captures à 390 px (Chrome sans interface impose une largeur minimale)"
    "cwebp|cwebp|0|webp|libwebp-tools|-|conversion WebP"
    "avifenc|avifenc|0|libavif-bin|libavif-tools|-|conversion AVIF"
    "ffmpeg|ffmpeg|0|ffmpeg|ffmpeg|Gyan.FFmpeg|réencodage des vidéos (skill web-media ; celui de Playwright ne sert qu'à filmer les tests)"
    "pyftsubset|pyftsubset|0|fonttools|fonttools|pip:fonttools|sous-ensemble de police woff2"
    "lftp|lftp|0|lftp|lftp|-|mise en ligne FTP ou SFTP sans SSH (skill web-release)"
    "pdftoppm|pdftoppm|0|poppler-utils|poppler-utils|oschwartz10612.Poppler|contrôle visuel des PDF des livrables (skill livrables)"
    "rsync|rsync|0|rsync|rsync|-|mise en ligne par SSH (skill web-release)"
)

trouve() {
    local c
    for c in $1; do command -v "$c" >/dev/null && return 0; done
    # Windows : navigateurs installés hors du PATH.
    if ((windows)); then
        local pf
        pf="$(cygpath -u "${PROGRAMFILES:-C:\\Program Files}")"
        for c in $1; do
            case "$c" in
                firefox) [[ -x "$pf/Mozilla Firefox/firefox.exe" ]] && return 0 ;;
                google-chrome) [[ -x "$pf/Google/Chrome/Application/chrome.exe" ]] && return 0 ;;
            esac
        done
    fi
    return 1
}

chrome() {
    [[ -n "${CHROME_PATH:-}" && -x "$CHROME_PATH" ]] && return 0
    trouve "google-chrome google-chrome-stable chromium chromium-browser" && return 0
    # Navigateur de Playwright : l'exécutable lui-même, un dossier vide ou incomplet ne compte pas.
    local dossiers=("$HOME/.cache/ms-playwright")
    ((windows)) && dossiers+=("$(cygpath -u "${LOCALAPPDATA:-$HOME/AppData/Local}")/ms-playwright")
    [[ -n "$(find "${dossiers[@]}" -maxdepth 4 -type f \( -name chrome -o -name headless_shell -o -name chrome-headless-shell -o -name chrome.exe -o -name headless_shell.exe -o -name chrome-headless-shell.exe \) -perm -u+x 2>/dev/null | head -1)" ]]
}

# Lancement réel, comme le font les livrables et les audits (même fonction) : un navigateur présent mais cassé échoue ici.
lance_navigateur() {
    [[ -d node_modules/playwright-core && -f .claude/skills/livrables/lib/document.mjs ]] || return 0
    node --input-type=module -e "import { lancerNavigateur } from './.claude/skills/livrables/lib/document.mjs'; const b = await lancerNavigateur(); await b.close();" >/dev/null 2>&1
}

manque_obligatoire=0
paquets=()
pip_paquets=()
sans_paquet=()
extensions_ini=()

# Range un paquet manquant selon le gestionnaire : winget, pip ou à la main sous Windows, apt ou dnf ailleurs.
ajoute_paquet() {
    local apt="$1" dnf="$2" winget="$3" nom="$4"
    case "$gestionnaire" in
        dnf) paquets+=($dnf) ;;
        winget)
            case "$winget" in
                -) sans_paquet+=("$nom") ;;
                pip:*) pip_paquets+=("${winget#pip:}") ;;
                *) paquets+=("$winget") ;;
            esac ;;
        *) paquets+=($apt) ;;
    esac
}

printf '%-20s %-8s %s\n' "Outil" "État" "Usage"
for ligne in "${outils[@]}"; do
    IFS='|' read -r nom commandes obligatoire apt dnf winget usage <<<"$ligne"
    if trouve "$commandes"; then
        printf '%-20s %-8s %s\n' "$nom" "ok" "$usage"
        continue
    fi
    if [[ "$obligatoire" == 1 ]]; then
        printf '%-20s %-8s %s\n' "$nom" "ABSENT" "$usage (obligatoire)"
        manque_obligatoire=1
    else
        printf '%-20s %-8s %s\n' "$nom" "absent" "$usage"
    fi
    ajoute_paquet "$apt" "$dnf" "$winget" "$nom"
done

if chrome; then
    printf '%-20s %-8s %s\n' "Chrome ou Chromium" "ok" "rendu, accessibilité, captures, images de partage"
else
    printf '%-20s %-8s %s\n' "Chrome ou Chromium" "ABSENT" "rendu, accessibilité, captures (installé par Playwright avec --installer)"
    manque_obligatoire=1
fi

# Versions minimales.
if command -v php >/dev/null; then
    if ! php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'; then
        echo "PHP $(php -r 'echo PHP_VERSION;') trop ancien : 8.2 au moins."; manque_obligatoire=1
    else
        # Extensions : mbstring pour tout socle ; socle dynamique (app/bootstrap.php) : SQLite de dev, sodium, fileinfo ;
        # gd conseillée (conversion des images sur le serveur ; sans elle, le navigateur convertit avant l'envoi).
        # extension | paquet apt | paquet dnf | obligatoire (1) ou conseillée (0)
        extensions=("mbstring|php-mbstring|php-mbstring|1")
        [[ -f app/bootstrap.php ]] && extensions+=("pdo_sqlite|php-sqlite3|php-pdo|1" "sodium|php-common|php-sodium|1" "fileinfo|php-common|php-common|1" "gd|php-gd|php-gd|0")
        for ligne in "${extensions[@]}"; do
            IFS='|' read -r ext apt dnf obligatoire <<<"$ligne"
            if ! php -r "exit(extension_loaded('$ext') ? 0 : 1);"; then
                if [[ "$obligatoire" == 1 ]]; then
                    echo "Extension PHP $ext absente."; manque_obligatoire=1
                else
                    echo "Extension PHP $ext absente (conseillée, pas obligatoire)."
                fi
                if ((windows)); then extensions_ini+=("$ext")
                elif [[ "$gestionnaire" == dnf ]]; then paquets+=("$dnf"); else paquets+=("$apt"); fi
            fi
        done
    fi
fi

# Boîte à outils : dépôt séparé, attendu à côté du projet (rule boite-a-outils, settings.json).
racine="$(git rev-parse --show-toplevel 2>/dev/null || pwd)"
boite="$(dirname "$racine")/kouzia-boite-a-outils"
boite_depot="${BOITE_DEPOT:-https://github.com/K0uzia/kouzia-boite-a-outils.git}"
boite_a_cloner=0
if [[ -f "$boite/INDEX.md" ]]; then
    printf '%-22s %-8s %s\n' "Boîte à outils" "ok" "$boite"
else
    printf '%-22s %-8s %s\n' "Boîte à outils" "ABSENT" "attendue dans $boite (clonée par --installer)"
    manque_obligatoire=1
    boite_a_cloner=1
fi
if command -v node >/dev/null && (( $(node -p 'process.versions.node.split(".")[0]') < 20 )); then
    echo "Node.js $(node -v) trop ancien : 20 au moins (paquet de la distribution trop vieux : installer depuis nodejs.org ou nvm)."
    manque_obligatoire=1
fi

navigateur_casse=0
if chrome && [[ -d node_modules/playwright-core ]] && ! lance_navigateur; then
    echo "Navigateur : présent mais ne se lance pas (installation incomplète) : réinstallé par make deps"
    navigateur_casse=1
    manque_obligatoire=1
fi

npm_a_installer=0
if [[ -f package.json && -f package-lock.json ]]; then
    if [[ -d node_modules/playwright-core && -d node_modules/axe-core ]]; then
        echo "Outillage npm du projet : installé"
    else
        echo "Outillage npm du projet : à installer (npm ci)"
        npm_a_installer=1
        manque_obligatoire=1
    fi
fi

# Commandes d'installation, dans l'ordre.
commandes=()
if ((${#paquets[@]})); then
    mapfile -t paquets < <(printf '%s\n' "${paquets[@]}" | awk '!vu[$0]++')
    case "$gestionnaire" in
        apt) commandes+=("sudo apt-get update" "sudo apt-get install -y ${paquets[*]}") ;;
        dnf) commandes+=("sudo dnf install -y ${paquets[*]}") ;;
        winget) for p in "${paquets[@]}"; do
                    commandes+=("winget install --id $p -e --source winget --accept-package-agreements --accept-source-agreements")
                done ;;
        *)   echo "Gestionnaire de paquets non reconnu : installer à la main ${paquets[*]}" ;;
    esac
fi
((${#pip_paquets[@]})) && commandes+=("python -m pip install --upgrade ${pip_paquets[*]}")
((${#extensions_ini[@]})) && commandes+=("bash '$0' --activer-extensions ${extensions_ini[*]}")
((${#sans_paquet[@]})) && echo "Sans paquet winget, à installer à la main si besoin : ${sans_paquet[*]}"
((boite_a_cloner)) && commandes+=("git clone $boite_depot '$boite'")
((npm_a_installer)) && commandes+=("npm ci --ignore-scripts")
{ ! chrome || ((navigateur_casse)); } && commandes+=("npx --yes playwright-core@1.65.0 install --force chromium")

if [[ "$mode" == etat ]]; then
    if ((${#commandes[@]})); then
        echo
        echo "Pour tout installer en une commande : make deps (ou bash $0 --installer)"
    fi
    exit "$manque_obligatoire"
fi

# Git LFS : filtres activés pour l'utilisateur et fichiers du dépôt récupérés, à chaque make deps (sans effet si déjà fait).
if [[ "$mode" != etat ]] && git rev-parse --git-dir >/dev/null 2>&1; then
    commandes+=("git lfs install" "git lfs pull")
fi

if ((${#commandes[@]} == 0)); then
    echo; echo "Rien à installer."; exit 0
fi

echo
for c in "${commandes[@]}"; do
    echo "> $c"
    if [[ "$mode" == installer ]]; then
        bash -c "$c" || { echo "Échec : $c" >&2; exit 1; }
    fi
done
[[ "$mode" == simuler ]] && exit 0

echo
echo "Contrôle après installation :"
exec bash "$0"
