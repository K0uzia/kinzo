-- SPDX-License-Identifier: GPL-3.0-or-later
-- Préférences d'affichage du compte (demande de l'humain du 2026-12-08) : thème, taille du texte, contraste renforcé, liens
-- soulignés, espacement du texte, mouvement réduit, police plus lisible, suivies d'un appareil à l'autre.
-- membres.preferences : objet JSON écrit par App\Membre\Preferences (liste blanche relue à chaque lecture), NULL tant que
-- le membre n'a rien enregistré (ce navigateur garde alors ses propres choix). Supprimé avec le compte, dans l'export.

ALTER TABLE membres ADD COLUMN preferences TEXT NULL;
