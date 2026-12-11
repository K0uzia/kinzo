<?php
declare(strict_types=1);

use App\Core\Router;
use App\Core\View;

// Table des routes : une ligne par adresse. Les contrôleurs vivent dans app/<Domaine>/.
$router = new Router();

$router->get('/', static function (): void {
    // Compte connecté : son accueil (séries en cours, épisode suivant). Sans cookie de session, aucune session n'est ouverte.
    $membre = App\Membre\MembreAuth::current();
    if ($membre !== null) {
        App\Suivi\SuiviController::accueil($membre);
        return;
    }
    View::render('pages/accueil-public', [
        'title' => (string) config('legal.titres.accueil'),
        'description' => (string) config('legal.meta.accueil'),
        'canonical' => rtrim((string) config('legal.url', 'https://kinzo.kouzia.com'), '/') . '/',
        'styles' => ['/assets/css/heros.css', '/assets/css/accueil.css'],
        'scripts' => ['/assets/js/carrousel.js'],
        'heros' => true,
        // Tendances de TMDB lues côté serveur, une fois par jour au plus ; vides si TMDB ne répond pas (section masquée).
        'films' => App\Oeuvres\Catalogue::tendances('film'),
        'series' => App\Oeuvres\Catalogue::tendances('serie'),
        'une' => App\Oeuvres\Catalogue::tendancesMelees(),
    ], 'layout');
});

(require __DIR__ . '/Legal/routes.php')($router);
(require __DIR__ . '/Membre/routes.php')($router);
(require __DIR__ . '/Oeuvres/routes.php')($router);
(require __DIR__ . '/Suivi/routes.php')($router);
(require __DIR__ . '/Calendrier/routes.php')($router);
(require __DIR__ . '/Social/routes.php')($router);
(require __DIR__ . '/Comparaison/routes.php')($router);
(require __DIR__ . '/Listes/routes.php')($router);
(require __DIR__ . '/Import/routes.php')($router);
(require __DIR__ . '/Avis/routes.php')($router);
(require __DIR__ . '/Notifications/routes.php')($router);
(require __DIR__ . '/Communaute/routes.php')($router);
(require __DIR__ . '/Defis/routes.php')($router);
(require __DIR__ . '/Recap/routes.php')($router);
// Administration (décision du 2026-12-11) : après la communauté, dont elle reprend la page des signalements.
(require __DIR__ . '/Admin/routes.php')($router);

$router->notFound = static fn () => App\Legal\LegalController::errorPage(404);

return $router;
