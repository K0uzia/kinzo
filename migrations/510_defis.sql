-- SPDX-License-Identifier: GPL-3.0-or-later
-- Défis (F24) et badges (F18), V3 (décision du 2026-12-07).
-- Défis de Kinzo : calendrier réglé dans config/defis.php (un défi par mois, chaque année), jamais en base ; seules les
--   participations les citent par leur adresse (kinzo : slug de l'année, « octobre-horreur-2027 »).
-- defis : défis créés par les membres. slug : adresse /defis/<slug>/, fixée à la création, unique (nom puis un suffixe
--   tiré au hasard de 5 caractères : jamais la forme « …-AAAA » d'un défi de Kinzo). debut et fin : jours AAAA-MM-JJ,
--   fin comprise, heure de Paris. mesure : titres (films vus, séries ou anime avancés d'au moins un épisode), episodes,
--   heures. Règle : type (film, serie, anime ; NULL : tous), genre (clé de config tmdb.genres_filtre), source (genre :
--   type et genre seuls ; incontournable : titres d'une liste de config/listes.php ; liste : titres d'une liste perso).
--   liste_id : NULL si la liste a été supprimée (le défi reste, plus rien ne compte). Visibilité, profil et masquage
--   comme les listes perso (migration 490). Favoris, votes et signalements : sorte « defi », objet_id = defis.id.
-- defis_participations : un membre a rejoint un défi, de Kinzo (kinzo) ou d'un membre (defi_id), jamais les deux.
-- badges : paliers de 25, 50 et 100 % atteints sur un défi rejoint, un Incontournable ou une liste perso. Gardés quand la
--   liste change ou que le défi disparaît ; nom : nom de l'objet à l'obtention. sorte : defi_kinzo (cle = slug),
--   defi (cle = defis.id), incontournable (cle = slug), liste (cle = listes_perso.id).
-- Rien ici ne dit ce qui a été vu : la progression se calcule à la lecture depuis les visionnages datés du membre.
-- Tout ce qui appartient à un compte part avec lui (cascade). Dates écrites par PHP (now()).

CREATE TABLE defis (
  id {{pk}},
  membre_id INT NOT NULL,
  slug VARCHAR(70) NOT NULL UNIQUE,
  nom VARCHAR(80) NOT NULL,
  description VARCHAR(300) NULL,
  debut VARCHAR(10) NOT NULL,
  fin VARCHAR(10) NOT NULL,
  mesure VARCHAR(10) NOT NULL DEFAULT 'titres',
  objectif INT NOT NULL,
  type VARCHAR(10) NULL,
  genre VARCHAR(30) NULL,
  source VARCHAR(15) NOT NULL DEFAULT 'genre',
  incontournable VARCHAR(60) NULL,
  liste_id INT NULL,
  visibilite VARCHAR(10) NOT NULL DEFAULT 'prive',
  sur_profil INT NOT NULL DEFAULT 1,
  masque_le DATETIME NULL,
  masque_raison VARCHAR(500) NULL,
  cree_le DATETIME NOT NULL,
  maj_le DATETIME NOT NULL,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  FOREIGN KEY (liste_id) REFERENCES listes_perso (id) ON DELETE SET NULL,
  CHECK (mesure IN ('titres', 'episodes', 'heures')),
  CHECK (objectif BETWEEN 1 AND 1000),
  CHECK (type IS NULL OR type IN ('film', 'serie', 'anime')),
  CHECK (source IN ('genre', 'incontournable', 'liste')),
  CHECK (source = 'incontournable' OR incontournable IS NULL),
  CHECK (source = 'liste' OR liste_id IS NULL),
  CHECK (fin >= debut),
  CHECK (visibilite IN ('prive', 'amis', 'public')),
  CHECK (sur_profil IN (0, 1)),
  CHECK ((masque_le IS NULL) = (masque_raison IS NULL))
){{engine}};
-- @separateur

CREATE TABLE defis_participations (
  id {{pk}},
  membre_id INT NOT NULL,
  defi_id INT NULL,
  kinzo VARCHAR(70) NULL,
  rejoint_le DATETIME NOT NULL,
  UNIQUE (membre_id, defi_id),
  UNIQUE (membre_id, kinzo),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  FOREIGN KEY (defi_id) REFERENCES defis (id) ON DELETE CASCADE,
  CHECK ((defi_id IS NULL) <> (kinzo IS NULL))
){{engine}};
-- @separateur

CREATE TABLE badges (
  membre_id INT NOT NULL,
  sorte VARCHAR(15) NOT NULL,
  cle VARCHAR(70) NOT NULL,
  palier INT NOT NULL,
  nom VARCHAR(120) NOT NULL,
  obtenu_le DATETIME NOT NULL,
  PRIMARY KEY (membre_id, sorte, cle, palier),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (sorte IN ('defi_kinzo', 'defi', 'incontournable', 'liste')),
  CHECK (palier IN (25, 50, 100))
){{engine}};
-- @separateur

CREATE INDEX idx_defis_membre ON defis (membre_id, maj_le);
-- @separateur
CREATE INDEX idx_defis_public ON defis (visibilite, masque_le, fin);
-- @separateur
CREATE INDEX idx_defis_liste ON defis (liste_id);
-- @separateur
CREATE INDEX idx_defis_participations_kinzo ON defis_participations (kinzo);
-- @separateur
CREATE INDEX idx_defis_participations_defi ON defis_participations (defi_id);
-- @separateur
CREATE INDEX idx_badges_membre ON badges (membre_id, obtenu_le);
