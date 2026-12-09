<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes du suivi (coches, retraits, statuts, note, annulation, « Tu l'as revu ? ») et pages du membre (Ma liste, Mes stats,
 * Bienvenue, historique en CSV). Dans app/routes.php :
 *   (require __DIR__ . '/Suivi/routes.php')($router);
 * Réservées aux comptes, noindex (security.private_prefixes). Le suivi entre aussi dans l'export du compte.
 */

use App\Core\Router;
use App\Membre\MembreAuth;
use App\Suivi\Suivi;
use App\Suivi\PagesController as P;
use App\Suivi\SuiviController as S;

return static function (Router $router): void {
    $router->post('/suivi/vu/', [S::class, 'vu']);
    $router->post('/suivi/retirer/', [S::class, 'retirer']);
    $router->post('/suivi/statut/', [S::class, 'statut']);
    $router->post('/suivi/revoir/', [S::class, 'revoir']);
    $router->post('/suivi/annuler/', [S::class, 'annuler']);
    $router->get('/suivi/revu/', [S::class, 'revu']);
    $router->post('/suivi/note/', [S::class, 'note']);
    $router->get('/liste/', [P::class, 'liste']);
    $router->get('/stats/', [P::class, 'stats']);
    $router->get('/bienvenue/', [P::class, 'bienvenue']);
    // Fichier sans slash final (jamais redirigé), à côté de l'export JSON du compte.
    $router->get(rtrim((string) config('membres.base', '/compte'), '/') . '/mes-donnees.csv', [P::class, 'csv']);
    MembreAuth::$exports['suivi'] = static fn (int $id): array => Suivi::exporter($id);
};
