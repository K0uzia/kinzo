-- SPDX-License-Identifier: GPL-3.0-or-later
-- Qui voit le récap annuel (F19 ; décision du 2026-12-09) : moi (le membre seul, au départ), amis (ses amis), membres
-- (tout membre connecté). Indépendant de la visibilité du profil. Liste en double de App\Recap\Recap::VISIBILITES : la
-- contrainte CHECK est le dernier rempart, la liste blanche est vérifiée d'abord en PHP. Comptes existants : moi seul.

ALTER TABLE membres ADD COLUMN recap_visibilite VARCHAR(10) NOT NULL DEFAULT 'moi'
  CHECK (recap_visibilite IN ('moi', 'amis', 'membres'));
