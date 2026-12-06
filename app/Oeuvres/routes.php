<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes des œuvres (recherche, fiches, saisons, images). Dans app/routes.php :
 *   (require __DIR__ . '/Oeuvres/routes.php')($router);
 * Pages réservées aux comptes ; les images (/images/...) sont publiques et gardées 30 jours en cache navigateur.
 */

use App\Core\Router;
use App\Oeuvres\OeuvresController as O;

return static function (Router $router): void {
    $router->get('/recherche/', [O::class, 'recherche']);
    $router->get('/recherche/resultats.json', [O::class, 'rechercheJson']);
    $router->get('/film/{id}/', [O::class, 'film']);
    $router->get('/serie/{id}/', [O::class, 'serie']);
    $router->get('/serie/{id}/saison/{n}/', [O::class, 'saison']);
    $router->get('/anime/{id}/', [O::class, 'anime']);
    $router->get('/images/{genre}/{id}/{format}.webp', [O::class, 'image']);
};
