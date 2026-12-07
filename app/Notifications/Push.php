<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Notifications;

/**
 * Envoi d'un push sans contenu (RFC 8030) au service de push d'un navigateur : POST vide, signé par VAPID, sans
 * chiffrement de charge utile (il n'y en a pas). Le service réveille le service worker de l'appareil, qui relit sa
 * notification chez Kinzo (/notifications/dernieres/). Flux HTTPS de PHP (extension openssl), comme App\Oeuvres\Tmdb :
 * ni curl, ni proc_open, ni shell, ni bibliothèque.
 * - 201 (ou 200, 202) : reçu. 404, 410 : l'appareil s'est désabonné, abonnement à supprimer. Autre statut, panne
 *   réseau ou délai : échec compté (Abonnements::noter).
 * - TTL : jusqu'à la fin du jour à Paris (une notification « aujourd'hui » n'arrive jamais le lendemain).
 * - Topic : une notification pas encore remise est remplacée par la suivante, jamais empilée.
 */
final class Push
{
    public const OK = 'ok';
    public const PARTI = 'parti';
    public const ECHEC = 'echec';

    /**
     * Transport remplacé par les tests (faux service de push) : callable(string $url, list<string> $entetes): int statut.
     * null : vraie requête HTTPS.
     * @var (callable(string, list<string>): int)|null
     */
    public static $transport = null;

    /** Envoie un push vide à cette adresse. @return self::OK|self::PARTI|self::ECHEC */
    public static function envoyer(string $endpoint, int $ttl, ?int $instant = null): string
    {
        if (!Abonnements::hoteAccepte($endpoint)) {
            return self::PARTI;
        }
        $entetes = [
            'Authorization: ' . Vapid::entete($endpoint, $instant),
            'TTL: ' . max(0, min(86400, $ttl)),
            'Urgency: normal',
            'Topic: nouveaux-episodes',
            'Content-Length: 0',
        ];
        $statut = self::$transport !== null ? (int) (self::$transport)($endpoint, $entetes) : self::http($endpoint, $entetes, (int) config('notifications.delai', 8));
        return match (true) {
            $statut >= 200 && $statut < 300 => self::OK,
            $statut === 404 || $statut === 410 => self::PARTI,
            default => self::ECHEC,
        };
    }

    /**
     * POST vide, sans suivre de redirection. Statut HTTP, 0 si la connexion échoue ou dépasse le délai.
     * @param list<string> $entetes
     */
    public static function http(string $url, array $entetes, int $delai): int
    {
        $wrapper = (string) parse_url($url, PHP_URL_SCHEME);
        if (!in_array($wrapper, stream_get_wrappers(), true)) {
            error_log('Notifications : flux ' . $wrapper . ' indisponible (extension openssl de PHP).');
            return 0;
        }
        $contexte = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $entetes),
                'content' => '',
                'user_agent' => 'Kinzo (+https://kinzo.kouzia.com)',
                'timeout' => max(1, $delai),
                'follow_location' => 0,
                'ignore_errors' => true,
                'protocol_version' => 1.1,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        // Avertissement de connexion (DNS, délai, certificat) : journalisé sans l'adresse (elle identifie l'appareil).
        $erreur = null;
        set_error_handler(static function (int $niveau, string $message) use (&$erreur): bool {
            $erreur = preg_replace('/https?:\/\/\S+/', '[adresse]', $message);
            return true;
        });
        try {
            $flux = fopen($url, 'rb', false, $contexte);
        } finally {
            restore_error_handler();
        }
        if ($flux === false) {
            error_log('Notifications : service de push injoignable' . ($erreur !== null ? ' (' . $erreur . ')' : '') . '.');
            return 0;
        }
        try {
            stream_get_contents($flux, 8192);
            $meta = stream_get_meta_data($flux);
        } finally {
            fclose($flux);
        }
        if (!empty($meta['timed_out'])) {
            return 0;
        }
        $statut = 0;
        foreach ((array) ($meta['wrapper_data'] ?? []) as $ligne) {
            if (is_string($ligne) && preg_match('#^HTTP/\S+\s+(\d{3})#', $ligne, $m) === 1) {
                $statut = (int) $m[1];
            }
        }
        return $statut;
    }
}
