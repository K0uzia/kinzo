# Boîte à outils Kouzia (briques réutilisables)

Les composants, sections, modules et gabarits déjà réalisés vivent dans un dossier voisin du dépôt : `../kouzia-boite-a-outils/`. Le but : ne jamais recoder ce qui existe (temps, code et jetons économisés).

## Avant de coder

- Avant de créer un composant (N1), une section (N2), un module (fonction complète : formulaire, newsletter, sondage, back-office…) ou un gabarit : lire `../kouzia-boite-a-outils/INDEX.md` (une ligne par brique, fait pour être lu en entier à peu de frais). Ne pas parcourir les dossiers des briques sans raison.
- Une brique correspond : ouvrir seulement sa fiche (`fiche.json`, `NOTES.md`) et ses fichiers, la copier dans le projet, puis l'adapter aux tokens et au contenu du projet. On reprend le code, pas la mise en page (rule `00-organisation`) : la place et l'apparence se décident pour le public du projet.
- Le socle doit correspondre (champ `socles` de la fiche). Sinon, l'adapter et le signaler.
- Une brique proche mais pas identique : l'étendre dans le projet (variante, propriété personnalisée) plutôt que de repartir de zéro.
- Aucune brique : coder dans le projet, puis proposer son ajout (skill `boite-a-outils`, « Ajouter »).
- Avant de recommander une solution à l'humain (question, maquette, choix technique) pour une fonction que la boîte peut couvrir (administration, e-mails, réglages, comptes, sécurité) : lire `INDEX.md` d'abord. La recommandation part de la brique et la nomme ; tout écart à la brique est justifié par écrit. La consigne d'un agent chargé de cette fonction nomme les briques à reprendre.
- Une brique reprise à laquelle il manque une fonction utile (constatée pendant le travail ou demandée par l'humain) : la faire dans le projet, puis proposer en fin de tâche de la porter dans la brique (texte exact et fichiers), pour que le projet suivant en profite.

## La boîte reste générique

- Jamais de contenu, de nom, de logo, de photo, de couleur de marque ni de donnée d'un client dans la boîte : textes neutres, valeurs prises dans `base/tokens.css`.
- `base/tokens.css` de la boîte est la charte de Kouzia (nuit, ambre, Exo 2), pas une charte neutre : il ne se copie jamais dans un site client. Une brique reprise garde ses `var(--…)` ; leurs valeurs viennent de la charte du client (`make charte`, skill `livrables`). `make verify` échoue sur toute valeur de la charte de Kouzia dans le site.
- Une brique ne s'ajoute ou ne se modifie dans la boîte qu'avec l'accord de l'humain (rule `00-organisation`, « Modifier les règles »). Depuis un projet client, on propose, on n'écrit pas seul.
- `INDEX.md` et `catalogue.html` sont générés par `node ../kouzia-boite-a-outils/outils/indexer.mjs` : jamais modifiés à la main.

## Licence (obligatoire)

- La boîte est sous GPL-3.0 ou ultérieure, avec une condition additionnelle (article 7 b) : `LICENSE` et `NOTICE` de `../kouzia-boite-a-outils`.
- Reprendre une brique, c'est passer le projet sous la même licence, dans le même commit : `LICENSE` (texte officiel de la GPL-3.0) et `NOTICE` (copyright de Kouzia, condition additionnelle, contenus du client hors licence, éléments de tiers) à la racine du dépôt, sur le modèle du `NOTICE` de la boîte. Un fichier repris garde ou reçoit `SPDX-License-Identifier: GPL-3.0-or-later`.
- Condition additionnelle : la mention « Design et développement : Kouzia, Alexandre Kouziaeff EI » et son lien restent visibles dans le pied de page ou les mentions légales (source unique : `.claude/kouzia.json`).
- Contrôle : `check-repo.mjs` (dans `make verify`) échoue sans `LICENSE` de la GPL-3.0 ni `NOTICE` portant la condition et le crédit.
