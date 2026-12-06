-- SPDX-License-Identifier: GPL-3.0-or-later
-- Accueil « Pour toi » et notes des fiches (proposition du 2026-12-05).
-- oeuvres.note_tmdb : moyenne des votes de TMDB (vote_average) en dixièmes (78 = 7,8 sur 10) ; votes_tmdb : nombre de
--   votes (vote_count). Contenu de TMDB : relu et purgé avec la fiche (6 mois au plus).
-- recommandations : titres que TMDB recommande pour une œuvre source (GET /movie|tv/{id}/recommendations), dans leur
--   ordre, en lignes légères du cache oeuvres. recommandations_lectures : dernier essai et dernière lecture réussie par
--   œuvre source, relue au plus une fois par jour (config tmdb.recommandations_heures). Tout part avec les œuvres
--   (cascade) et la tâche planifiée purge les lectures plus vieilles que tmdb.conservation_jours.
-- Rien ici ne dit qui regarde quoi : la liste « Pour toi » d'un membre est calculée à la lecture, jamais rangée.
ALTER TABLE oeuvres ADD COLUMN note_tmdb INT NULL;
ALTER TABLE oeuvres ADD COLUMN votes_tmdb INT NULL;

CREATE TABLE recommandations (
  source_id INT NOT NULL,
  rang INT NOT NULL,
  oeuvre_id INT NOT NULL,
  PRIMARY KEY (source_id, rang),
  FOREIGN KEY (source_id) REFERENCES oeuvres (id) ON DELETE CASCADE,
  FOREIGN KEY (oeuvre_id) REFERENCES oeuvres (id) ON DELETE CASCADE
){{engine}};

CREATE TABLE recommandations_lectures (
  source_id INT NOT NULL PRIMARY KEY,
  essaye_le DATETIME NOT NULL,
  reussi_le DATETIME NULL,
  FOREIGN KEY (source_id) REFERENCES oeuvres (id) ON DELETE CASCADE
){{engine}};

CREATE INDEX idx_recommandations_oeuvre ON recommandations (oeuvre_id);
CREATE INDEX idx_suivis_note ON suivis (media, tmdb_id, note);
