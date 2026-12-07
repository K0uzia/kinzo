<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Listes;

use App\Core\HttpException;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Oeuvres\SourceIndisponible;
use App\Suivi\SuiviController;

/**
 * Pages des listes par genre (F14, P3) : galerie /incontournables/ et page d'une liste /incontournables/{slug}/.
 * Réservées aux comptes (visiteur renvoyé vers la connexion), noindex et jamais en cache (security.private_prefixes).
 * Coche : formulaires du suivi (/suivi/vu/), avec leurs droits ; ici, rien ne s'écrit à part le cache des titres de TMDB.
 * Classement des amis (F15) : sur la page d'une liste, le membre et ses amis au profil visible (Listes::classement).
 */
final class ListesController
{
    /** Adresse des listes par genre, nommées « Incontournables » (décision du 2026-12-07). */
    public const RACINE = '/incontournables/';

    /** GET /incontournables/ */
    public static function index(): void
    {
        $membre = self::membre();
        try {
            Listes::relirePourLaPage();
        } catch (SourceIndisponible) {
            // Déjà journalisé par Listes::relire ; la page montre ce qui est en base.
        }
        $definitions = Listes::definitions();
        $progressions = Listes::progressions((int) $membre['id']);
        $commencees = array_filter($progressions, static fn (array $p, string $slug): bool => $p['vus'] > 0 && isset($definitions[$slug]), ARRAY_FILTER_USE_BOTH);
        // La plus avancée d'abord (part vue), puis le plus de titres vus.
        uksort($commencees, static fn (string $a, string $b): int => [$commencees[$b]['vus'] / max(1, $commencees[$b]['total']), $commencees[$b]['vus']]
            <=> [$commencees[$a]['vus'] / max(1, $commencees[$a]['total']), $commencees[$a]['vus']]);
        self::page('listes/index', 'Incontournables', [
            'definitions' => $definitions,
            'progressions' => $progressions,
            'commencees' => $commencees,
            'apercus' => Listes::apercus(),
        ]);
    }

    /** Anciennes adresses /listes/ et /listes/{slug}/ : redirection permanente, filtres gardés. */
    public static function ancienne(?string $slug = null): void
    {
        $q = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
        $slug = $slug !== null && preg_match('/^[a-z0-9-]{1,40}$/', $slug) === 1 ? $slug . '/' : '';
        throw HttpException::redirect(self::RACINE . $slug . ($q !== '' ? '?' . $q : ''), 301);
    }

    /** GET /incontournables/{slug}/?filtre=tous|pas-vus|vus&tout=1 */
    public static function liste(string $slug): void
    {
        $membre = self::membre();
        $def = Listes::definition($slug);
        if ($def === null) {
            throw HttpException::notFound();
        }
        $id = (int) $membre['id'];
        $titres = Listes::titres($slug);
        $etats = Listes::etats($id, $titres);
        $vus = count(array_filter($etats, static fn (array $e): bool => $e['vu']));
        $filtre = is_string($_GET['filtre'] ?? null) && isset(Listes::FILTRES[$_GET['filtre']]) ? $_GET['filtre'] : 'tous';
        $montres = array_values(array_filter($titres, static function (array $t) use ($etats, $filtre): bool {
            $vu = $etats[$t['media'] . ':' . $t['tmdb_id']]['vu'];
            return $filtre === 'tous' || ($filtre === 'vus') === $vu;
        }));
        $tout = ($_GET['tout'] ?? null) === '1';
        $limite = max(1, (int) (Listes::reglages()['affiches'] ?? 50));
        self::page('listes/liste', $def['nom'], [
            'liste' => $def,
            'titres' => $tout ? $montres : array_slice($montres, 0, $limite),
            'nombre' => count($montres),
            'total' => count($titres),
            'vus' => $vus,
            'etats' => $etats,
            'filtre' => $filtre,
            'tout' => $tout,
            'retour' => SuiviController::retourCourant(),
            // F15 : le membre et ses amis au profil visible ; vide sans ami, la section est masquée.
            'classement' => Listes::classement($slug, $id),
            'scripts' => ['/assets/js/listes.js'],
        ]);
    }

    /** Adresse de la page d'une liste avec ses filtres ; les valeurs par défaut sont omises. */
    public static function adresse(string $slug, string $filtre = 'tous', bool $tout = false): string
    {
        $q = array_filter(['filtre' => $filtre !== 'tous' ? $filtre : null, 'tout' => $tout ? '1' : null], static fn (?string $v): bool => $v !== null);
        return self::RACINE . $slug . '/' . ($q !== [] ? '?' . http_build_query($q) : '');
    }

    /** @return array<string, mixed> membre connecté, sinon redirection vers la connexion (retour sur cette page) */
    private static function membre(): array
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        $membre = MembreAuth::current();
        if ($membre !== null) {
            return $membre;
        }
        $retour = MembreController::retour($_SERVER['REQUEST_URI'] ?? null);
        throw HttpException::redirect(MembreMails::chemin('connexion/') . ($retour !== null ? '?retour=' . rawurlencode($retour) : ''));
    }

    /** @param array<string, mixed> $donnees */
    private static function page(string $gabarit, string $titre, array $donnees): void
    {
        View::render($gabarit, $donnees + [
            'title' => $titre . ' · Kinzo',
            'noindex' => true,
            // Une liste porte des formulaires de suivi (« Vu », « Ajouter ») ; l'index des listes, aucun.
            'styles' => ['/assets/css/listes.css', ...($gabarit === 'listes/liste' ? ['/assets/css/suivi.css'] : [])],
        ], (string) config('app.layout', 'layout'));
    }
}
