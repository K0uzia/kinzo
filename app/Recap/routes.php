<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes du récap annuel (F19). Dans app/routes.php :
 *   (require __DIR__ . '/Recap/routes.php')($router);
 * Réservées aux comptes, noindex, jamais en cache (security.private_prefixes : /stats, /@).
 */

use App\Core\Router;
use App\Recap\RecapController as R;

return static function (Router $router): void {
    $router->get('/stats/recap/{annee}/', [R::class, 'moi']);
    $router->get('/@{pseudo}/recap/{annee}/', [R::class, 'ami']);
    $router->post('/stats/recap/visibilite/', [R::class, 'visibilite']);
};
