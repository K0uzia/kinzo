<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Préchargement des pages à l'intention (Speculation Rules, Chromium ; ignoré ailleurs). Inclus par config/app.php :
 * le gabarit écrit ce texte tel quel dans <script type="speculationrules">, la CSP l'autorise par son empreinte SHA-256
 * (aucun script en ligne permis, aucun mot-clé inconnu des autres navigateurs).
 * À l'intention seulement (pointeur posé sur un lien, ou appui qui commence) : fiches rendues d'avance (prerender), autres
 * pages en HTML seul (prefetch). site.js retire et repose les règles à chaque envoi (aucune page préchargée périmée).
 * Jamais : une page qui agit ou qui lit un jeton (compte, administration, suivi, désinscription, Wrapped partagé), un export, une image, la
 * recherche (elle interroge TMDB), un nouvel onglet, un téléchargement, un lien marqué data-sans-prechargement.
 */
$compte = rtrim((string) ((require __DIR__ . '/membres.php')['base'] ?? '/compte'), '/');

$exclus = [$compte . '/*', '/admin/*', '/suivi/*', '/recherche/*', '/calendrier/desinscription/*', '/wrapped/*', '/recap/*', '/images/*', '/*\.(json|csv|xml|txt)'];
$jamais = ['not' => ['selector_matches' => '[target], [download], [rel~="nofollow"], [data-sans-prechargement]']];

return json_encode([
    // Fiches : rendues d'avance (image du haut comprise), la transition depuis la carte est nette dès le clic.
    'prerender' => [[
        'source' => 'document',
        'where' => ['and' => [['href_matches' => ['/film/*', '/serie/*', '/anime/*']], $jamais]],
        'eagerness' => 'moderate',
    ]],
    'prefetch' => [[
        'source' => 'document',
        'where' => ['and' => [['href_matches' => '/*'], ['not' => ['href_matches' => $exclus]], $jamais]],
        'eagerness' => 'moderate',
    ]],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
