# SPDX-License-Identifier: GPL-3.0-or-later
# Cibles des livrables, communes au modèle de dépôt et aux deux socles (inclus par chaque Makefile).
LIVRABLES := .claude/skills/livrables/scripts
# Paramètres vérifiés par make ($(if), $(error)) et non par le shell : sous Windows, cmd.exe ignore [ ].
.PHONY: init audit couleurs-logo livrables apercu charte valider appliquer

init: ## Crée le squelette du projet : docs/ (fichiers du client, maquettes, rapports) et mode d'emploi en brouillon
	$(or $(BASH_EXE),bash) .claude/skills/web-new-site/initialiser.sh

audit: ## Audit du site actuel du client : make audit URL=https://site-actuel [MAX=40]
	$(if $(URL),,$(error Usage : make audit URL=https://site-actuel [MAX=40]))
	node $(LIVRABLES)/audit-existant.mjs $(URL) --max $(or $(MAX),40)
	node $(LIVRABLES)/generer.mjs 01-audit-existant

couleurs-logo: ## Pipette du logo en image : couleurs dominantes, puis charte proposée (docs/source/fournis/charte/couleurs.json) : make couleurs-logo FICHIER=logo.png
	$(if $(FICHIER),,$(error Usage : make couleurs-logo FICHIER=chemin/du/logo.png))
	node $(LIVRABLES)/couleurs-logo.mjs $(FICHIER) --ecrire

livrables: ## (Re)génère les documents du projet en HTML et PDF dans docs/livrables/ (charte Kouzia)
	node $(LIVRABLES)/generer.mjs

apercu: ## Rend le PDF d'un livrable en images pour le regarder page par page : make apercu ID=02-cahier-des-charges
	$(if $(ID),,$(error Usage : make apercu ID=<livrable>))
	node $(LIVRABLES)/apercu.mjs $(ID)

valider: ## Enregistre une validation du client : make valider ID=02-cahier-des-charges PAR="nom, moyen, date" [PISTE=n pour le 04]
	$(if $(and $(ID),$(PAR)),,$(error Usage : make valider ID=<livrable> PAR="qui, comment" [PISTE=n]))
	node $(LIVRABLES)/generer.mjs --valider $(ID) "$(PAR)" $(PISTE)

charte: ## Pose la marque du client (piste fidèle : couleurs, logo, polices de l'audit ou des fichiers fournis) comme charte provisoire du site
	node $(LIVRABLES)/generer.mjs --charte

appliquer: ## Pose dans le site la piste de direction artistique validée (charte.css et polices)
	node $(LIVRABLES)/generer.mjs --appliquer
