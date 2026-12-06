---
name: livrables
description: Produit les documents de conception et de livraison d'un site client, tous au même gabarit (charte Kouzia, HTML et PDF, versionnés) et générés depuis les sources du projet - audit du site actuel, cahier des charges, wireframes, direction artistique, maquettes, PV de recette, dossier de livraison - avec les 4 validations du client. À utiliser au démarrage d'un projet (après un lien vers le site actuel ou des fichiers fournis), à chaque étape de conception, et avant toute remise au client.
---

# Livrables d'un projet

Principe : un livrable ne s'écrit jamais à la main. Il est généré depuis la source du projet (mode d'emploi, données, inventaire de l'audit, site lui-même) : une correction se fait dans la source, puis `make livrables`. Gabarit unique : `gabarit/document.css` sur les tokens de la boîte (variante claire de la charte Kouzia, police Exo 2), relus à chaque génération.

## 1. La chaîne

| # | Livrable | Source | Commande | Validation du client |
|---|----------|--------|----------|----------------------|
| 01 | Audit de l'existant | site actuel et `docs/source/fournis/` | `make audit URL=https://site-actuel` | non (constat) |
| 02 | Cahier des charges | texte rédigé `docs/livrables/sources/02-cahier-des-charges.md`, plus arborescence, type et champ `- client:` du mode d'emploi, et audit | `make livrables` | **1** |
| 03 | Wireframes | section « Arborescence » et `docs/maquettes/<page>.md` (skill `web-contenu`) | `make livrables` | **2** |
| 04 | Direction artistique et maquettes | couleurs, logo et polices de l'audit, champ `- metier:`, `donnees/directions.json`, puis les maquettes composées de chaque piste (`docs/maquettes/pistes/`, skill `web-direction`) | `make livrables` | **3** : le client choisit une piste sur les maquettes de ses pages |
| 05 | PV de recette | `make verify`, `make a11y`, Lighthouse, checklist du skill `livraison` | à venir | **4**, avant mise en ligne |
| 06 | Dossier de livraison | mode d'emploi, réglages, procédure de mise en ligne | à venir | non |

Ordre imposé (chaque étape n'utilise que ce que les précédentes ont produit) : l'interview lance `make init` et `make audit` ; le cahier des charges validé (1) fige le type, donc l'architecture (`make socle` refuse avant) ; les wireframes validés (2) figent la structure et le contenu ; trois maquettes composées (skill `web-direction`) sont montrées et le client en choisit une (3), posée par `make appliquer` ; les pages sont ensuite intégrées d'après cette maquette ; la recette (4) précède la mise en ligne. Type `outil-interne` : pas d'audit SEO ni d'exigence de référencement, une seule piste (coquille d'administration de la boîte, logo et accent du client).

Les livrables marqués « à venir » se produisent à la main avec le même gabarit, en attendant leur générateur.

## 2. Démarrer depuis un site existant

Quand l'humain donne le lien du site actuel, l'accord du client pour reprendre ses contenus est acquis (il demande un nouveau site). Ces étapes sont lancées par l'interview (skill `interview`, étape 0), pas avant elle.

1. `make init` (une fois) pose `docs/source/fournis/{logo,charte,photos,textes,documents}`, `docs/maquettes/`, `docs/rapports/` et le mode d'emploi en brouillon. Fichiers reçus du client : les ranger dans le bon sous-dossier de `docs/source/fournis/`, tels quels.
2. `make audit URL=https://site-actuel` (`MAX=80` pour un grand site) : parcourt les pages du même domaine et le sitemap, puis écrit `docs/source/existant/inventaire.json`, les captures (bureau et mobile), les fichiers récupérés (logos, images) et l'univers visuel (`univers/` : un exemple découpé de chaque signe, illustrations, formes d'image, ornements de titre, puces, cartes, fonds, photo du haut de page, pastilles, boutons, pied de page). Il relève aussi le contenu qui n'est pas dans le HTML : réponses JSON des pages et adresses d'API citées par les scripts du site (calendrier, liste en fenêtre ; `donnees/`), cartes uMap reliées (calques et points), vidéos et sons décodés jusqu'au bout (un fichier tronqué à la source est signalé). Génère ensuite le livrable 01, section « Contenu hors des pages » comprise.
   Relancer l'audit après la validation 3 remesure l'univers visuel (quelques pixels d'écart) et rouvrirait le livrable 04 : garder alors l'identité de l'inventaire validé (`identite.couleurs`, `couleursLogo`, `polices`, `univers`) et ne prendre que les nouveaux relevés.
3. Tout le contenu du site actuel passe dans le nouveau, y compris ce qui est hors des pages (événements passés d'un calendrier, lieux d'une carte, vidéos) : rien n'est écarté sans décision écrite de l'humain. Un élément visiblement de test (« Sprint planning », « Salle A ») s'écarte en le nommant dans la source de l'import.
4. Lire l'inventaire et le livrable 01 : chaque fait a sa page source et reste `à confirmer` tant que le client ne l'a pas validé. Il entre dans le mode d'emploi en `déduit` (skill `interview`), jamais directement dans le site.
5. Les anciennes adresses de l'inventaire deviennent `src/data/redirections.json` (301 vers la nouvelle page), une fois l'arborescence décidée.

## 3. Générer et valider

- `make livrables` régénère tout ce qui a une source. Version : +1 quand le contenu change ; un livrable changé après sa validation repasse « à valider ». Registre : `docs/livrables/registre.json`.
- Un livrable porte un encadré « À compléter avant validation » tant que sa source a des trous (mode d'emploi en brouillon, `à confirmer`, `…`, section vide, SIREN absent). Dates en toutes lettres (« 13 novembre 2026 »).
- Le cahier des charges reste « Brouillon », et ne peut pas être validé, tant que le mode d'emploi n'est pas `validé` ou que l'encadré n'est pas vide. Un constat (audit) ne se valide jamais.
- Validation du client (mail, réunion, signature) : `make valider ID=02-cahier-des-charges PAR="Nom, par e-mail du AAAA-MM-JJ"`, seulement sur instruction de l'humain, puis une ligne dans « Décisions validées » du mode d'emploi. Pour le 04, la piste choisie est obligatoire : `PISTE=n`.
- Les 4 validations du client sont des points d'arrêt : l'étape suivante ne commence pas avant (rule `00-organisation`, « Décider »).

## 3 bis. Cahier des charges : un document pour le client

Le lecteur est le client, pas l'agent : le mode d'emploi reste la source des faits, le cahier des charges en est la rédaction pour le client.

- **Page de titre** au nom du client (champ `- client:` du mode d'emploi), jamais le nom du dépôt ni « généré depuis ».
- **Texte rédigé** dans `docs/livrables/sources/02-cahier-des-charges.md`, posé depuis `gabarit/cahier-des-charges.md` au premier `make livrables` : titres imposés et dans cet ordre (Synthèse, Contexte et objectifs, Publics, Fonctionnement du site, Hébergement, Calendrier, Éléments à fournir), écrits en phrases d'après le mode d'emploi. Section manquante, vide, inconnue, en puces (plus de 4 dans une section en phrases) ou synthèse de plus de 220 mots : signalé dans l'encadré.
- **Ajouté par le générateur**, jamais écrit à la main : tableau des pages (arborescence), exigences selon le type, reprise du site actuel (audit), tableau des validations, bloc « Bon pour accord » avec signature du client et de Kouzia.
- **Absents** : journal des décisions datées, état interne des étapes, emplacement des accès.
- **Mise en page** : synthèse seule sur sa page, validations et signature sur la dernière ; ligne de tableau jamais coupée, en-tête de tableau répété, date écrite en toutes lettres et jamais coupée ; 6 pages au plus, sinon brouillon avec le nombre de pages.
- Avant de le présenter : `make apercu ID=02-cahier-des-charges`, puis chaque page regardée (skill `livraison`, ligne 5).

## 4. Wireframes

- Une page de l'arborescence = une maquette en texte `docs/maquettes/<page>.md` (« / » donne `accueil.md`, « /a/b/ » donne `a-b.md`), au format du skill `web-contenu`. Page sans maquette : signalée dans l'encadré, livrable en brouillon.
- Chaque zone numérotée devient un bloc de zoning reconnu par son nom (en-tête, héros, services, réalisations, équipe, témoignages, tarifs, questions, chiffres, étapes, formulaire, plan d'accès, appel, pied de page ; sinon bloc de texte). Le contenu de la ligne règle le dessin : liste entre parenthèses (menu, champs, éléments), libellés entre « » (boutons), nombre écrit (« 3 services »).
- Rendu neutre (aucune couleur de marque ni photo), capturé à 1280 et 390 px ; pages HTML consultables dans `docs/livrables/03-wireframes/pages/`.
- La brique de la boîte notée dans une zone reste pour l'agent : elle est retirée du document du client.
- Brouillon tant que le cahier des charges n'est pas validé (ordre de la chaîne).

## 5. Direction artistique

- Trois pistes : **fidèle** (couleurs et polices du site actuel, en-tête dans la couleur de marque), **modernisée** (mêmes teintes avec retenue, fond neutre, polices du métier, plus d'air), **contrastée** (marque en grand dans l'en-tête et le haut de page, polices à plus fort caractère, angles plus nets). Décision du 2026-11-13.
- Couleurs (`lib/couleurs.mjs`) : une charte fournie (`docs/source/fournis/charte/couleurs.json` : `principale`, `secondaire`, `accent`) prime sur tout relevé. Sans charte, couleurs de marque prises dans le logo (SVG lu, ou logo en image lu pixel par pixel ; SVG de moins de 32 px écartés, ce sont des icônes), puis dans le site par poids, en ne gardant que les couleurs proches d'une couleur du logo (une couleur d'élément technique, bouton de recherche du CMS, n'est jamais une marque). Logo seulement en image : `make couleurs-logo FICHIER=…` (pipette, écrit la charte proposée, rôles à relire). Texte sur une couleur de marque : toujours blanc, la couleur en fond assombrie dans sa teinte si le blanc n'atteint pas 4,5:1 (jamais de texte noir sur une couleur vive) ; jeu complet clair et sombre aux noms de `base/tokens.css` de la boîte, plus `--color-marque` et `--color-marque-texte` ; une couleur trop claire pour du texte est déclinée dans OKLCH (même teinte, clarté ajustée). Paires contrôlées : texte et texte secondaire, accent, messages, sur chaque fond (4,5:1), focus et contours (3:1), texte sur bouton et sur la couleur de marque. Charte complète fournie (`docs/source/fournis/charte/<Nom>/tokens.css`, avec ses thèmes) : elle est la piste fidèle telle quelle. `make charte` et la piste 1 reprennent ses valeurs (couleurs de chaque thème, thème par défaut, polices, rayons, couleur du texte sur l'accent), traduites aux noms de `base/tokens.css` de la boîte par un fichier `correspondance.json` posé à côté (nom de la boîte, nom de la charte). Les contrastes sont contrôlés et un écart est signalé, jamais corrigé en silence. La règle du texte blanc sur la couleur de marque ne s'applique pas quand la charte fixe une couleur de texte qui atteint 4,5:1. Les pistes 2 et 3 réinterprètent ces mêmes valeurs. Fond, surfaces et filets (`--color-bg`, `--color-surface`, `--color-surface-2`, `--color-line`, `--color-line-strong`, `--color-border`) : repris tels quels de la source quand elle les donne, d'abord les couleurs imposées par la piste (`docs/maquettes/pistes/<n>-<cle>/couleurs.json`, `{ "clair": { "--color-…": "#rrggbb" }, "sombre": { … } }`, tout token `--color-*`), sinon ceux de la charte complète fournie, et seulement à défaut calculés ; contrastes contrôlés et signalés de même.
- Polices (`lib/polices.mjs`) : libres (OFL), téléchargées une fois depuis Google Fonts en woff2 latin dans `docs/source/polices/` (décision du 2026-11-13) ; aucune requête vers Google une fois le site en ligne. Police du système du site actuel (Georgia, Arial…) : gardée sans fichier. Police inconnue de Google : à demander au client avec sa licence web.
- Métier (`donnees/directions.json`) : ton, deux paires de polices, arrondis, densité, style photo, sections de la boîte conseillées, à éviter. Un métier qui manque s'ajoute là, pas dans le code.
- Une piste a deux parts. Ses tokens (couleurs, polices, arrondis) sont générés ici. Sa composition (haut de page, rythme des fonds, place des images et du signe fort, traitement des titres) est une maquette HTML écrite par l'agent pour le projet (skill `web-direction`, `docs/maquettes/pistes/<n>-<cle>/`) : les trois pistes diffèrent par la composition, pas seulement par les couleurs (contrôlé : deux accueils semblables à 70 % ou plus mettent le livrable en brouillon). Tokens propres aux zones : rôles de zone `--color-entete-fond`, `--color-entete-texte`, `--color-entete-accent`, `--color-heros-fond`, `--color-heros-texte`, `--color-heros-accent` (en-tête dans la couleur de marque, haut de page teinté, marque en grand). Dans une zone, les liens prennent l'accent de la zone, décliné pour 4,5:1 sur son fond. Le bouton principal a son propre fond, `--color-bouton` (l'accent assombri juste assez pour un texte blanc, `--color-bouton-texte`), identique dans les deux thèmes : le lien s'éclaircit en sombre, le bouton garde son texte blanc, et le thème sombre reste livrable.
- Planches regardées dès leur génération, avant tout message à l'humain (`make apercu ID=04-direction-artistique`) : couleurs de chaque piste comparées à la charte ou au logo ; une piste dont la marque n'en vient pas ne se montre pas.
- Piste mixte, sur demande du client (« l'accueil de la 1 avec telle section de la 2 ») : dossier `docs/maquettes/pistes/<n>-<cle>/` (n après les trois pistes) dont le `composition.md` porte `# Piste <n> : <nom>`, `Tokens : piste <n>` (couleurs et polices reprises) et `Mélange : <n>, <n>` ; elle entre dans le livrable comme une piste et se valide avec `PISTE=<n>`. Elle n'est pas comparée aux pistes qu'elle mélange (contrôle de ressemblance).
- Chaque piste écrit `pistes/<n>-<nom>/tokens.css` (clair par défaut, sombre selon le système ou `data-theme`) et une planche avec les vrais textes du client, capturée en clair et en sombre.
- Maquettes (`lib/maquettes.mjs`) : après la validation 2 et avant l'intégration, chaque maquette composée (`accueil.html` et au moins une page intérieure, `composition.md`) est capturée avec les tokens de sa piste (1280 et 390 px) et placée dans le livrable. Maquette absente, principe de composition absent ou pistes trop semblables : livrable en brouillon.
- Après la validation 3 : `make appliquer` recalcule la piste validée depuis ses sources (couleurs imposées comprises), sans réécrire le livrable, liste chaque valeur qui s'écarte de la piste validée (à faire connaître au client), puis écrit la piste dans `src/styles/base/charte.css` (socle statique ; dynamique : `public/assets/css/charte.css`) et copie ses polices dans `public/polices/` ; l'intégration reproduit la maquette composée retenue. `charte.css` est généré : piste fidèle (`make charte`) pendant l'intégration, piste validée après ; charte neutre du modèle seulement tant qu'aucune marque n'est connue ; les autres tokens restent dans `base/tokens.css`.
- `make charte` (avant la validation 3) : génère les pistes depuis l'audit ou le logo fourni et pose la première, « fidèle », comme charte provisoire. Socle dynamique : `public/assets/css/charte.css`, liée dans `templates/layout.php` après les feuilles de tokens. `make verify` échoue si la charte du client manque alors que sa marque est connue, ou si une valeur de la charte de Kouzia est dans le site (`scripts/verifier-charte.mjs`).
- Validation conservée : chaque livrable validable enregistre l'empreinte de ses sources (texte rédigé, arborescence, maquettes, marque et métier). Une évolution du gabarit ou du générateur du kit régénère le document sans changer sa version ni son statut (« mise en forme mise à jour, validation conservée ») ; seul un changement des sources le fait repasser « à valider ».
- Historique : une validation n'est jamais effacée. Une nouvelle version garde la précédente dans `historique` (registre), avec sa validation ; la couverture rappelle la dernière version validée. À la validation, le texte validé est figé (`docs/livrables/<id>/sources-validees-v<n>.txt`). Sources changées après une validation : `make livrables` nomme les lignes retirées et ajoutées depuis la version validée (console et encadré). Changement voulu : nouvelle validation du client. Changement involontaire : remettre le texte, la version validée revient seule avec sa validation, sans toucher au registre à la main.
- Brouillon tant que les wireframes ne sont pas validés ou que les trois maquettes composées ne sont pas prêtes.

## 6. Rangement

| Chemin | Contenu | Versionné |
|--------|---------|-----------|
| `docs/source/fournis/` | fichiers remis par le client, tels quels | oui |
| `docs/source/existant/` | inventaire, captures et fichiers récupérés par l'audit (généré) | oui |
| `docs/source/polices/` | polices libres téléchargées (woff2 latin, `police.json` avec licence et source) | oui |
| `docs/livrables/<id>/` | `index.html` et `<id>.pdf` de chaque livrable (généré) | oui |
| `docs/livrables/_commun/` | charte copiée depuis la boîte (généré) | oui |
| `docs/livrables/registre.json` | version, date, statut et validation de chaque livrable | oui |

Rien de `docs/` n'est publié en ligne (hors de `dist/` et de `public/`).

## 7. Règles d'écriture des livrables

- L'encadré « À compléter » est une liste de travail pour Kouzia : un livrable ne part au client qu'une fois l'encadré vide.
- Texte pour le client : aucun terme interne (nom d'outil, de fichier du kit, de variable), pas de jargon sans explication.
- Le générateur signale dans l'encadré tout terme interne trouvé dans le texte destiné au client (chemin de fichier, nom de fichier, commande `make`, `constaté`, `déduit`, « l'agent », « l'humain », « mode d'emploi ») : la correction se fait dans la source rédigée.
- Un livrable se regarde avant d'être présenté : `make apercu ID=<livrable>` rend son PDF en images (`.claude/etat/apercu/<id>/`, une planche et une image par page), regardées page par page.
- Aucun fait inventé : ce qui manque est écrit « à fournir » avec qui et pour quand (rule `web-legal`, « Zéro fiction »).
- L'emplacement des accès (FTP, DNS) n'apparaît jamais dans un livrable.
- Un nouveau livrable ou une nouvelle section : dans `scripts/generer.mjs`, depuis une source, avec la même charte.
