<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Legal;

use App\Core\View;

/**
 * Pages légales, sitemap et page d'erreur (repris de gabarits/pages-legales-php, adapté à Kinzo).
 * Tout le contenu vient de config/legal.php : une valeur null masque son bloc.
 */
final class LegalController
{
    public static function legal(): void
    {
        self::page('legal/mentions', self::titre('mentions'), 'mentions', '/mentions/');
    }

    public static function privacy(): void
    {
        self::page('legal/confidentialite', self::titre('confidentialite'), 'confidentialite', '/confidentialite/', [
            'traitements' => self::rows(config('legal.traitements', [])),
        ]);
    }

    public static function credits(): void
    {
        self::page('legal/credits', self::titre('credits'), 'credits', '/credits/', [
            'polices' => self::rows(config('legal.credits.polices', [])),
        ]);
    }

    public static function accessibility(): void
    {
        self::page('legal/accessibilite', self::titre('accessibilite'), 'accessibilite', '/accessibilite/', [
            'non_conformites' => array_values(array_filter((array) config('legal.accessibilite.non_conformites', []), 'is_string')),
        ]);
    }

    /**
     * llms.txt (rule web-seo) : résumé en Markdown et une ligne par page indexable, lus dans config/legal.php comme les
     * pages elles-mêmes (titres, descriptions, éditeur) : mêmes faits que le site.
     */
    public static function llms(): void
    {
        $base = rtrim((string) config('legal.url', ''), '/');
        $editeur = (array) config('legal.editeur', []);
        $lignes = [
            '# ' . (string) config('legal.nom', 'Kinzo'),
            '',
            '> ' . (string) config('legal.meta.accueil', ''),
            '',
            '- Adresse : ' . $base . '/',
            '- Ce que Kinzo n\'est pas : un service de vidéo. Kinzo ne diffuse aucun film ni aucune série : on y coche ce qu\'on a vu ailleurs.',
            '- Fiches et affiches des œuvres : TMDB (The Movie Database).',
        ];
        if (is_string($editeur['nom'] ?? null)) {
            $lignes[] = '- Éditeur : ' . $editeur['nom'] . (is_string($editeur['adresse'] ?? null) ? ', ' . $editeur['adresse'] : '');
        }
        if (is_string(config('legal.email'))) {
            $lignes[] = '- Contact : ' . (string) config('legal.email');
        }
        $lignes[] = '';
        $lignes[] = '## Pages';
        $lignes[] = '';
        foreach ((array) config('legal.sitemap', []) as $chemin) {
            if (!is_string($chemin) || preg_match('#^/(?!/)#', $chemin) !== 1) {
                continue;
            }
            $cle = $chemin === '/' ? 'accueil' : trim($chemin, '/');
            $titre = $chemin === '/' ? 'Accueil' : self::titre($cle);
            $lignes[] = '- [' . $titre . '](' . $base . $chemin . '): ' . (string) config('legal.meta.' . $cle, '');
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo implode("\n", $lignes), "\n";
    }

    /** Sitemap des seules pages indexables (rule web-seo : une page indexable si et seulement si elle y figure). */
    public static function sitemap(): void
    {
        $base = rtrim((string) config('legal.url', ''), '/');
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
        foreach ((array) config('legal.sitemap', []) as $chemin) {
            if (is_string($chemin) && preg_match('#^/(?!/)#', $chemin) === 1) {
                echo '  <url><loc>', e($base . $chemin), '</loc></url>', "\n";
            }
        }
        echo '</urlset>', "\n";
    }

    /** Page d'erreur au gabarit du site, vrai statut HTTP, noindex. */
    public static function errorPage(int $status = 404, ?string $message = null): void
    {
        $textes = [
            400 => ['Demande incomplète', 'La demande n\'a pas pu être traitée. Recharge la page et recommence.'],
            403 => ['Accès refusé', 'Cette page n\'est pas pour toi, ou ta session a expiré. Reconnecte-toi puis réessaie.'],
            404 => ['Page introuvable', 'Cette adresse ne mène nulle part. Elle a peut-être changé, ou une lettre s\'est glissée de travers.'],
            419 => ['Formulaire expiré', 'Le formulaire est resté ouvert trop longtemps. Recharge la page et recommence.'],
            405 => ['Méthode non autorisée', 'Cette adresse ne s\'utilise pas de cette façon.'],
            429 => ['Trop de tentatives', 'Doucement : attends un instant, puis réessaie.'],
            500 => ['Erreur du serveur', 'Quelque chose a cassé de notre côté. Réessaie dans un moment.'],
            503 => ['Kinzo en maintenance', 'On bricole la cabine de projection. Reviens dans quelques minutes.'],
        ];
        [$titre, $intro] = $textes[$status] ?? $textes[500];
        http_response_code($status);
        header('Cache-Control: no-store');
        View::render('legal/erreur', [
            'title' => $titre . ' · Kinzo',
            'noindex' => true,
            'erreur' => true,
            'styles' => ['/assets/css/legal.css'],
            'status' => $status,
            'error_title' => $titre,
            'error_intro' => $message ?? $intro,
            'liens' => self::rows(config('legal.erreur.liens', [])),
        ], (string) config('app.layout', 'layout'));
    }

    /** Titre d'une page indexable (config legal.titres), une seule source pour la page, llms.txt et Open Graph. */
    private static function titre(string $cle): string
    {
        return (string) config('legal.titres.' . $cle, $cle);
    }

    /** @param array<string, mixed> $data */
    private static function page(string $gabarit, string $titre, string $cle, string $chemin, array $data = []): void
    {
        View::render($gabarit, $data + [
            'title' => $titre . ' · Kinzo',
            'description' => (string) config('legal.meta.' . $cle, ''),
            'canonical' => rtrim((string) config('legal.url', ''), '/') . $chemin,
            'styles' => ['/assets/css/legal.css'],
            'page_titre' => $titre,
        ], (string) config('app.layout', 'layout'));
    }

    /**
     * Lignes d'un tableau de configuration : seules les lignes en tableau sont gardées,
     * et une adresse qui n'est ni locale, ni http(s), ni mailto est retirée.
     * @return list<array<string, mixed>>
     */
    private static function rows(mixed $lignes): array
    {
        $sortie = [];
        foreach ((array) $lignes as $ligne) {
            if (!is_array($ligne)) {
                continue;
            }
            if (isset($ligne['url']) && (!is_string($ligne['url']) || preg_match('#^(/(?!/)|https?://|mailto:)#i', $ligne['url']) !== 1)) {
                unset($ligne['url']);
            }
            $sortie[] = $ligne;
        }
        return $sortie;
    }
}
