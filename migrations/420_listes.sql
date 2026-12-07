-- SPDX-License-Identifier: GPL-3.0-or-later
-- Listes par genre (F14). La définition de chaque liste (nom, phrase, type, genres, taille, votes minimum) vit dans
-- config/listes.php, jamais en base ; ses titres viennent de la découverte de TMDB (/discover), jamais saisis à la main.
-- listes_titres : titres d'une liste dans leur ordre, en lignes du cache oeuvres. Une œuvre purgée à 6 mois sort de la
--   liste (cascade) ; la liste entière est relue chez TMDB après listes.relire_jours et purgée par App\Listes\Listes::purger
--   si sa dernière lecture réussie a plus de tmdb.conservation_jours (TMDB API Terms §1.C).
-- listes_lectures : dernier essai et dernière lecture réussie par liste, pour ne pas rappeler TMDB à chaque visite.
-- Rien ici ne dit qui a vu quoi : la progression d'un membre est calculée à la lecture depuis ses suivis.

CREATE TABLE listes_titres (
  liste VARCHAR(60) NOT NULL,
  rang INT NOT NULL,
  oeuvre_id INT NOT NULL,
  PRIMARY KEY (liste, rang),
  FOREIGN KEY (oeuvre_id) REFERENCES oeuvres (id) ON DELETE CASCADE
){{engine}};

CREATE TABLE listes_lectures (
  liste VARCHAR(60) NOT NULL PRIMARY KEY,
  essaye_le DATETIME NOT NULL,
  reussi_le DATETIME NULL
){{engine}};

CREATE INDEX idx_listes_titres_oeuvre ON listes_titres (oeuvre_id);
