<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Calendrier;

use App\Core\Db;
use App\Core\Outbox;

/**
 * Récap des sorties de la semaine par e-mail (F25), au choix du membre : désactivé par défaut, activé par une case non
 * pré-cochée de la page Calendrier, désactivé par la même case ou par le lien de chaque récap.
 * - Envoi par la tâche planifiée, au premier passage après le jour et l'heure réglés (lundi 8 h, Europe/Paris) :
 *   la semaine ISO traitée est posée par écriture conditionnelle avant la mise en file, jamais deux récaps la même
 *   semaine (double passage, tâche relancée). Semaine sans sortie : rien n'est envoyé, la semaine compte comme traitée.
 * - Inscription en cours de semaine : premier récap la semaine suivante.
 * - Lien de désinscription : jeton aléatoire de 256 bits, seul son SHA-256 est gardé, valable
 *   calendrier.desinscription_jours jours, un seul usage (écriture conditionnelle). Il ouvre une page avec un bouton :
 *   un antivirus de messagerie qui suit les liens ne désinscrit personne.
 * - Liens de l'e-mail construits depuis APP_URL (sinon l'adresse configurée du site), jamais depuis l'en-tête Host.
 * - Compte non confirmé : aucun récap. Tout part avec le compte (cascade) ; le choix entre dans l'export du compte.
 */
final class Recap
{
    /** Dernier message mis en file, pour les tests. @var array{to: string, subject: string, text: string, html: string}|null */
    public static ?array $dernier = null;

    /** Récap demandé par le membre. */
    public static function actif(int $membre): bool
    {
        return (int) Db::run('SELECT actif FROM calendrier_recaps WHERE membre_id = ?', [$membre])->fetchColumn() === 1;
    }

    /**
     * Enregistre le choix du membre. Activation : la semaine en cours compte comme traitée (premier récap la semaine
     * suivante). @return bool vrai si le choix a changé
     */
    public static function choisir(int $membre, bool $actif): bool
    {
        return Db::transaction(static function () use ($membre, $actif): bool {
            $avant = Db::run('SELECT actif FROM calendrier_recaps WHERE membre_id = ?', [$membre])->fetchColumn();
            if ($avant !== false && ((int) $avant === 1) === $actif) {
                return false;
            }
            if ($avant === false) {
                Db::run('INSERT INTO calendrier_recaps (membre_id, actif, choisi_le, derniere_semaine) VALUES (?, ?, ?, ?)', [$membre, $actif ? 1 : 0, now(), self::semaine()]);
            } else {
                Db::run('UPDATE calendrier_recaps SET actif = ?, choisi_le = ?, derniere_semaine = ? WHERE membre_id = ?', [$actif ? 1 : 0, now(), self::semaine(), $membre]);
            }
            return true;
        });
    }

    /** Semaine ISO du calendrier (« 2026-W50 »), au fuseau Europe/Paris. */
    public static function semaine(?\DateTimeImmutable $instant = null): string
    {
        return ($instant ?? Calendrier::maintenant())->setTimezone(Calendrier::fuseau())->format('o-\WW');
    }

    /** Jour du premier récap pour une inscription faite maintenant : « lundi 14 décembre ». */
    public static function prochainEnvoi(): string
    {
        $jour = max(1, min(7, (int) Calendrier::reglage('recap_jour', 1)));
        $lundi = Calendrier::aujourdhui()->modify('monday this week');
        return Calendrier::dateLongue($lundi->modify('+' . (7 + $jour - 1) . ' day')->format('Y-m-d'));
    }

    /** Vrai à partir du jour et de l'heure d'envoi de la semaine en cours. */
    public static function heureVenue(): bool
    {
        $m = Calendrier::maintenant();
        $jour = (int) Calendrier::reglage('recap_jour', 1);
        $heure = (int) Calendrier::reglage('recap_heure', 8);
        return (int) $m->format('N') > $jour || ((int) $m->format('N') === $jour && (int) $m->format('G') >= $heure);
    }

    /**
     * Tâche planifiée : met en file le récap de la semaine de chaque membre inscrit qui ne l'a pas encore reçu.
     * Sorties lues dans le cache (aucun appel à TMDB ici : la tâche « calendrier » les a rafraîchies juste avant).
     * @return int récaps mis en file
     */
    public static function envoyer(?int $lot = null): int
    {
        if (!self::heureVenue()) {
            return 0;
        }
        $semaine = self::semaine();
        $lignes = Db::run(
            'SELECT r.membre_id, m.email, m.pseudo FROM calendrier_recaps r JOIN membres m ON m.id = r.membre_id'
            . ' WHERE r.actif = 1 AND m.confirme_le IS NOT NULL AND (r.derniere_semaine IS NULL OR r.derniere_semaine <> ?) ORDER BY r.membre_id LIMIT ' . max(1, $lot ?? (int) Calendrier::reglage('recap_lot', 50)),
            [$semaine]
        )->fetchAll();
        // Du jour d'envoi au dimanche de la semaine : un envoi en retard (serveur arrêté le lundi) ne répète rien la semaine suivante.
        $debut = Calendrier::aujourdhui();
        $nombre = 8 - (int) $debut->format('N');
        $envoyes = 0;
        foreach ($lignes as $l) {
            $membre = (int) $l['membre_id'];
            $cal = Calendrier::lire($membre, $debut, $nombre, 0);
            try {
                $envoye = Db::transaction(static function () use ($membre, $semaine, $cal, $l): bool {
                    $pris = Db::run('UPDATE calendrier_recaps SET derniere_semaine = ? WHERE membre_id = ? AND actif = 1 AND (derniere_semaine IS NULL OR derniere_semaine <> ?)',
                        [$semaine, $membre, $semaine])->rowCount() === 1;
                    if (!$pris || $cal['jours'] === []) {
                        return false;
                    }
                    $message = Mail::recap((string) $l['pseudo'], $cal, self::jeton($membre));
                    if ($message === null) {
                        throw new \RuntimeException('adresse du site inconnue (APP_URL)');
                    }
                    Outbox::queue((string) $l['email'], $message['subject'], $message['text'], $message['html'], null, 0, 'recap-semaine');
                    self::$dernier = ['to' => (string) $l['email']] + $message;
                    return true;
                });
            } catch (\InvalidArgumentException | \RuntimeException $e) {
                // Message refusé (adresse invalide, site sans adresse) : rien en file, la semaine reste à traiter.
                error_log('Récap du calendrier non envoyé (membre ' . $membre . ') : ' . $e->getMessage());
                continue;
            }
            $envoyes += $envoye ? 1 : 0;
        }
        return $envoyes;
    }

    /** Nouveau lien de désinscription pour un récap. @return string jeton en clair, jamais stocké */
    public static function jeton(int $membre): string
    {
        $jeton = bin2hex(random_bytes(32));
        $jours = max(1, (int) Calendrier::reglage('desinscription_jours', 60));
        Db::run('INSERT INTO calendrier_jetons (membre_id, jeton_hash, expire_le, cree_le) VALUES (?, ?, ?, ?)',
            [$membre, hash('sha256', $jeton), date('Y-m-d H:i:s', time() + $jours * 86400), now()]);
        return $jeton;
    }

    /** Lien encore valable (sans le consommer) : identifiant du membre, sinon null. */
    public static function jetonValide(string $jeton): ?int
    {
        if (preg_match('/^[a-f0-9]{64}$/', $jeton) !== 1) {
            return null;
        }
        $id = Db::run('SELECT membre_id FROM calendrier_jetons WHERE jeton_hash = ? AND utilise_le IS NULL AND expire_le > ?', [hash('sha256', $jeton), now()])->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    /**
     * Désinscription par le lien d'un récap : une seule écriture conditionnelle réussit (double clic, deux onglets).
     * @return bool vrai si le lien était valable
     */
    public static function desinscrire(string $jeton): bool
    {
        $membre = self::jetonValide($jeton);
        if ($membre === null) {
            return false;
        }
        return Db::transaction(static function () use ($jeton, $membre): bool {
            $pris = Db::run('UPDATE calendrier_jetons SET utilise_le = ? WHERE jeton_hash = ? AND utilise_le IS NULL AND expire_le > ?', [now(), hash('sha256', $jeton), now()])->rowCount() === 1;
            if ($pris) {
                Db::run('UPDATE calendrier_recaps SET actif = 0, choisi_le = ? WHERE membre_id = ? AND actif = 1', [now(), $membre]);
            }
            return $pris;
        });
    }

    /** Tâche planifiée : liens de désinscription expirés ou utilisés depuis plus d'un jour. @return int lignes supprimées */
    public static function purger(): int
    {
        return Db::run('DELETE FROM calendrier_jetons WHERE expire_le < ? OR utilise_le < ?', [now(), date('Y-m-d H:i:s', time() - 86400)])->rowCount();
    }

    /** Export du compte (RGPD art. 15 et 20) : le choix du récap et sa date. @return array<string, mixed> */
    public static function exporter(int $membre): array
    {
        $l = Db::run('SELECT actif, choisi_le FROM calendrier_recaps WHERE membre_id = ?', [$membre])->fetch();
        return ['recap_par_email' => $l !== false && (int) $l['actif'] === 1, 'choisi_le' => $l !== false ? (string) $l['choisi_le'] : null];
    }
}
