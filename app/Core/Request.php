<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Adresse IP du visiteur et HTTPS, sans croire les en-têtes que n'importe qui peut envoyer.
 * Par défaut : REMOTE_ADDR et la variable HTTPS du serveur, rien d'autre.
 * Derrière un mandataire inverse (CDN, répartiteur) : réglage saisi dans l'administration ($fournisseur, posé par
 * app/bootstrap.php), sinon TRUSTED_PROXIES du .env (config security.trusted_proxies) ; « cloudflare » pour les plages
 * officielles de Cloudflare (config/cloudflare.php) et, ou, des IP ou plages CIDR.
 * Les en-têtes de transfert ne sont lus que si la connexion elle-même (REMOTE_ADDR) vient d'une plage déclarée :
 * CF-Connecting-IP seulement d'une adresse de Cloudflare, X-Forwarded-For et X-Forwarded-Proto d'un mandataire déclaré.
 * Une requête envoyée en direct au serveur avec ces en-têtes garde donc sa propre adresse (rule lecons-securite).
 */
final class Request
{
    /** @var ?array{cloudflare: list<string>, autres: list<string>} plages déclarées, lues une fois */
    private static ?array $plages = null;

    /** Origine des plages lues : « administration », « env » ou « aucun ». */
    private static string $origine = 'aucun';

    /** Réglage saisi dans l'administration (forme de TRUSTED_PROXIES), lu avant le .env. @var (callable(): ?string)|null */
    public static $fournisseur = null;

    public static function ip(): string
    {
        return self::lire()['ip'];
    }

    public static function isHttps(): bool
    {
        if (($_SERVER['HTTPS'] ?? '') !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        return self::fromTrustedProxy() && strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https';
    }

    /** Hôte demandé, en minuscules, avec le port s'il est donné ; chaîne vide s'il est malformé. */
    public static function host(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        return preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9.-]+)(:\d{1,5})?$/', $host) === 1 ? $host : '';
    }

    /**
     * État de la requête en cours, pour le diagnostic de l'administration (/admin/systeme/), sans aucune adresse en clair :
     * la connexion vient-elle de Cloudflare, Cloudflare est-il déclaré, quels en-têtes de transfert sont présents, d'où
     * vient l'adresse retenue (« connexion », « cf-connecting-ip » ou « x-forwarded-for ») et HTTPS vu par l'application.
     * @return array{cloudflare: bool, cloudflareDeclare: bool, autres: int, enteteCloudflare: bool, enteteTransfert: bool, source: string, ip: string, https: bool, origine: string}
     */
    public static function diagnostic(): array
    {
        $plages = self::plages();
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $lu = self::lire();
        return [
            'cloudflare' => self::dansUne($remote, (array) config('security.cloudflare', [])),
            'cloudflareDeclare' => $plages['cloudflare'] !== [],
            'autres' => count($plages['autres']),
            'enteteCloudflare' => trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '')) !== '',
            'enteteTransfert' => trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')) !== '',
            'source' => $lu['source'],
            'ip' => $lu['ip'],
            'https' => self::isHttps(),
            'origine' => self::$origine,
        ];
    }

    /**
     * Lit un réglage TRUSTED_PROXIES : mots séparés par des virgules ou des espaces ; « cloudflare » (sans casse) donne
     * les plages de Cloudflare, une IP ou une plage CIDR valide est gardée, tout le reste est ignoré. Une liste (ancien
     * réglage de config/app.php) est lue de même.
     * @param string|list<string> $reglage
     * @param list<string> $cloudflare plages de Cloudflare
     * @return array{cloudflare: list<string>, autres: list<string>}
     */
    public static function analyser(string|array $reglage, array $cloudflare): array
    {
        $mots = is_array($reglage) ? array_map('strval', $reglage) : (preg_split('/[\s,;]+/', $reglage) ?: []);
        $plages = ['cloudflare' => [], 'autres' => []];
        foreach ($mots as $mot) {
            $mot = trim($mot);
            if ($mot === '') {
                continue;
            }
            if (strtolower($mot) === 'cloudflare') {
                $plages['cloudflare'] = array_values(array_filter(array_map('strval', $cloudflare), [self::class, 'plageValide']));
            } elseif (self::plageValide($mot)) {
                $plages['autres'][] = $mot;
            }
        }
        $plages['autres'] = array_values(array_unique($plages['autres']));
        return $plages;
    }

    /** IP seule, ou IP/bits avec 0 à 32 bits en IPv4 et 0 à 128 en IPv6. */
    public static function plageValide(string $plage): bool
    {
        [$ip, $bits] = array_pad(explode('/', $plage, 2), 2, null);
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if ($bits === null) {
            return true;
        }
        $max = str_contains((string) $ip, ':') ? 128 : 32;
        return preg_match('/^\d{1,3}$/', $bits) === 1 && (int) $bits <= $max;
    }

    /** Plages déclarées en service (administration ou .env), pour le formulaire de l'administration. @return array{cloudflare: list<string>, autres: list<string>} */
    public static function declarees(): array
    {
        return self::plages();
    }

    /** Réglage remplacé (tests) ; null : retour au réglage de la configuration. */
    public static function declarer(string|array|null $reglage): void
    {
        self::$plages = $reglage === null ? null : self::analyser($reglage, (array) config('security.cloudflare', []));
        self::$origine = $reglage === null ? 'aucun' : 'env';
    }

    /** @return array{ip: string, source: string} */
    private static function lire(): array
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($remote === '') {
            return ['ip' => PHP_SAPI === 'cli' ? 'cli' : '0.0.0.0', 'source' => 'connexion'];
        }
        if (!self::fromTrustedProxy()) {
            return ['ip' => $remote, 'source' => 'connexion'];
        }
        // Cloudflare remplace toujours CF-Connecting-IP par l'adresse qui s'est connectée à lui : lu seulement d'une
        // connexion venue d'une adresse de Cloudflare. Absent (retiré par un autre mandataire) : X-Forwarded-For.
        if (self::dansUne($remote, self::plages()['cloudflare'])) {
            $cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
            if (filter_var($cf, FILTER_VALIDATE_IP) !== false) {
                return ['ip' => $cf, 'source' => 'cf-connecting-ip'];
            }
        }
        // Lecture de droite à gauche : la première adresse qui n'est pas un mandataire de confiance est celle du visiteur.
        $chain = array_reverse(array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))));
        foreach ($chain as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                break;
            }
            if (!self::trusted($ip)) {
                return ['ip' => $ip, 'source' => 'x-forwarded-for'];
            }
        }
        return ['ip' => $remote, 'source' => 'connexion'];
    }

    /** @return array{cloudflare: list<string>, autres: list<string>} */
    private static function plages(): array
    {
        if (self::$plages === null) {
            $saisi = null;
            if (self::$fournisseur !== null) {
                try {
                    $saisi = (self::$fournisseur)();
                } catch (\Throwable) {
                    $saisi = null;
                }
            }
            $env = config('security.trusted_proxies', '');
            self::$plages = self::analyser($saisi ?? $env, (array) config('security.cloudflare', []));
            self::$origine = $saisi !== null ? 'administration' : (self::$plages['cloudflare'] !== [] || self::$plages['autres'] !== [] ? 'env' : 'aucun');
        }
        return self::$plages;
    }

    private static function fromTrustedProxy(): bool
    {
        return self::trusted((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    }

    private static function trusted(string $ip): bool
    {
        $plages = self::plages();
        return self::dansUne($ip, $plages['cloudflare']) || self::dansUne($ip, $plages['autres']);
    }

    /** @param list<string> $plages */
    private static function dansUne(string $ip, array $plages): bool
    {
        foreach ($plages as $range) {
            if (self::inRange($ip, (string) $range)) {
                return true;
            }
        }
        return false;
    }

    private static function inRange(string $ip, string $range): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $range, 2), 2, null);
        if (filter_var($ip, FILTER_VALIDATE_IP) === false || filter_var($subnet, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $ipBin = (string) inet_pton($ip);
        $subnetBin = (string) inet_pton((string) $subnet);
        if (strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }
        $bits = $bits === null ? strlen($ipBin) * 8 : min((int) $bits, strlen($ipBin) * 8);
        $bytes = intdiv($bits, 8);
        if (strncmp($ipBin, $subnetBin, $bytes) !== 0) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xff << (8 - $rest)) & 0xff;
        return (ord($ipBin[$bytes]) & $mask) === (ord($subnetBin[$bytes]) & $mask);
    }
}
