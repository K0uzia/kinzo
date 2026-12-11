<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;
use App\Core\FormGuard;
use App\Core\Key;
use App\Core\Session;

/**
 * Second facteur du compte membre administrateur (table admin_facteurs, migration 600) : code TOTP d'une application
 * d'authentification, ou l'un des 10 codes de secours. Repris de modules/authentification-admin (Totp, codes de secours,
 * limites), lié au compte membre (pas de table admins).
 * - Secret chiffré au repos (XChaCha20-Poly1305, libsodium) par une sous-clé HKDF d'APP_KEY (Key::hkdf), jamais la clé elle-même.
 * - Codes de secours : empreinte à clé seule (HMAC-SHA-256, autre sous-clé HKDF), usage unique par écriture conditionnelle.
 * - Un code TOTP déjà accepté est refusé (dernier pas gardé : pas de rejeu).
 * - Chaque essai est réservé par une écriture conditionnelle AVANT la vérification (plafond par compte, même en
 *   parallèle), plus une limite par IP ; délai après le plafond, jamais de blocage du compte membre.
 */
final class DeuxFacteurs
{
    public const CODE_REFUSE = 'Ce code ne marche pas. Attends le suivant et réessaie.';
    public const TROP_ESSAIS = 'Trop d\'essais. Réessaie dans 15 minutes.';
    public const MDP_REFUSE = 'Mot de passe incorrect.';
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /** @return array{active: bool, depuis: ?string, codes: int, derniere_entree: ?string} */
    public static function etat(int $membre): array
    {
        $l = Db::run('SELECT active_le, derniere_entree FROM admin_facteurs WHERE membre_id = ?', [$membre])->fetch();
        $active = $l !== false && $l['active_le'] !== null;
        return [
            'active' => $active,
            'depuis' => $active ? (string) $l['active_le'] : null,
            'codes' => $active ? self::codesRestants($membre) : 0,
            'derniere_entree' => $l !== false && $l['derniere_entree'] !== null ? (string) $l['derniere_entree'] : null,
        ];
    }

    public static function active(int $membre): bool
    {
        return Db::run('SELECT 1 FROM admin_facteurs WHERE membre_id = ? AND active_le IS NOT NULL', [$membre])->fetchColumn() !== false;
    }

    // ---------------------------------------------------------------- enrôlement

    /**
     * Première étape : le mot de passe du compte, saisi de nouveau, ouvre l'enrôlement (secret neuf, chiffré, valable
     * config admin.enrolement_secondes). Refusé si un second facteur est déjà actif (remise à zéro : scripts/admin.php).
     * @return ?string erreur, null si l'enrôlement est ouvert
     */
    public static function commencer(int $membre, string $motDePasse): ?string
    {
        if (self::active($membre)) {
            return 'Le second facteur est déjà activé.';
        }
        if (FormGuard::rateLimited('admin-mot-de-passe', 5, 15)) {
            return self::TROP_ESSAIS;
        }
        $hachage = (string) Db::run('SELECT password_hash FROM membres WHERE id = ?', [$membre])->fetchColumn();
        if ($hachage === '' || !password_verify($motDePasse, $hachage)) {
            Journal::ecrire($membre, 'securite.mot-de-passe-refuse', null, null, false);
            return self::MDP_REFUSE;
        }
        FormGuard::clear('admin-mot-de-passe');
        $chiffre = self::sceller(Totp::secret());
        Db::run('DELETE FROM admin_facteurs WHERE membre_id = ? AND active_le IS NULL', [$membre]);
        Db::run('INSERT INTO admin_facteurs (membre_id, secret, essais, cree_le) VALUES (?, ?, 0, ?)', [$membre, $chiffre, now()]);
        Session::start();
        Session::regenerate();
        $_SESSION['admin_enrolement'] = ['membre' => $membre, 'depuis' => time()];
        return null;
    }

    /** Secret de l'enrôlement en cours pour ce compte et cette session (QR code), sinon null. */
    public static function secretEnCours(int $membre): ?string
    {
        Session::resume();
        $e = $_SESSION['admin_enrolement'] ?? null;
        if (!is_array($e) || ($e['membre'] ?? null) !== $membre || time() - (int) ($e['depuis'] ?? 0) > (int) config('admin.enrolement_secondes', 600)) {
            return null;
        }
        $l = Db::run('SELECT secret FROM admin_facteurs WHERE membre_id = ? AND active_le IS NULL', [$membre])->fetch();
        return $l !== false ? self::ouvrir((string) $l['secret']) : null;
    }

    /**
     * Deuxième étape : le premier code prouve que l'application a bien enregistré le secret. Second facteur activé et
     * codes de secours créés (montrés une seule fois).
     * @return array{ok: bool, erreur?: string, codes?: list<string>}
     */
    public static function confirmer(int $membre, string $code): array
    {
        $secret = self::secretEnCours($membre);
        if ($secret === null) {
            return ['ok' => false, 'erreur' => 'L\'enrôlement a expiré. Saisis de nouveau ton mot de passe.'];
        }
        if (!self::reserverEssai($membre)) {
            return ['ok' => false, 'erreur' => self::TROP_ESSAIS];
        }
        $pas = Totp::matchStep($secret, $code);
        if ($pas === null) {
            return ['ok' => false, 'erreur' => self::CODE_REFUSE];
        }
        $codes = Db::transaction(static function () use ($membre, $pas): ?array {
            $pris = Db::run('UPDATE admin_facteurs SET active_le = ?, dernier_pas = ?, essais = 0, essais_depuis = NULL WHERE membre_id = ? AND active_le IS NULL',
                [now(), $pas, $membre])->rowCount() === 1;
            return $pris ? self::creerCodes($membre) : null;
        });
        if ($codes === null) {
            return ['ok' => false, 'erreur' => 'Le second facteur est déjà activé.'];
        }
        unset($_SESSION['admin_enrolement']);
        Journal::ecrire($membre, 'securite.enrolement');
        return ['ok' => true, 'codes' => $codes];
    }

    // ---------------------------------------------------------------- vérification

    /**
     * Code saisi à l'entrée de l'administration : 6 chiffres (application) ou code de secours.
     * @return 'ok'|'secours'|'refuse'|'trop'
     */
    public static function verifier(int $membre, string $code): string
    {
        $limite = (int) config('admin.essais_par_ip', 5);
        $minutes = (int) config('admin.delai_code_minutes', 15);
        if (FormGuard::rateLimited('admin-code', $limite, $minutes) || !self::reserverEssai($membre)) {
            Journal::ecrire($membre, 'acces.trop-essais', null, null, false);
            return 'trop';
        }
        $l = Db::run('SELECT secret, dernier_pas FROM admin_facteurs WHERE membre_id = ? AND active_le IS NOT NULL', [$membre])->fetch();
        if ($l === false) {
            return 'refuse';
        }
        $propre = self::normaliser($code);
        $resultat = 'refuse';
        if (preg_match('/^\d{6}$/', $propre) === 1) {
            $secret = self::ouvrir((string) $l['secret']);
            $pas = $secret !== null ? Totp::matchStep($secret, $propre) : null;
            // Anti-rejeu : le pas n'est pris que s'il est plus récent que le dernier accepté (écriture conditionnelle).
            if ($pas !== null && Db::run('UPDATE admin_facteurs SET dernier_pas = ? WHERE membre_id = ? AND (dernier_pas IS NULL OR dernier_pas < ?)', [$pas, $membre, $pas])->rowCount() === 1) {
                $resultat = 'ok';
            }
        } elseif (preg_match('/^[a-z0-9]{8}$/', $propre) === 1) {
            $pris = Db::run('UPDATE admin_codes_secours SET utilise_le = ? WHERE membre_id = ? AND code_hash = ? AND utilise_le IS NULL',
                [now(), $membre, self::empreinte($propre)])->rowCount() === 1;
            $resultat = $pris ? 'secours' : 'refuse';
        }
        if ($resultat === 'refuse') {
            Journal::ecrire($membre, 'acces.code-refuse', null, null, false);
            return 'refuse';
        }
        Db::run('UPDATE admin_facteurs SET essais = 0, essais_depuis = NULL, derniere_entree = ? WHERE membre_id = ?', [now(), $membre]);
        FormGuard::clear('admin-code');
        if ($resultat === 'secours') {
            Journal::ecrire($membre, 'acces.secours');
        }
        return $resultat;
    }

    /**
     * Réserve un essai avant toute vérification : une seule écriture conditionnelle, plafond écrit dans la requête
     * (jamais un paramètre lié en texte, rule lecons-securite). Fenêtre de config admin.delai_code_minutes.
     */
    public static function reserverEssai(int $membre): bool
    {
        $max = max(1, (int) config('admin.essais_code', 5));
        $limite = date('Y-m-d H:i:s', time() - (int) config('admin.delai_code_minutes', 15) * 60);
        return Db::run(
            'UPDATE admin_facteurs SET essais = CASE WHEN essais_depuis IS NULL OR essais_depuis < ? THEN 1 ELSE essais + 1 END,'
            . ' essais_depuis = CASE WHEN essais_depuis IS NULL OR essais_depuis < ? THEN ? ELSE essais_depuis END'
            . ' WHERE membre_id = ? AND (essais_depuis IS NULL OR essais_depuis < ? OR essais < ' . $max . ')',
            [$limite, $limite, now(), $membre, $limite]
        )->rowCount() === 1;
    }

    // ---------------------------------------------------------------- codes de secours

    /** Nouveaux codes : les anciens ne valent plus rien. @return list<string> */
    public static function regenererCodes(int $membre): array
    {
        $codes = Db::transaction(static fn (): array => self::creerCodes($membre));
        Journal::ecrire($membre, 'securite.codes');
        return $codes;
    }

    public static function codesRestants(int $membre): int
    {
        return (int) Db::run('SELECT COUNT(*) FROM admin_codes_secours WHERE membre_id = ? AND utilise_le IS NULL', [$membre])->fetchColumn();
    }

    /** Téléphone perdu sans code de secours (scripts/admin.php --nouveau-code) : second facteur et codes effacés. */
    public static function remiseAZero(int $membre): void
    {
        Db::transaction(static function () use ($membre): void {
            Db::run('DELETE FROM admin_codes_secours WHERE membre_id = ?', [$membre]);
            Db::run('DELETE FROM admin_facteurs WHERE membre_id = ?', [$membre]);
        });
        Journal::ecrire(null, 'securite.remise-a-zero', 'compte', $membre, true, null, false);
    }

    /** @return list<string> codes en clair (« abcd-efgh »), montrés une fois ; seule leur empreinte est gardée */
    private static function creerCodes(int $membre): array
    {
        Db::run('DELETE FROM admin_codes_secours WHERE membre_id = ?', [$membre]);
        $codes = [];
        $n = max(1, (int) config('admin.codes_secours', 10));
        for ($i = 0; $i < $n; $i++) {
            $brut = '';
            for ($j = 0; $j < 8; $j++) {
                $brut .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            Db::run('INSERT INTO admin_codes_secours (membre_id, code_hash, cree_le) VALUES (?, ?, ?)', [$membre, self::empreinte($brut), now()]);
            $codes[] = substr($brut, 0, 4) . '-' . substr($brut, 4);
        }
        return $codes;
    }

    private static function normaliser(string $code): string
    {
        return strtolower((string) preg_replace('/[\s-]+/', '', $code));
    }

    private static function empreinte(string $code): string
    {
        return hash_hmac('sha256', $code, Key::hkdf('admin-codes-secours'));
    }

    // ---------------------------------------------------------------- secret chiffré

    /** Secret chiffré : XChaCha20-Poly1305 (libsodium, comme les sauvegardes), sous-clé HKDF « admin-totp », préfixe « x1: ». */
    public static function sceller(string $secret): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        return 'x1:' . base64_encode($nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($secret, 'admin-totp', $nonce, Key::hkdf('admin-totp')));
    }

    /** Secret en clair, null si illisible (autre clé, valeur altérée). */
    public static function ouvrir(string $scelle): ?string
    {
        if (!str_starts_with($scelle, 'x1:')) {
            return null;
        }
        $brut = base64_decode(substr($scelle, 3), true);
        $n = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if ($brut === false || strlen($brut) <= $n) {
            return null;
        }
        $clair = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($brut, $n), 'admin-totp', substr($brut, 0, $n), Key::hkdf('admin-totp'));
        return $clair === false ? null : $clair;
    }
}
