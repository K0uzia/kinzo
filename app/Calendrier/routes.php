<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes du calendrier (F25). Dans app/routes.php :
 *   (require __DIR__ . '/Calendrier/routes.php')($router);
 * Noindex et sans cache (security.private_prefixes : /calendrier). Le choix du récap entre dans l'export du compte ;
 * ses lignes partent avec le compte (cascade).
 */

use App\Calendrier\CalendrierController as C;
use App\Calendrier\Recap;
use App\Core\Router;
use App\Membre\MembreAuth;

return static function (Router $router): void {
    $router->get('/calendrier/', [C::class, 'page']);
    $router->post('/calendrier/recap/', [C::class, 'recap']);
    $router->get('/calendrier/desinscription/', [C::class, 'desinscription']);
    $router->post('/calendrier/desinscription/', [C::class, 'desinscrire']);
    MembreAuth::$exports['calendrier'] = static fn (int $id): array => Recap::exporter($id);
};
