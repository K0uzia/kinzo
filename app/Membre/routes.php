<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes de l'espace membre. Dans app/routes.php, avant « return $router; » :
 *   (require __DIR__ . '/Membre/routes.php')($router);
 * Préfixe : config('membres.base'), '/compte' par défaut. Les liens à jeton (confirmer, nouveau-mot-de-passe,
 * adresse/confirmer) sont déclarés sans slash final : le contrôleur frontal ne les redirige jamais.
 */

use App\Core\Router;
use App\Membre\MembreController as M;

return static function (Router $router): void {
    $b = rtrim((string) config('membres.base', '/compte'), '/');

    $router->get("$b/connexion/", [M::class, 'connexion']);
    $router->post("$b/connexion/", [M::class, 'seConnecter']);
    $router->post("$b/deconnexion/", [M::class, 'deconnexion']);

    $router->get("$b/inscription/", [M::class, 'inscription']);
    $router->post("$b/inscription/", [M::class, 'inscrire']);
    $router->get("$b/confirmer", [M::class, 'confirmation']);
    $router->post("$b/confirmer", [M::class, 'confirmer']);

    $router->get("$b/mot-de-passe-oublie/", [M::class, 'oubli']);
    $router->post("$b/mot-de-passe-oublie/", [M::class, 'demanderLien']);
    $router->get("$b/nouveau-mot-de-passe", [M::class, 'nouveauMotDePasse']);
    $router->post("$b/nouveau-mot-de-passe", [M::class, 'enregistrerMotDePasse']);

    // Page du compte à l'adresse de l'arborescence (/reglages/) ; l'ancienne racine /compte/ y redirige en 301.
    $page = (string) config('membres.page', "$b/");
    $router->get($page, [M::class, 'compte']);
    if ($page !== "$b/") {
        $router->get("$b/", static fn () => redirect($page, 301));
    }
    $router->post("$b/profil/", [M::class, 'profil']);
    $router->post("$b/mot-de-passe/", [M::class, 'motDePasse']);
    $router->post("$b/adresse/", [M::class, 'adresse']);
    $router->post("$b/affichage/", [M::class, 'affichage']);
    $router->get("$b/adresse/confirmer", [M::class, 'adresseConfirmation']);
    $router->post("$b/adresse/confirmer", [M::class, 'confirmerAdresse']);
    $router->get("$b/mes-donnees.json", [M::class, 'export']);
    $router->get("$b/suppression/", [M::class, 'suppression']);
    $router->post("$b/suppression/", [M::class, 'supprimer']);
};
