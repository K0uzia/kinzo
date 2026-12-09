<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fiche film (F5), refonte du 2026-12-06 (docs/maquettes/fiches.md) : haut de fiche plein cadre et « Ton suivi »
 * (socle), journal des visionnages (F8) à partir de deux (un seul : le panneau dit déjà « Vu, dernière fois le … »),
 * notes et avis, puis ce que TMDB dit du film (oeuvres/morceaux/details).
 * Zones (data-zone, zones.js) : haut de fiche et « Ton suivi », journal, notes et avis ; relues après une action sans
 * rechargement (docs/maquettes/fiches.md, « Mise à jour après une action ») ; suivi.js et zones.js demandés au premier geste par
 * fiche.js (data-suivi-script, data-zones-script), jamais avec la page.
 * @var array<string, mixed> $oeuvre @var array<string, mixed> $riche de OeuvresController::riche() @var array<string, mixed> $suivi état de Suivi::etatFilm() @var string $retour
 * @var bool $visiteur visiteur sans compte (suivi vide) @var array{inscription: string, connexion: string} $entrees
 */
use App\Core\View;
use App\Oeuvres\Format;
use App\Suivi\Suivi;

$meta = array_values(array_filter([
    $oeuvre['annee'] !== null ? (string) $oeuvre['annee'] : '',
    Format::duree($oeuvre['duree'] !== null ? (int) $oeuvre['duree'] : null),
    mb_strtolower(implode(', ', $oeuvre['genres'])),
]));
$meta = array_map(static fn (string $m): string => mb_strtoupper(mb_substr($m, 0, 1)) . mb_substr($m, 1), $meta);
$nb = count($suivi['dates']);
?>
<div data-zone="haut"<?= $visiteur ? '' : ' data-suivi-script="' . e(asset('/assets/js/suivi.js')) . '" data-zones-script="' . e(asset('/assets/js/zones.js')) . '"' ?>>
<?php partial('oeuvres/une', ['oeuvre' => $oeuvre, 'meta' => $meta, 'suivi' => $suivi, 'retour' => $retour, 'visiteur' => $visiteur, 'entrees' => $entrees,
    'etapes' => [['/', 'Accueil'], ...($visiteur ? [] : [['/liste/', 'Ma liste']]), [current_path(), (string) $oeuvre['titre']]]]) ?>
</div>
<?php if ($nb > 1): ?>
<section class="fiche-section fiche-journal" aria-labelledby="t-visionnages" data-zone="visionnages">
  <div class="conteneur">
    <div class="fiche-tete" data-apparition>
      <h2 id="t-visionnages">Mes visionnages</h2>
      <p class="fiche-tete__compte">Vu <?= $nb ?> fois</p>
    </div>
    <ol class="journal">
<?php foreach (array_reverse($suivi['dates']) as $i => $date): ?>
      <li class="journal__point<?= $i === $nb - 1 ? ' journal__point--dernier' : '' ?>"><span class="journal__rang"><?= e(Suivi::ordinal($i + 1)) ?> fois</span> <span class="journal__date"><?= e(Format::date(substr((string) $date, 0, 10))) ?></span></li>
<?php endforeach ?>
    </ol>
  </div>
</section>
<?php endif ?>
<?php $avis = App\Avis\Blocs::fiche($oeuvre, 0, $retour) ?>
<?= $avis ?>
<?= View::capture('oeuvres/morceaux/details', ['oeuvre' => $oeuvre, 'riche' => $riche, 'bande' => true]) ?>
