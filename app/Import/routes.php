<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes de l'import de l'historique (F16). Dans app/routes.php :
 *   (require __DIR__ . '/Import/routes.php')($router);
 * Sous Réglages (/reglages/import/) : réservées aux comptes, noindex (security.private_prefixes). Le résumé des imports
 * entre dans l'export du compte ; les empreintes des lignes importées partent avec lui (cascade).
 */

use App\Core\Router;
use App\Import\Import;
use App\Import\ImportController as I;
use App\Membre\MembreAuth;

return static function (Router $router): void {
    $page = I::page();
    $router->get($page, [I::class, 'afficher']);
    $router->post($page, [I::class, 'envoyer']);
    $router->post($page . 'continuer/', [I::class, 'continuer']);
    $router->post($page . 'verifier/', [I::class, 'verifier']);
    $router->post($page . 'arreter/', [I::class, 'arreter']);
    MembreAuth::$exports['imports'] = static fn (int $id): array => Import::exporter($id);
};
