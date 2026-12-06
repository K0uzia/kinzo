-- SPDX-License-Identifier: GPL-3.0-or-later
-- Ma liste, stats, note et bienvenue (F8, F9, F10, F21, F33).
-- suivis.note : note privée sur 5 avec demi-points (décision du 2026-12-03), rangée en demi-points (1 = 0,5 ; 10 = 5),
--   NULL sans note. suivis.ajoute_le : entrée du titre dans la liste (tri « Ajouté récemment »).
-- visionnages.duree retirée : la durée vient de TMDB, elle n'est plus copiée dans l'historique du membre (règle du projet :
--   contenu de TMDB gardé 6 mois au plus). Elle se recalcule à la lecture depuis le cache des fiches, rafraîchi par la
--   tâche planifiée (App\Suivi\Durees) ; le visionnage lui-même (titre, épisode, passage, date) reste.
-- oeuvres.fonds : images de fond sans texte proposées par TMDB pour un film (JSON), en attente du choix de la plus
--   lisible à la première copie de l'image (App\Oeuvres\Affiches::choisirFond) ; « [] » une fois le choix fait, NULL
--   s'il n'y a rien à choisir.
-- connus : titres les plus connus chez TMDB (les plus notés), proposés par Bienvenue (F21). Même fonctionnement que
--   tendances : lignes légères des oeuvres, purgées avec elles (cascade).

ALTER TABLE suivis ADD COLUMN note INT NULL CHECK (note BETWEEN 1 AND 10);

ALTER TABLE suivis ADD COLUMN ajoute_le DATETIME NULL;

UPDATE suivis SET ajoute_le = COALESCE((SELECT MIN(v.vu_le) FROM visionnages v WHERE v.membre_id = suivis.membre_id AND v.media = suivis.media AND v.tmdb_id = suivis.tmdb_id), maj_le);

ALTER TABLE visionnages DROP COLUMN duree;

ALTER TABLE oeuvres ADD COLUMN fonds TEXT NULL;

CREATE TABLE connus (
  media VARCHAR(10) NOT NULL,
  rang INT NOT NULL,
  oeuvre_id INT NOT NULL,
  PRIMARY KEY (media, rang),
  FOREIGN KEY (oeuvre_id) REFERENCES oeuvres (id) ON DELETE CASCADE,
  CHECK (media IN ('film', 'serie'))
){{engine}};

CREATE TABLE connus_lectures (
  media VARCHAR(10) NOT NULL PRIMARY KEY,
  essaye_le DATETIME NOT NULL,
  reussi_le DATETIME NULL,
  CHECK (media IN ('film', 'serie'))
){{engine}};

CREATE INDEX idx_suivis_ajout ON suivis (membre_id, ajoute_le);
