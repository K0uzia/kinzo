-- SPDX-License-Identifier: GPL-3.0-or-later
-- Contenu des membres, V3 (F20 et contenu public, décisions du 2026-12-07) : listes perso, favoris, votes,
-- signalements et modération (DSA art. 16 et 17).
-- Un objet est désigné par (sorte, objet_id), le même pour les favoris, les votes et les signalements : film et serie
--   (objet_id = identifiant TMDB, comme le suivi ; un anime est une serie), liste (listes_perso.id), et plus tard defi
--   (F24). Pas de clé étrangère possible sur un objet générique : App\Communaute\Objets efface ses lignes quand l'objet
--   disparaît (liste supprimée, compte supprimé).
-- membres.admin : 1 pour le compte administrateur (l'humain), posé par scripts/admin.php (make admin PSEUDO=...),
--   jamais par une page ni codé en dur.
-- listes_perso : une liste d'un membre. slug : adresse /@pseudo/listes/<slug>/, fixée à la création, unique par membre.
--   visibilite : prive (lui seul), amis (ses amis), public (tout membre connecté, page Explorer) ; sur_profil : 1 si
--   elle se montre sur son profil. masquee_le et masquee_raison : posés par la modération ; masquée, la liste n'est plus
--   visible que de son auteur (qui lit la raison) et de l'administrateur. id : identifiant stable (base d'un défi, F24).
-- listes_perso_titres : titres d'une liste, (media, tmdb_id) comme le suivi, rang 1 à n sans trou (réécrit à chaque
--   déplacement, App\Communaute\ListesPerso).
-- favoris : cœur d'un membre sur un objet, un seul par objet (clé primaire).
-- votes : +1 ou -1 d'un membre sur un objet public, un seul par objet ; jamais sur son propre contenu (contrôlé en PHP).
-- signalements : un par compte et par objet ; auteur_id : auteur du contenu au moment du signalement ; etat : ouvert,
--   masque (contenu masqué), garde (signalement classé). Traités : supprimés 6 mois après la décision.
-- moderation_journal : décisions de l'administrateur, en ajout seul (déclencheurs : aucune modification, aucune
--   suppression avant un an). Identifiants seulement (admin_id, auteur_id, objet), sans clé étrangère : la ligne survit
--   au compte, sans pseudo ni nom de liste.
-- Longueurs et listes blanches contrôlées en PHP d'abord ; les contraintes ci-dessous sont le dernier rempart. Tout ce
-- qui appartient à un compte part avec lui (cascade). Dates écrites par PHP (now()). Déclencheurs en syntaxe SQLite
-- (base de Kinzo) : pour MySQL, les réécrire en SIGNAL SQLSTATE.

ALTER TABLE membres ADD COLUMN admin INT NOT NULL DEFAULT 0 CHECK (admin IN (0, 1));
-- @separateur

CREATE TABLE listes_perso (
  id {{pk}},
  membre_id INT NOT NULL,
  slug VARCHAR(60) NOT NULL,
  nom VARCHAR(80) NOT NULL,
  description VARCHAR(300) NULL,
  visibilite VARCHAR(10) NOT NULL DEFAULT 'prive',
  sur_profil INT NOT NULL DEFAULT 1,
  masquee_le DATETIME NULL,
  masquee_raison VARCHAR(500) NULL,
  cree_le DATETIME NOT NULL,
  maj_le DATETIME NOT NULL,
  UNIQUE (membre_id, slug),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (visibilite IN ('prive', 'amis', 'public')),
  CHECK (sur_profil IN (0, 1)),
  CHECK ((masquee_le IS NULL) = (masquee_raison IS NULL))
){{engine}};
-- @separateur

CREATE TABLE listes_perso_titres (
  liste_id INT NOT NULL,
  rang INT NOT NULL,
  media VARCHAR(10) NOT NULL,
  tmdb_id INT NOT NULL,
  ajoute_le DATETIME NOT NULL,
  PRIMARY KEY (liste_id, media, tmdb_id),
  FOREIGN KEY (liste_id) REFERENCES listes_perso (id) ON DELETE CASCADE,
  CHECK (media IN ('film', 'serie')),
  CHECK (rang >= 1)
){{engine}};
-- @separateur

CREATE TABLE favoris (
  membre_id INT NOT NULL,
  sorte VARCHAR(10) NOT NULL,
  objet_id INT NOT NULL,
  cree_le DATETIME NOT NULL,
  PRIMARY KEY (membre_id, sorte, objet_id),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (sorte IN ('film', 'serie', 'liste', 'defi')),
  CHECK (objet_id >= 1)
){{engine}};
-- @separateur

CREATE TABLE votes (
  membre_id INT NOT NULL,
  sorte VARCHAR(10) NOT NULL,
  objet_id INT NOT NULL,
  valeur INT NOT NULL,
  cree_le DATETIME NOT NULL,
  PRIMARY KEY (membre_id, sorte, objet_id),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE,
  CHECK (sorte IN ('liste', 'defi')),
  CHECK (valeur IN (-1, 1))
){{engine}};
-- @separateur

CREATE TABLE signalements (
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
  CHECK (sorte IN ('liste', 'defi')),
  CHECK (motif IN ('illegal', 'haine', 'choquant', 'spam', 'personnel', 'autre')),
  CHECK (etat IN ('ouvert', 'masque', 'garde')),
  CHECK ((etat = 'ouvert') = (traite_le IS NULL)),
  CHECK (membre_id <> auteur_id)
){{engine}};
-- @separateur

CREATE TABLE moderation_journal (
  id {{pk}},
  cree_le DATETIME NOT NULL,
  admin_id INT NOT NULL,
  sorte VARCHAR(10) NOT NULL,
  objet_id INT NOT NULL,
  auteur_id INT NOT NULL,
  decision VARCHAR(10) NOT NULL,
  raison VARCHAR(500) NULL,
  signalements INT NOT NULL DEFAULT 0,
  CHECK (decision IN ('masquer', 'garder', 'retablir')),
  CHECK (decision <> 'masquer' OR raison IS NOT NULL)
){{engine}};
-- @separateur

CREATE TRIGGER moderation_journal_sans_modification BEFORE UPDATE ON moderation_journal
BEGIN
  SELECT RAISE(ABORT, 'journal de modération en ajout seul');
END;
-- @separateur

CREATE TRIGGER moderation_journal_sans_suppression BEFORE DELETE ON moderation_journal
WHEN OLD.cree_le >= datetime('now', '-365 days')
BEGIN
  SELECT RAISE(ABORT, 'journal de modération : une ligne de moins d''un an ne se supprime pas');
END;
-- @separateur

CREATE INDEX idx_listes_perso_public ON listes_perso (visibilite, masquee_le, maj_le);
-- @separateur
CREATE INDEX idx_listes_perso_titres_rang ON listes_perso_titres (liste_id, rang);
-- @separateur
CREATE INDEX idx_listes_perso_titres_oeuvre ON listes_perso_titres (media, tmdb_id);
-- @separateur
CREATE INDEX idx_favoris_objet ON favoris (sorte, objet_id);
-- @separateur
CREATE INDEX idx_votes_objet ON votes (sorte, objet_id);
-- @separateur
CREATE INDEX idx_signalements_objet ON signalements (sorte, objet_id, etat);
-- @separateur
CREATE INDEX idx_signalements_membre ON signalements (membre_id, cree_le);
-- @separateur
CREATE INDEX idx_signalements_auteur ON signalements (auteur_id);
-- @separateur
CREATE INDEX idx_moderation_journal ON moderation_journal (cree_le);
