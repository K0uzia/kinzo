<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Notifications;

use App\Core\Allegement;

/**
 * Appli installable (décision du 2026-12-07) : manifeste et service worker, servis depuis la racine par des routes
 * (portée « / », aucun en-tête Service-Worker-Allowed nécessaire).
 * Le service worker (templates/notifications/sw.js) reçoit ici sa VERSION et la liste exacte des fichiers qu'il garde :
 * la page « Pas de réseau » et les fichiers qu'elle charge, à leur adresse versionnée (asset()). Un fichier modifié
 * change la VERSION : le navigateur installe le nouveau service worker, qui reprend la liste et efface l'ancien cache.
 * Rien d'autre n'entre dans le cache (jamais une page de compte, une réponse POST, private ou no-store).
 */
final class Appli
{
    public const HORS_LIGNE = '/hors-ligne/';
    public const ICONES = '/assets/img/appli';

    /**
     * En-têtes posés par le module, relevés pour les tests (la ligne de commande ne garde pas les en-têtes).
     * @var list<string>
     */
    public static array $entetes = [];

    public static function entete(string $ligne): void
    {
        self::$entetes[] = $ligne;
        if (!headers_sent()) {
            header($ligne);
        }
    }

    /**
     * Déconnexion et suppression du compte (rule lecons-securite, « Service worker ») : cache HTTP effacé par le
     * navigateur (Clear-Site-Data « cache ») ; le stockage local (thème, raccourcis) est gardé (décision de l'humain du
     * 2026-12-07). Cache Storage, service worker et abonnement de l'appareil sont retirés par site.js sur la page qui
     * suit (marque posée ici, lue une fois par retirerServiceWorker) ; l'abonnement côté serveur, par
     * MembreController::deconnexion (adresse d'envoi jointe au formulaire) ou par la cascade de la suppression du compte.
     * Sans JavaScript, il n'y a ni service worker ni abonnement : rien d'autre à effacer.
     */
    public static function effacerNavigateur(): void
    {
        self::entete('Clear-Site-Data: "cache"');
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['appli_retirer'] = true;
        }
    }

    /** Vrai une fois, sur la page qui suit la déconnexion (jamais sur une page demandée d'avance par le navigateur). */
    public static function retirerServiceWorker(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['appli_retirer']) || \App\Core\Session::anticipee()) {
            return false;
        }
        unset($_SESSION['appli_retirer']);
        return true;
    }

    /** @return array<string, mixed> */
    public static function manifeste(): array
    {
        $a = (array) config('notifications.appli', []);
        $icone = static fn (string $fichier, string $taille, string $but): array => ['src' => asset(self::ICONES . '/' . $fichier), 'sizes' => $taille, 'type' => 'image/png', 'purpose' => $but];
        return [
            'id' => '/',
            'name' => (string) ($a['nom'] ?? 'Kinzo'),
            'short_name' => (string) ($a['nom'] ?? 'Kinzo'),
            'description' => (string) ($a['description'] ?? ''),
            'lang' => 'fr',
            'dir' => 'ltr',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => (string) ($a['couleur_fond'] ?? '#0e0d0c'),
            'theme_color' => (string) ($a['couleur_theme'] ?? '#0e0d0c'),
            'categories' => ['entertainment'],
            'icons' => [
                $icone('icone-192.png', '192x192', 'any'),
                $icone('icone-512.png', '512x512', 'any'),
                $icone('icone-masquable-192.png', '192x192', 'maskable'),
                $icone('icone-masquable-512.png', '512x512', 'maskable'),
            ],
        ];
    }

    /**
     * Fichiers de public/ chargés par la page « Pas de réseau » (gabarit du site, visiteur, sans fenêtre du compte) :
     * gardés par le service worker à leur adresse servie. Les polices sont demandées par les feuilles sans version :
     * leur date entre dans la VERSION.
     * @return list<string>
     */
    public static function fichiers(): array
    {
        $versionnes = array_map('asset', [
            '/assets/js/theme.js', '/assets/css/charte.css', '/assets/css/site.css', '/assets/css/preferences.css', '/assets/css/legal.css',
            '/assets/css/fenetres.css',
            '/assets/js/site.js', '/assets/img/tmdb.svg',
        ]);
        return [self::HORS_LIGNE, ...$versionnes, ...self::fixes()];
    }

    /** Texte du service worker : VERSION, FICHIERS et icônes posés au-dessus du script, commentaires retirés. */
    public static function serviceWorker(): string
    {
        $source = (string) file_get_contents(ROOT . '/templates/notifications/sw.js');
        $fichiers = self::fichiers();
        $dates = [];
        foreach ([...self::fixes(), '/../templates/layout.php', '/../templates/notifications/hors-ligne.php', '/../templates/partials/recherche/fenetre.php'] as $f) {
            $chemin = ROOT . '/public' . $f;
            $dates[] = $f . '@' . (is_file($chemin) ? (string) filemtime($chemin) : '-');
        }
        $version = substr(hash('sha256', $source . "\n" . implode("\n", $fichiers) . "\n" . implode("\n", $dates)), 0, 16);
        $entete = "'use strict';\n"
            . 'const VERSION = ' . json_encode($version) . ";\n"
            . 'const FICHIERS = ' . json_encode($fichiers, JSON_UNESCAPED_SLASHES) . ";\n"
            . 'const HORS_LIGNE = ' . json_encode(self::HORS_LIGNE, JSON_UNESCAPED_SLASHES) . ";\n"
            . 'const ICONE = ' . json_encode(asset(self::ICONES . '/icone-192.png'), JSON_UNESCAPED_SLASHES) . ";\n"
            . 'const BADGE = ' . json_encode(asset(self::ICONES . '/badge-96.png'), JSON_UNESCAPED_SLASHES) . ";\n";
        return $entete . Allegement::js($source);
    }

    /** Fichiers demandés sans version (polices des feuilles de style, logo du gabarit). @return list<string> */
    private static function fixes(): array
    {
        return [
            '/assets/kinzo-mark.svg',
            '/assets/polices/oswald/oswald-400-700-latin.woff2',
            '/assets/polices/source-sans-3/source-sans-3-400-700-latin.woff2',
        ];
    }
}
