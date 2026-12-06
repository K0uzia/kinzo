-- SPDX-License-Identifier: GPL-3.0-or-later
-- Fiches plus riches (F5, proposition du 2026-12-05) et recherche avec filtres. Tout ici vient de TMDB : relu avec la
-- fiche, purgé à 6 mois au plus (tmdb.conservation_jours, TMDB API Terms §1.C), tout supprimé si la licence prend fin.
-- oeuvres.details : JSON des informations de la fiche entière (distribution, équipe, sociétés, chaînes, budget, recettes,
--   mots-clés, saga, classification française, bande-annonce YouTube), réécrit à chaque relecture de la fiche.
-- personnes : nom et photo (profile_path, colonne « affiche » pour les formats portrait) des personnes de la distribution
--   affichées avec leur photo ; recupere_le mis à jour à chaque fiche relue qui les cite, purgées au-delà de 6 mois.
-- images_oeuvres : fonds et affiches supplémentaires d'une fiche (une image par ligne : affiche ou fond).
-- oeuvres_liees : titres similaires et autres films de la saga, dans leur ordre, en lignes légères du cache oeuvres.
-- recherches : réponses de TMDB à une recherche ou une découverte (identifiants des œuvres, pages), gardées
--   tmdb.recherche_minutes ; aucune donnée de qui a cherché (ni compte, ni adresse IP).
ALTER TABLE oeuvres ADD COLUMN details TEXT NULL;

CREATE TABLE personnes (
  id {{pk}},
  tmdb_id INT NOT NULL,
  nom VARCHAR(120) NOT NULL,
  affiche VARCHAR(100) NULL,
  recupere_le DATETIME NOT NULL,
  UNIQUE (tmdb_id)
){{engine}};

CREATE TABLE images_oeuvres (
  id {{pk}},
  oeuvre_id INT NOT NULL,
  rang INT NOT NULL,
  affiche VARCHAR(100) NULL,
  fond VARCHAR(100) NULL,
  UNIQUE (oeuvre_id, rang),
  FOREIGN KEY (oeuvre_id) REFERENCES oeuvres (id) ON DELETE CASCADE
){{engine}};

CREATE TABLE oeuvres_liees (
  source_id INT NOT NULL,
  sorte VARCHAR(10) NOT NULL,
  rang INT NOT NULL,
  oeuvre_id INT NOT NULL,
  PRIMARY KEY (source_id, sorte, rang),
  FOREIGN KEY (source_id) REFERENCES oeuvres (id) ON DELETE CASCADE,
  FOREIGN KEY (oeuvre_id) REFERENCES oeuvres (id) ON DELETE CASCADE,
  CHECK (sorte IN ('similaire', 'saga'))
){{engine}};

CREATE TABLE recherches (
  cle VARCHAR(64) NOT NULL PRIMARY KEY,
  reponse TEXT NOT NULL,
  cree_le DATETIME NOT NULL
){{engine}};

CREATE INDEX idx_personnes_recupere ON personnes (recupere_le);
CREATE INDEX idx_oeuvres_liees_oeuvre ON oeuvres_liees (oeuvre_id);
CREATE INDEX idx_recherches_cree ON recherches (cree_le);
