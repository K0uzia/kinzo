<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes des notes, avis, réactions et du top 10 (V1 : F37 à F40). Dans app/routes.php :
 *   (require __DIR__ . '/Avis/routes.php')($router);
 * Réservées aux comptes, noindex et jamais en cache (security.private_prefixes : /@, /suivi). Les blocs des fiches, du
 * profil et de Mes stats sont posés par App\Avis\Blocs. Notes, avis, réactions et top entrent dans l'export du compte.
 */

use App\Avis\Avis;
use App\Avis\AvisController as A;
use App\Core\Router;
use App\Membre\MembreAuth;

return static function (Router $router): void {
    $router->get('/@{pseudo}/top/', [A::class, 'top']);
    $router->post('/suivi/avis/ecrire/', [A::class, 'ecrire']);
    $router->post('/suivi/avis/supprimer/', [A::class, 'supprimer']);
    $router->post('/suivi/avis/noter/', [A::class, 'noter']);
    $router->post('/suivi/avis/jaime/', [A::class, 'jaime']);
    $router->post('/suivi/avis/repondre/', [A::class, 'repondre']);
    $router->post('/suivi/avis/reponse/supprimer/', [A::class, 'supprimerReponse']);
    $router->post('/suivi/top/ajouter/', [A::class, 'topAjouter']);
    $router->post('/suivi/top/ordre/', [A::class, 'topOrdre']);
    $router->post('/suivi/top/phrase/', [A::class, 'topPhrase']);
    $router->post('/suivi/top/retirer/', [A::class, 'topRetirer']);
    MembreAuth::$exports['avis'] = static fn (int $id): array => Avis::exporter($id);
};
