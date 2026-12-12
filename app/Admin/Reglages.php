<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;
use App\Core\Key;
use App\Core\Request;
use App\Notifications\Vapid;

/**
 * Réglages saisis depuis l'administration dans admin_reglages (migration 600), une clé par ligne : clés des notifications
 * (VAPID) et mandataires de confiance. Ils priment sur les variables du .env, qui restent le repli tant que rien n'est
 * saisi (comme les réglages d'envoi, App\Admin\ReglagesEnvoi).
 * - VAPID : clé publique en clair (elle est publique), clé privée chiffrée au repos (XChaCha20-Poly1305, sous-clé HKDF
 *   « vapid » d'APP_KEY, un usage, préfixe « x1: »), jamais réaffichée ni écrite au journal. Lues par
 *   App\Notifications\Vapid (fournisseur posé par app/bootstrap.php) : envoi des notifications et page des réglages.
 * - Mandataires : même syntaxe que TRUSTED_PROXIES (« cloudflare » et, ou, des IP ou plages CIDR), lue par
 *   App\Core\Request avec la même prudence (en-têtes de transfert lus seulement d'une connexion venue d'une plage
 *   déclarée). Plage trop large refusée (moins de /8 en IPv4, de /16 en IPv6 : tout Internet deviendrait de confiance).
 */
final class Reglages
{
    private const VAPID_PUBLIC = 'vapid_public';
    private const VAPID_PRIVE = 'vapid_prive';
    private const MANDATAIRES = 'mandataires';

    public static function lire(string $cle): ?string
    {
        try {
            $v = Db::run('SELECT valeur FROM admin_reglages WHERE cle = ?', [$cle])->fetchColumn();
        } catch (\Throwable) {
            return null; // base sans la migration 600 : variables du .env seulement
        }
        return is_string($v) && $v !== '' ? $v : null;
    }

    public static function ecrire(string $cle, string $valeur): void
    {
        if (Db::run('UPDATE admin_reglages SET valeur = ?, maj_le = ? WHERE cle = ?', [$valeur, now(), $cle])->rowCount() === 0) {
            Db::run('INSERT INTO admin_reglages (cle, valeur, maj_le) VALUES (?, ?, ?)', [$cle, $valeur, now()]);
        }
    }

    public static function effacer(string $cle): bool
    {
        return Db::run('DELETE FROM admin_reglages WHERE cle = ?', [$cle])->rowCount() === 1;
    }

    // ---------------------------------------------------------------- notifications (VAPID)

    /** Fournisseur de Vapid : paire enregistrée ici (clé privée déchiffrée), sinon null (repli sur le .env). @return ?array{public: string, prive: string} */
    public static function vapid(): ?array
    {
        $public = self::lire(self::VAPID_PUBLIC);
        $scelle = self::lire(self::VAPID_PRIVE);
        if ($public === null || $scelle === null) {
            return null;
        }
        $prive = self::ouvrir($scelle, 'vapid');
        return $prive === '' ? null : ['public' => $public, 'prive' => $prive];
    }

    public static function vapidEnregistrees(): bool
    {
        return self::lire(self::VAPID_PUBLIC) !== null && self::lire(self::VAPID_PRIVE) !== null;
    }

    /**
     * Nouvelle paire créée et gardée ici, seulement si aucune paire valable n'est déjà en service (base ou .env) : la
     * changer couperait les appareils abonnés. @return 'ok'|'existantes'|'impossible'
     */
    public static function creerVapid(): string
    {
        Vapid::oublier();
        if (Vapid::disponible()) {
            return 'existantes';
        }
        try {
            $cles = Vapid::generer();
        } catch (\Throwable $e) {
            error_log('Notifications : création des clés depuis l\'administration impossible : ' . $e->getMessage());
            return 'impossible';
        }
        self::ecrire(self::VAPID_PUBLIC, $cles['public']);
        self::ecrire(self::VAPID_PRIVE, self::sceller($cles['prive'], 'vapid'));
        Vapid::oublier();
        return Vapid::disponible() ? 'ok' : 'impossible';
    }

    // ---------------------------------------------------------------- mandataires de confiance

    /** Réglage saisi ici (forme de TRUSTED_PROXIES), sinon null (repli sur le .env). */
    public static function mandataires(): ?string
    {
        return self::lire(self::MANDATAIRES);
    }

    /**
     * Enregistre les mandataires : Cloudflare coché et, ou, une liste d'IP ou de plages CIDR (virgules, espaces ou lignes).
     * Rien n'est gardé si une seule valeur est refusée. Ni Cloudflare ni plage : refus (« Revenir au .env » efface).
     * @return array{ok: bool, erreur: ?string, valeur: string}
     */
    public static function enregistrerMandataires(bool $cloudflare, string $plages): array
    {
        $plages = mb_substr($plages, 0, 2000);
        $mots = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $plages) ?: []), static fn (string $m): bool => $m !== ''));
        $refus = [];
        foreach ($mots as $m) {
            if (strtolower($m) === 'cloudflare') {
                $cloudflare = true;
                continue;
            }
            if (!Request::plageValide($m) || self::tropLarge($m)) {
                $refus[] = $m;
            }
        }
        $mots = array_values(array_unique(array_filter($mots, static fn (string $m): bool => strtolower($m) !== 'cloudflare')));
        $valeur = implode(',', array_merge($cloudflare ? ['cloudflare'] : [], $mots));
        if ($refus !== []) {
            $liste = implode(', ', array_slice(array_map(static fn (string $m): string => mb_substr(preg_replace('/[^0-9A-Za-z.:\/]/', '', $m) ?? '', 0, 45), $refus), 0, 3));
            return ['ok' => false, 'erreur' => 'Plage refusée : ' . $liste . '. Une IP ou une plage CIDR, au moins /8 en IPv4 et /16 en IPv6.', 'valeur' => $plages];
        }
        if ($valeur === '') {
            return ['ok' => false, 'erreur' => 'Coche Cloudflare ou saisis une plage.', 'valeur' => $plages];
        }
        if (strlen($valeur) > 255) {
            return ['ok' => false, 'erreur' => 'Liste trop longue : 255 caractères au plus.', 'valeur' => $plages];
        }
        self::ecrire(self::MANDATAIRES, $valeur);
        Request::declarer(null);
        return ['ok' => true, 'erreur' => null, 'valeur' => $valeur];
    }

    public static function effacerMandataires(): bool
    {
        $fait = self::effacer(self::MANDATAIRES);
        Request::declarer(null);
        return $fait;
    }

    /** Plage qui couvrirait une trop grande part d'Internet. */
    private static function tropLarge(string $plage): bool
    {
        [$ip, $bits] = array_pad(explode('/', $plage, 2), 2, null);
        if ($bits === null) {
            return false;
        }
        return (int) $bits < (str_contains((string) $ip, ':') ? 16 : 8);
    }

    // ---------------------------------------------------------------- chiffrement au repos

    /** XChaCha20-Poly1305 sous la sous-clé HKDF de cet usage (comme Mailer::seal pour « smtp »), préfixe « x1: ». */
    private static function sceller(string $clair, string $usage): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        return 'x1:' . base64_encode($nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($clair, $usage, $nonce, Key::hkdf($usage)));
    }

    /** Valeur en clair, chaîne vide si illisible (autre APP_KEY, valeur altérée). */
    private static function ouvrir(string $scelle, string $usage): string
    {
        if (!str_starts_with($scelle, 'x1:')) {
            return '';
        }
        $brut = base64_decode(substr($scelle, 3), true);
        $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if ($brut === false || strlen($brut) <= $n) {
            return '';
        }
        try {
            $clair = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($brut, $n), $usage, substr($brut, 0, $n), Key::hkdf($usage));
        } catch (\Throwable) {
            return '';
        }
        return is_string($clair) ? $clair : '';
    }
}
