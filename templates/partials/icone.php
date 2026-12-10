<?php
/** Icône d'interface en SVG (tracés de la piste 10), décorative : le nom accessible est porté par le contrôle. @var string $nom */
$traces = [
    'accueil' => 'M4 11 L12 4 L20 11 M6 9.5 V20 H18 V9.5',
    'recherche' => 'M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13z M15.5 15.5 L20 20',
    'liste' => 'M8 6 H20 M8 12 H20 M8 18 H20 M4 6 H4.01 M4 12 H4.01 M4 18 H4.01',
    'stats' => 'M5 20 V12 M12 20 V5 M19 20 V9',
    'listes' => 'M4 4 H10 V10 H4 Z M14 4 H20 V10 H14 Z M4 14 H10 V20 H4 Z M14 14 H20 V20 H14 Z',
    'coche' => 'M5 12.5 L10 17.5 L19 7',
    'chevron' => 'M9 6 L15 12 L9 18',
    'theme' => 'M12 4a8 8 0 1 0 0 16a8 8 0 1 0 0-16z M12 4 V20 M12 8 H16.5 M12 12 H19.5 M12 16 H16.5',
    'affichage' => 'M4 7 H12 M18 7 H20 M15 4.5 a2.5 2.5 0 1 1 0 5 a2.5 2.5 0 1 1 0-5z M4 17 H6 M12 17 H20 M9 14.5 a2.5 2.5 0 1 1 0 5 a2.5 2.5 0 1 1 0-5z',
    'fermer' => 'M6 6 L18 18 M18 6 L6 18',
    'lecture' => 'M8 5 L19 12 L8 19 Z',
    'menu' => 'M4 7 H20 M4 12 H20 M4 17 H20',
    'externe' => 'M14 4 H20 V10 M20 4 L11 13 M18 14 V20 H4 V6 H10',
    'plus' => 'M5 12 H5.01 M12 12 H12.01 M19 12 H19.01',
    'cadenas' => 'M6 11 H18 V20 H6 Z M8.5 11 V8 a3.5 3.5 0 0 1 7 0 V11',
    'amis' => 'M9 11a3.5 3.5 0 1 0 0-7a3.5 3.5 0 0 0 0 7z M3 20 a6 6 0 0 1 12 0 M15.5 4.6 a3.3 3.3 0 0 1 0 6.3 M17.5 14 a5.5 5.5 0 0 1 3.5 6',
    'oeil' => 'M2.5 12 C5 7.5 8.3 5.5 12 5.5 C15.7 5.5 19 7.5 21.5 12 C19 16.5 15.7 18.5 12 18.5 C8.3 18.5 5 16.5 2.5 12 Z M12 9 a3 3 0 1 1 0 6 a3 3 0 1 1 0-6z',
    'oeil-barre' => 'M2.5 12 C5 7.5 8.3 5.5 12 5.5 C15.7 5.5 19 7.5 21.5 12 C19 16.5 15.7 18.5 12 18.5 C8.3 18.5 5 16.5 2.5 12 Z M12 9 a3 3 0 1 1 0 6 a3 3 0 1 1 0-6z M4 4 L20 20',
    'bobine' => 'M12 3.5a8.5 8.5 0 1 1 0 17a8.5 8.5 0 0 1 0-17z M12 6.6a1.4 1.4 0 1 1 0 2.8a1.4 1.4 0 0 1 0-2.8z M12 14.6a1.4 1.4 0 1 1 0 2.8a1.4 1.4 0 0 1 0-2.8z M6.6 12a1.4 1.4 0 1 1 2.8 0a1.4 1.4 0 0 1-2.8 0z M14.6 12a1.4 1.4 0 1 1 2.8 0a1.4 1.4 0 0 1-2.8 0z',
    'decouvrir' =>'M12 3a9 9 0 1 1 0 18a9 9 0 0 1 0-18z M15.5 8.5 L13.5 13.5 L8.5 15.5 L10.5 10.5 Z',
];
?>
<svg class="ico" width="1.25em" height="1.25em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="<?= e($traces[$nom]) ?>" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
