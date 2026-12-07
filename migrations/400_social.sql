-- SPDX-License-Identifier: GPL-3.0-or-later
-- Social, V1 (F11, F23, blocage de F40) : amitiés, membres bloqués, « Vu avec… ».
-- amities : une ligne par paire de membres, quel que soit le sens (membre_a < membre_b, unicité de la paire) ;
--   demandeur_id : celui qui a envoyé la demande ; etat : attente, acceptee ou refusee. Une demande refusée reste
--   rangée (maj_le) : son auteur ne le sait pas, une nouvelle demande de sa part est ignorée pendant 30 jours
--   (App\Social\Amis::DELAI_REFUS_JOURS). Retirer un ami supprime la ligne.
-- blocages : membre_id a bloqué bloque_id. La paire n'a plus aucune ligne dans amities ni vu_avec, le membre bloqué
--   ne voit plus le profil et ses demandes sont ignorées sans qu'il le sache.
-- vu_avec : le membre a regardé ce titre avec cet ami (F23), au niveau du titre (media, tmdb_id), comme le suivi. Seuls
--   des amis ; effacé dans les deux sens quand l'amitié prend fin ou qu'un blocage est posé.
-- Tout part avec le compte (cascade). Dates écrites par PHP (now()).

CREATE TABLE amities (
  id {{pk}},
  membre_a INT NOT NULL,
  membre_b INT NOT NULL,
  demandeur_id INT NOT NULL,
  etat VARCHAR(10) NOT NULL,
  cree_le DATETIME NOT NULL,
  maj_le DATETIME NOT NULL,
  UNIQUE (membre_a, membre_b),
  FOREIGN KEY (membre_a) REFERENCES membres (id) ON DELETE CASCADE,
  FOREIGN KEY (membre_b) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (membre_a < membre_b),
  CHECK (demandeur_id = membre_a OR demandeur_id = membre_b),
  CHECK (etat IN ('attente', 'acceptee', 'refusee'))
){{engine}};

CREATE TABLE blocages (
  membre_id INT NOT NULL,
  bloque_id INT NOT NULL,
  cree_le DATETIME NOT NULL,
  PRIMARY KEY (membre_id, bloque_id),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  FOREIGN KEY (bloque_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (membre_id <> bloque_id)
){{engine}};

CREATE TABLE vu_avec (
  id {{pk}},
  membre_id INT NOT NULL,
  media VARCHAR(10) NOT NULL,
  tmdb_id INT NOT NULL,
  ami_id INT NOT NULL,
  cree_le DATETIME NOT NULL,
  UNIQUE (membre_id, media, tmdb_id, ami_id),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  FOREIGN KEY (ami_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (media IN ('film', 'serie')),
  CHECK (membre_id <> ami_id)
){{engine}};

CREATE INDEX idx_amities_b ON amities (membre_b, etat);
CREATE INDEX idx_amities_a ON amities (membre_a, etat);
CREATE INDEX idx_blocages_bloque ON blocages (bloque_id);
CREATE INDEX idx_vu_avec_ami ON vu_avec (ami_id);
