<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Appli installable et notifications de nouveaux épisodes (décision du 2026-12-07). Dans app/routes.php :
 *   (require __DIR__ . '/Notifications/routes.php')($router);
 * /notifications : noindex et sans cache (security.private_prefixes). Les appareils abonnés entrent dans l'export du
 * compte ; ils partent avec le compte (cascade).
 */

use App\Core\Router;
use App\Membre\MembreAuth;
use App\Notifications\Abonnements;
use App\Notifications\NotificationsController as N;

return static function (Router $router): void {
    $router->get('/manifest.json', [N::class, 'manifeste']);
    $router->get('/sw.js', [N::class, 'serviceWorker']);
    $router->get('/hors-ligne/', [N::class, 'horsLigne']);
    $router->post('/notifications/abonnement/', [N::class, 'abonner']);
    $router->post('/notifications/retirer/', [N::class, 'retirer']);
    $router->get('/notifications/dernieres/', [N::class, 'dernieres']);
    MembreAuth::$exports['notifications'] = static fn (int $id): array => Abonnements::exporter($id);
};
