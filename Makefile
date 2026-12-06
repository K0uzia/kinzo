# Développement local, sous Linux, macOS ou Windows (GNU make et PHP 8.2+ dans le PATH).
#   make dev        site sur http://127.0.0.1:8080 (crée la base de dev au premier lancement)
#   make db         recrée la base de dev (data/dev.sqlite)
#   make migrate    applique les migrations sur la base du .env (production, préproduction)
#   make open       ouvre l'adresse locale dans le navigateur
#   make info       vérifie PHP et ses extensions
#   make lint       vérifie la syntaxe de tous les fichiers PHP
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
.PHONY: help dev db migrate open info lint deps outils verify

help: ## Affiche cette aide
# Code PHP sans variable : sous sh, « $$x » entre guillemets doubles est développé par le shell (aide vide, erreur de syntaxe).
	@$(PHP) -r "echo implode(PHP_EOL, preg_replace('/^/', '  ', array_map('implode', array_fill(0, count(preg_grep('/^[a-z-]+:.*## /', file('Makefile'))), ' '), array_map(null, array_map('str_pad', preg_replace('/:.*/s', '', preg_grep('/^[a-z-]+:.*## /', file('Makefile'))), array_fill(0, count(preg_grep('/^[a-z-]+:.*## /', file('Makefile'))), 15)), preg_replace('/^.*## |\s+\z/s', '', preg_grep('/^[a-z-]+:.*## /', file('Makefile'))))))), PHP_EOL;"

dev: ## Lance le site en local (base de dev créée si absente)
	$(DEV) serve --host=$(HOST) --port=$(PORT)

db: ## Recrée la base de dev
	$(DEV) db

migrate: ## Applique les migrations sur la base du .env
	$(PHP) scripts/migrate.php

open: ## Ouvre http://HOST:PORT dans le navigateur
	$(OPEN) http://$(HOST):$(PORT)/

info: ## Vérifie PHP et les extensions nécessaires
	$(DEV) info

lint: ## Vérifie la syntaxe des fichiers PHP
	$(DEV) lint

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
