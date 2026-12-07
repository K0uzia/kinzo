<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Notifications;

use App\Core\Db;

/**
 * Appareils abonnés aux notifications (Web Push), table notifications_abonnements (migration 500).
 * - Adresse d'envoi (endpoint) acceptée seulement en HTTPS, port 443, sur un service de push connu des navigateurs
 *   (config notifications.services) : Kinzo n'envoie jamais de requête vers un autre hôte.
 * - Clés du navigateur (p256dh, auth) gardées et vérifiées même sans contenu chiffré : le secret auth, connu du seul
 *   navigateur et de Kinzo (jamais du service de push), identifie l'appareil quand il relit sa notification.
 * - Un appareil, un compte : le même navigateur réabonné par un autre compte passe à ce compte.
 * - Plafond par compte (notifications.max_abonnements). Tout part avec le compte (cascade) ; l'export du compte liste
 *   les appareils.
 */
final class Abonnements
{
    public const TROP = 'Tu as déjà le nombre maximal d\'appareils abonnés : retires-en un dans la liste ci-dessous.';
    public const INVALIDE = 'Ce navigateur a renvoyé un abonnement illisible. Réessaie, ou utilise un autre navigateur.';

    /** Vrai si l'adresse est en HTTPS sur un service de push de la liste, sans identifiant, port ni fragment. */
    public static function hoteAccepte(string $endpoint): bool
    {
        if ($endpoint === '' || strlen($endpoint) > 2048 || preg_match('/[\x00-\x20\x7f-\xff]/', $endpoint) === 1) {
            return false;
        }
        $p = parse_url($endpoint);
        if (!is_array($p) || strtolower((string) ($p['scheme'] ?? '')) !== 'https' || isset($p['user']) || isset($p['pass']) || isset($p['fragment'])
            || (isset($p['port']) && (int) $p['port'] !== 443) || !isset($p['host']) || ($p['path'] ?? '') === '') {
            return false;
        }
        $hote = strtolower((string) $p['host']);
        if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $hote) !== 1) {
            return false;
        }
        foreach ((array) config('notifications.services', []) as $service) {
            $service = strtolower((string) $service);
            if ($service === '') {
                continue;
            }
            if (str_starts_with($service, '.') ? str_ends_with($hote, $service) && strlen($hote) > strlen($service) : $hote === $service) {
                return true;
            }
        }
        return false;
    }

    /**
     * Abonnement envoyé par le navigateur (PushSubscription.toJSON) : adresse acceptée, p256dh point P-256 de
     * 65 octets, auth de 16 octets, en base64url.
     * @param array<string, mixed> $saisie endpoint, p256dh, auth
     * @return array{endpoint: string, p256dh: string, auth: string}|null
     */
    public static function valider(array $saisie): ?array
    {
        $endpoint = is_string($saisie['endpoint'] ?? null) ? trim($saisie['endpoint']) : '';
        $p256dh = is_string($saisie['p256dh'] ?? null) ? trim($saisie['p256dh']) : '';
        $auth = is_string($saisie['auth'] ?? null) ? trim($saisie['auth']) : '';
        if (!self::hoteAccepte($endpoint)) {
            return null;
        }
        $point = Vapid::deb64($p256dh);
        $secret = Vapid::deb64($auth);
        if ($point === null || strlen($point) !== 65 || $point[0] !== "\x04" || $secret === null || strlen($secret) !== 16) {
            return null;
        }
        return ['endpoint' => $endpoint, 'p256dh' => Vapid::b64($point), 'auth' => Vapid::b64($secret)];
    }

    /**
     * Enregistre l'appareil pour le membre (ou met à jour ses clés). @param array<string, mixed> $saisie
     * @return string|null message d'erreur, null si l'appareil est abonné
     */
    public static function enregistrer(int $membre, array $saisie, string $agent): ?string
    {
        $a = self::valider($saisie);
        if ($a === null) {
            return self::INVALIDE;
        }
        $empreinte = hash('sha256', $a['endpoint']);
        return Db::transaction(static function () use ($membre, $a, $empreinte, $agent): ?string {
            $existant = Db::run('SELECT id FROM notifications_abonnements WHERE endpoint_hash = ?', [$empreinte])->fetchColumn();
            if ($existant !== false) {
                Db::run('UPDATE notifications_abonnements SET membre_id = ?, cle_p256dh = ?, cle_auth = ?, appareil = ?, echecs = 0 WHERE id = ?',
                    [$membre, $a['p256dh'], $a['auth'], self::appareil($agent), (int) $existant]);
                return null;
            }
            $nombre = (int) Db::run('SELECT COUNT(*) FROM notifications_abonnements WHERE membre_id = ?', [$membre])->fetchColumn();
            if ($nombre >= max(1, (int) config('notifications.max_abonnements', 10))) {
                return self::TROP;
            }
            Db::run('INSERT INTO notifications_abonnements (membre_id, endpoint, endpoint_hash, cle_p256dh, cle_auth, appareil, cree_le, echecs) VALUES (?, ?, ?, ?, ?, ?, ?, 0)',
                [$membre, $a['endpoint'], $empreinte, $a['p256dh'], $a['auth'], self::appareil($agent), now()]);
            return null;
        });
    }

    /** Retire un appareil du membre, par son numéro de la liste. */
    public static function retirer(int $membre, int $id): bool
    {
        return Db::run('DELETE FROM notifications_abonnements WHERE id = ? AND membre_id = ?', [$id, $membre])->rowCount() === 1;
    }

    /** Retire l'appareil du membre qui a cette adresse d'envoi (« Couper sur cet appareil »). */
    public static function retirerAdresse(int $membre, string $endpoint): bool
    {
        return Db::run('DELETE FROM notifications_abonnements WHERE endpoint_hash = ? AND membre_id = ?', [hash('sha256', trim($endpoint)), $membre])->rowCount() === 1;
    }

    /**
     * Appareils du membre, le plus récent d'abord ; empreinte : SHA-256 de l'adresse d'envoi, pour que la page
     * reconnaisse « cet appareil » sans que l'adresse elle-même soit écrite dans la page.
     * @return list<array{id: int, appareil: string, cree_le: string, empreinte: string}>
     */
    public static function liste(int $membre): array
    {
        $lignes = Db::run('SELECT id, appareil, cree_le, endpoint_hash FROM notifications_abonnements WHERE membre_id = ? ORDER BY cree_le DESC, id DESC', [$membre])->fetchAll();
        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'appareil' => (string) $l['appareil'], 'cree_le' => (string) $l['cree_le'], 'empreinte' => (string) $l['endpoint_hash']], $lignes);
    }

    /**
     * Membre de l'appareil qui relit sa notification : adresse d'envoi et secret auth du navigateur (comparé en temps
     * constant), null s'ils ne correspondent à aucun abonnement.
     */
    public static function membreDe(string $endpoint, string $auth): ?int
    {
        if (!self::hoteAccepte(trim($endpoint)) || Vapid::deb64(trim($auth)) === null) {
            return null;
        }
        $l = Db::run('SELECT membre_id, cle_auth FROM notifications_abonnements WHERE endpoint_hash = ?', [hash('sha256', trim($endpoint))])->fetch();
        if (!$l || !hash_equals((string) $l['cle_auth'], Vapid::b64((string) Vapid::deb64(trim($auth))))) {
            return null;
        }
        return (int) $l['membre_id'];
    }

    /** @return list<array{id: int, endpoint: string, echecs: int}> */
    public static function duMembre(int $membre): array
    {
        $lignes = Db::run('SELECT id, endpoint, echecs FROM notifications_abonnements WHERE membre_id = ? ORDER BY id', [$membre])->fetchAll();
        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'endpoint' => (string) $l['endpoint'], 'echecs' => (int) $l['echecs']], $lignes);
    }

    /** Résultat d'un envoi : succès noté, appareil parti (404, 410) supprimé, échec compté puis abonnement retiré au-delà du plafond. */
    public static function noter(int $id, string $resultat): void
    {
        match ($resultat) {
            Push::OK => Db::run('UPDATE notifications_abonnements SET dernier_succes = ?, echecs = 0 WHERE id = ?', [now(), $id]),
            Push::PARTI => Db::run('DELETE FROM notifications_abonnements WHERE id = ?', [$id]),
            default => self::echec($id),
        };
    }

    /** Nom court de l'appareil, tiré de l'agent du navigateur (navigateur et système), jamais l'agent entier. */
    public static function appareil(string $agent): string
    {
        $navigateur = match (true) {
            str_contains($agent, 'SamsungBrowser/') => 'Samsung Internet',
            str_contains($agent, 'Edg/') || str_contains($agent, 'EdgA/') || str_contains($agent, 'EdgiOS/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/') || str_contains($agent, 'FxiOS/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Navigateur',
        };
        $systeme = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'CrOS') => 'Chromebook',
            str_contains($agent, 'Linux') => 'Linux',
            default => '',
        };
        return $systeme === '' ? $navigateur : $navigateur . ' sur ' . $systeme;
    }

    /** Export du compte (RGPD art. 15 et 20) : appareils et dates, sans adresse d'envoi ni clé. @return list<array<string, mixed>> */
    public static function exporter(int $membre): array
    {
        $lignes = Db::run('SELECT appareil, cree_le, dernier_succes FROM notifications_abonnements WHERE membre_id = ? ORDER BY cree_le', [$membre])->fetchAll();
        return array_map(static fn (array $l): array => ['appareil' => (string) $l['appareil'], 'abonne_le' => (string) $l['cree_le'],
            'derniere_notification' => $l['dernier_succes'] !== null ? (string) $l['dernier_succes'] : null], $lignes);
    }

    private static function echec(int $id): void
    {
        Db::run('UPDATE notifications_abonnements SET echecs = echecs + 1 WHERE id = ?', [$id]);
        // Seuil comparé en PHP (rule lecons-securite : un paramètre lié en texte peut fausser la comparaison SQL).
        $echecs = Db::run('SELECT echecs FROM notifications_abonnements WHERE id = ?', [$id])->fetchColumn();
        if ($echecs !== false && (int) $echecs >= max(1, (int) config('notifications.max_echecs', 5))) {
            Db::run('DELETE FROM notifications_abonnements WHERE id = ?', [$id]);
        }
    }
}
