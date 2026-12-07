<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Calendrier;

use App\Core\Csrf;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;

/**
 * Pages du calendrier (F25) : /calendrier/ (membre connecté), choix du récap en POST, désinscription par le lien d'un
 * récap (sans connexion : le jeton fait foi). Toutes en noindex et sans cache (security.private_prefixes).
 */
final class CalendrierController
{
    /** GET /calendrier/?tout=1 */
    public static function page(): void
    {
        $membre = self::membre();
        $id = (int) $membre['id'];
        Session::resume();
        $message = isset($_SESSION['calendrier_message']) && is_string($_SESSION['calendrier_message']) ? $_SESSION['calendrier_message'] : null;
        unset($_SESSION['calendrier_message']);
        self::rendre('calendrier/page', 'Calendrier', Calendrier::lire($id) + [
            'recap' => Recap::actif($id),
            'prochainEnvoi' => Recap::prochainEnvoi(),
            'message' => $message,
            'tout' => ($_GET['tout'] ?? null) === '1',
        ]);
    }

    /** POST /calendrier/recap/ : case « recap » cochée (1) ou non. Retour sur la section du formulaire, phrase de confirmation. */
    public static function recap(): void
    {
        Csrf::check();
        $membre = self::membre();
        $actif = ($_POST['recap'] ?? null) === '1';
        $change = Recap::choisir((int) $membre['id'], $actif);
        Session::start();
        $_SESSION['calendrier_message'] = match (true) {
            $actif && $change => 'C\'est noté : ton premier récap arrive le ' . str_replace(' ', "\u{00A0}", Recap::prochainEnvoi()) . ' au matin.',
            $actif => 'Le récap est déjà activé, rien ne change.',
            $change => 'C\'est noté : plus de récap par e-mail.',
            default => 'Le récap est déjà désactivé, rien ne change.',
        };
        throw HttpException::redirect('/calendrier/#recap');
    }

    /** GET /calendrier/desinscription/?jeton= : un bouton, jamais d'effet au simple chargement (antivirus de messagerie). */
    public static function desinscription(): void
    {
        self::pageAJeton();
        $fait = ($_GET['fait'] ?? null) === '1';
        $jeton = is_string($_GET['jeton'] ?? null) ? (string) $_GET['jeton'] : '';
        self::rendre('calendrier/desinscription', 'Ne plus recevoir le récap', [
            'etat' => $fait ? 'fait' : (Recap::jetonValide($jeton) !== null ? 'question' : 'perime'),
            'jeton' => $jeton,
        ]);
    }

    /** POST /calendrier/desinscription/ : origine vérifiée, le jeton du lien tient lieu de jeton CSRF (personne non connectée). */
    public static function desinscrire(): void
    {
        Csrf::checkOrigin();
        self::pageAJeton();
        if (FormGuard::rateLimited('calendrier-desinscription', 20, 15)) {
            throw new HttpException(429, 'Beaucoup d\'essais depuis cette connexion. Patiente un quart d\'heure puis réessaie.');
        }
        $jeton = is_string($_POST['jeton'] ?? null) ? (string) $_POST['jeton'] : '';
        if (!Recap::desinscrire($jeton)) {
            self::rendre('calendrier/desinscription', 'Ne plus recevoir le récap', ['etat' => 'perime', 'jeton' => '']);
            return;
        }
        throw HttpException::redirect('/calendrier/desinscription/?fait=1');
    }

    // ---------------------------------------------------------------- outils

    /** @return array<string, mixed> membre connecté, sinon redirection vers la connexion (retour sur cette page) */
    private static function membre(): array
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        $membre = MembreAuth::current();
        if ($membre !== null) {
            return $membre;
        }
        $retour = MembreController::retour($_SERVER['REQUEST_URI'] ?? null);
        throw HttpException::redirect(MembreMails::chemin('connexion/') . ($retour !== null ? '?retour=' . rawurlencode($retour) : ''));
    }

    /**
     * Page ouverte par un lien à jeton : le jeton ne part jamais vers un autre site par le Referer, rien en cache.
     * « same-origin » et non « no-referrer » : avec no-referrer, le navigateur envoie « Origin: null » avec le formulaire
     * et la vérification d'origine le refuse (403 constaté dans Chromium).
     */
    private static function pageAJeton(): void
    {
        header('Referrer-Policy: same-origin');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
    }

    /** @param array<string, mixed> $donnees */
    private static function rendre(string $gabarit, string $titre, array $donnees): void
    {
        View::render($gabarit, $donnees + [
            'connecte' => MembreAuth::current() !== null,
            'title' => $titre . ' · Kinzo',
            'noindex' => true,
            'styles' => ['/assets/css/calendrier.css'],
        ], (string) config('app.layout', 'layout'));
    }
}
