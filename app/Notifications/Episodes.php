<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Notifications;

use App\Calendrier\Calendrier;
use App\Core\Db;
use App\Oeuvres\Catalogue;

/**
 * Notifications de nouveaux épisodes (fin de F25) : le jour où une série ou un anime suivi (mêmes règles que le
 * calendrier, App\Calendrier\Calendrier::suivies) a un épisode qui sort, une notification groupée, une seule par jour
 * et par membre, au premier passage de la tâche planifiée entre notifications.heure_debut et heure_fin (Europe/Paris).
 * - Dates lues dans le cache des fiches (aucun appel à TMDB ici : la tâche du calendrier les a rafraîchies juste avant).
 * - Le jour est réservé par une écriture unique (membre, jour) AVANT l'envoi : une tâche relancée ne renvoie rien.
 *   Un membre sans sortie ce jour-là reçoit aussi sa ligne (vide) : il n'est plus relu de la journée.
 * - Seuls les membres qui ont au moins un appareil abonné sont lus : sans appareil (réglage coupé), rien.
 * - Le push ne porte rien ; le texte (titres de TMDB, codes d'épisode, jamais un titre ni un résumé d'épisode) est
 *   gardé ici et relu par l'appareil (dernieres()), puis supprimé après notifications.garder_jours jours.
 */
final class Episodes
{
    /** Texte montré si l'appareil ne retrouve pas sa notification (relue trop tard, compte supprimé entre-temps). */
    public const GENERIQUE = ['titre' => 'Kinzo', 'corps' => 'Regarde ton calendrier : de nouveaux épisodes de tes séries sont peut-être sortis.', 'lien' => '/calendrier/'];

    /** Tâche planifiée (scripts/cron.php) : envois du jour, puis purge. */
    public static function tache(): string
    {
        if (!Vapid::disponible()) {
            return 'clés VAPID absentes, rien à faire';
        }
        $envoyes = self::envoyer();
        $purges = self::purger();
        return $envoyes . ' notification(s) envoyée(s), ' . $purges . ' ancienne(s) supprimée(s)';
    }

    /** Vrai pendant la plage d'envoi du jour. */
    public static function heureVenue(): bool
    {
        $heure = (int) Calendrier::maintenant()->format('G');
        return $heure >= (int) config('notifications.heure_debut', 18) && $heure < (int) config('notifications.heure_fin', 22);
    }

    /** @return int membres notifiés (au moins un appareil a reçu le push) */
    public static function envoyer(?int $lot = null): int
    {
        if (!Vapid::disponible() || !self::heureVenue()) {
            return 0;
        }
        $jour = Calendrier::aujourdhui()->format('Y-m-d');
        $membres = Db::run(
            'SELECT DISTINCT a.membre_id FROM notifications_abonnements a JOIN membres m ON m.id = a.membre_id'
            . ' WHERE m.confirme_le IS NOT NULL AND NOT EXISTS (SELECT 1 FROM notifications_envois e WHERE e.membre_id = a.membre_id AND e.jour = ?)'
            . ' ORDER BY a.membre_id LIMIT ' . max(1, $lot ?? (int) config('notifications.lot', 30)),
            [$jour]
        )->fetchAll(\PDO::FETCH_COLUMN);
        $ttl = self::ttl();
        $notifies = 0;
        foreach ($membres as $membre) {
            $membre = (int) $membre;
            $sorties = Calendrier::lire($membre, Calendrier::aujourdhui(), 1, 0)['jours'][0]['sorties'] ?? [];
            $message = self::composer($sorties);
            if (!self::reserver($membre, $jour, $message)) {
                continue;
            }
            if ($message === null) {
                continue;
            }
            $recu = false;
            foreach (Abonnements::duMembre($membre) as $a) {
                try {
                    $resultat = Push::envoyer($a['endpoint'], $ttl);
                } catch (\RuntimeException $e) {
                    error_log('Notifications : envoi impossible (' . $e->getMessage() . ').');
                    $resultat = Push::ECHEC;
                }
                Abonnements::noter($a['id'], $resultat);
                $recu = $recu || $resultat === Push::OK;
            }
            $notifies += $recu ? 1 : 0;
        }
        return $notifies;
    }

    /**
     * Texte de la notification des sorties du jour, null s'il n'y en a pas. Une série : son titre, ses épisodes, lien
     * vers sa fiche. Plusieurs : les trois premières nommées, lien vers le calendrier.
     * @param list<array<string, mixed>> $sorties sorties d'un jour de Calendrier::lire
     * @return array{titre: string, corps: string, lien: string}|null
     */
    public static function composer(array $sorties): ?array
    {
        if ($sorties === []) {
            return null;
        }
        $parSerie = [];
        foreach ($sorties as $s) {
            $parSerie[(int) $s['oeuvre']['tmdb_id']][] = $s;
        }
        $codes = static fn (array $liste): string => implode(', ', array_map(static fn (array $s): string => Calendrier::code((int) $s['saison'], $s['debut'], $s['fin']), $liste));
        if (count($parSerie) === 1) {
            $liste = array_values($parSerie)[0];
            $o = $liste[0]['oeuvre'];
            $plusieurs = count($liste) > 1 || ($liste[0]['fin'] !== null && $liste[0]['fin'] > $liste[0]['debut']);
            $debut = match (true) {
                !empty($liste[0]['nouvelleSaison']) && (int) $liste[0]['saison'] === 1 => 'Début de la série aujourd\'hui : ',
                !empty($liste[0]['nouvelleSaison']) => 'Nouvelle saison aujourd\'hui : ',
                $plusieurs => 'Nouveaux épisodes aujourd\'hui : ',
                default => 'Nouvel épisode aujourd\'hui : ',
            };
            return ['titre' => self::texte((string) $o['titre'], 80), 'corps' => self::texte($debut . $codes($liste), 200), 'lien' => Catalogue::lien((string) $o['type'], (int) $o['tmdb_id'])];
        }
        $noms = [];
        foreach (array_slice($parSerie, 0, 3, true) as $liste) {
            $noms[] = self::texte((string) $liste[0]['oeuvre']['titre'], 60) . ' (' . $codes($liste) . ')';
        }
        $reste = count($parSerie) - count($noms);
        $corps = $reste > 0 ? implode(', ', $noms) . ' et ' . $reste . ($reste > 1 ? ' autres' : ' autre') : self::liste($noms);
        return ['titre' => count($parSerie) . ' de tes séries ont du nouveau aujourd\'hui', 'corps' => self::texte($corps, 240), 'lien' => '/calendrier/'];
    }

    /**
     * Dernière notification du membre (relue par son appareil à la réception du push) : celle du jour, sinon le texte
     * générique. @return array{titre: string, corps: string, lien: string}
     */
    public static function derniere(int $membre): array
    {
        $l = Db::run('SELECT titre, corps, lien FROM notifications_envois WHERE membre_id = ? AND jour = ? AND titre IS NOT NULL',
            [$membre, Calendrier::aujourdhui()->format('Y-m-d')])->fetch();
        return $l ? ['titre' => (string) $l['titre'], 'corps' => (string) $l['corps'], 'lien' => (string) $l['lien']] : self::GENERIQUE;
    }

    /** Lignes de plus de notifications.garder_jours jours. @return int lignes supprimées */
    public static function purger(): int
    {
        $limite = Calendrier::aujourdhui()->modify('-' . max(1, (int) config('notifications.garder_jours', 30)) . ' day')->format('Y-m-d');
        return Db::run('DELETE FROM notifications_envois WHERE jour < ?', [$limite])->rowCount();
    }

    // ---------------------------------------------------------------- interne

    /** Réserve le jour du membre (contrainte unique membre, jour). Faux si un autre passage l'a déjà pris. @param array{titre: string, corps: string, lien: string}|null $message */
    private static function reserver(int $membre, string $jour, ?array $message): bool
    {
        try {
            Db::run('INSERT INTO notifications_envois (membre_id, jour, titre, corps, lien, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
                [$membre, $jour, $message['titre'] ?? null, $message['corps'] ?? null, $message['lien'] ?? null, now()]);
            return true;
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }

    /** Secondes jusqu'à minuit à Paris (au moins 10 minutes). */
    private static function ttl(): int
    {
        $maintenant = Calendrier::maintenant();
        return max(600, Calendrier::aujourdhui()->modify('+1 day')->getTimestamp() - $maintenant->getTimestamp());
    }

    /** Texte d'une ligne, sans caractère de contrôle, coupé proprement. */
    private static function texte(string $texte, int $max): string
    {
        $texte = trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $texte));
        return mb_strlen($texte) > $max ? rtrim(mb_substr($texte, 0, $max - 1)) . '…' : $texte;
    }

    /** « A », « A et B », « A, B et C ». @param list<string> $noms */
    private static function liste(array $noms): string
    {
        $dernier = array_pop($noms);
        return $noms === [] ? (string) $dernier : implode(', ', $noms) . ' et ' . $dernier;
    }
}
