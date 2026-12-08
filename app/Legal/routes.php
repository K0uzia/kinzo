<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

use App\Core\Router;
use App\Legal\LegalController;

return static function (Router $router): void {
    $router->get('/mentions/', [LegalController::class, 'legal']);
    $router->get('/confidentialite/', [LegalController::class, 'privacy']);
    $router->get('/credits/', [LegalController::class, 'credits']);
    $router->get('/accessibilite/', [LegalController::class, 'accessibility']);
    $router->get('/plan-du-site/', [LegalController::class, 'plan']);
    $router->get('/sitemap.xml', [LegalController::class, 'sitemap']);
    $router->get('/llms.txt', [LegalController::class, 'llms']);
};
