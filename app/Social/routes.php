<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes du social (V1 : F11, F23, blocage de F40, profils de F2). Dans app/routes.php :
 *   (require __DIR__ . '/Social/routes.php')($router);
 * Réservées aux comptes, noindex (security.private_prefixes : /amis, /@, /suivi). Les données sociales entrent dans
 * l'export du compte.
 */

use App\Core\Router;
use App\Membre\MembreAuth;
use App\Social\Amis;
use App\Social\SocialController as S;

return static function (Router $router): void {
    $router->get('/amis/', [S::class, 'amis']);
    $router->post('/amis/demander/', [S::class, 'demander']);
    $router->post('/amis/accepter/', [S::class, 'accepter']);
    $router->post('/amis/refuser/', [S::class, 'refuser']);
    $router->post('/amis/retirer/', [S::class, 'retirer']);
    $router->post('/amis/bloquer/', [S::class, 'bloquer']);
    $router->post('/amis/debloquer/', [S::class, 'debloquer']);
    $router->get('/suivi/vu-avec/', [S::class, 'vuAvec']);
    $router->post('/suivi/vu-avec/', [S::class, 'enregistrerVuAvec']);
    $router->get('/@{pseudo}/', [S::class, 'profil']);
    $router->get('/@{pseudo}/stats/', [S::class, 'profilStats']);
    MembreAuth::$exports['social'] = static fn (int $id): array => Amis::exporter($id);
};
