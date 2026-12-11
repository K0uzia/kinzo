-- SPDX-License-Identifier: GPL-3.0-or-later
-- Tableau de bord d'administration (décision du 2026-12-11, docs/maquettes/admin/README.md), partie indispensable avant
-- l'envoi réel des e-mails.
-- admin_facteurs : second facteur (TOTP, RFC 6238) du compte membre administrateur. secret : chiffré (XChaCha20-Poly1305, sous-clé
--   HKDF d'APP_KEY, App\Admin\DeuxFacteurs), jamais en clair ; active_le NULL tant que l'enrôlement n'est pas confirmé par
--   un premier code ; dernier_pas : pas de temps du dernier code accepté (un code ne sert qu'une fois) ; essais et
--   essais_depuis : essais réservés par une écriture conditionnelle AVANT la vérification (plafond par compte).
-- admin_codes_secours : 10 codes à usage unique, empreinte à clé seule (HMAC, sous-clé HKDF), consommés par écriture
--   conditionnelle.
-- admin_journal : actions de l'administration, en ajout seul (déclencheurs : aucune modification, aucune suppression
--   avant un an). Identifiants seulement : compte administrateur, sorte et numéro de l'objet, IP masquée ; jamais
--   d'adresse, de pseudo, de jeton ni de corps d'e-mail. Purgé à un an par scripts/cron.php.
-- admin_reglages : réglages modifiables depuis l'administration (plafond d'envoi par heure) et dates de service (dernier
--   résumé envoyé). Aucun secret.
-- outbox : sorte du message (nom affiché, relance), empreinte SHA-256 du jeton du lien qu'il contient (même valeur que
--   membre_jetons.jeton_hash : la relance vérifie que le lien vaut encore), date de la relance (une seule par message).
-- outbox_compteurs : envois réussis et abandonnés par heure (« 2026-12-11 14 »), sans adresse ; plafond par heure.
-- Tout ce qui appartient au compte part avec lui (cascade), sauf le journal. Dates écrites par PHP (now()). Déclencheurs
-- en syntaxe SQLite (base de Kinzo) : pour MySQL, les réécrire en SIGNAL SQLSTATE.

CREATE TABLE admin_facteurs (
  membre_id INT NOT NULL PRIMARY KEY,
  secret VARCHAR(255) NOT NULL,
  active_le DATETIME NULL,
  dernier_pas BIGINT NULL,
  essais INT NOT NULL DEFAULT 0,
  essais_depuis DATETIME NULL,
  derniere_entree DATETIME NULL,
  cree_le DATETIME NOT NULL,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};
-- @separateur

CREATE TABLE admin_codes_secours (
  id {{pk}},
  membre_id INT NOT NULL,
  code_hash VARCHAR(64) NOT NULL,
  utilise_le DATETIME NULL,
  cree_le DATETIME NOT NULL,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};
-- @separateur

CREATE INDEX idx_admin_codes_secours ON admin_codes_secours (membre_id, code_hash);
-- @separateur

CREATE TABLE admin_journal (
  id {{pk}},
  cree_le DATETIME NOT NULL,
  admin_id INT NULL,
  action VARCHAR(40) NOT NULL,
  objet_sorte VARCHAR(20) NULL,
  objet_id INT NULL,
  resultat VARCHAR(10) NOT NULL CHECK (resultat IN ('reussi', 'echec')),
  cause VARCHAR(255) NULL,
  ip VARCHAR(64) NULL
){{engine}};
-- @separateur

CREATE TRIGGER admin_journal_sans_modification BEFORE UPDATE ON admin_journal
BEGIN
  SELECT RAISE(ABORT, 'journal de l''administration en ajout seul');
END;
-- @separateur

CREATE TRIGGER admin_journal_sans_suppression BEFORE DELETE ON admin_journal
WHEN OLD.cree_le >= datetime('now', '-365 days')
BEGIN
  SELECT RAISE(ABORT, 'journal de l''administration : une ligne de moins d''un an ne se supprime pas');
END;
-- @separateur

CREATE INDEX idx_admin_journal ON admin_journal (cree_le);
-- @separateur

CREATE TABLE admin_reglages (
  cle VARCHAR(40) NOT NULL PRIMARY KEY,
  valeur VARCHAR(255) NOT NULL,
  maj_le DATETIME NOT NULL
){{engine}};
-- @separateur

ALTER TABLE outbox ADD COLUMN sorte VARCHAR(30) NULL;
-- @separateur

ALTER TABLE outbox ADD COLUMN lien_jeton VARCHAR(64) NULL;
-- @separateur

ALTER TABLE outbox ADD COLUMN relance_le DATETIME NULL;
-- @separateur

CREATE TABLE outbox_compteurs (
  heure VARCHAR(13) NOT NULL PRIMARY KEY,
  envoyes INT NOT NULL DEFAULT 0,
  abandonnes INT NOT NULL DEFAULT 0
){{engine}};
