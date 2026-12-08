<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Suivi\SuiviController;

/**
 * Accès communs des pages et des envois du contenu des membres.
 * Pages : réservées aux comptes (visiteur renvoyé vers la connexion, retour sur la page), noindex, jamais en cache.
 * Envois : POST, jeton CSRF et origine vérifiés d'abord (403 générique), puis session ; chaque ressource est ensuite
 * vérifiée côté serveur (liste de l'auteur, objet visible) : un identifiant posté à la main n'ouvre rien de plus.
 */
final class Acces
{
    public const DEMANDE_INVALIDE = 'Demande invalide. Recharge la page et recommence.';

    /** @return array<string, mixed> membre connecté, sinon redirection vers la connexion */
    public static function membre(): array
    {
        self::prive();
        $membre = MembreAuth::current();
        if ($membre !== null) {
            return $membre;
        }
        $retour = MembreController::retour($_SERVER['REQUEST_URI'] ?? null);
        throw HttpException::redirect(MembreMails::chemin('connexion/') . ($retour !== null ? '?retour=' . rawurlencode($retour) : ''));
    }

    /** @return array<string, mixed> membre connecté pour un envoi, sinon 403 */
    public static function membrePost(): array
    {
        self::prive();
        Csrf::check();
        $m = MembreAuth::current();
        if ($m === null) {
            throw HttpException::forbidden('Connecte-toi pour continuer.');
        }
        return $m;
    }

    public static function prive(): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store');
            header('X-Robots-Tag: noindex, nofollow');
        }
    }

    /** Chemin de retour posté, local seulement ; sinon $defaut. */
    public static function retour(string $defaut = '/'): string
    {
        $r = SuiviController::retour($_POST['retour'] ?? null);
        return isset($_POST['retour']) && $r !== '/' ? $r : $defaut;
    }

    /** Entier strictement positif d'un champ posté, sinon 400. */
    public static function entier(string $champ): int
    {
        $v = $_POST[$champ] ?? null;
        if (!is_string($v) || preg_match(Objets::ID, $v) !== 1) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        return (int) $v;
    }

    /** media (film, serie) et identifiant TMDB postés, sinon 400. @return array{0: string, 1: int} */
    public static function titre(string $champId = 'tmdb'): array
    {
        $media = $_POST['media'] ?? null;
        if (!in_array($media, ['film', 'serie'], true)) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        return [$media, self::entier($champId)];
    }

    /**
     * @param array<string, mixed> $donnees @param list<string> $styles @param list<string|array<string, mixed>> $scripts
     * @param list<string> $apres feuilles posées après celles de la communauté (moderation.css)
     */
    public static function page(string $gabarit, string $titre, array $donnees, array $styles = [], array $scripts = [], array $apres = []): void
    {
        View::render($gabarit, $donnees + [
            'title' => $titre . ' · Kinzo',
            'noindex' => true,
            'styles' => [...$styles, '/assets/css/communaute.css', '/assets/css/communaute-pages.css', ...$apres],
            'scripts' => $scripts,
        ], (string) config('app.layout', 'layout'));
    }
}
