-- SPDX-License-Identifier: GPL-3.0-or-later
-- Notes, avis et top 10 entre amis, V1 (F37 à F40). Une œuvre est désignée par (media, tmdb_id), comme le suivi : le
-- cache de TMDB est relu et purgé à 6 mois, l'avis d'un membre doit lui survivre.
-- avis : une ligne par membre et par cible. saison = 0 : le titre entier (film, série, anime) ; saison >= 1 : cette
--   saison d'une série ou d'un anime (les épisodes spéciaux, saison 0 chez TMDB, ne se notent pas à part).
--   note : note d'une saison seulement, en demi-points (1 = 0,5 ; 10 = 5) ; la note du titre reste suivis.note (F8),
--   une seule source. texte : avis court (500 caractères au plus, App\Avis\Avis::TEXTE_MAX), NULL sans avis ;
--   spoiler : 1 si l'auteur a coché « contient des spoilers ». ecrit_le : date du texte (création ou dernière
--   modification). Une ligne sans note ni texte est supprimée.
-- avis_jaime : « j'aime » d'un membre sur un avis, un seul par membre (clé primaire).
-- avis_reponses : réponses d'une ligne (200 caractères au plus, App\Avis\Avis::REPONSE_MAX) ; supprimées par leur
--   auteur ou par l'auteur de l'avis. Supprimer le texte d'un avis supprime ses réactions.
-- tops : top 10 d'un membre (F37), une liste par genre (film, serie, anime, mixte), rangs 1 à 10 sans trou ; phrase
--   facultative (140 caractères au plus, App\Avis\Top::PHRASE_MAX). Réécrit en entier à chaque changement d'ordre.
-- Visibilité (App\Avis\Avis::peutLire, App\Social\Profils::peutVoir) et longueurs : contrôlées en PHP ; les contraintes
-- ci-dessous sont le dernier rempart. Tout part avec le compte (cascade). Dates écrites par PHP (now()).

CREATE TABLE avis (
  id {{pk}},
  membre_id INT NOT NULL,
  media VARCHAR(10) NOT NULL,
  tmdb_id INT NOT NULL,
  saison INT NOT NULL DEFAULT 0,
  note INT NULL,
  texte VARCHAR(500) NULL,
  spoiler INT NOT NULL DEFAULT 0,
  ecrit_le DATETIME NULL,
  cree_le DATETIME NOT NULL,
  UNIQUE (membre_id, media, tmdb_id, saison),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (media IN ('film', 'serie')),
  CHECK (saison >= 0),
  CHECK (media = 'serie' OR saison = 0),
  CHECK (note IS NULL OR (saison > 0 AND note BETWEEN 1 AND 10)),
  CHECK (spoiler IN (0, 1))
){{engine}};

CREATE TABLE avis_jaime (
  avis_id INT NOT NULL,
  membre_id INT NOT NULL,
  cree_le DATETIME NOT NULL,
  PRIMARY KEY (avis_id, membre_id),
  FOREIGN KEY (avis_id) REFERENCES avis (id) ON DELETE CASCADE,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};

CREATE TABLE avis_reponses (
  id {{pk}},
  avis_id INT NOT NULL,
  membre_id INT NOT NULL,
  texte VARCHAR(200) NOT NULL,
  cree_le DATETIME NOT NULL,
  FOREIGN KEY (avis_id) REFERENCES avis (id) ON DELETE CASCADE,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};

CREATE TABLE tops (
  membre_id INT NOT NULL,
  liste VARCHAR(10) NOT NULL,
  rang INT NOT NULL,
  media VARCHAR(10) NOT NULL,
  tmdb_id INT NOT NULL,
  phrase VARCHAR(140) NULL,
  cree_le DATETIME NOT NULL,
  PRIMARY KEY (membre_id, liste, rang),
  UNIQUE (membre_id, liste, media, tmdb_id),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (liste IN ('film', 'serie', 'anime', 'mixte')),
  CHECK (rang BETWEEN 1 AND 10),
  CHECK (media IN ('film', 'serie'))
){{engine}};

CREATE INDEX idx_avis_oeuvre ON avis (media, tmdb_id, saison);
CREATE INDEX idx_avis_ecrit ON avis (membre_id, ecrit_le);
CREATE INDEX idx_avis_jaime_membre ON avis_jaime (membre_id);
CREATE INDEX idx_avis_reponses_avis ON avis_reponses (avis_id, cree_le);
CREATE INDEX idx_avis_reponses_membre ON avis_reponses (membre_id);
