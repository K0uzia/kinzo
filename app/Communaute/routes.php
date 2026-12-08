<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes du contenu des membres, V3 (F20, favoris, votes, signalements, Explorer ; décisions du 2026-12-07). Dans
 * app/routes.php :
 *   (require __DIR__ . '/Communaute/routes.php')($router);
 * Pages réservées aux comptes, noindex et jamais en cache (security.private_prefixes : /@, /favoris, /explorer, /admin,
 * /suivi). Listes, favoris, votes et signalements entrent dans l'export du compte ; ce qui touche les listes d'un
 * compte supprimé part avec lui (cascade, et ListesPerso::avantSuppression pour les lignes sans clé étrangère).
 */

use App\Communaute\Blocs;
use App\Communaute\CommunauteController as C;
use App\Communaute\Favoris;
use App\Communaute\ListesPerso;
use App\Communaute\ListesPersoController as L;
use App\Communaute\Moderation;
use App\Communaute\ModerationController as M;
use App\Communaute\Votes;
use App\Core\Router;
use App\Membre\MembreAuth;

return static function (Router $router): void {
    $router->get('/@{pseudo}/listes/', [L::class, 'index']);
    $router->get('/@{pseudo}/listes/{slug}/', [L::class, 'liste']);
    $router->post('/suivi/listes/creer/', [L::class, 'creer']);
    $router->post('/suivi/listes/modifier/', [L::class, 'modifier']);
    $router->post('/suivi/listes/supprimer/', [L::class, 'supprimer']);
    $router->post('/suivi/listes/ajouter/', [L::class, 'ajouter']);
    $router->post('/suivi/listes/retirer/', [L::class, 'retirer']);
    $router->post('/suivi/listes/deplacer/', [L::class, 'deplacer']);
    $router->post('/suivi/listes/titre/', [L::class, 'titre']);
    $router->get('/@{pseudo}/favoris/', [C::class, 'favorisProfil']);
    // Ancienne adresse de Mes favoris (refonte des parcours, 2026-12-08) : 301 vers celle du profil.
    $router->get('/favoris/', [C::class, 'favoris']);
    $router->get('/explorer/', [C::class, 'explorer']);
    $router->post('/suivi/favori/', [C::class, 'favori']);
    $router->post('/suivi/vote/', [C::class, 'vote']);
    $router->post('/suivi/signaler/', [C::class, 'signaler']);
    $router->get(M::ADRESSE, [M::class, 'page']);
    $router->post(M::ADRESSE . 'decider/', [M::class, 'decider']);
    MembreAuth::$exports['listes'] = static fn (int $id): array => Blocs::actif() ? ListesPerso::exporter($id) : [];
    MembreAuth::$exports['favoris'] = static fn (int $id): array => Blocs::actif() ? Favoris::exporter($id) : [];
    MembreAuth::$exports['votes'] = static fn (int $id): array => Blocs::actif() ? Votes::exporter($id) : [];
    MembreAuth::$exports['signalements'] = static fn (int $id): array => Blocs::actif() ? Moderation::exporter($id) : [];
    MembreAuth::$avantSuppression[] = static function (int $id): void {
        if (Blocs::actif()) {
            ListesPerso::avantSuppression($id);
        }
    };
};
