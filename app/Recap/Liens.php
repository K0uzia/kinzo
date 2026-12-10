<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Recap;

use App\Core\Db;
use App\Core\Session;

/**
 * Lien secret du Wrapped (récap annuel, décision du 2026-12-09) : le Wrapped n'est visible que de son membre ; à sa fin,
 * « Partager le lien » crée une adresse /wrapped/{jeton}/ qui l'ouvre en lecture à qui la reçoit, avec ou sans compte
 * (ancienne forme /recap/{jeton}/ : 301 vers la nouvelle, RecapController::ancienLien).
 * Jeton : 18 octets aléatoires (144 bits) en base64url, 24 caractères ; seul son SHA-256 est gardé (migrations/580).
 * Un seul lien par membre et par année : en créer un nouveau coupe l'ancien ; « Couper le lien » le supprime.
 * Le jeton en clair n'existe que dans la réponse qui le crée (JSON) ou, sans JavaScript, une fois dans la session pour
 * la page qui suit (jamais lu par une page demandée d'avance).
 * Sans la migration 580 (base pas encore à jour) : aucun lien, rien ne casse (actif()).
 */
final class Liens
{
    public const MIGRATION = '580_recap_liens.sql';
    public const CHEMIN = '/wrapped/';
    /** Ancien chemin des liens (avant le 2026-12-10), renvoyé en 301 vers CHEMIN. */
    public const ANCIEN = '/recap/';
    private const FORME = '/^[A-Za-z0-9_-]{24}$/';

    private static ?bool $actif = null;

    /** Vrai une fois la migration 580 appliquée. */
    public static function actif(): bool
    {
        if (self::$actif === null) {
            try {
                self::$actif = Db::run('SELECT 1 FROM schema_migrations WHERE name = ?', [self::MIGRATION])->fetchColumn() !== false;
            } catch (\PDOException) {
                self::$actif = false;
            }
        }
        return self::$actif;
    }

    /** Adresse absolue du lien : APP_URL, sinon l'adresse configurée du site (legal.url), jamais l'en-tête Host. */
    public static function adresse(string $jeton): string
    {
        return rtrim((string) (($_ENV['APP_URL'] ?? '') ?: config('legal.url', '')), '/') . self::CHEMIN . $jeton . '/';
    }

    /** Nouveau lien du récap $annee de $membre ; l'ancien ne marche plus. @return string jeton en clair, jamais stocké */
    public static function creer(int $membre, int $annee): string
    {
        $jeton = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        Db::transaction(static function () use ($membre, $annee, $jeton): void {
            Db::run('DELETE FROM recap_liens WHERE membre_id = ? AND annee = ?', [$membre, $annee]);
            Db::run('INSERT INTO recap_liens (membre_id, annee, jeton_hash, cree_le) VALUES (?, ?, ?, ?)', [$membre, $annee, hash('sha256', $jeton), now()]);
        });
        return $jeton;
    }

    /** Coupe le lien du récap $annee de $membre (rien à couper : rien ne change). */
    public static function couper(int $membre, int $annee): void
    {
        Db::run('DELETE FROM recap_liens WHERE membre_id = ? AND annee = ?', [$membre, $annee]);
    }

    /** Date de création du lien actif, sinon null. */
    public static function depuis(int $membre, int $annee): ?string
    {
        if (!self::actif()) {
            return null;
        }
        $le = Db::run('SELECT cree_le FROM recap_liens WHERE membre_id = ? AND annee = ?', [$membre, $annee])->fetchColumn();
        return is_string($le) ? $le : null;
    }

    /** Vrai si $jeton a la forme d'un jeton (24 caractères base64url), sans lire la base. */
    public static function forme(string $jeton): bool
    {
        return preg_match(self::FORME, $jeton) === 1;
    }

    /** Récap ouvert par ce jeton : membre (id, pseudo) et année, sinon null (forme fausse, lien coupé ou remplacé). @return ?array{id: int, pseudo: string, annee: int} */
    public static function lire(string $jeton): ?array
    {
        if (!self::actif() || !self::forme($jeton)) {
            return null;
        }
        $l = Db::run('SELECT m.id, m.pseudo, l.annee FROM recap_liens l JOIN membres m ON m.id = l.membre_id WHERE l.jeton_hash = ?', [hash('sha256', $jeton)])->fetch();
        return is_array($l) ? ['id' => (int) $l['id'], 'pseudo' => (string) $l['pseudo'], 'annee' => (int) $l['annee']] : null;
    }

    /** @return list<array{annee: int, cree_le: string}> liens actifs du membre (export de ses données) */
    public static function duMembre(int $membre): array
    {
        if (!self::actif()) {
            return [];
        }
        return array_map(static fn (array $l): array => ['annee' => (int) $l['annee'], 'cree_le' => (string) $l['cree_le']],
            Db::run('SELECT annee, cree_le FROM recap_liens WHERE membre_id = ? ORDER BY annee DESC', [$membre])->fetchAll());
    }

    /** Sans JavaScript : jeton du lien qui vient d'être créé, ou phrase du lien coupé, gardé pour la page suivante seulement. */
    public static function garder(int $annee, ?string $jeton, string $message = ''): void
    {
        Session::start();
        $_SESSION['recap_lien'] = ['annee' => $annee, 'jeton' => $jeton, 'message' => $message];
    }

    /**
     * Ce qui a été gardé pour $annee, lu une fois (une page demandée d'avance ne le consomme pas).
     * @return array{jeton: ?string, message: string}
     */
    public static function reprendre(int $annee): array
    {
        Session::resume();
        $g = $_SESSION['recap_lien'] ?? null;
        if (!is_array($g) || ($g['annee'] ?? null) !== $annee || Session::anticipee() || Session::relayee()) {
            return ['jeton' => null, 'message' => ''];
        }
        unset($_SESSION['recap_lien']);
        return ['jeton' => is_string($g['jeton'] ?? null) ? $g['jeton'] : null, 'message' => is_string($g['message'] ?? null) ? $g['message'] : ''];
    }
}
