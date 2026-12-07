<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Résumé de la saison ouverte (docs/maquettes/fiches.md, point 3) : « Saison 2 · 10 épisodes · 2012 », puis pour un
 * membre « 4 / 10 vus · reste 3 h 12 » et une barre. Seuls les épisodes déjà diffusés comptent (comme Suivi::etatSerie).
 * Les chiffres portent data-saison-vus, data-saison-reste et data-saison-barre : suivi.js les met à jour après une coche
 * sans rechargement ; pour un membre, le bloc est aussi une zone (data-zone, zones.js), relue après une action.
 * @var array<string, mixed> $oeuvre @var array<string, mixed> $saison avec ses épisodes @var array<string, mixed> $suivi
 * @var bool $visiteur @var int $dureeDefaut
 * Facultatif : bool $sansMeta (page de la saison : la méta est déjà dans le haut de page).
 */
use App\Suivi\Suivi;

$id = (int) $oeuvre['tmdb_id'];
$numero = (int) $saison['numero'];
$cle = 'serie:' . $id . ':' . $numero;
$nbEpisodes = count($saison['episodes']);
$aujourdhui = date('Y-m-d');
$diffuses = array_values(array_filter($saison['episodes'], static fn (array $ep): bool => !is_string($ep['date_diffusion']) || $ep['date_diffusion'] <= $aujourdhui));
$vus = count(array_filter($diffuses, static fn (array $ep): bool => isset($suivi['vusPassage'][$numero . ':' . (int) $ep['numero']])));
$reste = 0;
foreach ($diffuses as $ep) {
    if (!isset($suivi['vusPassage'][$numero . ':' . (int) $ep['numero']])) {
        $reste += $ep['duree'] !== null ? (int) $ep['duree'] : $dureeDefaut;
    }
}
$meta = empty($sansMeta) ? array_values(array_filter([
    $nbEpisodes > 0 ? $nbEpisodes . ($nbEpisodes > 1 ? ' épisodes' : ' épisode') : '',
    is_string($saison['date_diffusion']) ? substr($saison['date_diffusion'], 0, 4) : '',
    count($diffuses) < $nbEpisodes ? (count($diffuses) === 0 ? 'pas encore diffusée' : count($diffuses) . ' diffusés') : '',
])) : [];
$suivie = !$visiteur && $diffuses !== [];
if ($meta === [] && !$suivie) {
    return;
}
?>
    <div class="saison-progression<?= $suivie && $vus === count($diffuses) ? ' saison-progression--finie' : '' ?>"<?= $suivie ? ' data-zone="progression"' : '' ?>>
<?php if ($meta !== []): ?>
      <p class="saison-progression__meta"><?= e(implode(' · ', $meta)) ?></p>
<?php endif ?>
<?php if ($suivie): ?>
      <p class="saison-progression__chiffres"><strong><span data-saison-vus="<?= e($cle) ?>"><?= $vus ?></span> / <?= count($diffuses) ?></strong> vus<span class="saison-progression__reste" data-saison-reste="<?= e($cle) ?>" data-minutes="<?= $reste ?>"><?= $reste > 0 ? ' · ' . e(Suivi::reste($reste)) : '' ?></span></p>
      <svg class="barre-suivi saison-progression__barre" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="barre-suivi__fond" width="100" height="1"/><rect class="barre-suivi__part" width="<?= (int) round(100 * $vus / count($diffuses)) ?>" height="1" data-saison-barre="<?= e($cle) ?>" data-total="<?= count($diffuses) ?>"/></svg>
<?php endif ?>
    </div>
