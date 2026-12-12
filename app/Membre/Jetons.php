<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Membre;

use App\Core\Db;

/**
 * Liens à usage unique envoyés par e-mail (table membre_jetons) : confirmation de l'inscription, nouveau mot de passe,
 * nouvelle adresse. Jeton aléatoire de 256 bits ; seule son empreinte SHA-256 est gardée (la base seule ne permet pas
 * d'ouvrir un lien). Un nouveau jeton annule les précédents du même type ; consommation par écriture conditionnelle :
 * deux clics simultanés, une seule réussite.
 */
final class Jetons
{
    public const TYPES = ['confirmation', 'reinitialisation', 'adresse'];

    /** @return string jeton en clair, à placer dans le lien (jamais stocké) */
    public static function emettre(int $membreId, string $type, int $minutes, ?string $donnee = null): string
    {
        self::type($type);
        $jeton = bin2hex(random_bytes(32));
        Db::transaction(static function () use ($membreId, $type, $minutes, $donnee, $jeton): void {
            Db::run('UPDATE membre_jetons SET utilise_le = ? WHERE membre_id = ? AND type = ? AND utilise_le IS NULL', [now(), $membreId, $type]);
            Db::run(
                'INSERT INTO membre_jetons (membre_id, type, jeton_hash, donnee, expire_le, cree_le) VALUES (?, ?, ?, ?, ?, ?)',
                [$membreId, $type, hash('sha256', $jeton), $donnee, date('Y-m-d H:i:s', time() + max(1, $minutes) * 60), now()]
            );
        });
        return $jeton;
    }

    /**
     * Comme emettre, sauf si un lien de ce type a été émis pour ce compte depuis $secondes : alors rien, et null.
     * Une seule instruction d'écriture décide (INSERT … WHERE NOT EXISTS, verrou d'écriture pris avant la lecture) :
     * deux demandes simultanées (double clic dans l'administration) n'émettent qu'un lien, donc un seul e-mail.
     * @return ?string jeton en clair, ou null si un lien récent existe déjà
     */
    public static function emettreSiLibre(int $membreId, string $type, int $minutes, int $secondes): ?string
    {
        self::type($type);
        $jeton = bin2hex(random_bytes(32));
        $hash = hash('sha256', $jeton);
        return Db::transaction(static function () use ($membreId, $type, $minutes, $secondes, $hash, $jeton): ?string {
            $pris = Db::run(
                'INSERT INTO membre_jetons (membre_id, type, jeton_hash, donnee, expire_le, cree_le)
                 SELECT ?, ?, ?, NULL, ?, ? WHERE NOT EXISTS (SELECT 1 FROM membre_jetons WHERE membre_id = ? AND type = ? AND cree_le >= ?)',
                [$membreId, $type, $hash, date('Y-m-d H:i:s', time() + max(1, $minutes) * 60), now(), $membreId, $type, date('Y-m-d H:i:s', time() - max(1, $secondes))]
            )->rowCount() === 1;
            if (!$pris) {
                return null;
            }
            Db::run('UPDATE membre_jetons SET utilise_le = ? WHERE membre_id = ? AND type = ? AND utilise_le IS NULL AND jeton_hash <> ?', [now(), $membreId, $type, $hash]);
            return $jeton;
        });
    }

    /**
     * Lien encore valable (sans le consommer), pour afficher la page qui l'utilise.
     * @return array{membre_id: int, donnee: ?string}|null
     */
    public static function lire(string $jeton, string $type): ?array
    {
        self::type($type);
        if (!self::forme($jeton)) {
            return null;
        }
        $ligne = Db::run(
            'SELECT membre_id, donnee FROM membre_jetons WHERE jeton_hash = ? AND type = ? AND utilise_le IS NULL AND expire_le > ?',
            [hash('sha256', $jeton), $type, now()]
        )->fetch();
        return $ligne ? ['membre_id' => (int) $ligne['membre_id'], 'donnee' => $ligne['donnee'] !== null ? (string) $ligne['donnee'] : null] : null;
    }

    /**
     * Consomme le lien : une seule écriture conditionnelle réussit, même pour deux envois simultanés.
     * @return array{membre_id: int, donnee: ?string}|null
     */
    public static function consommer(string $jeton, string $type): ?array
    {
        $ligne = self::lire($jeton, $type);
        if ($ligne === null) {
            return null;
        }
        $pris = Db::run(
            'UPDATE membre_jetons SET utilise_le = ? WHERE jeton_hash = ? AND type = ? AND utilise_le IS NULL AND expire_le > ?',
            [now(), hash('sha256', $jeton), $type, now()]
        )->rowCount() === 1;
        return $pris ? $ligne : null;
    }

    /** Annule les liens en cours d'un compte (tous types, ou un seul). */
    public static function annuler(int $membreId, ?string $type = null): void
    {
        if ($type === null) {
            Db::run('UPDATE membre_jetons SET utilise_le = ? WHERE membre_id = ? AND utilise_le IS NULL', [now(), $membreId]);
            return;
        }
        self::type($type);
        Db::run('UPDATE membre_jetons SET utilise_le = ? WHERE membre_id = ? AND type = ? AND utilise_le IS NULL', [now(), $membreId, $type]);
    }

    /** Liens émis pour ce compte et ce type depuis $secondes (limite par compte). */
    public static function recents(int $membreId, string $type, int $secondes): int
    {
        return (int) Db::run(
            'SELECT COUNT(*) FROM membre_jetons WHERE membre_id = ? AND type = ? AND cree_le >= ?',
            [$membreId, $type, date('Y-m-d H:i:s', time() - $secondes)]
        )->fetchColumn();
    }

    /**
     * Liens utilisés ou expirés (tâche planifiée). Ceux du dernier quart d'heure restent, inutilisables, pour la limite par compte.
     * @return int lignes supprimées
     */
    public static function purger(): int
    {
        return Db::run(
            'DELETE FROM membre_jetons WHERE (utilise_le IS NOT NULL OR expire_le <= ?) AND cree_le < ?',
            [now(), date('Y-m-d H:i:s', time() - 900)]
        )->rowCount();
    }

    public static function forme(string $jeton): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $jeton) === 1;
    }

    private static function type(string $type): void
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Type de jeton inconnu : $type");
        }
    }
}
