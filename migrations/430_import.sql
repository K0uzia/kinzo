-- SPDX-License-Identifier: GPL-3.0-or-later
-- Import de l'historique (F16) : exports de TV Time et de Letterboxd, envoyés par le membre depuis Réglages.
-- Le fichier reçu n'est jamais gardé : il est lu en mémoire à l'envoi, seules les lignes utiles sont rangées ici.
-- imports : un envoi. etat : en_cours (titres à rapprocher ou lignes à appliquer), termine, arrete (par le membre ou
--   après config import.abandon_jours sans activité). verrou_le : lot en train d'être traité (une requête ou la tâche
--   planifiée), pris par une écriture conditionnelle, repris après config import.verrou_secondes.
--   nb_deja : lignes de l'envoi déjà importées par un envoi précédent (écartées dès la lecture).
--   Supprimés config import.conservation_jours après la fin (cascade sur titres et lignes).
-- import_titres : une œuvre du fichier (film ou série), rapprochée une seule fois de TMDB pour toutes ses lignes.
--   ext_source et ext_id : identifiant fourni par l'export (tvdb, imdb, tmdb), sinon recherche titre + année.
--   etat : a_chercher, trouve, a_verifier (plusieurs candidats, le membre choisit), introuvable, ecarte (aucun candidat
--   retenu par le membre). candidats : JSON [{id, titre, annee}] lus chez TMDB, supprimés avec l'import (bien avant
--   les 6 mois des conditions de TMDB).
-- import_lignes : un visionnage, un titre à voir ou une note, dans l'ordre d'application (rang). etat : attente,
--   importe, deja (déjà dans le suivi ou déjà importé), non_importe (raison écrite pour le membre).
-- import_faits : empreinte SHA-256 de chaque ligne déjà traitée, gardée avec le compte (cascade) : un nouvel envoi du
--   même fichier, ou d'un export plus récent qui le contient, ne double rien.
-- import_cache : réponses de TMDB aux rapprochements (clé : SHA-256 de la demande), gardées config import.conservation_jours.
-- Dates écrites par PHP (now()).

CREATE TABLE imports (
  id {{pk}},
  membre_id INT NOT NULL,
  source VARCHAR(12) NOT NULL,
  fichiers VARCHAR(300) NOT NULL,
  etat VARCHAR(10) NOT NULL,
  nb_lignes INT NOT NULL,
  nb_titres INT NOT NULL,
  nb_deja INT NOT NULL DEFAULT 0,
  verrou_le DATETIME NULL,
  cree_le DATETIME NOT NULL,
  maj_le DATETIME NOT NULL,
  fini_le DATETIME NULL,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (source IN ('letterboxd', 'tvtime')),
  CHECK (etat IN ('en_cours', 'termine', 'arrete'))
){{engine}};

CREATE TABLE import_titres (
  id {{pk}},
  import_id INT NOT NULL,
  media VARCHAR(10) NOT NULL,
  titre VARCHAR(300) NOT NULL,
  annee INT NULL,
  ext_source VARCHAR(10) NULL,
  ext_id VARCHAR(40) NULL,
  etat VARCHAR(12) NOT NULL,
  tmdb_id INT NULL,
  candidats TEXT NULL,
  FOREIGN KEY (import_id) REFERENCES imports (id) ON DELETE CASCADE,
  CHECK (media IN ('film', 'serie')),
  CHECK (etat IN ('a_chercher', 'trouve', 'a_verifier', 'introuvable', 'ecarte'))
){{engine}};

CREATE TABLE import_lignes (
  id {{pk}},
  import_id INT NOT NULL,
  titre_id INT NOT NULL,
  rang INT NOT NULL,
  sorte VARCHAR(10) NOT NULL,
  saison INT NULL,
  episode INT NULL,
  vu_le VARCHAR(10) NULL,
  note INT NULL,
  revu INT NOT NULL DEFAULT 0,
  empreinte VARCHAR(64) NOT NULL,
  etat VARCHAR(12) NOT NULL,
  raison VARCHAR(160) NULL,
  FOREIGN KEY (import_id) REFERENCES imports (id) ON DELETE CASCADE,
  FOREIGN KEY (titre_id) REFERENCES import_titres (id) ON DELETE CASCADE,
  CHECK (sorte IN ('vu', 'a_voir', 'note')),
  CHECK (etat IN ('attente', 'importe', 'deja', 'non_importe')),
  CHECK (note IS NULL OR note BETWEEN 1 AND 10)
){{engine}};

CREATE TABLE import_faits (
  membre_id INT NOT NULL,
  empreinte VARCHAR(64) NOT NULL,
  fait_le DATETIME NOT NULL,
  PRIMARY KEY (membre_id, empreinte),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};

CREATE TABLE import_cache (
  cle VARCHAR(64) NOT NULL PRIMARY KEY,
  reponse TEXT NOT NULL,
  cree_le DATETIME NOT NULL
){{engine}};

CREATE INDEX idx_imports_membre ON imports (membre_id, etat, cree_le);
CREATE INDEX idx_imports_etat ON imports (etat, maj_le);
CREATE INDEX idx_import_titres_etat ON import_titres (import_id, etat);
CREATE INDEX idx_import_lignes_ordre ON import_lignes (import_id, etat, titre_id, rang);
CREATE INDEX idx_import_lignes_titre ON import_lignes (titre_id);
CREATE INDEX idx_import_cache_date ON import_cache (cree_le);
