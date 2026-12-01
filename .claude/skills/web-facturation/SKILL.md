---
name: web-facturation
description: Conçoit la facturation, les paiements, les remboursements, le journal et les exports comptables d'un site qui encaisse (boutique, espace client payant, outil qui facture) - décisions à prendre avec l'humain, mentions, ordre des opérations, schéma de données, tests et checklist avant mise en ligne. À utiliser avant de coder un paiement, une facture, un avoir, un remboursement, un webhook de prestataire ou un export pour le comptable, et pour auditer un site qui le fait déjà.
---

# Facturation, paiements et traçabilité

Règles, contrôles et sources légales : rule `comptabilite-tracabilite` (elle prime sur ce skill). Référence de pratique, si le dépôt est à côté : l'ERP de Kouzia, `../KouziaCRM/apps/api/src/lib/` (`invoices/numberingService.ts`, `invoices/credit-note-service.ts`, `pdf/issued-archive.ts`, `stripe/webhook-handlers.ts`, `stripe/idempotency.ts`), à lire, jamais à modifier.

Briques de la boîte (rule `boite-a-outils`), en PHP et en TypeScript au choix du projet, qui appliquent la rule `comptabilite-tracabilite` : `modules/numerotation-continue` (compteur par série et année, audit des trous), `modules/pieces-figees` (facture et avoir figés, déclencheurs, avoir plafonné), `modules/archive-pdf-figee` (PDF émis rangé par empreinte, relu tel quel), `modules/preuve-acceptation` (devis archivé avant signature), `modules/webhook-paiement` (signature, une seule fois, traité après l'effet), `modules/remboursement-sur` (saisie stricte, idempotence, état relu), `modules/rapprochement-prestataire` (écarts en alerte), `modules/journal-ajout-seul` (journal comptable, chaîne et clôtures en option), `modules/export-comptable` (CSV des pièces, livre des recettes en CSV et PDF, registre des achats), `modules/file-envoi` (envois après le commit), `composants/pdf-php` et `composants/pdf-ts` (rendu PDF). Aussi : `modules/abonnement-stripe` (abonnement), `modules/envoi-email` (SMTP), `modules/roles-et-journal` et `sections/admin-journal` (journal de sécurité du back-office), `modules/export-tableur`, `modules/sauvegarde-chiffree`, `modules/tests-et-ci-php`.

## 1. Décisions à prendre avec l'humain

À l'interview (question « Facturation et paiement »), réponses dans « Décisions validées ». Aucune n'est prise par l'agent : une réponse manquante bloque la mise en vente (« à fournir : qui, pour quand »). Une réponse fiscale incertaine se fait confirmer par le comptable du client.

| Décision | Choix possibles | Ce qui en dépend |
|----------|-----------------|------------------|
| Statut du vendeur | micro-entreprise (vente BIC, BNC, artiste-auteur), entreprise individuelle au réel, société, association | mentions (« EI », capital, RCS ou RM), livre des recettes et registre des achats si micro |
| TVA | franchise en base ou assujetti ; taux par produit et frais de port | mention 293 B ou TVA par taux ; logiciel de caisse possible |
| Clients | particuliers, professionnels, les deux ; France, UE, hors UE | mentions entre professionnels, facture électronique 2026 ou 2027, vente à distance intracommunautaire |
| Numérotation | séries (par défaut `F-AAAA-NNNN` et `A-AAAA-NNNN`), dernier numéro d'une série déjà ouverte | compteur initial |
| Comptabilité | comptable (nom, format attendu), logiciel comptable, micro sans comptable | export, livre des recettes |
| Plateforme agréée | celle du client pour la facturation électronique et l'e-reporting | données à lui fournir avant l'échéance |
| Moyens de paiement | carte seule (par défaut), différés (prélèvement SEPA, virement) | règle des paiements différés |
| Remboursement | qui rembourse, partiel permis, frais de port remboursés | droits du back-office, avoir détaillé |
| Logiciel de caisse | assujetti qui vend à des particuliers par un prestataire qui n'est pas une banque : avis du comptable | journal chaîné, clôtures, attestation de l'éditeur |
| Médiateur de la consommation | nom et adresse | CGV, page légale (skill `web-legal-fr`) |

## 2. Mentions d'une facture

Source : CGI ann. II art. 242 nonies A ; C. com. L441-9 entre professionnels. Une facture émise sans y être obligé suit les mêmes règles.

- Date d'émission ; numéro de la série.
- Vendeur : nom ou dénomination, adresse, SIREN ; société : forme et capital ; entrepreneur individuel : « EI » ou « entrepreneur individuel » à côté du nom (C. com. R526-27) ; numéro de TVA intracommunautaire s'il en a un.
- Acheteur : nom et adresse de facturation.
- Date de la livraison ou de la prestation si elle diffère de la date d'émission.
- Par ligne : désignation, quantité, prix unitaire HT, taux de TVA, remise. Frais de port sur leur propre ligne.
- Totaux : HT, TVA par taux, TTC. Franchise : « TVA non applicable, art. 293 B du CGI ». Exonération : son article.
- Entre professionnels, en plus : numéro de TVA de l'acheteur (au-delà de 150 € HT), date d'échéance, taux des pénalités de retard, indemnité forfaitaire de 40 € (C. com. D441-5), escompte ou son absence, numéro de bon de commande s'il existe. Au calendrier de la facturation électronique : SIREN de l'acheteur, adresse de livraison si différente, nature (biens, services), option pour la TVA sur les débits (service-public F31808).
- Avoir : les mêmes mentions, son numéro dans la série des avoirs, numéro et date de la facture qu'il corrige (CGI art. 289, I, 5), lignes reprises une à une.

## 3. Concevoir, dans cet ordre

1. **États de la commande** : une seule fonction de transition, qui liste les passages permis (panier, paiement en cours, payée, préparée, expédiée, livrée, remboursée en partie, remboursée) ; tout autre passage répond 409. Chaque passage écrit sa ligne de journal (état avant et après, montant).
2. **Paiement confirmé** (webhook, ou page de retour qui relit l'état chez le prestataire), dans une transaction : prise de la session de paiement par écriture conditionnelle (`UPDATE checkouts SET statut = 'payee' WHERE id = ? AND statut = 'ouverte'`, une ligne, sinon rien à faire), montant et devise comparés au prévu (écart : alerte, pas de commande validée), commande et son numéro, facture, lignes et instantanés, journal. Après le commit : rendu et archivage du PDF, e-mail par la file d'envoi.
3. **PDF** : rendu depuis l'instantané seul, écrit hors du web sans écraser (`fopen(…, 'x')`), puis pris par `UPDATE … SET pdf_chemin = ?, pdf_sha256 = ? WHERE id = ? AND pdf_chemin IS NULL` ; deux rendus simultanés : le second fichier est effacé et le premier servi. Lecture : empreinte recalculée, écart signalé, fichier servi tel quel.
4. **Remboursement depuis le back-office** : POST avec CSRF, montant lu strictement, reste calculé au serveur sous verrou, ligne `remboursements` à l'état `demande` avec sa clé d'idempotence enregistrée et validée AVANT l'appel au prestataire. Appel avec cette clé (`Idempotency-Key`). Réussi : dans une transaction, état `reussi`, avoir, état de la commande, journal. En attente : `en_attente`, sans avoir. Délai dépassé : relire la liste des remboursements du paiement (clé en métadonnée) avant de conclure. Refus : `echoue`, raison au journal et à l'écran.
5. **Webhook** : corps brut lu avant tout décodage, signature HMAC SHA-256 comparée à temps constant, tolérance de 300 s ; `INSERT` de l'événement (identifiant unique) s'il manque ; déjà traité : 200. Traitement et `traite_le` posés dans la même transaction ; exception : erreur et nombre d'essais notés, réponse 500. Un remboursement fait hors du site (tableau de bord du prestataire) crée sa ligne et son avoir : cumul remboursé chez le prestataire moins avoirs déjà émis. Échec d'un remboursement (`charge.refund.updated` ou `refund.updated` au statut `failed` chez Stripe) : attente annulée, alerte.
6. **Paiements différés** (`checkout.session.async_payment_succeeded` et `…_failed` chez Stripe) : par défaut non proposés ; sinon disponibilité de l'article unique revérifiée à la confirmation, remboursement automatique s'il est déjà vendu.
7. **Rapprochement** : tâche planifiée chaque jour sur les 35 derniers jours, paiements et remboursements lus chez le prestataire, comparés aux factures et aux avoirs ; écart en alerte au tableau de bord.
8. **Back-office** : alertes visibles (écart de montant, webhook en erreur, avoir en échec, identité légale incomplète, empreinte de PDF fausse, trou dans une série), audit de séquence par série, exports, journal filtrable.

## 4. Schéma type

SQLite. MariaDB : mêmes colonnes, `BIGINT`, déclencheurs avec `SIGNAL SQLSTATE '45000'`.

```sql
CREATE TABLE compteurs (serie TEXT NOT NULL, annee INTEGER NOT NULL, dernier INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (serie, annee));

CREATE TABLE pieces (                       -- factures et avoirs
  id INTEGER PRIMARY KEY,
  type TEXT NOT NULL CHECK (type IN ('facture', 'avoir')),
  serie TEXT NOT NULL, annee INTEGER NOT NULL, rang INTEGER NOT NULL,
  numero TEXT NOT NULL UNIQUE,
  emise_le TEXT NOT NULL,                   -- instant UTC, ISO 8601
  date_piece TEXT NOT NULL,                 -- AAAA-MM-JJ au fuseau Europe/Paris
  commande_id INTEGER NOT NULL REFERENCES commandes(id),
  facture_id INTEGER REFERENCES pieces(id), -- avoir : facture corrigée
  vendeur_json TEXT NOT NULL, acheteur_json TEXT NOT NULL, mention_tva TEXT NOT NULL,
  devise TEXT NOT NULL DEFAULT 'EUR',
  total_ht INTEGER NOT NULL, total_tva INTEGER NOT NULL, total_ttc INTEGER NOT NULL, -- centimes
  pdf_chemin TEXT, pdf_sha256 TEXT,
  UNIQUE (serie, annee, rang),
  CHECK ((type = 'avoir') = (facture_id IS NOT NULL))
);

CREATE TABLE lignes_piece (
  id INTEGER PRIMARY KEY, piece_id INTEGER NOT NULL REFERENCES pieces(id), position INTEGER NOT NULL,
  nature TEXT NOT NULL CHECK (nature IN ('article', 'livraison', 'autre')),
  libelle TEXT NOT NULL, quantite INTEGER NOT NULL, pu_ht INTEGER NOT NULL,
  taux_tva_pb INTEGER NOT NULL,             -- points de base : 2000 = 20 %
  total_ht INTEGER NOT NULL, total_tva INTEGER NOT NULL
);

CREATE TABLE paiements (
  id INTEGER PRIMARY KEY, commande_id INTEGER NOT NULL, prestataire TEXT NOT NULL,
  ref_prestataire TEXT NOT NULL UNIQUE, montant INTEGER NOT NULL, devise TEXT NOT NULL,
  moyen TEXT, statut TEXT NOT NULL, cree_le TEXT NOT NULL
);

CREATE TABLE remboursements (
  id INTEGER PRIMARY KEY, paiement_id INTEGER NOT NULL REFERENCES paiements(id),
  cle_idempotence TEXT NOT NULL UNIQUE, ref_prestataire TEXT UNIQUE,
  montant INTEGER NOT NULL CHECK (montant > 0),
  statut TEXT NOT NULL CHECK (statut IN ('demande', 'en_attente', 'reussi', 'echoue')),
  avoir_id INTEGER UNIQUE REFERENCES pieces(id), demande_par TEXT NOT NULL, raison_echec TEXT,
  cree_le TEXT NOT NULL, maj_le TEXT NOT NULL
);

CREATE TABLE evenements_prestataire (
  id_evenement TEXT PRIMARY KEY, type TEXT NOT NULL, recu_le TEXT NOT NULL,
  traite_le TEXT, essais INTEGER NOT NULL DEFAULT 0, derniere_erreur TEXT
);

CREATE TABLE journal (
  id INTEGER PRIMARY KEY, le TEXT NOT NULL, acteur TEXT NOT NULL,  -- compte, tache:<nom>, prestataire
  action TEXT NOT NULL, objet TEXT NOT NULL, objet_id TEXT NOT NULL,
  avant_json TEXT, apres_json TEXT, resultat TEXT NOT NULL CHECK (resultat IN ('reussi', 'echec')), detail TEXT
);

CREATE TRIGGER pieces_sans_suppression BEFORE DELETE ON pieces BEGIN SELECT RAISE(ABORT, 'piece emise'); END;
CREATE TRIGGER pieces_figees BEFORE UPDATE ON pieces
  WHEN NOT (OLD.pdf_chemin IS NULL AND NEW.pdf_chemin IS NOT NULL
    AND NEW.numero = OLD.numero AND NEW.total_ttc = OLD.total_ttc AND NEW.vendeur_json = OLD.vendeur_json
    AND NEW.acheteur_json = OLD.acheteur_json AND NEW.date_piece = OLD.date_piece)
  BEGIN SELECT RAISE(ABORT, 'piece figee'); END;
CREATE TRIGGER lignes_figees BEFORE UPDATE ON lignes_piece BEGIN SELECT RAISE(ABORT, 'piece figee'); END;
CREATE TRIGGER lignes_sans_suppression BEFORE DELETE ON lignes_piece BEGIN SELECT RAISE(ABORT, 'piece figee'); END;
CREATE TRIGGER journal_ajout_seul BEFORE UPDATE ON journal BEGIN SELECT RAISE(ABORT, 'journal en ajout seul'); END;
```

Le déclencheur `pieces_figees` liste toutes les colonnes figées du projet. Purge datée du journal : seule exception à l'ajout seul, par une tâche planifiée qui supprime au-delà de la durée écrite.

## 5. Numéro sous accès concurrent

Dans la transaction qui écrit la pièce, jamais avant :

```php
// SQLite : BEGIN IMMEDIATE (verrou d'écriture pris d'emblée), SQLite 3.35 au moins pour RETURNING.
$pdo->exec('BEGIN IMMEDIATE');
$pdo->prepare('INSERT OR IGNORE INTO compteurs (serie, annee, dernier) VALUES (?, ?, 0)')->execute([$serie, $annee]);
$q = $pdo->prepare('UPDATE compteurs SET dernier = dernier + 1 WHERE serie = ? AND annee = ? RETURNING dernier');
$q->execute([$serie, $annee]);
$rang = (int) $q->fetchColumn();
// … écrire la pièce et ses lignes, puis COMMIT ; une exception annule aussi le rang.
```

MariaDB : `SELECT dernier FROM compteurs WHERE serie = ? AND annee = ? FOR UPDATE`, puis `UPDATE`, dans la même transaction (`UPDATE … RETURNING` n'existe pas). L'année de la série est celle de la date de la pièce au fuseau Europe/Paris.

## 6. Tests à écrire

Lanceur de `modules/tests-et-ci-php`, faux prestataire (repris de `modules/abonnement-stripe`), base SQLite en fichier (pas `:memory:`) pour les tests concurrents.

| Test | Attendu |
|------|---------|
| 20 processus `php` lancés ensemble (`proc_open`) qui émettent chacun une facture | rangs 1 à 20, aucun trou, aucun doublon |
| Remboursement partiel, puis total, puis un troisième | deux avoirs, le second égal au reste ; le troisième refusé |
| Webhook de paiement seul (client qui ne revient pas) | commande payée, une facture |
| Webhook rejoué, et webhook en même temps que la page de retour | un seul effet |
| Signature fausse, date hors tolérance | 400, rien d'écrit |
| Avoir qui échoue pendant le traitement d'un webhook | réponse 500, événement non traité ; renvoi suivant réussi |
| Montant ou devise payés différents du prévu | commande non validée, alerte |
| Saisie `abc`, vide, `-5`, `0`, `10,005`, reste + 0,01 | refus avec message, aucun appel au prestataire |
| Double clic sur « Rembourser » (deux POST simultanés) | un remboursement, un avoir, un e-mail, une ligne de note |
| Prestataire qui répond après le délai | état relu, aucun second remboursement, même clé au nouvel essai |
| Remboursement en attente puis échoué | aucun avoir, attente annulée, alerte |
| Facture demandée pour une commande remboursée | facture et avoir, ou rien |
| 10 GET de consultation et de téléchargement | aucun numéro consommé |
| Réglages du vendeur changés après émission | PDF aux mêmes octets |
| Un octet du PDF archivé modifié | alerte, fichier servi tel quel |
| `UPDATE` et `DELETE` sur une pièce, `UPDATE` sur le journal | refusés par la base |
| Paiement le 31/12 à 23 h 30 heure de Paris | facture du 31/12, série de l'année |
| Identité légale du vendeur incomplète | paiement refusé |
| Deux paiements différés du même original | un vendu, l'autre remboursé |
| Export et livre des recettes d'un trimestre | sommes égales aux pièces et aux encaissements moins remboursements |
| Client supprimé (RGPD) | pièces intactes |

## 7. Avant la mise en ligne

- [ ] Décisions de la section 1 écrites dans « Décisions validées », avis du comptable noté pour la TVA et le logiciel de caisse.
- [ ] Identité légale complète dans la configuration ; une facture et un avoir de recette (mode test du prestataire) rendus en PDF et relus mention par mention.
- [ ] Base de production neuve : séries à 1, ou au dernier numéro existant décidé ; aucune pièce de test.
- [ ] Clés réelles seulement en production ; webhook de production déclaré avec la liste de ses événements, secret réglé, un événement de test reçu et traité.
- [ ] Tâche planifiée de rapprochement et de file d'envoi programmée, première exécution vue au journal.
- [ ] Sauvegarde chiffrée qui contient la base et les PDF, une restauration essayée.
- [ ] Export et livre des recettes envoyés au comptable, format accepté par lui.
- [ ] Tests de la section 6 verts, sortie jointe à la livraison (skill `livraison`, ligne 4).
- [ ] CGV, médiateur et confirmation de commande en place (skill `web-legal-fr`).

## Auditer un site qui encaisse déjà

Chaque ligne de la rule `comptabilite-tracabilite` reçoit vert ou rouge avec sa preuve (fichier et ligne, test lancé). Rouges classés (rule `web-method`) : P0 pour une pièce fausse, modifiable ou perdue, un double remboursement possible, une obligation légale manquée ; P1 pour un contrôle absent (test, rapprochement) ; P2 pour la finition. Une pièce déjà émise ne se corrige jamais en base : un avoir et une nouvelle facture.
