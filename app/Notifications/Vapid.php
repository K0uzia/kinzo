<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Notifications;

/**
 * Identification de Kinzo auprès des services de push (VAPID, RFC 8292) : jeton JWT ES256 (RFC 7515, 7518) signé par
 * la clé privée P-256 du site avec openssl_sign, signature DER convertie en R||S de 64 octets (RFC 7518, 3.4).
 * Clés : point public non compressé (65 octets) et scalaire privé (32 octets), en base64url sans remplissage. Source :
 * la paire créée depuis l'administration (Système, « Créer les clés » : App\Admin\Reglages, clé privée chiffrée au
 * repos), branchée par app/bootstrap.php sur $fournisseur ; sinon, en repli, VAPID_PUBLIC_KEY et VAPID_PRIVATE_KEY du
 * .env du serveur (scripts/vapid.php les crée et les affiche une fois).
 * Clé absente, mal formée, ou qui ne forme pas une paire avec l'autre (vérifié par une signature d'essai) : fonction
 * absente, disponible() est faux et rien n'est envoyé ni proposé.
 */
final class Vapid
{
    /** En-tête DER d'une clé publique P-256 (SubjectPublicKeyInfo, RFC 5480) ; le point de 65 octets suit. */
    private const SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    /** Clé privée P-256 (ECPrivateKey, RFC 5915) : version 1, scalaire de 32 octets, courbe, puis point public. */
    private const SEC1_DEBUT = '30770201010420';
    private const SEC1_MILIEU = 'a00a06082a8648ce3d030107a144034200';
    /** Durée de vie d'un jeton : 12 h (24 h au plus, RFC 8292, 2). */
    public const DUREE = 43200;

    /** @var array{public: string, prive: string}|false|null clés lues (octets bruts), false si absentes ou refusées */
    private static array|false|null $cles = null;

    /** Paire enregistrée par l'administration (base64url), lue avant le .env. @var (callable(): ?array{public: string, prive: string})|null */
    public static $fournisseur = null;

    /** Oublie les clés lues (tests, changement du .env sans redémarrage). */
    public static function oublier(): void
    {
        self::$cles = null;
    }

    public static function disponible(): bool
    {
        return self::cles() !== null;
    }

    /** Clé publique en base64url (applicationServerKey du navigateur), null sans clés valides. */
    public static function clePublique(): ?string
    {
        $c = self::cles();
        return $c === null ? null : self::b64($c['public']);
    }

    /**
     * En-tête Authorization d'un envoi vers ce service de push : « vapid t=<jeton>, k=<clé publique> ».
     * @throws \RuntimeException sans clés valides
     */
    public static function entete(string $endpoint, ?int $instant = null): string
    {
        $c = self::cles() ?? throw new \RuntimeException('clés VAPID absentes ou invalides');
        return 'vapid t=' . self::jeton($endpoint, $instant) . ', k=' . self::b64($c['public']);
    }

    /** Jeton JWT ES256 pour l'origine du service de push (aud), valable DUREE secondes. */
    public static function jeton(string $endpoint, ?int $instant = null): string
    {
        $c = self::cles() ?? throw new \RuntimeException('clés VAPID absentes ou invalides');
        $p = parse_url($endpoint);
        if (!is_array($p) || ($p['scheme'] ?? '') === '' || ($p['host'] ?? '') === '') {
            throw new \InvalidArgumentException('adresse du service de push illisible');
        }
        $aud = strtolower((string) $p['scheme']) . '://' . strtolower((string) $p['host']) . (isset($p['port']) ? ':' . (int) $p['port'] : '');
        $entete = self::b64((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $charge = self::b64((string) json_encode([
            'aud' => $aud,
            'exp' => ($instant ?? time()) + self::DUREE,
            'sub' => (string) config('notifications.contact', 'mailto:kinzo@kouzia.com'),
        ], JSON_UNESCAPED_SLASHES));
        $signe = $entete . '.' . $charge;
        $der = self::signer($signe, self::pemPrive($c['prive'], $c['public']));
        return $signe . '.' . self::b64(self::derVersBrut($der));
    }

    /**
     * Nouvelle paire de clés P-256 (scripts/vapid.php). Rien n'est écrit : l'appelant les affiche une fois.
     * @return array{public: string, prive: string} base64url
     */
    public static function generer(): array
    {
        if (!extension_loaded('openssl')) {
            throw new \RuntimeException('extension openssl de PHP absente');
        }
        $cle = self::sansAvertissement(static fn () => openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']));
        if ($cle === false) {
            // OpenSSL sans fichier de configuration (PHP sous Windows) : création directe sur la courbe.
            $cle = self::sansAvertissement(static fn () => openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1']]));
        }
        $details = $cle !== false ? openssl_pkey_get_details($cle) : false;
        $ec = is_array($details) ? ($details['ec'] ?? null) : null;
        if (!is_array($ec) || !isset($ec['d'], $ec['x'], $ec['y'])) {
            throw new \RuntimeException('création de la paire de clés impossible : ' . self::erreurOpenssl());
        }
        $pad = static fn (string $o): string => str_pad($o, 32, "\0", STR_PAD_LEFT);
        $public = "\x04" . $pad((string) $ec['x']) . $pad((string) $ec['y']);
        $prive = $pad((string) $ec['d']);
        if (!self::paire($public, $prive)) {
            throw new \RuntimeException('la paire créée ne se vérifie pas');
        }
        return ['public' => self::b64($public), 'prive' => self::b64($prive)];
    }

    // ---------------------------------------------------------------- formats

    public static function b64(string $octets): string
    {
        return rtrim(strtr(base64_encode($octets), '+/', '-_'), '=');
    }

    /** base64url strict (alphabet seul, sans remplissage ni espace), null sinon. */
    public static function deb64(string $texte): ?string
    {
        if ($texte === '' || preg_match('/^[A-Za-z0-9_-]+$/', $texte) !== 1 || strlen($texte) % 4 === 1) {
            return null;
        }
        $octets = base64_decode(strtr($texte, '-_', '+/'), true);
        return $octets === false ? null : $octets;
    }

    /** Clé publique PEM d'un point P-256 non compressé de 65 octets. */
    public static function pemPublic(string $point): string
    {
        return self::pem('PUBLIC KEY', (string) hex2bin(self::SPKI) . $point);
    }

    /** Clé privée PEM (SEC 1) d'un scalaire de 32 octets et de son point public. */
    public static function pemPrive(string $scalaire, string $point): string
    {
        return self::pem('EC PRIVATE KEY', (string) hex2bin(self::SEC1_DEBUT) . $scalaire . (string) hex2bin(self::SEC1_MILIEU) . $point);
    }

    /** Signature ECDSA DER (SEQUENCE de deux INTEGER) vers R||S de 64 octets. */
    public static function derVersBrut(string $der): string
    {
        $i = 0;
        $octet = static function () use ($der, &$i): int {
            if ($i >= strlen($der)) {
                throw new \RuntimeException('signature DER tronquée');
            }
            return ord($der[$i++]);
        };
        if ($octet() !== 0x30) {
            throw new \RuntimeException('signature DER illisible');
        }
        $longueur = $octet();
        if ($longueur & 0x80) {
            $n = $longueur & 0x7f;
            $longueur = 0;
            while ($n-- > 0) {
                $longueur = ($longueur << 8) | $octet();
            }
        }
        $brut = '';
        for ($k = 0; $k < 2; $k++) {
            if ($octet() !== 0x02) {
                throw new \RuntimeException('signature DER illisible');
            }
            $l = $octet();
            if ($l < 1 || $l > 33 || $i + $l > strlen($der)) {
                throw new \RuntimeException('signature DER illisible');
            }
            $entier = ltrim(substr($der, $i, $l), "\0");
            $i += $l;
            if (strlen($entier) > 32) {
                throw new \RuntimeException('signature DER illisible');
            }
            $brut .= str_pad($entier, 32, "\0", STR_PAD_LEFT);
        }
        return $brut;
    }

    /** R||S de 64 octets vers signature DER (vérification par openssl_verify). */
    public static function brutVersDer(string $brut): string
    {
        if (strlen($brut) !== 64) {
            throw new \InvalidArgumentException('signature brute de 64 octets attendue');
        }
        $corps = '';
        foreach ([substr($brut, 0, 32), substr($brut, 32)] as $entier) {
            $entier = ltrim($entier, "\0");
            if ($entier === '' || (ord($entier[0]) & 0x80)) {
                $entier = "\0" . $entier;
            }
            $corps .= "\x02" . chr(strlen($entier)) . $entier;
        }
        return "\x30" . chr(strlen($corps)) . $corps;
    }

    // ---------------------------------------------------------------- interne

    /** @return array{public: string, prive: string}|null */
    private static function cles(): ?array
    {
        if (self::$cles === null) {
            $base = self::$fournisseur !== null ? (self::$fournisseur)() : null;
            self::$cles = $base !== null ? self::lire($base['public'], $base['prive']) : false;
            if (self::$cles === false) {
                self::$cles = self::lire((string) ($_ENV['VAPID_PUBLIC_KEY'] ?? ''), (string) ($_ENV['VAPID_PRIVATE_KEY'] ?? ''));
            }
        }
        return self::$cles === false ? null : self::$cles;
    }

    /** @return array{public: string, prive: string}|false */
    private static function lire(string $public, string $prive): array|false
    {
        if ($public === '' && $prive === '') {
            return false;
        }
        $point = self::deb64(trim($public));
        $scalaire = self::deb64(trim($prive));
        if (!extension_loaded('openssl') || $point === null || strlen($point) !== 65 || $point[0] !== "\x04" || $scalaire === null || strlen($scalaire) !== 32) {
            error_log('Notifications : clés VAPID absentes ou mal formées (VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY, extension openssl) ; notifications coupées.');
            return false;
        }
        if (!self::paire($point, $scalaire)) {
            error_log('Notifications : VAPID_PUBLIC_KEY et VAPID_PRIVATE_KEY ne forment pas une paire ; notifications coupées.');
            return false;
        }
        return ['public' => $point, 'prive' => $scalaire];
    }

    /** Vrai si une signature d'essai par la clé privée se vérifie par la clé publique. */
    private static function paire(string $point, string $scalaire): bool
    {
        try {
            $der = self::signer('kinzo', self::pemPrive($scalaire, $point));
        } catch (\RuntimeException) {
            return false;
        }
        $public = openssl_pkey_get_public(self::pemPublic($point));
        return $public !== false && openssl_verify('kinzo', $der, $public, OPENSSL_ALGO_SHA256) === 1;
    }

    private static function signer(string $texte, string $pem): string
    {
        $cle = self::sansAvertissement(static fn () => openssl_pkey_get_private($pem));
        $signature = '';
        if ($cle === false || !openssl_sign($texte, $signature, $cle, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('signature VAPID impossible : ' . self::erreurOpenssl());
        }
        return (string) $signature;
    }

    private static function pem(string $type, string $der): string
    {
        return "-----BEGIN $type-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END $type-----\n";
    }

    /** Appel OpenSSL dont l'avertissement éventuel (configuration absente) est gardé hors de l'écran : false renvoyé. */
    private static function sansAvertissement(callable $appel): mixed
    {
        set_error_handler(static fn (): bool => true);
        try {
            return $appel();
        } finally {
            restore_error_handler();
        }
    }

    private static function erreurOpenssl(): string
    {
        $messages = [];
        while (($m = openssl_error_string()) !== false) {
            $messages[] = $m;
        }
        return $messages === [] ? 'erreur inconnue' : implode(' ; ', array_slice($messages, 0, 3));
    }
}
