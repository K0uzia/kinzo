<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Routes du tableau de bord d'administration (décision du 2026-12-11). Dans app/routes.php, après la communauté :
 *   (require __DIR__ . '/Admin/routes.php')($router);
 * Toutes sous /admin/ (security.private_prefixes : noindex, no-store). Chaque adresse répond aux deux méthodes : celle
 * qui n'est pas prévue passe d'abord par la garde (404 pour tout non-administrateur, comme une adresse inconnue : un 405
 * avec son en-tête Allow dirait que l'adresse existe), puis renvoie l'administrateur vers la page.
 */

use App\Admin\AccesController as A;
use App\Admin\AdminController as T;
use App\Admin\EmailsController as E;
use App\Admin\Garde;
use App\Admin\MembresController as M;
use App\Admin\Remedes as R;
use App\Communaute\ModerationController;
use App\Core\HttpException;
use App\Core\Router;

return static function (Router $router): void {
    $pages = [
        '/admin/' => [T::class, 'tableau'],
        '/admin/code/' => [A::class, 'code'],
        '/admin/securite/' => [A::class, 'securite'],
        '/admin/e-mails/' => [E::class, 'page'],
        '/admin/e-mails/retirer/' => [E::class, 'confirmerRetrait'],
        '/admin/systeme/' => [T::class, 'systeme'],
        '/admin/journal/' => [T::class, 'journal'],
        '/admin/session/etat/' => [A::class, 'etat'],
        '/admin/membres/' => [M::class, 'page'],
    ];
    $envois = [
        '/admin/code/' => [A::class, 'verifier'],
        '/admin/sortir/' => [A::class, 'sortir'],
        '/admin/session/prolonger/' => [A::class, 'prolonger'],
        '/admin/securite/enroler/' => [A::class, 'enroler'],
        '/admin/securite/confirmer/' => [A::class, 'confirmer'],
        '/admin/securite/codes/' => [A::class, 'codes'],
        '/admin/e-mails/tester/' => [E::class, 'tester'],
        '/admin/e-mails/essai/' => [E::class, 'essai'],
        '/admin/e-mails/relancer/' => [E::class, 'relancer'],
        '/admin/e-mails/retirer/' => [E::class, 'retirer'],
        '/admin/e-mails/plafond/' => [E::class, 'plafond'],
        '/admin/e-mails/reglages/' => [E::class, 'reglages'],
        '/admin/e-mails/reglages/effacer/' => [E::class, 'effacerReglages'],
        '/admin/systeme/dns/' => [R::class, 'dns'],
        '/admin/systeme/sauvegarder/' => [R::class, 'sauvegarder'],
        '/admin/systeme/verifier/' => [R::class, 'verifier'],
        '/admin/systeme/lancer/' => [R::class, 'lancer'],
        '/admin/systeme/tmdb/' => [R::class, 'tmdb'],
        '/admin/systeme/imports/' => [R::class, 'imports'],
        '/admin/systeme/relancer/' => [R::class, 'relancer'],
        '/admin/systeme/cles/' => [R::class, 'cles'],
        '/admin/systeme/mandataires/' => [R::class, 'mandataires'],
        '/admin/systeme/migrations/' => [R::class, 'migrations'],
        '/admin/membres/' => [M::class, 'chercher'],
    ];
    foreach ($pages as $chemin => $action) {
        $router->get($chemin, $action);
    }
    foreach ($envois as $chemin => $action) {
        $router->post($chemin, $action);
    }
    // Méthode non prévue : garde d'abord (404 hors administrateur), puis retour à la page la plus proche.
    $proche = static function (string $chemin): string {
        $parent = preg_replace('#[^/]+/$#', '', $chemin) ?? Garde::BASE;
        return in_array($parent, ['/admin/session/', '/admin/'], true) || $parent === '' ? Garde::BASE : $parent;
    };
    foreach (array_diff_key($envois, $pages) as $chemin => $_) {
        $router->get($chemin, static function () use ($chemin, $proche): void {
            Garde::administrateur();
            throw HttpException::redirect($proche($chemin));
        });
    }
    foreach (array_diff_key($pages, $envois) as $chemin => $_) {
        $router->post($chemin, static function () use ($chemin): void {
            Garde::administrateur();
            throw HttpException::redirect($chemin === '/admin/session/etat/' ? Garde::BASE : $chemin);
        });
    }
    // Fiche d'un compte et ses actions (après les adresses fixes). Méthode non prévue : garde, puis retour à la fiche.
    $router->get('/admin/membres/{pseudo}/', [M::class, 'voir']);
    $router->get('/admin/membres/{pseudo}/supprimer/', [M::class, 'confirmerSuppression']);
    $router->post('/admin/membres/{pseudo}/confirmation/', [M::class, 'confirmation']);
    $router->post('/admin/membres/{pseudo}/mot-de-passe/', [M::class, 'motDePasse']);
    $router->post('/admin/membres/{pseudo}/supprimer/', [M::class, 'supprimer']);
    $versFiche = static function (string $pseudo): void {
        Garde::administrateur();
        throw HttpException::redirect(preg_match('/^[a-z0-9_]{3,20}$/', $pseudo) === 1 ? M::fiche($pseudo) : M::ADRESSE);
    };
    $router->post('/admin/membres/{pseudo}/', $versFiche);
    $router->get('/admin/membres/{pseudo}/confirmation/', $versFiche);
    $router->get('/admin/membres/{pseudo}/mot-de-passe/', $versFiche);
    // Signalements (App\Communaute\ModerationController) : même règle pour la méthode non prévue.
    $router->post(ModerationController::ADRESSE, static function (): void {
        Garde::administrateur();
        throw HttpException::redirect(ModerationController::ADRESSE);
    });
    $router->get(ModerationController::ADRESSE . 'decider/', static function (): void {
        Garde::administrateur();
        throw HttpException::redirect(ModerationController::ADRESSE);
    });
};
