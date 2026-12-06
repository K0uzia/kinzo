-- SPDX-License-Identifier: GPL-3.0-or-later
-- Cache des fiches venues de TMDB : œuvres (films, séries, anime), saisons, épisodes.
-- recupere_le : date de la dernière lecture chez TMDB. Rafraîchi à la visite après config tmdb.rafraichir_jours,
-- par la tâche planifiée avant tmdb.conservation_jours, supprimé au-delà (TMDB API Terms §1.C : 6 mois au plus).
-- media : point d'entrée TMDB (film = movie, serie = tv) ; type : ce que voit le membre (film, serie, anime).
-- complet = 0 : ligne posée par une recherche (titre, année, affiche) ; 1 : fiche entière lue.
-- Listes (genres, pays, realisation) en JSON texte. Dates écrites par PHP (now()).

CREATE TABLE oeuvres (
  id {{pk}},
  media VARCHAR(10) NOT NULL,
  tmdb_id INT NOT NULL,
  type VARCHAR(10) NOT NULL,
  titre VARCHAR(300) NOT NULL,
  titre_original VARCHAR(300) NULL,
  annee INT NULL,
  annee_fin INT NULL,
  date_sortie VARCHAR(10) NULL,
  resume TEXT NULL,
  duree INT NULL,
  genres TEXT NULL,
  affiche VARCHAR(100) NULL,
  fond VARCHAR(100) NULL,
  langue VARCHAR(10) NULL,
  pays TEXT NULL,
  realisation TEXT NULL,
  statut VARCHAR(40) NULL,
  nb_saisons INT NULL,
  nb_episodes INT NULL,
  complet INT NOT NULL DEFAULT 0,
  recupere_le DATETIME NOT NULL,
  UNIQUE (media, tmdb_id),
  CHECK (media IN ('film', 'serie')),
  CHECK (type IN ('film', 'serie', 'anime'))
){{engine}};

CREATE TABLE saisons (
  id {{pk}},
  oeuvre_id INT NOT NULL,
  numero INT NOT NULL,
  titre VARCHAR(300) NULL,
  resume TEXT NULL,
  affiche VARCHAR(100) NULL,
  date_diffusion VARCHAR(10) NULL,
  nb_episodes INT NULL,
  episodes_le DATETIME NULL,
  recupere_le DATETIME NOT NULL,
  UNIQUE (oeuvre_id, numero),
  FOREIGN KEY (oeuvre_id) REFERENCES oeuvres (id) ON DELETE CASCADE
){{engine}};

CREATE TABLE episodes (
  id {{pk}},
  saison_id INT NOT NULL,
  numero INT NOT NULL,
  titre VARCHAR(300) NULL,
  resume TEXT NULL,
  duree INT NULL,
  date_diffusion VARCHAR(10) NULL,
  UNIQUE (saison_id, numero),
  FOREIGN KEY (saison_id) REFERENCES saisons (id) ON DELETE CASCADE
){{engine}};

CREATE INDEX idx_oeuvres_recupere ON oeuvres (complet, recupere_le);
CREATE INDEX idx_saisons_episodes ON saisons (episodes_le);
