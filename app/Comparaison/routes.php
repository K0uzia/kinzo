<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes de la comparaison (F12, F13, F30) et de « Ce soir » (F22). Dans app/routes.php :
 *   (require __DIR__ . '/Comparaison/routes.php')($router);
 * Réservées aux comptes, noindex (security.private_prefixes : /@, /ce-soir). Rien n'est stocké en propre : « On lance »
 * écrit dans le suivi et les « vu avec » du membre, déjà dans l'export du compte.
 */

use App\Comparaison\ComparaisonController as C;
use App\Core\Router;

return static function (Router $router): void {
    $router->get('/@{pseudo}/vs/', [C::class, 'vs']);
    $router->get('/ce-soir/', [C::class, 'ceSoir']);
    $router->post('/ce-soir/lancer/', [C::class, 'lancer']);
};
