-- SPDX-License-Identifier: GPL-3.0-or-later
-- Comptes sans connexion (décision du 2026-12-03, promise sur /confidentialite/) : un compte confirmé sans connexion
-- depuis 3 ans moins 30 jours reçoit un e-mail d'avertissement, puis il est supprimé à 3 ans avec tout son historique
-- (App\Membre\Inactifs, par scripts/cron.php ; seuils dans config/membres.php).
-- membres.inactif_averti_le : date de cet e-mail, NULL tant qu'aucun n'est parti ; remise à NULL à chaque connexion.
--   Un avertissement plus ancien que la dernière connexion ne compte jamais, ni pour en sauter un nouveau ni pour
--   supprimer. Date écrite par PHP (heure de Paris), comme derniere_connexion.

ALTER TABLE membres ADD COLUMN inactif_averti_le DATETIME NULL;
