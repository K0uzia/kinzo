-- SPDX-License-Identifier: GPL-3.0-or-later
-- Espace membre (modules/espace-membre) : comptes des visiteurs publics, distincts des comptes du back-office (admins).
-- Jetons des liens envoyés par e-mail (confirmation, nouveau mot de passe, nouvelle adresse) : seule leur empreinte
-- SHA-256 est gardée, un seul usage par écriture conditionnelle, purge par scripts/cron.php.
-- Kinzo : le pseudo (unique, minuscules) remplace prénom, nom et téléphone ; age_confirme_le garde la date de la case
-- « J'ai 15 ans ou plus » cochée à l'inscription.
-- Jetons {{pk}} et {{engine}} du socle : même fichier pour SQLite et MySQL. Dates écrites par PHP (now()).

CREATE TABLE membres (
  id {{pk}},
  email VARCHAR(190) NOT NULL UNIQUE,
  pseudo VARCHAR(20) NOT NULL UNIQUE,
  age_confirme_le DATETIME NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  confirme_le DATETIME NULL,
  echecs INT NOT NULL DEFAULT 0,
  bloque_jusqua DATETIME NULL,
  cree_le DATETIME NOT NULL,
  maj_le DATETIME NULL,
  derniere_connexion DATETIME NULL
){{engine}};

CREATE TABLE membre_jetons (
  id {{pk}},
  membre_id INT NOT NULL,
  type VARCHAR(20) NOT NULL,
  jeton_hash VARCHAR(64) NOT NULL UNIQUE,
  donnee VARCHAR(190) NULL,
  expire_le DATETIME NOT NULL,
  utilise_le DATETIME NULL,
  cree_le DATETIME NOT NULL,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (type IN ('confirmation', 'reinitialisation', 'adresse'))
){{engine}};

CREATE INDEX idx_membres_confirme ON membres (confirme_le, cree_le);
CREATE INDEX idx_membre_jetons ON membre_jetons (membre_id, type, cree_le);
