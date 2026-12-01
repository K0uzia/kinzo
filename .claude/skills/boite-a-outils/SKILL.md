---
name: boite-a-outils
description: Cherche, reprend ou ajoute une brique (composant, section, module, gabarit) dans la boîte à outils Kouzia (../kouzia-boite-a-outils). À utiliser avant de coder un élément d'interface ou une fonction qui a pu déjà être faite, et après en avoir créé un réutilisable.
---

# Boîte à outils

Contraintes : rule `boite-a-outils`. Format exact d'une brique : `../kouzia-boite-a-outils/README.md`.

## Chercher

1. Lire `../kouzia-boite-a-outils/INDEX.md` en entier (court par construction).
2. Retenir au plus trois candidates (espace, famille, nature, socle, mots-clés : l'index est rangé par espace puis par famille). Ouvrir leur `fiche.json` et `NOTES.md` seulement.
3. Dire à l'humain ce qui est repris, d'où (`elements/<categorie>/<id>`), et ce qui reste à faire.

## Reprendre

0. Licence, avant de copier le moindre fichier (rule `boite-a-outils`, « Licence ») : le projet passe sous GPL-3.0 ou ultérieure avec la condition additionnelle, `LICENSE` et `NOTICE` à la racine (modèle : ceux de la boîte, partie « contenus du client hors licence » comprise), dans le même commit que la reprise ; fichier repris avec `SPDX-License-Identifier: GPL-3.0-or-later`.
1. Copier les fichiers de la brique dans le projet, au bon endroit du socle (statique : `src/components/`, `src/styles/composants/<nom>.css` ou `src/styles/sections/<nom>.css` ajouté à `src/styles/ordre.json` ; dynamique : `app/<Domaine>/`, `templates/…`, `public/assets/css/<domaine>.css`).
2. Les `var(--…)` de la brique prennent les valeurs de la charte du client (`make charte`, skill `livrables`) : ne jamais copier `base/tokens.css` de la boîte, qui est la charte de Kouzia.
3. **Adapter à l'univers** (obligatoire, rule `web-design`, « Univers du client ») : la brique donne le code, l'accessibilité et les comportements, jamais l'apparence finale. Elle se plie à la maquette composée retenue (skill `web-direction`) : disposition, taille des images et traitement du titre viennent de la maquette, pas de la démo de la brique. Si la plier demande de la réécrire, c'est un nouveau bloc (voir « Ajouter »). Avant de l'intégrer, écrire dans la maquette en texte de la page, sur la ligne de la zone, ce qui change pour le client : `adaptation : <forme, image ou illustration, ornement, fond, disposition>`, d'après la rubrique « Univers visuel » du livrable 01 (ex. « adaptation : illustration du site actuel dans un rond jaune, trait vert sous le titre, cartes à ombre légère »). Puis l'appliquer en N2 (`src/styles/sections/` ou feuille du domaine), en tokens.
4. Remplacer les textes neutres par le contenu réel du projet. Aucune donnée manquante inventée : la section se masque.
5. Contrôles habituels du projet (`make verify`, skill `livraison`) ; la comparaison avec le site actuel (`.claude/etat/comparaison/`) montre que la page est celle du client, pas la démo de la brique.

## Ajouter (avec l'accord de l'humain)

Une brique mérite la boîte si elle a servi, fonctionne et peut servir à un autre site. Tout nouveau bloc créé pour un projet (zone `nouveau bloc` d'une maquette) est proposé à l'humain à la fin de l'intégration de la page, sans attendre qu'il le demande.

1. Proposer : nom, catégorie (`composants`, `sections`, `modules`, `gabarits`), classement (`nature`, `espace`, `famille`, valeurs dans `../kouzia-boite-a-outils/README.md`, « Classement »), socles, ce qui la rend réutilisable, licence du projet d'origine. Attendre l'accord. Licence GPL ou inconnue : réécrire entièrement, ne rien copier ; provenance dans `fiche.json` (`origine`).
2. Créer `../kouzia-boite-a-outils/elements/<categorie>/<id>/` avec `fiche.json`, `apercu.html`, `style.css`, `script.js` si besoin, `source/` (fichiers d'origine du socle) et `NOTES.md` (intégration, variantes, pièges).
3. Rendre la brique générique : textes neutres, tokens de `base/tokens.css`, aucune marque ni donnée du client.
4. Lancer `node ../kouzia-boite-a-outils/outils/indexer.mjs` : il vérifie les fiches, refuse les tirets interdits et regénère `INDEX.md` et `catalogue.html`.
5. `node ../kouzia-boite-a-outils/outils/captures.mjs <dossier temporaire> elements/<categorie>/<id>` : 1440 et 390 px, sombre et clair, sans erreur ni défilement horizontal. Regarder les quatre captures.
6. Commit dans le dépôt de la boîte (local, push sur accord).
