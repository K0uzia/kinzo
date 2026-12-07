-- SPDX-License-Identifier: GPL-3.0-or-later
-- Import de l'historique MyAnimeList (F17, V2, décision du 2026-12-07) : troisième source de l'import (F16).
-- Un CHECK ne se modifie pas sous SQLite : imports, import_titres et import_lignes sont recréées sous un nouveau nom,
-- leurs lignes recopiées, les anciennes supprimées (enfants d'abord : la suppression n'emporte rien en cascade), puis
-- les nouvelles renommées (SQLite et MariaDB reportent le nouveau nom dans les clés étrangères des tables filles).
-- import_faits et import_cache ne changent pas.
--
-- imports.source : + mal.
-- import_titres : mal_type (TV, Movie, OVA, ONA, Special, Music…, tel que l'export l'écrit), nb_episodes (épisodes de
--   l'entrée selon MyAnimeList, 0 si inconnu), tmdb_saison (identifiant interne TMDB de la saison donné par la table
--   de correspondance, pas son numéro), debut et longueur (place de l'entrée dans la série TMDB : rang du premier
--   épisode, à partir de 0, parmi les épisodes des saisons 1 et suivantes mis bout à bout, et nombre d'épisodes ;
--   calculés par App\Import\Parties, NULL tant que rien n'est établi).
-- import_lignes.sorte : + en_cours, pause, abandon (statut de MyAnimeList repris sans épisode). partie : rang de
--   l'épisode dans l'entrée MyAnimeList (1, 2…), saison et episode écrits une fois la place de l'entrée établie.
--
-- anime_correspondances : extrait de la table AnimeAPI (https://github.com/nattadasu/animeApi, données sous ODbL 1.0
--   et DbCL 1.0), écrit par App\Import\AnimeApi (scripts/correspondances-anime.php, tâche planifiée) : seulement les
--   entrées MyAnimeList qui ont un identifiant TMDB ou TheTVDB. Réécrite en entier à chaque téléchargement réussi,
--   gardée telle quelle sinon. Aucune donnée d'un membre.
-- anime_correspondances_maj : une ligne (id = 1) : dernier téléchargement réussi, lignes gardées, dernier essai et
--   son échec éventuel (message court, sans adresse).

CREATE TABLE imports_v2 (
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
  CHECK (source IN ('letterboxd', 'tvtime', 'mal')),
  CHECK (etat IN ('en_cours', 'termine', 'arrete'))
){{engine}};

CREATE TABLE import_titres_v2 (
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
  mal_type VARCHAR(12) NULL,
  nb_episodes INT NULL,
  tmdb_saison INT NULL,
  debut INT NULL,
  longueur INT NULL,
  FOREIGN KEY (import_id) REFERENCES imports_v2 (id) ON DELETE CASCADE,
  CHECK (media IN ('film', 'serie')),
  CHECK (etat IN ('a_chercher', 'trouve', 'a_verifier', 'introuvable', 'ecarte'))
){{engine}};

CREATE TABLE import_lignes_v2 (
  id {{pk}},
  import_id INT NOT NULL,
  titre_id INT NOT NULL,
  rang INT NOT NULL,
  sorte VARCHAR(10) NOT NULL,
  saison INT NULL,
  episode INT NULL,
  partie INT NULL,
  vu_le VARCHAR(10) NULL,
  note INT NULL,
  revu INT NOT NULL DEFAULT 0,
  empreinte VARCHAR(64) NOT NULL,
  etat VARCHAR(12) NOT NULL,
  raison VARCHAR(160) NULL,
  FOREIGN KEY (import_id) REFERENCES imports_v2 (id) ON DELETE CASCADE,
  FOREIGN KEY (titre_id) REFERENCES import_titres_v2 (id) ON DELETE CASCADE,
  CHECK (sorte IN ('vu', 'a_voir', 'note', 'en_cours', 'pause', 'abandon')),
  CHECK (etat IN ('attente', 'importe', 'deja', 'non_importe')),
  CHECK (note IS NULL OR note BETWEEN 1 AND 10)
){{engine}};

INSERT INTO imports_v2 (id, membre_id, source, fichiers, etat, nb_lignes, nb_titres, nb_deja, verrou_le, cree_le, maj_le, fini_le)
  SELECT id, membre_id, source, fichiers, etat, nb_lignes, nb_titres, nb_deja, verrou_le, cree_le, maj_le, fini_le FROM imports;
INSERT INTO import_titres_v2 (id, import_id, media, titre, annee, ext_source, ext_id, etat, tmdb_id, candidats)
  SELECT id, import_id, media, titre, annee, ext_source, ext_id, etat, tmdb_id, candidats FROM import_titres;
INSERT INTO import_lignes_v2 (id, import_id, titre_id, rang, sorte, saison, episode, vu_le, note, revu, empreinte, etat, raison)
  SELECT id, import_id, titre_id, rang, sorte, saison, episode, vu_le, note, revu, empreinte, etat, raison FROM import_lignes;

DROP TABLE import_lignes;
DROP TABLE import_titres;
DROP TABLE imports;

ALTER TABLE imports_v2 RENAME TO imports;
ALTER TABLE import_titres_v2 RENAME TO import_titres;
ALTER TABLE import_lignes_v2 RENAME TO import_lignes;

CREATE INDEX idx_imports_membre ON imports (membre_id, etat, cree_le);
CREATE INDEX idx_imports_etat ON imports (etat, maj_le);
CREATE INDEX idx_import_titres_etat ON import_titres (import_id, etat);
CREATE INDEX idx_import_titres_tmdb ON import_titres (import_id, media, tmdb_id);
CREATE INDEX idx_import_lignes_ordre ON import_lignes (import_id, etat, titre_id, rang);
CREATE INDEX idx_import_lignes_titre ON import_lignes (titre_id);

CREATE TABLE anime_correspondances (
  mal_id INT NOT NULL PRIMARY KEY,
  tmdb_type VARCHAR(5) NULL,
  tmdb_id INT NULL,
  tmdb_saison INT NULL,
  tvdb_id INT NULL,
  CHECK (tmdb_type IS NULL OR tmdb_type IN ('tv', 'movie'))
){{engine}};

CREATE TABLE anime_correspondances_maj (
  id INT NOT NULL PRIMARY KEY,
  maj_le DATETIME NULL,
  lignes INT NOT NULL DEFAULT 0,
  essai_le DATETIME NULL,
  erreur VARCHAR(200) NULL,
  CHECK (id = 1)
){{engine}};
