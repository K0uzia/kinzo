<?php
/** Icône d'interface en SVG (tracés de la piste 10), décorative : le nom accessible est porté par le contrôle. @var string $nom */
$traces = [
    'accueil' => 'M4 11 L12 4 L20 11 M6 9.5 V20 H18 V9.5',
    'recherche' => 'M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13z M15.5 15.5 L20 20',
    'liste' => 'M8 6 H20 M8 12 H20 M8 18 H20 M4 6 H4.01 M4 12 H4.01 M4 18 H4.01',
    'stats' => 'M5 20 V12 M12 20 V5 M19 20 V9',
    'coche' => 'M5 12.5 L10 17.5 L19 7',
    'chevron' => 'M9 6 L15 12 L9 18',
    'theme' => 'M12 4a8 8 0 1 0 0 16a8 8 0 1 0 0-16z M12 4 V20 M12 8 H16.5 M12 12 H19.5 M12 16 H16.5',
    'fermer' => 'M6 6 L18 18 M18 6 L6 18',
    'lecture' => 'M8 5 L19 12 L8 19 Z',
    'externe' => 'M14 4 H20 V10 M20 4 L11 13 M18 14 V20 H4 V6 H10',
];
?>
<svg class="ico" width="1.25em" height="1.25em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="<?= e($traces[$nom]) ?>" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
