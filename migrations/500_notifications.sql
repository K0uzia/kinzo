-- SPDX-License-Identifier: GPL-3.0-or-later
-- Notifications de nouveaux épisodes (fin de F25, décision du 2026-12-07), Web Push sans contenu.
-- notifications_abonnements : un appareil abonné par ligne. endpoint : adresse d'envoi donnée par le navigateur, sur
--   un service de push connu (Google, Mozilla, Apple, Microsoft) ; endpoint_hash : son SHA-256, clé unique (une adresse
--   peut dépasser la longueur d'un index) ; cle_p256dh et cle_auth : clés du navigateur, base64url (auth identifie
--   l'appareil qui relit sa notification, jamais connue du service de push) ; appareil : nom court (« Firefox sur
--   Android »), jamais l'agent entier ; echecs : refus ou pannes de suite (abonnement retiré au-delà du plafond ;
--   404 et 410 le retirent tout de suite).
-- notifications_envois : un jour réservé par membre (unique membre, jour AAAA-MM-JJ, Europe/Paris), posé avant l'envoi ;
--   titre, corps, lien : texte relu par l'appareil, vides si rien ne sortait ce jour-là. Purgé après 30 jours.
-- Tout part avec le compte (cascade). Dates écrites par PHP (now()).

CREATE TABLE notifications_abonnements (
  id {{pk}},
  membre_id INT NOT NULL,
  endpoint TEXT NOT NULL,
  endpoint_hash VARCHAR(64) NOT NULL UNIQUE,
  cle_p256dh VARCHAR(100) NOT NULL,
  cle_auth VARCHAR(40) NOT NULL,
  appareil VARCHAR(60) NOT NULL,
  cree_le DATETIME NOT NULL,
  dernier_succes DATETIME NULL,
  echecs INT NOT NULL DEFAULT 0,
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};

CREATE TABLE notifications_envois (
  id {{pk}},
  membre_id INT NOT NULL,
  jour VARCHAR(10) NOT NULL,
  titre VARCHAR(200) NULL,
  corps VARCHAR(500) NULL,
  lien VARCHAR(100) NULL,
  cree_le DATETIME NOT NULL,
  UNIQUE (membre_id, jour),
  FOREIGN KEY (membre_id) REFERENCES membres (id) ON DELETE CASCADE
){{engine}};

CREATE INDEX idx_notifications_abonnements_membre ON notifications_abonnements (membre_id);
CREATE INDEX idx_notifications_envois_jour ON notifications_envois (jour);
