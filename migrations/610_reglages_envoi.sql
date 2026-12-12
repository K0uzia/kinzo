-- SPDX-License-Identifier: GPL-3.0-or-later
-- Réglages d'envoi des e-mails saisis dans l'administration (décision du 2026-12-12, App\Admin\ReglagesEnvoi, page
-- /admin/e-mails/) : une seule ligne (id = 1). Tant qu'elle n'existe pas, les variables SMTP_* du .env servent ; le
-- capteur (MAIL_CATCHER) prime toujours, et en développement ces réglages ne servent jamais à envoyer.
-- mot_de_passe : chiffré (XChaCha20-Poly1305, sous-clé HKDF « smtp » d'APP_KEY, App\Core\Mailer::seal), jamais en clair,
--   jamais réaffiché ni écrit au journal. securite : « ssl » (SSL dès la connexion, port 465) ou « starttls » (STARTTLS
--   obligatoire, port 587). teste_le et test_ok : dernier essai de connexion depuis l'administration.
CREATE TABLE envoi_reglages (
  id INT NOT NULL PRIMARY KEY,
  hote VARCHAR(190) NOT NULL,
  port INT NOT NULL,
  securite VARCHAR(10) NOT NULL,
  identifiant VARCHAR(190) NOT NULL,
  mot_de_passe TEXT NOT NULL,
  expediteur VARCHAR(190) NOT NULL,
  nom VARCHAR(100) NOT NULL,
  maj_le DATETIME NOT NULL,
  teste_le DATETIME NULL,
  test_ok INT NULL,
  CHECK (id = 1),
  CHECK (securite IN ('ssl', 'starttls')),
  CHECK (port BETWEEN 1 AND 65535)
){{engine}};
