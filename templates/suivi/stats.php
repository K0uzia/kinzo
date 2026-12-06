<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Mes stats (F10 ; maquette docs/maquettes/stats.md) : période en GET, quatre chiffres sur un ticket, heures par genre et
 * par type. Chaque barre est une ligne de tableau avec sa valeur écrite (lecteurs d'écran : un vrai tableau).
 * Rien de coché : une phrase et une seule action (chercher un titre). « Le savais-tu » arrive en V3.
 * @var string $periode @var array{minutes: int, films: int, series: int, episodes: int, types: array<string, int>, genres: array<string, int>} $stats
 * @var bool $jamais aucun visionnage, toutes périodes confondues
 */
use App\Oeuvres\Format;
use App\Suivi\Stats;

$m = $stats['minutes'];
$pluriel = static fn (int $n, string $un, string $plusieurs): string => $n > 1 ? $plusieurs : $un;
$barres = static function (array $valeurs, string $legende, callable $classe): void {
    $max = max(1, ...array_values($valeurs));
?>
    <table class="barres">
      <caption><span class="sr"><?= e($legende) ?></span></caption>
      <thead><tr><th scope="col"><span class="sr">Nom</span></th><th scope="col"><span class="sr">Temps</span></th></tr></thead>
      <tbody>
<?php foreach ($valeurs as $nom => $minutes): ?>
        <tr>
          <th scope="row"><?= e((string) $nom) ?></th>
          <td>
            <div class="barres__ligne">
              <svg class="barres__barre" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><?php if ($minutes > 0): ?><rect class="barres__part <?= e($classe((string) $nom)) ?>" width="<?= max(1, (int) round(100 * $minutes / $max)) ?>" height="1"/><?php endif ?></svg>
              <span class="barres__valeur"><?= e(Stats::heures((int) $minutes)) ?></span>
            </div>
          </td>
        </tr>
<?php endforeach ?>
      </tbody>
    </table>
<?php
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/stats/', 'Mes stats']]]) ?>
<?php if ($jamais): ?>
<section class="conteneur suivi-vide" aria-labelledby="t-stats">
  <img class="suivi-vide__logo" src="/assets/kinzo-mark.svg" width="160" height="160" alt="">
  <h1 id="t-stats">Mes stats</h1>
  <p class="suivi-vide__texte">Coche un premier titre pour voir tes stats : ton temps devant l'écran, tes films, tes séries, tes genres.</p>
  <a class="bouton" href="/recherche/"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher un titre</a>
</section>
<?php else: ?>
<div class="conteneur mes-stats">
  <div class="mes-stats__tete">
    <h1 id="t-stats">Mes stats</h1>
    <form class="mes-stats__periode" method="get" action="/stats/">
      <label for="periode">Période</label>
      <div class="suivi-statut__ligne">
        <select id="periode" name="periode">
<?php foreach (Stats::PERIODES as $cle => $libelle): ?>
          <option value="<?= e($cle) ?>"<?= $cle === $periode ? ' selected' : '' ?>><?= e($libelle) ?></option>
<?php endforeach ?>
        </select>
        <button class="bouton-secondaire" type="submit">Voir</button>
      </div>
    </form>
  </div>
<?php if ($m === 0): ?>
  <p class="etat-oeuvres" role="status">Rien de coché <?= $periode === 'mois' ? 'ce mois-ci' : 'cette année' ?> pour l'instant. <a class="lien" href="/stats/">Voir depuis toujours</a></p>
<?php else: ?>
  <section class="ticket" aria-labelledby="t-chiffres">
    <h2 class="sr" id="t-chiffres">Chiffres clés : <?= e(mb_strtolower(Stats::PERIODES[$periode])) ?></h2>
    <dl class="ticket__chiffres">
      <div><dt><?= $m < 2 * 1440 ? 'jour devant l\'écran' : 'jours devant l\'écran' ?></dt><dd class="chiffre"><?= e(Stats::jours($m)) ?></dd><dd class="ticket__detail">soit <?= e(Format::duree($m)) ?></dd></div>
      <div><dt><?= $pluriel($stats['films'], 'film vu', 'films vus') ?></dt><dd class="chiffre"><?= $stats['films'] ?></dd></div>
      <div><dt><?= $pluriel($stats['series'], 'série regardée', 'séries regardées') ?></dt><dd class="chiffre"><?= $stats['series'] ?></dd></div>
      <div><dt><?= $pluriel($stats['episodes'], 'épisode vu', 'épisodes vus') ?></dt><dd class="chiffre"><?= $stats['episodes'] ?></dd></div>
    </dl>
  </section>
<?php if ($stats['genres'] !== []): ?>
  <section class="p10-bloc mes-stats__bloc" aria-labelledby="t-genres">
    <h2 id="t-genres">Tes genres</h2>
    <p class="p10-sous">Un titre compte dans chacun de ses genres. Chaque visionnage compte, revisionnages compris.</p>
<?php $barres($stats['genres'], 'Temps passé par genre', static fn (string $nom): string => 'barres__part--genre') ?>
  </section>
<?php endif ?>
  <section class="p10-bloc mes-stats__bloc" aria-labelledby="t-types">
    <h2 id="t-types">Par type</h2>
<?php $barres(['Films' => $stats['types']['film'], 'Séries' => $stats['types']['serie'], 'Anime' => $stats['types']['anime']], 'Temps passé par type', static fn (string $nom): string => 'barres__part--' . match ($nom) { 'Films' => 'film', 'Séries' => 'serie', default => 'anime' }) ?>
  </section>
<?php endif ?>
</div>
<?php endif ?>
