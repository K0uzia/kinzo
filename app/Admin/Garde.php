<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Communaute\Blocs;
use App\Communaute\Moderation;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Membre\MembreAuth;

/**
 * Garde unique de l'administration, appelée en premier par chaque contrôleur (docs/maquettes/admin/README.md, « Accès ») :
 * 1. pas connecté, ou connecté sans le rôle (membres.admin) : 404 du site, identique à une adresse inconnue ;
 * 2. administrateur sans second facteur enrôlé : seule la page Sécurité (enrôlement) est ouverte ;
 * 3. administrateur sans code valide dans cette session : page Code d'accès, retour limité à un chemin sous /admin/ ;
 * 4. envoi POST : origine et jeton CSRF (403 générique), puis rôle (404), puis code valide, dans cet ordre.
 * Pages : jamais en cache, jamais indexées, référent limité au site. Implémente aussi la garde commune du socle
 * (App\Admin\AdminGuard, config admin.guard).
 */
final class Garde implements AdminGuard
{
    public const BASE = '/admin/';
    public const CODE = '/admin/code/';
    public const SECURITE = '/admin/securite/';

    /** @return array<string, mixed> membre administrateur connecté (code non exigé), sinon 404 */
    public static function administrateur(): array
    {
        Admin::privateHeaders();
        $m = MembreAuth::current();
        if ($m === null || !Blocs::actif() || !Moderation::estAdmin((int) $m['id'])) {
            throw new HttpException(404);
        }
        return $m;
    }

    /**
     * Page GET de l'administration : administrateur, second facteur enrôlé, code valide ; la dernière action avance.
     * $avantEnrolement : page ouverte tant qu'aucun second facteur n'est enrôlé (Sécurité, pour l'enrôler).
     * @return array<string, mixed>
     */
    public static function page(bool $avantEnrolement = false): array
    {
        $m = self::administrateur();
        $id = (int) $m['id'];
        if (self::codeCoupe()) {
            self::ouvrirSansCode($id);
            return $m;
        }
        if (!DeuxFacteurs::active($id)) {
            if ($avantEnrolement) {
                return $m;
            }
            throw HttpException::redirect(self::SECURITE);
        }
        if (!Zone::valide($id)) {
            $chemin = self::retour($_SERVER['REQUEST_URI'] ?? null);
            throw HttpException::redirect(self::CODE . ($chemin !== null && $chemin !== self::BASE ? '?retour=' . rawurlencode($chemin) : ''));
        }
        Zone::toucher($id);
        return $m;
    }

    /** Envoi POST : origine et jeton (403), rôle (404), code valide (sinon page du code). @return array<string, mixed> */
    public static function action(bool $avantEnrolement = false): array
    {
        Admin::privateHeaders();
        Csrf::check();
        return self::page($avantEnrolement);
    }

    /**
     * Développement seulement (demande de l'humain) : sur le serveur intégré de PHP avec APP_ENV=local, ni second facteur
     * ni code d'accès, la zone s'ouvre d'elle-même. Jamais en ligne (ni local, ni serveur intégré). ADMIN_CODE=1 le
     * remet, pour essayer le code sur un banc.
     */
    public static function codeCoupe(): bool
    {
        return is_local() && PHP_SAPI === 'cli-server' && ($_ENV['ADMIN_CODE'] ?? '') !== '1';
    }

    private static function ouvrirSansCode(int $membre): void
    {
        if (Zone::valide($membre)) {
            Zone::toucher($membre);
        } else {
            Zone::ouvrir($membre);
        }
    }

    /** Chemin de retour accepté après le code : local, sous /admin/, sans « // », barre inverse ni contrôle ; sinon null. */
    public static function retour(mixed $chemin): ?string
    {
        if (!is_string($chemin) || strlen($chemin) > 300 || !str_starts_with($chemin, self::BASE) || !is_local_path($chemin)
            || str_contains($chemin, '\\') || str_contains(rawurldecode($chemin), '..') || $chemin === self::CODE) {
            return null;
        }
        return $chemin;
    }

    // ---------------------------------------------------------------- garde commune du socle

    public function current(): ?array
    {
        $m = MembreAuth::current();
        if ($m !== null && self::codeCoupe() && Blocs::actif() && Moderation::estAdmin((int) $m['id'])) {
            self::ouvrirSansCode((int) $m['id']);
        }
        if ($m === null || !Blocs::actif() || !Moderation::estAdmin((int) $m['id']) || !Zone::valide((int) $m['id'])) {
            return null;
        }
        return ['id' => (int) $m['id'], 'email' => (string) $m['email'], 'name' => (string) $m['pseudo'], 'role' => 'admin'];
    }

    public function loginUrl(): string
    {
        return self::CODE;
    }

    public function logoutUrl(): string
    {
        return '/admin/sortir/';
    }
}
