<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Navigation;

/**
 * Navigation commune (maquettes docs/maquettes/refonte-parcours/navigation.md, décision du 2026-12-08) : quatre espaces,
 * Mon suivi, Découvrir, Amis, Moi. Seule source des entrées de l'en-tête, de la barre du bas, des sous-navigations et
 * de l'espace courant d'une adresse.
 * - En-tête (grand écran) : Accueil, Ma liste, Ce soir, Découvrir, Amis, puis le lien direct vers la page de recherche
 *   (la loupe ouvre la fenêtre de recherche).
 * - Barre du bas (dès que l'en-tête ne tient plus) : Accueil, Ma liste, Découvrir, Amis, Moi.
 * - Sous-navigations : Découvrir (Incontournables, Listes des membres, Défis), Ma liste (Ma liste, Calendrier).
 */
final class Navigation
{
    /** Nom de la page des listes publiques des membres (/explorer/, ancien nom « Explorer »). */
    public const LISTES_MEMBRES = 'Listes des membres';

    /**
     * Entrées de l'en-tête d'un membre : adresse => [libellé, espace].
     * @return array<string, array{0: string, 1: string}>
     */
    public static function menu(): array
    {
        return [
            '/' => ['Accueil', 'accueil'],
            '/liste/' => ['Ma liste', 'liste'],
            '/ce-soir/' => ['Ce soir', 'ce-soir'],
            '/incontournables/' => ['Découvrir', 'decouvrir'],
            '/amis/' => ['Amis', 'amis'],
            '/recherche/' => ['Recherche', 'recherche'],
        ];
    }

    /**
     * Barre du bas d'un membre : adresse => [libellé, icône (null : son avatar), espace].
     * @param array<string, mixed> $compte
     * @return array<string, array{0: string, 1: ?string, 2: string}>
     */
    public static function onglets(array $compte): array
    {
        return [
            '/' => ['Accueil', 'accueil', 'accueil'],
            '/liste/' => ['Ma liste', 'liste', 'liste'],
            '/incontournables/' => ['Découvrir', 'decouvrir', 'decouvrir'],
            '/amis/' => ['Amis', 'amis', 'amis'],
            self::profil($compte) => ['Moi', null, 'moi'],
        ];
    }

    /** Adresse du profil d'un membre. @param array<string, mixed> $compte */
    public static function profil(array $compte): string
    {
        return '/@' . rawurlencode((string) $compte['pseudo']) . '/';
    }

    /**
     * Espace d'une adresse pour le membre connecté (pseudo : le sien), ou null (pages légales, compte, admin…).
     * Le profil d'un autre membre et ses sous-pages sont dans « Amis » ; les siens, ses stats, ses favoris et ses
     * réglages dans « Moi ».
     */
    public static function espace(string $chemin, string $pseudo): ?string
    {
        $moi = '/@' . rawurlencode($pseudo) . '/';
        return match (true) {
            $chemin === '/' => 'accueil',
            self::sous($chemin, ['/liste/', '/calendrier/']) => 'liste',
            self::sous($chemin, ['/ce-soir/']) => 'ce-soir',
            self::sous($chemin, ['/incontournables/', '/explorer/', '/defis/']) => 'decouvrir',
            self::sous($chemin, [$moi, '/stats/', '/favoris/', \App\Membre\MembreMails::page()]) => 'moi',
            self::sous($chemin, ['/amis/', '/@']) => 'amis',
            self::sous($chemin, ['/recherche/']) => 'recherche',
            default => null,
        };
    }

    /**
     * Sous-navigations : espace => [nom du repère, adresse => libellé, centrée] ; onglets absents tant que leur migration
     * n'est pas appliquée (Listes des membres : 490, Défis : 510). Centrée : sur les pages au titre centré.
     * @return array<string, array{nom: string, liens: array<string, string>, centree: bool}>
     */
    public static function sousNavigations(): array
    {
        $communaute = class_exists('App\Communaute\Blocs') && \App\Communaute\Blocs::actif();
        return [
            'decouvrir' => ['nom' => 'Découvrir', 'centree' => true, 'liens' => ['/incontournables/' => 'Incontournables']
                + ($communaute ? ['/explorer/' => self::LISTES_MEMBRES] : [])
                + (\App\Defis\Defis::actif() ? ['/defis/' => 'Défis'] : [])],
            'liste' => ['nom' => 'Ma liste', 'centree' => false, 'liens' => ['/liste/' => 'Ma liste', '/calendrier/' => 'Calendrier']],
        ];
    }

    /** @param list<string> $prefixes */
    private static function sous(string $chemin, array $prefixes): bool
    {
        foreach ($prefixes as $p) {
            if (str_starts_with($chemin, $p)) {
                return true;
            }
        }
        return false;
    }
}
