# Développement local, sous Linux, macOS ou Windows (GNU make et PHP 8.2+ dans le PATH).
#   make dev        site sur http://127.0.0.1:8080 (crée la base de dev au premier lancement)
#   make db         recrée la base de dev (data/dev.sqlite)
#   make migrate    applique les migrations sur la base du .env (production, préproduction)
#   make admin PSEUDO=<pseudo>  pose le rôle administrateur (modération des signalements) sur ce compte, base du .env
#   make open       ouvre l'adresse locale dans le navigateur
#   make info       vérifie PHP et ses extensions
#   make lint       vérifie la syntaxe de tous les fichiers PHP
#   make alleger    refait les copies servies des CSS et JS, sans commentaires (public/assets/min, non versionné)
#   make vapid      crée la paire de clés des notifications (VAPID), affichée une fois, pour le .env du serveur
#   make correspondances-anime  télécharge la table AnimeAPI (MyAnimeList vers TMDB) dans la base du .env
#   make polices    refait les polices servies (sous-ensembles) depuis docs/source/polices (Python et fontTools)
#   make deps       installe toutes les dépendances (kit .claude : paquets, extensions PHP, boîte à outils ; bash requis)
#   make outils     état des outils, sans rien installer
#   make verify     tout ce qui doit être vert avant de livrer (lint, tests s'ils existent, dépôt)
# Options : make dev PORT=8090 HOST=0.0.0.0 (HOST=0.0.0.0 pour tester depuis un téléphone du réseau local).

PHP ?= php
HOST ?= 127.0.0.1
PORT ?= 8080
DEV := $(PHP) scripts/dev.php

ifeq ($(OS),Windows_NT)
# cmd.exe forcé, même si un sh (Git Bash) est dans le PATH.
SHELL := cmd.exe
OPEN := start ""
# bash de Git for Windows, déduit de git --exec-path : le bash.exe de System32 est le lanceur WSL, souvent sans distribution.
GIT_ROOT := $(subst /clangarm64/libexec/git-core,,$(subst /mingw32/libexec/git-core,,$(subst /mingw64/libexec/git-core,,$(shell git --exec-path))))
BASH_EXE := $(if $(GIT_ROOT),"$(GIT_ROOT)/bin/bash.exe",bash)
else ifeq ($(shell uname -s),Darwin)
OPEN := open
BASH_EXE := bash
else
OPEN := xdg-open
BASH_EXE := bash
endif

.DEFAULT_GOAL := help
.PHONY: help dev db migrate admin open info lint alleger correspondances-anime vapid polices deps outils verify

help: ## Affiche cette aide
# Code PHP sans variable : sous sh, « $$x » entre guillemets doubles est développé par le shell (aide vide, erreur de syntaxe).
	@$(PHP) -r "echo implode(PHP_EOL, preg_replace('/^/', '  ', array_map('implode', array_fill(0, count(preg_grep('/^[a-z-]+:.*## /', file('Makefile'))), ' '), array_map(null, array_map('str_pad', preg_replace('/:.*/s', '', preg_grep('/^[a-z-]+:.*## /', file('Makefile'))), array_fill(0, count(preg_grep('/^[a-z-]+:.*## /', file('Makefile'))), 15)), preg_replace('/^.*## |\s+\z/s', '', preg_grep('/^[a-z-]+:.*## /', file('Makefile'))))))), PHP_EOL;"

dev: ## Lance le site en local (base de dev créée si absente)
	$(DEV) serve --host=$(HOST) --port=$(PORT)

db: ## Recrée la base de dev
	$(DEV) db

migrate: ## Applique les migrations sur la base du .env
	$(PHP) scripts/migrate.php

admin: ## Pose le rôle administrateur (modération) sur un compte : make admin PSEUDO=<pseudo> (RETIRER=1 pour le retirer)
	$(PHP) scripts/admin.php "$(PSEUDO)" $(if $(RETIRER),--retirer)

open: ## Ouvre http://HOST:PORT dans le navigateur
	$(OPEN) http://$(HOST):$(PORT)/

info: ## Vérifie PHP et les extensions nécessaires
	$(DEV) info

lint: ## Vérifie la syntaxe des fichiers PHP
	$(DEV) lint

correspondances-anime: ## Télécharge la table AnimeAPI (MyAnimeList vers TMDB) dans la base du .env, pour l'import MyAnimeList
	$(PHP) scripts/correspondances-anime.php

vapid: ## Crée la paire de clés VAPID des notifications (affichée une fois, rien n'est écrit) : à copier dans le .env du serveur
	$(PHP) scripts/vapid.php

alleger: ## Refait les copies servies des CSS et JS sans commentaires (public/assets/min, généré, non versionné)
	$(PHP) scripts/alleger.php

# Polices servies (rule web-perf-eco : sous-ensemble). Oswald (titres, sans nom réservé dans sa licence OFL) : un fichier
# pour le français, toujours chargé (charte.css), et un fichier pour le reste du latin, chargé par le navigateur seulement
# quand un titre en contient un caractère (unicode-range, site.css). Source Sans 3 servie telle que Google la fournit :
# sa licence réserve le nom « Source » à la police d'origine, un sous-ensemble fait ici devrait changer de nom.
PYTHON ?= python
OSWALD_FR := U+000D,U+0020-007E,U+00A0,U+00A9,U+00AB,U+00B0,U+00B7,U+00BB,U+00C0,U+00C2,U+00C6-00CB,U+00CE-00CF,U+00D4,U+00D7,U+00D9,U+00DB-00DC,U+00E0,U+00E2,U+00E6-00EB,U+00EE-00EF,U+00F4,U+00F9,U+00FB-00FC,U+00FF,U+0152-0153,U+2013-2014,U+2018-2019,U+201C-201D,U+2022,U+2026,U+2039-203A,U+20AC,U+2122,U+2212
OSWALD_EXT := U+00A1-00A8,U+00AA,U+00AC,U+00AE-00AF,U+00B1-00B6,U+00B8-00BA,U+00BC-00BF,U+00C1,U+00C3-00C5,U+00CC-00CD,U+00D0-00D3,U+00D5-00D6,U+00D8,U+00DA,U+00DD-00DF,U+00E1,U+00E3-00E5,U+00EC-00ED,U+00F0-00F3,U+00F5-00F8,U+00FA,U+00FD-00FE,U+0102,U+0131,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0300-0301,U+0303-0304,U+0308-0309,U+0323,U+201A,U+201E,U+2032-2033,U+2044,U+2215
SUBSET := $(PYTHON) -m fontTools.subset docs/source/polices/oswald/oswald-400-700-latin.woff2 --flavor=woff2 --layout-features=* --name-IDs=* --name-legacy --name-languages=*

polices: ## Refait les polices servies depuis docs/source/polices (Python 3, fontTools et brotli : pip install fonttools brotli)
	$(SUBSET) --unicodes=$(OSWALD_FR) --output-file=public/assets/polices/oswald/oswald-400-700-latin.woff2
	$(SUBSET) --unicodes=$(OSWALD_EXT) --output-file=public/assets/polices/oswald/oswald-400-700-latin-ext.woff2

KIT := .claude/skills/web-audit/scripts
# Les tests de présence de fichier passent par $(wildcard) : sous Windows, les recettes tournent dans cmd.exe, qui ignore [ ].

# Livrables du client (audit, cahier des charges…) : fragment commun du kit, bash requis.
-include .claude/skills/livrables/livrables.mk

deps: ## Installe toutes les dépendances en une commande (paquets, extensions PHP, boîte à outils)
	$(BASH_EXE) $(KIT)/check-outils.sh --installer

outils: ## État des outils, sans rien installer
	$(BASH_EXE) $(KIT)/check-outils.sh

verify: lint ## Lint, tests (tests/run.php s'il existe), aucun secret suivi, charte du client, conventions de mise en page ; marque le contrôle vert pour le kit
	$(PHP) -r 'if (is_file("tests/run.php")) { passthru(PHP_BINARY . " tests/run.php", $$c); exit($$c); }'
	node $(KIT)/check-repo.mjs
	$(if $(wildcard .claude/skills/livrables/scripts/verifier-charte.mjs),node .claude/skills/livrables/scripts/verifier-charte.mjs)
	$(if $(wildcard $(KIT)/check-mise-en-page.mjs),node $(KIT)/check-mise-en-page.mjs)
	$(PHP) -r "is_dir('.claude/etat') || mkdir('.claude/etat', 0775, true); file_put_contents('.claude/etat/verify-ok', date('c') . PHP_EOL);"
