<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes des listes par genre (F14), nommées « Incontournables » ; anciennes adresses /listes/ en 301. Dans app/routes.php :
 *   (require __DIR__ . '/Listes/routes.php')($router);
 * Réservées aux comptes, noindex (security.private_prefixes). La coche passe par les routes du suivi (/suivi/vu/).
 */

use App\Core\Router;
use App\Listes\ListesController as L;

return static function (Router $router): void {
    $router->get('/incontournables/', [L::class, 'index']);
    $router->get('/incontournables/{slug}/', [L::class, 'liste']);
    $router->get('/listes/', [L::class, 'ancienne']);
    $router->get('/listes/{slug}/', [L::class, 'ancienne']);
};
