-- SPDX-License-Identifier: GPL-3.0-or-later
-- Calendrier (F25) : récap des sorties de la semaine par e-mail, au choix du membre (désactivé par défaut).
-- calendrier_recaps : une ligne par membre qui a fait un choix. actif : 1 inscrit, 0 désinscrit ; choisi_le : date du
--   dernier choix (preuve de la demande) ; derniere_semaine : semaine ISO (AAAA-Www, fuseau Europe/Paris) du dernier récap
--   traité, posée par écriture conditionnelle avant la mise en file : jamais deux récaps la même semaine.
-- calendrier_jetons : liens de désinscription des récaps ; seul le SHA-256 du jeton est gardé, durée bornée, un seul
--   usage (utilise_le posé par écriture conditionnelle), purge par scripts/cron.php.
-- Aucune date de diffusion ici : elles se lisent dans le cache des fiches de TMDB (oeuvres, saisons, episodes), relu et
-- purgé à 6 mois au plus. Tout part avec le compte (cascade). Dates écrites par PHP (now()).

CREATE TABLE calendrier_recaps (
  membre_id INT NOT NULL PRIMARY KEY,
  actif INT NOT NULL DEFAULT 0,
  choisi_le DATETIME NOT NULL,
  derniere_semaine VARCHAR(8) NULL,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (actif IN (0, 1))
){{engine}};

CREATE TABLE calendrier_jetons (
  id {{pk}},
  membre_id INT NOT NULL,
  jeton_hash VARCHAR(64) NOT NULL UNIQUE,
  expire_le DATETIME NOT NULL,
  utilise_le DATETIME NULL,
  cree_le DATETIME NOT NULL,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};

CREATE INDEX idx_calendrier_recaps_actif ON calendrier_recaps (actif, derniere_semaine);
CREATE INDEX idx_calendrier_jetons_membre ON calendrier_jetons (membre_id);
CREATE INDEX idx_calendrier_jetons_expire ON calendrier_jetons (expire_le);
