-- SPDX-License-Identifier: GPL-3.0-or-later
-- Lien secret du récap annuel (F19 ; décision du 2026-12-09) : le récap n'est visible que de son membre, qui peut le
-- partager par un lien. Une ligne par membre et par année au plus (clé primaire) : un nouveau lien remplace l'ancien,
-- qui ne marche plus ; couper le lien supprime la ligne. jeton_hash : SHA-256 (hexadécimal) du jeton de 144 bits du
-- lien, jamais le jeton lui-même (App\Recap\Liens). Tout part avec le compte (cascade). Dates écrites par PHP (now()).
-- La colonne membres.recap_visibilite (migration 570, réglage retiré) reste en place, inutilisée.

CREATE TABLE recap_liens (
  membre_id INT NOT NULL,
  annee INT NOT NULL,
  jeton_hash VARCHAR(64) NOT NULL UNIQUE,
  cree_le DATETIME NOT NULL,
  PRIMARY KEY (membre_id, annee),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};
