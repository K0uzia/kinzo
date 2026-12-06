-- SPDX-License-Identifier: GPL-3.0-or-later
-- Profil (F2) : avatar choisi parmi les dessins de Kinzo et visibilité du profil (public, amis, privé ; amis par défaut,
-- cahier des charges F37). Listes en double de config/membres.php (avatars) et App\Membre\Profil (visibilités) : les
-- contraintes CHECK sont le dernier rempart, la liste blanche est vérifiée d'abord en PHP.
-- Comptes existants : avatar de départ tour à tour selon l'identifiant, même règle que Profil::avatarParDefaut().

ALTER TABLE membres ADD COLUMN avatar VARCHAR(20) NOT NULL DEFAULT 'pop-corn'
  CHECK (avatar IN ('pop-corn', 'ticket', 'bobine', 'clap', 'fauteuil', 'projecteur', 'lunettes-3d', 'soda', 'megaphone', 'pellicule', 'televiseur', 'etoile-filante'));

ALTER TABLE membres ADD COLUMN visibilite VARCHAR(10) NOT NULL DEFAULT 'amis'
  CHECK (visibilite IN ('public', 'amis', 'prive'));

UPDATE membres SET avatar = CASE (id - 1) % 12
  WHEN 0 THEN 'pop-corn' WHEN 1 THEN 'ticket' WHEN 2 THEN 'bobine' WHEN 3 THEN 'clap'
  WHEN 4 THEN 'fauteuil' WHEN 5 THEN 'projecteur' WHEN 6 THEN 'lunettes-3d' WHEN 7 THEN 'soda'
  WHEN 8 THEN 'megaphone' WHEN 9 THEN 'pellicule' WHEN 10 THEN 'televiseur' ELSE 'etoile-filante' END;
