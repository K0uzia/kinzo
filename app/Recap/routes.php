<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes du Wrapped (récap annuel, F19 ; nom « Wrapped » depuis le 2026-12-10). Dans app/routes.php :
 *   (require __DIR__ . '/Recap/routes.php')($router);
 * Noindex, jamais en cache (security.private_prefixes : /stats, /@, /wrapped, /recap). /wrapped/{jeton}/ : lien secret,
 * ouvert sans compte (App\Recap\Liens). Anciennes adresses (/stats/recap/{annee}/, /recap/{jeton}/) : 301 vers les nouvelles.
 */

use App\Core\Router;
use App\Recap\RecapController as R;

return static function (Router $router): void {
    $router->get('/stats/wrapped/{annee}/', [R::class, 'moi']);
    $router->get('/wrapped/{jeton}/', [R::class, 'partage']);
    $router->post('/stats/wrapped/{annee}/lien/', [R::class, 'creerLien']);
    $router->post('/stats/wrapped/{annee}/lien/couper/', [R::class, 'couperLien']);
    $router->get('/@{pseudo}/recap/{annee}/', [R::class, 'ami']);
    $router->get('/stats/recap/{annee}/', [R::class, 'ancienne']);
    $router->get('/recap/{jeton}/', [R::class, 'ancienLien']);
};
