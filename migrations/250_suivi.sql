-- SPDX-License-Identifier: GPL-3.0-or-later
-- Suivi des œuvres par membre (F6 à F8, F27, F29) : statut, passages, visionnages, actions annulables.
-- Une œuvre est désignée par (media, tmdb_id), jamais par l'identifiant de la table oeuvres : le cache de TMDB est
-- relu, purgé à 6 mois et ses épisodes réécrits, l'historique du membre doit survivre à tout cela.
-- suivis : une ligne par membre et par œuvre. passage : passage en cours d'une série (1, 2, 3…) ;
--   fois : passages terminés (« Vu 3× ») ; pour un film, fois = nombre de visionnages.
-- visionnages : une ligne par épisode ou film vu, jamais réécrite ; chaque passage s'ajoute (revisionnages).
--   duree : minutes comptées pour ce visionnage (durée connue, sinon la règle de durée manquante), pour les stats.
-- suivi_actions : une ligne par action d'écriture. cle : clé d'idempotence du formulaire (un double envoi ne fait
--   qu'un effet) ; avant : état de la ligne suivis avant l'action (JSON), pour « Annuler » ; seul le SHA-256 du jeton
--   d'annulation est gardé. Purgées après un jour par scripts/cron.php (les visionnages restent).
-- Tout part avec le compte (cascade). Dates écrites par PHP (now()).

CREATE TABLE suivis (
  id {{pk}},
  membre_id INT NOT NULL,
  media VARCHAR(10) NOT NULL,
  tmdb_id INT NOT NULL,
  statut VARCHAR(10) NOT NULL,
  passage INT NOT NULL DEFAULT 1,
  fois INT NOT NULL DEFAULT 0,
  maj_le DATETIME NOT NULL,
  UNIQUE (membre_id, media, tmdb_id),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (media IN ('film', 'serie')),
  CHECK (statut IN ('a_voir', 'en_cours', 'vu', 'pause', 'abandon'))
){{engine}};

CREATE TABLE suivi_actions (
  id {{pk}},
  membre_id INT NOT NULL,
  cle VARCHAR(32) NOT NULL,
  media VARCHAR(10) NOT NULL,
  tmdb_id INT NOT NULL,
  avant TEXT NULL,
  jeton_hash VARCHAR(64) NOT NULL UNIQUE,
  cree_le DATETIME NOT NULL,
  annule_le DATETIME NULL,
  UNIQUE (membre_id, cle),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};

CREATE TABLE visionnages (
  id {{pk}},
  membre_id INT NOT NULL,
  media VARCHAR(10) NOT NULL,
  tmdb_id INT NOT NULL,
  saison INT NULL,
  episode INT NULL,
  passage INT NOT NULL,
  duree INT NOT NULL,
  vu_le DATETIME NOT NULL,
  action_id INT NULL,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (media IN ('film', 'serie'))
){{engine}};

CREATE INDEX idx_suivis_statut ON suivis (membre_id, statut, maj_le);
CREATE INDEX idx_visionnages_oeuvre ON visionnages (membre_id, media, tmdb_id, passage);
CREATE INDEX idx_visionnages_action ON visionnages (action_id);
CREATE INDEX idx_visionnages_date ON visionnages (membre_id, vu_le);
CREATE INDEX idx_suivi_actions_oeuvre ON suivi_actions (membre_id, media, tmdb_id, cree_le);
