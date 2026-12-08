-- SPDX-License-Identifier: GPL-3.0-or-later
-- Avis publics sur les fiches (décision du 2026-12-08, « Commentaires publics sur les fiches ») : à l'écriture d'un
-- avis, son auteur choisit « Mes amis » ou « Public ».
-- avis.visibilite : amis (ses amis seulement, comme avant ; rien d'autre si son profil est privé) ou public (tout
--   visiteur de la fiche, compte ou non, avec son pseudo et sa note de la cible). Les avis déjà écrits restent entre
--   amis (valeur par défaut) ; le formulaire propose aussi « Mes amis » d'abord (RGPD art. 25, 2 : rien d'ouvert à tous
--   sans un geste de la personne). Réponses : entre amis, sur tout avis ; « j'aime » d'un avis public : tout membre
--   connecté, sauf blocage avec l'auteur (App\Avis\Publics).
-- avis.masque_le et avis.masque_raison : posés par la modération (App\Communaute\Moderation) sur un avis public
--   signalé ; masqué, l'avis n'est plus lu que de son auteur (qui lit la raison) et de l'administrateur, comme une
--   liste masquée (migration 490). Remis à NULL ensemble par « Rétablir ».
-- signalements : la sorte « avis » (objet_id = avis.id) s'ajoute à la liste blanche. SQLite ne change pas une
--   contrainte CHECK : la table est refaite à l'identique, lignes et index compris (pour MySQL, un ALTER TABLE ...
--   DROP CHECK puis ADD CHECK suffirait). Aucune table ni aucun déclencheur ne pointe vers signalements.
-- Dates écrites par PHP (now()).

ALTER TABLE avis ADD COLUMN visibilite VARCHAR(10) NOT NULL DEFAULT 'amis' CHECK (visibilite IN ('amis', 'public'));
-- @separateur
ALTER TABLE avis ADD COLUMN masque_le DATETIME NULL;
-- @separateur
ALTER TABLE avis ADD COLUMN masque_raison VARCHAR(500) NULL;
-- @separateur
CREATE INDEX idx_avis_publics ON avis (media, tmdb_id, saison, visibilite, ecrit_le);
-- @separateur

CREATE TABLE signalements_530 (
  id {{pk}},
  membre_id INT NOT NULL,
  sorte VARCHAR(10) NOT NULL,
  objet_id INT NOT NULL,
  auteur_id INT NOT NULL,
  motif VARCHAR(20) NOT NULL,
  precision_texte VARCHAR(300) NULL,
  etat VARCHAR(10) NOT NULL DEFAULT 'ouvert',
  cree_le DATETIME NOT NULL,
  traite_le DATETIME NULL,
  UNIQUE (membre_id, sorte, objet_id),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  FOREIGN KEY (auteur_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (sorte IN ('liste', 'defi', 'avis')),
  CHECK (motif IN ('illegal', 'haine', 'choquant', 'spam', 'personnel', 'autre')),
  CHECK (etat IN ('ouvert', 'masque', 'garde')),
  CHECK ((etat = 'ouvert') = (traite_le IS NULL)),
  CHECK (membre_id <> auteur_id)
){{engine}};
-- @separateur
INSERT INTO signalements_530 (id, membre_id, sorte, objet_id, auteur_id, motif, precision_texte, etat, cree_le, traite_le)
  SELECT id, membre_id, sorte, objet_id, auteur_id, motif, precision_texte, etat, cree_le, traite_le FROM signalements;
-- @separateur
DROP TABLE signalements;
-- @separateur
ALTER TABLE signalements_530 RENAME TO signalements;
-- @separateur
CREATE INDEX idx_signalements_objet ON signalements (sorte, objet_id, etat);
-- @separateur
CREATE INDEX idx_signalements_membre ON signalements (membre_id, cree_le);
-- @separateur
CREATE INDEX idx_signalements_auteur ON signalements (auteur_id);
