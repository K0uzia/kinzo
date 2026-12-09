-- SPDX-License-Identifier: GPL-3.0-or-later
-- Résumés des épisodes en anglais faute de français (décision du 2026-12-09) : quand TMDB n'a aucun résumé en français
-- pour une saison, la saison est relue en anglais et episodes.resume_langue garde « en » pour chaque résumé repris
-- (affiché avec lang="en" et « (en anglais) ») ; NULL : résumé en français, ou aucun résumé.
-- Saisons déjà en base sans aucun résumé d'épisode : datées du 2026-12-01 (au lieu d'une lecture plus récente) pour être
-- relues chez TMDB à la visite suivante (plus de 7 jours, tmdb.rafraichir_jours) ; date fixe, la même en SQLite et en
-- MySQL, loin de la purge des 180 jours. TMDB muet : la saison reste servie depuis la base.

ALTER TABLE episodes ADD COLUMN resume_langue VARCHAR(8) NULL;
UPDATE saisons SET episodes_le = '2026-12-01 00:00:00'
WHERE episodes_le > '2026-12-01 00:00:00'
  AND EXISTS (SELECT 1 FROM episodes e WHERE e.saison_id = saisons.id)
  AND NOT EXISTS (SELECT 1 FROM episodes e WHERE e.saison_id = saisons.id AND e.resume IS NOT NULL);
