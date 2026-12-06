-- SPDX-License-Identifier: GPL-3.0-or-later
-- Tendances de la semaine chez TMDB (films, séries), montrées sur l'accueil public : rang et œuvre en cache.
-- Relues une fois par jour au plus (App\Oeuvres\Catalogue::tendances). Une œuvre purgée à 6 mois sort de la liste
-- (cascade). tendances_lectures : dernier essai et dernière lecture réussie, pour ne pas rappeler TMDB à chaque visite.

CREATE TABLE tendances (
  media VARCHAR(10) NOT NULL,
  rang INT NOT NULL,
  oeuvre_id INT NOT NULL,
  PRIMARY KEY (media, rang),
  FOREIGN KEY (oeuvre_id) REFERENCES oeuvres (id) ON DELETE CASCADE,
  CHECK (media IN ('film', 'serie'))
){{engine}};

CREATE TABLE tendances_lectures (
  media VARCHAR(10) NOT NULL PRIMARY KEY,
  essaye_le DATETIME NOT NULL,
  reussi_le DATETIME NULL,
  CHECK (media IN ('film', 'serie'))
){{engine}};
