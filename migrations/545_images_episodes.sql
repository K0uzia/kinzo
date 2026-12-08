-- SPDX-License-Identifier: GPL-3.0-or-later
-- Miniatures des épisodes (décision du 2026-12-08) : episodes.image garde le chemin still_path de TMDB (« /abc.jpg »),
-- NULL sans image. La copie convertie en WebP est faite à la demande par App\Oeuvres\Affiches (genre episode, rangée
-- sous l'identifiant de l'épisode) et suit la conservation de 6 mois de tout contenu de TMDB.
-- Épisodes déjà en base : leur saison est datée du 2026-11-30 (au lieu d'une lecture plus récente) pour être relue chez
-- TMDB à la visite suivante (plus de 7 jours, tmdb.rafraichir_jours) avec ses images ; date fixe, la même en SQLite et
-- en MySQL, loin de la purge des 180 jours. TMDB muet : la saison reste servie depuis la base.

ALTER TABLE episodes ADD COLUMN image VARCHAR(100) NULL;
UPDATE saisons SET episodes_le = '2026-11-30 00:00:00' WHERE episodes_le > '2026-11-30 00:00:00';
