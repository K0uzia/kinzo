# Comptabilité, facturation, paiements et traçabilité

S'applique dès qu'un site encaisse un paiement ou émet une facture : B boutique, E espace-client payant, O outil-interne qui facture (rule `types-de-site`). A associatif seulement par décision écrite (paiement en ligne exclu par défaut) ; V et F jamais. Chaque ligne : règle, contrôle, types. Procédure de conception, mentions, schéma et tests : skill `web-facturation`. Un défaut nouveau s'ajoute ici (rule `00-organisation`, « Modifier les règles »).

## Droit applicable (vérifié le 2026-11-19)

Un point qui dépend de la situation se tranche à l'interview avec l'humain et le comptable du client, puis s'écrit dans « Décisions validées ». Seuils, taux et calendrier : relus sur la source l'année de la décision.

| Obligation | Condition | Source |
|------------|-----------|--------|
| Facture à un professionnel | toujours, dès la livraison ou la prestation | CGI art. 289, I ; C. com. L441-9 |
| Facture à un particulier, vente de biens | due si le client la demande, en vente à distance et en livraison intracommunautaire exonérée (service-public) ; le CGI ne l'impose qu'aux ventes à distance intracommunautaires et à quelques cas. Boutique du kit : une facture par commande payée, par défaut | service-public F23208 ; CGI art. 289, I, 1° et 258 A ; BOI-TVA-DECLA-30-20-10-10 § 20 |
| Note à un particulier, prestation de services | due à partir de 25 € TTC, sur demande en dessous ; double gardé 2 ans | arrêté n° 83-50/A du 3 octobre 1983 |
| Mentions | liste du skill `web-facturation` ; amende de 15 € par mention manquante ou fausse, au plus le quart du montant | CGI ann. II art. 242 nonies A ; C. com. L441-9 (entre professionnels) ; CGI art. 1737 |
| Numérotation | numéro unique, séquence chronologique et continue ; plusieurs séries permises, chacune continue | CGI ann. II art. 242 nonies A ; service-public F23208 |
| Correction | avoir qui cite la facture d'origine de façon précise et non équivoque | CGI art. 289, I, 5 |
| Intégrité | origine, contenu et lisibilité garantis de l'émission à la fin de la conservation, par une piste d'audit fiable entre facture et livraison | CGI art. 289, V et VII, 1° |
| Conservation | pièces comptables et justificatives, livres : 10 ans après la clôture ; au titre fiscal 6 ans, dans la forme d'origine (électronique pour une facture électronique) ; contrat en ligne avec un consommateur dès 120 € : 10 ans | C. com. L123-22 ; LPF L102 B ; C. consom. L213-1, D213-1, D213-2 |
| Logiciel de caisse sécurisé | assujetti à la TVA qui enregistre hors comptabilité des paiements de particuliers. Non concernés : franchise en base, opérations toutes exonérées. Dispense si tous les paiements passent directement par un établissement de crédit ou une banque de l'UE : Stripe est un établissement de monnaie électronique (agréé en Irlande), la dispense ne lui est pas acquise. Assujetti : à trancher avec le comptable ; par défaut journal des paiements aux conditions ci-dessous (ajout seul, clôtures). Justificatif : certificat ou attestation de l'éditeur (rétablie le 21/02/2026) | CGI art. 286, I, 3° bis et II ; BOI-TVA-DECLA-30-10-30 du 25/03/2026 § 25, 30, 35, 37 ; loi n° 2026-103 art. 125 |
| Facturation électronique | entre professionnels seulement : réception par tous au 1er septembre 2026 ; émission au 1er septembre 2026 (grandes entreprises, ETI), 1er septembre 2027 (PME, micro), par une plateforme agréée ; franchise en base comprise | CGI art. 289 bis ; service-public F39785 |
| E-reporting des transactions | ventes à des particuliers en France et opérations internationales, par tout assujetti établi en France, franchise en base et micro comprises, au même calendrier, par la plateforme agréée | CGI art. 290 ; BOI-TVA-DECLA-20-30-50-10 § 1, 30, 90 ; service-public F39785 |
| E-reporting des paiements | prestations de services à TVA exigible à l'encaissement, pas les ventes de biens ; franchise en base : par bimestre | CGI art. 290 A ; BOI-TVA-DECLA-20-30-60 |
| Livre des recettes | micro-entrepreneur : chronologique, date, montant, client, nature, mode de règlement, référence de la pièce ; vente au détail de moins de 76 € à un particulier : total du jour permis ; totaux par trimestre et par an | C. com. L123-28 ; CGI art. 50-0, 5 (BIC) et 102 ter (BNC) ; service-public F23266 |
| Registre des achats | micro-entrepreneur qui vend des marchandises ou fournit le logement : récapitulé par année, fournisseur, nature, montant, mode de règlement, référence de la pièce | C. com. L123-28 ; CGI art. 50-0, 5 |
| Mention de TVA | franchise en base : « TVA non applicable, art. 293 B du CGI » ; sinon taux et montant par taux. Taux propres (œuvre d'art vendue par son auteur, par exemple) : confirmés par le comptable | CGI art. 293 B ; ann. II art. 242 nonies A |
| Vente à distance au consommateur | confirmation du contrat sur support durable au plus tard à la livraison ; médiateur nommé sur le site et dans les CGV | C. consom. L221-13, L612-1, L616-1 |

## Factures et avoirs

| Règle | Contrôle | Types |
|-------|----------|-------|
| Facture figée à l'émission : vendeur, acheteur, lignes, taux, mentions et totaux copiés dans la facture, jamais relus ensuite des réglages ou du catalogue. | test : nom du vendeur et prix de l'article changés, facture et PDF identiques | B E O |
| Une facture émise n'est jamais modifiée ni supprimée : déclencheur qui refuse UPDATE et DELETE, aucune route de suppression ; toute correction passe par un avoir. | test : modification et suppression refusées par la base | B E O |
| Numéro tiré d'un compteur entier par série (type et année), incrémenté dans la transaction qui écrit la pièce, unicité (série, année, rang) en base. Jamais `MAX()` sur du texte, jamais de numéro pour un brouillon. Même règle pour les numéros de commande. | test : 20 émissions en parallèle donnent 1 à 20 sans trou ni doublon ; audit de séquence (trous, doublons) au back-office | B E O |
| Création de la commande, changement d'état du panier, numérotation et écriture de la pièce dans une seule transaction ; e-mail, PDF joint et appels tiers après le commit, par une file d'envoi. | test : échec forcé avant le commit, ni commande, ni numéro, ni e-mail | B E O |
| Aucune pièce émise par une lecture : un GET (consultation, téléchargement) ne crée ni ne numérote rien ; l'émission suit l'événement métier (paiement confirmé, remboursement confirmé). | test : 10 GET, aucun numéro consommé | B E O |
| Avoir dans sa propre série, rattaché à une facture (numéro et date cités), lignes détaillées (articles et frais de port séparés) ; montant au plus le reste de la facture (payé moins avoirs déjà émis). | test : avoir sans facture refusé, avoir au-delà du reste refusé | B E O |
| Tout passage à l'état « remboursé », total ou partiel, produit son avoir dans la même transaction ; une commande remboursée n'émet jamais une facture neuve sans son avoir. | test : facture demandée pour une commande remboursée, facture et avoir ou rien | B E O |
| Aucune vente tant que l'identité légale du vendeur requise sur la facture est incomplète : paiement bloqué et alerte au back-office ; aucun repli inventé (nom par défaut, « à compléter » sur une pièce). | test : un champ requis vide, paiement refusé | B E O |
| Montants HT, TVA par taux et TTC calculés une fois au serveur, règle d'arrondi écrite (par ligne ou par taux) ; somme des lignes égale au total. | test : prix qui donnent des demi-centimes de TVA, somme des lignes égale au total | B E O |

## Paiements et remboursements

| Règle | Contrôle | Types |
|-------|----------|-------|
| Montants en centimes entiers, jamais en flottant ; devise stockée avec le montant. | relecture du schéma ; test 0,10 + 0,20 | B E O |
| Prix, total et état décidés par le serveur ; la page de retour relit l'état chez le prestataire, le navigateur n'affirme rien. | test : retour forgé sans paiement, aucune commande payée | B E |
| Webhook : signature vérifiée sur le corps brut avec tolérance de date, événement enregistré par son identifiant unique, noté traité seulement après l'effet comptable réussi. Effet en échec : réponse 5xx pour que le prestataire le renvoie, erreur gardée et visible. Déjà traité : 200 sans rien refaire. | test : signature fausse refusée ; même événement deux fois, un seul effet ; avoir en échec, événement non traité, renvoi réussi | B E |
| Montant ou devise payés différents du prévu : commande non validée, alerte visible au back-office (ou remboursement), jamais un statut silencieux. | test : montant différent, alerte créée | B E |
| Moyens de paiement différés (prélèvement SEPA, virement) : désactivés, ou disponibilité de l'article unique revérifiée au paiement confirmé avec remboursement automatique s'il est déjà vendu. | test : deux paiements différés du même original, un seul vendu, l'autre remboursé | B |
| Idempotence de bout en bout : clé stockée avant l'appel au prestataire, réutilisée à chaque essai ; un double clic ou un double envoi donne un seul remboursement, un seul avoir, une seule note, un seul e-mail. | test : deux POST simultanés, un seul effet partout | B E O |
| Délai dépassé ou erreur réseau chez le prestataire : relire l'état réel (liste des remboursements, paiement) avant de conclure à un échec ; nouvel essai avec la même clé. | test : faux prestataire qui répond après le délai | B E |
| Avoir émis au remboursement confirmé ; remboursement en attente suivi sans avoir ; échec signalé (événement d'échec) : attente annulée et alerte ; avoir déjà émis : contre-écriture par une facture qui le cite, jamais une suppression. | test : remboursement en attente puis échoué | B E |
| Montant saisi (remboursement, geste) lu strictement : illisible, nul, négatif ou au-delà du reste, refusé avec un message ; jamais remplacé par une valeur par défaut. Le total seulement par un choix explicite (« Tout rembourser »). | test : `abc`, vide, `-5`, `10,005`, reste + 0,01 refusés | B E O |
| Rapprochement planifié chaque jour : montant payé chez le prestataire comparé aux factures, montant remboursé comparé aux avoirs ; écart en alerte au back-office. | test : écart injecté, alerte | B E |

## Journal, dates et archives

| Règle | Contrôle | Types |
|-------|----------|-------|
| Journal en ajout seul (déclencheur qui refuse UPDATE et DELETE, purge datée seule) : qui (compte, tâche, prestataire), quand, quoi (action, objet), montant et état avant et après, résultat réel, refus du prestataire et sa raison compris. | test : refus du prestataire, ligne « échec » écrite | B E O |
| Historique jamais dans un champ texte réécrit (note concaténée) : une ligne par événement. | relecture du schéma | B E O |
| Journal sans donnée personnelle inutile (RGPD art. 5, 1, c) : identifiants plutôt que nom, e-mail ou adresse, IP masquée, jamais de carte, de jeton ni de secret. | test : contenu du journal après une commande | B E O |
| Logiciel de caisse retenu : chaque ligne du journal des paiements porte l'empreinte SHA-256 de la précédente ; clôtures journalière, mensuelle et annuelle avec cumuls ; corrections par écritures en plus et en moins. | test : une ligne modifiée, chaîne cassée détectée | B E |
| Instant stocké en UTC ; date de facture, année de la série et jour du livre des recettes calculés au fuseau Europe/Paris. | test : paiement le 31/12 à 23 h 30 heure de Paris, facture du 31/12 dans la série de l'année | B E O |
| PDF émis rendu une seule fois, rangé hors du web avec son SHA-256 en base, servi tel quel et jamais redessiné au téléchargement ; empreinte relue à chaque lecture, écart ou fichier manquant : alerte et restauration, jamais un nouveau rendu en silence. | test : réglage changé, mêmes octets ; un octet modifié, alerte | B E O |
| Base et dossier des PDF dans la sauvegarde chiffrée (rule `lecons-securite`), restauration essayée avec empreintes vérifiées. | test de restauration | B E O |
| Conservation 10 ans après la clôture de l'exercice ; purge RGPD et suppression de compte n'effacent jamais une pièce ni l'acheteur qu'elle cite (RGPD art. 6, 1, c et 17, 3, b). | test : client supprimé, factures intactes | B E O |
| Téléchargement d'une pièce : accès vérifié (propriétaire, équipe ou lien signé), `Cache-Control: no-store`. | test : pièce d'un autre client refusée | B E O |

## Export et tests

| Règle | Contrôle | Types |
|-------|----------|-------|
| Export pour le comptable : CSV chronologique des factures et avoirs (numéro, date, client, HT, TVA par taux, TTC, montant signé, avoir en négatif, facture citée, moyen de paiement, référence du prestataire), par `modules/export-comptable`. | test : somme de l'export égale au total des pièces de la période | B E O |
| Micro-entrepreneur : livre des recettes (encaissements à leur date, remboursements en négatif) en PDF et CSV, totaux par trimestre et par an ; registre des achats si vente de marchandises. | test : livre d'un trimestre égal aux paiements moins remboursements | B E O |
| Tests automatiques obligatoires avant mise en ligne : numérotation concurrente, partiel puis total puis refus, webhook seul et rejoué, avoir en échec, saisie invalide, signature fausse et doublon, montant différent, facture d'une commande remboursée, GET sans émission, PDF inchangé, délai dépassé, remboursement échoué, double clic, passage d'année. Sans eux, le site ne se livre pas. | sortie du lanceur de tests (`modules/tests-et-ci-php`) | B E O |
