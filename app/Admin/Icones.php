<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

/**
 * Icônes de l'administration (tracés de la maquette docs/maquettes/admin/maquette/generer.mjs, trait de 24 px dessiné par
 * .adm-ico dans admin.css) et pastilles de statut (composants/pastille-statut : icône et texte, jamais la couleur seule).
 * Décor : aria-hidden, le texte voisin porte le sens.
 */
final class Icones
{
    public const TRACES = [
        'accueil' => 'M4 15a8 8 0 1 1 16 0M12 15l4-5M4 19h16',
        'systeme' => 'M4 4h16v6H4zM4 14h16v6H4zM8 7h.01M8 17h.01',
        'emails' => 'M3 6h18v12H3zM3 7l9 6 9-6',
        'journal' => 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
        'membres' => 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2.5 21a6.5 6.5 0 0 1 13 0M16 3.5a4 4 0 0 1 0 7.5M18 14.5a6.5 6.5 0 0 1 3.5 6.5',
        'signalements' => 'M5 21V4h11l-1.5 4L16 12H5',
        'securite' => 'M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6zM9 12l2 2 4-4',
        'site' => 'M19 12H5M11 6l-6 6 6 6',
        'sortir' => 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
        'replier' => 'M3 4h18v16H3zM9 4v16M16 10l-2 2 2 2',
        'menu' => 'M4 7h16M4 12h16M4 17h16',
        'fermer' => 'M6 6l12 12M18 6 6 18',
        'chevron' => 'm9 6 6 6-6 6',
        'loupe' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4',
        'horloge' => 'M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z',
        'ok' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM8 12l3 3 5-6',
        'attention' => 'M10.3 4.3a2 2 0 0 1 3.4 0l7.5 13A2 2 0 0 1 19.5 20h-15a2 2 0 0 1-1.7-2.7zM12 9.5v4M12 16.5v.01',
        'erreur' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 8v5M12 16h.01',
        'neutre' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM8 12h8',
        'hausse' => 'm3 17 6-6 4 4 8-8M15 7h6v6',
        'baisse' => 'm3 7 6 6 4-4 8 8M15 17h6v-6',
        'stable' => 'M4 12h16M16 8l4 4-4 4',
        'base' => 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zM4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3',
        'tache' => 'M4 12a8 8 0 0 1 14-5.3M20 4v4h-4M20 12a8 8 0 0 1-14 5.3M4 20v-4h4',
        'film' => 'M4 4h16v16H4zM8 4v16M16 4v16M4 8h4M4 12h4M4 16h4M16 8h4M16 12h4M16 16h4',
        'cloche' => 'M6 16v-5a6 6 0 1 1 12 0v5l2 2H4zM10 21h4',
        'import' => 'M12 4v11M7 10l5 5 5-5M5 20h14',
        'globe' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3c2.5 3 2.5 15 0 18M12 3c-2.5 3-2.5 15 0 18',
        'coche' => 'm5 12 5 5 9-10',
        'personne' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
        'cle' => 'M14.5 9.5a4 4 0 1 0-1.7 3.3L20 20M16 16l2-2M18 18l2-2',
        'envoi' => 'M4 12 20 4l-4 16-4-7zM12 13l8-9',
        'corbeille' => 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
        'points' => 'M5 12h.01M12 12h.01M19 12h.01',
        'masquer' => 'M3 3l18 18M10.6 6.1A9.8 9.8 0 0 1 12 6c5 0 9 6 9 6a17 17 0 0 1-2.6 3.2M6.6 6.6C4.3 8.1 3 12 3 12s4 6 9 6a9.3 9.3 0 0 0 4.4-1.1',
        'oeil' => 'M3 12s4-6 9-6 9 6 9 6-4 6-9 6-9-6-9-6zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
        'retour' => 'm15 6-6 6 6 6',
        'calendrier' => 'M4 6h16v15H4zM4 10h16M8 3v5M16 3v5',
        'relancer' => 'M4 12a8 8 0 0 1 14-5.3M20 4v4h-4',
        'serveur' => 'M5 4h14v16H5zM9 8h6M9 12h6M9 16h2',
        // Tri et listes (sections/admin-liste).
        'tri' => 'M8 9l4-4 4 4M8 15l4 4 4-4',
        'asc' => 'M12 19V5M6 11l6-6 6 6',
        'desc' => 'M12 5v14M6 13l6 6 6-6',
        'aucun' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4M8.5 8.5l5 5M13.5 8.5l-5 5',
    ];

    /** Pastille : ton => [classe de la brique, icône]. */
    private const TONS = [
        'succes' => ['succes', 'ok'],
        'attention' => ['attention', 'attention'],
        'erreur' => ['erreur', 'erreur'],
        'neutre' => ['neutre', 'neutre'],
        'info' => ['info', 'horloge'],
    ];

    public static function svg(string $nom, string $classe = 'adm-ico'): string
    {
        $trace = self::TRACES[$nom] ?? self::TRACES['neutre'];
        return '<svg class="' . e($classe) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $trace . '"/></svg>';
    }

    /** Pastille de statut ; tons : succes, attention, erreur, neutre, info. */
    public static function pastille(string $ton, string $texte): string
    {
        [$classe, $icone] = self::TONS[$ton] ?? self::TONS['neutre'];
        return '<span class="pastille pastille--' . $classe . '">' . self::svg($icone) . e($texte) . '</span>';
    }
}
