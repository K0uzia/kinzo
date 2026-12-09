<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes du récap annuel (F19). Dans app/routes.php :
 *   (require __DIR__ . '/Recap/routes.php')($router);
 * Noindex, jamais en cache (security.private_prefixes : /stats, /@, /recap). /recap/{jeton}/ : lien secret du récap,
 * ouvert sans compte (App\Recap\Liens).
 */

use App\Core\Router;
use App\Recap\RecapController as R;

return static function (Router $router): void {
    $router->get('/stats/recap/{annee}/', [R::class, 'moi']);
    $router->get('/@{pseudo}/recap/{annee}/', [R::class, 'ami']);
    $router->get('/recap/{jeton}/', [R::class, 'partage']);
    $router->post('/stats/recap/{annee}/lien/', [R::class, 'creerLien']);
    $router->post('/stats/recap/{annee}/lien/couper/', [R::class, 'couperLien']);
};
