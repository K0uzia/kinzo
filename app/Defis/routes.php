<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes des défis (F24) et des badges (F18), V3. Dans app/routes.php :
 *   (require __DIR__ . '/Defis/routes.php')($router);
 * Pages réservées aux comptes, noindex, jamais en cache (security.private_prefixes : /defis, /suivi). Défis des membres
 * enregistrés comme objets du contenu des membres (sorte « defi » : favoris, votes, signalements, modération). Défis,
 * participations et badges entrent dans l'export du compte ; ils partent avec lui (cascade, et avantSuppression pour les
 * favoris, votes et signalements des autres sur ses défis). Rien de tout cela tant que la migration 510 manque.
 */

use App\Communaute\Objets;
use App\Core\Router;
use App\Defis\Badges;
use App\Defis\Defis;
use App\Defis\DefisController as D;
use App\Membre\MembreAuth;

return static function (Router $router): void {
    $router->get('/defis/', [D::class, 'index']);
    $router->get('/defis/{slug}/', [D::class, 'defi']);
    $router->post('/suivi/defis/rejoindre/', [D::class, 'rejoindre']);
    $router->post('/suivi/defis/quitter/', [D::class, 'quitter']);
    $router->post('/suivi/defis/creer/', [D::class, 'creer']);
    $router->post('/suivi/defis/modifier/', [D::class, 'modifier']);
    $router->post('/suivi/defis/supprimer/', [D::class, 'supprimer']);
    Objets::enregistrer('defi', [
        'decrire' => static fn (int $id, int $lecteur): ?array => Defis::decrire($id, $lecteur),
        'masquer' => static fn (int $id, string $raison): bool => Defis::masquer($id, $raison),
        'retablir' => static fn (int $id): bool => Defis::retablir($id),
        'masques' => static fn (): array => Defis::actif() ? Defis::masques() : [],
    ]);
    MembreAuth::$exports['defis'] = static fn (int $id): array => Defis::actif() ? Defis::exporter($id) : [];
    MembreAuth::$exports['badges'] = static fn (int $id): array => Defis::actif() ? Badges::exporter($id) : [];
    MembreAuth::$avantSuppression[] = static function (int $id): void {
        if (Defis::actif()) {
            Defis::avantSuppression($id);
        }
    };
};
