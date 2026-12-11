<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Navigation;

/**
 * Navigation commune (maquettes docs/maquettes/refonte-parcours/navigation.md, décision du 2026-12-08) : quatre espaces,
 * Mon suivi, Découvrir, Amis, Moi. Seule source des entrées de l'en-tête, de la barre du bas, du menu du compte, des
 * sous-navigations et de la page courante.
 * - En-tête (grand écran) : Accueil, Ma liste, Ce soir, Découvrir, Amis, puis le lien direct vers la page de recherche
 *   (la loupe ouvre la fenêtre de recherche).
 * - Barre du bas (dès que l'en-tête ne tient plus) : Accueil, Ma liste, Découvrir, Amis, Moi. Ce soir y est un
 *   sous-onglet de Ma liste (décision du 2026-12-09) : « Ma liste » courante sur /ce-soir/.
 * - Menu du compte (avatar) : Mon profil, Réglages, Signalements (administrateur).
 * - Sous-navigations : Découvrir (Incontournables, Listes des membres, Défis), Ma liste (Ma liste, Calendrier, et Ce soir
 *   avec la barre du bas seulement).
 * - Wrapped (récap annuel) : bouton propre dans l'en-tête, à toutes les largeurs, pendant sa mise en avant seulement
 *   (wrapped() ; décision du 2026-12-10) ; la barre du bas garde ses cinq entrées.
 * Page courante : chaque adresse appartient à une rubrique (rubrique()) ; chaque entrée nomme les rubriques qu'elle
 * couvre (son rattachement) et reste courante sur toutes leurs pages, sous-pages comprises (courant()).
 */
final class Navigation
{
    /** Nom de la page des listes publiques des membres (/explorer/, ancien nom « Explorer »). */
    public const LISTES_MEMBRES = 'Listes des membres';

    /**
     * Entrées de l'en-tête d'un membre : adresse => [libellé, rattachement].
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function menu(): array
    {
        return [
            '/' => ['Accueil', ['accueil']],
            '/liste/' => ['Ma liste', ['liste']],
            '/ce-soir/' => ['Ce soir', ['ce-soir']],
            '/incontournables/' => ['Découvrir', ['decouvrir']],
            '/amis/' => ['Amis', ['amis']],
            '/recherche/' => ['Recherche', ['recherche']],
        ];
    }

    /**
     * Barre du bas d'un membre : adresse => [libellé, icône (null : son avatar), rattachement].
     * @param array<string, mixed> $compte
     * @return array<string, array{0: string, 1: ?string, 2: list<string>}>
     */
    public static function onglets(array $compte): array
    {
        return [
            '/' => ['Accueil', 'accueil', ['accueil']],
            '/liste/' => ['Ma liste', 'liste', ['liste', 'ce-soir']],
            '/incontournables/' => ['Découvrir', 'decouvrir', ['decouvrir']],
            '/amis/' => ['Amis', 'amis', ['amis']],
            self::profil($compte) => ['Moi', null, ['profil', 'reglages']],
        ];
    }

    /**
     * Menu du compte (avatar de l'en-tête) : adresse => [libellé, rattachement] ; Administration pour l'administrateur
     * (décision du 2026-12-11), avec le nombre d'alertes du tableau de bord (App\Admin\Alertes::nombre).
     * @param array<string, mixed> $compte
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function compte(array $compte, bool $admin): array
    {
        return [
            self::profil($compte) => ['Mon profil', ['profil']],
            \App\Membre\MembreMails::page() => ['Réglages', ['reglages']],
        ] + ($admin ? ['/admin/' => [self::administration((int) $compte['id']), ['administration']]] : []);
    }

    /** « Administration », suivi du nombre d'alertes quand il y en a (« Administration (2 alertes) »). */
    private static function administration(int $id): string
    {
        try {
            $n = \App\Admin\Alertes::nombre($id);
        } catch (\Throwable) {
            $n = 0;
        }
        return 'Administration' . ($n > 0 ? ' (' . $n . ($n > 1 ? ' alertes)' : ' alerte)') : '');
    }

    /**
     * Bouton « Wrapped » de l'en-tête : du 1er décembre au 15 janvier (config recap.ouverture et recap.mise_en_avant_fin,
     * seule source des dates), quand le membre a vu quelque chose cette année-là (App\Recap\Recap::enAvantPour, même
     * règle que le talon du profil) ; null le reste de l'année. @param array<string, mixed> $compte
     * @return ?array{href: string, annee: int, libelle: string}
     */
    public static function wrapped(array $compte, ?int $maintenant = null): ?array
    {
        $annee = \App\Recap\Recap::enAvantPour((int) $compte['id'], $maintenant);
        return $annee === null ? null : ['href' => \App\Recap\Recap::adresse($annee), 'annee' => $annee, 'libelle' => \App\Recap\Recap::NOM];
    }

    /** Adresse du profil d'un membre. @param array<string, mixed> $compte */
    public static function profil(array $compte): string
    {
        return '/@' . rawurlencode((string) $compte['pseudo']) . '/';
    }

    /**
     * Rubrique d'une adresse pour le membre connecté (pseudo : le sien), ou null (pages légales, connexion…).
     * Le profil d'un autre membre et ses sous-pages sont dans « amis » ; le sien, ses stats, son récap et ses favoris dans
     * « profil » ; les réglages, l'import et la suppression du compte dans « reglages ».
     */
    public static function rubrique(string $chemin, string $pseudo): ?string
    {
        $moi = '/@' . rawurlencode($pseudo) . '/';
        return match (true) {
            $chemin === '/' => 'accueil',
            self::sous($chemin, ['/liste/', '/calendrier/']) => 'liste',
            self::sous($chemin, ['/ce-soir/']) => 'ce-soir',
            self::sous($chemin, ['/incontournables/', '/explorer/', '/defis/']) => 'decouvrir',
            self::sous($chemin, [$moi, '/stats/', '/favoris/']) => 'profil',
            self::sous($chemin, [\App\Membre\MembreMails::page(), \App\Membre\MembreMails::chemin('suppression/')]) => 'reglages',
            self::sous($chemin, ['/amis/', '/@']) => 'amis',
            self::sous($chemin, ['/recherche/']) => 'recherche',
            self::sous($chemin, ['/admin/']) => 'administration',
            default => null,
        };
    }

    /**
     * Valeur d'aria-current d'une entrée : « page » sur son adresse, « true » sur une autre page de son rattachement,
     * null ailleurs. @param list<string> $rattachement
     */
    public static function courant(string $href, array $rattachement, string $chemin, ?string $rubrique): ?string
    {
        if ($rubrique === null || !in_array($rubrique, $rattachement, true)) {
            return null;
        }
        return $href === $chemin ? 'page' : 'true';
    }

    /**
     * Sous-navigations : espace => [nom du repère, adresse => libellé, centrée, adresses montrées avec la barre du bas
     * seulement] ; onglets absents tant que leur migration n'est pas appliquée (Listes des membres : 490, Défis : 510).
     * Centrée : sur les pages au titre centré (aucun espace aujourd'hui : têtes de page à gauche, site.css .page-tete ;
     * Ce soir, au titre centré, le demande elle-même).
     * @return array<string, array{nom: string, liens: array<string, string>, centree: bool, telephone: list<string>}>
     */
    public static function sousNavigations(): array
    {
        $communaute = class_exists('App\Communaute\Blocs') && \App\Communaute\Blocs::actif();
        return [
            'decouvrir' => ['nom' => 'Découvrir', 'centree' => false, 'telephone' => [], 'liens' => ['/incontournables/' => 'Incontournables']
                + ($communaute ? ['/explorer/' => self::LISTES_MEMBRES] : [])
                + (\App\Defis\Defis::actif() ? ['/defis/' => 'Défis'] : [])],
            'liste' => ['nom' => 'Ma liste', 'centree' => false, 'telephone' => ['/ce-soir/'],
                'liens' => ['/liste/' => 'Ma liste', '/calendrier/' => 'Calendrier', '/ce-soir/' => 'Ce soir']],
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
