<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Les absurdes » de Mes stats (F18 ; maquette docs/maquettes/stats.md, « V3 ») : bande pleine largeur, cinq cartes au
 * plus, chacune de sa forme : billet des équivalences (deux parties de même taille séparées par une perforation), plus
 * gros binge et série la plus longue terminée (avec l'affiche du titre), habitudes (pays, année de sortie, tête
 * d'affiche), remords du moment (cimetière, pile de la honte). Une ligne ou une carte
 * sans donnée n'existe pas. Données : App\Recap\Blocs::absurdes.
 * @var string $periode @var list<array{cle: string, sur: string, grand: string, phrase: string}> $equivalences
 * @var ?array<string, mixed> $binge @var ?array<string, mixed> $terminee @var ?array<string, mixed> $pays
 * @var ?array<string, mixed> $annee @var ?array<string, mixed> $acteur @var ?array<string, mixed> $cimetiere @var ?array<string, mixed> $pile
 */
use App\Oeuvres\Affiches;
use App\Recap\Recap;
use App\Suivi\Stats;

$habitudes = array_filter([
    $pays !== null ? ['Pays de production', $pays['nom'], $pays['part'] . "\u{00A0}% de ton temps"] : null,
    $annee !== null ? ['Année de sortie', (string) $annee['annee'], Recap::titresTexte((int) $annee['titres']) . ', une bonne cuvée'] : null,
    $acteur !== null ? ['Tête d\'affiche', (string) $acteur['nom'], 'dans ' . Recap::titresTexte((int) $acteur['titres'])] : null,
]);
$noms = $cimetiere !== null ? array_map(static fn (array $t): string => $t['titre'], $cimetiere['titres']) : [];
$titreBinge = $binge !== null ? Recap::titre((string) $binge['cle']) : null;
// Une affiche ne revient pas d'une carte à l'autre : le binge de la série terminée garde le titre, sans son affiche.
$afficheBinge = $titreBinge !== null && !($terminee !== null && $terminee['oeuvre_id'] !== null && $terminee['oeuvre_id'] === $titreBinge['oeuvre_id']) ? $titreBinge : null;
/** Affiche d'une carte (titre du cache), ou son cadre de repli. @param ?array<string, mixed> $o */
$affiche = static function (?array $o, string $classe, string $sizes): string {
    if ($o === null) {
        return '';
    }
    $img = $o['oeuvre_id'] !== null ? Affiches::attributs('oeuvre', (int) $o['oeuvre_id'], Affiches::AFFICHE_PETITE, $o['affiche'], $sizes) : null;
    return '<span class="affiche affiche--' . e((string) $o['type']) . ' ' . e($classe) . '" aria-hidden="true">'
        . ($img !== null ? '<img ' . $img . ' alt="" width="185" height="278" loading="lazy" decoding="async">' : '<span class="affiche__titre">' . e((string) $o['titre']) . '</span>') . '</span>';
};
$quoi = $binge !== null ? implode(' et ', array_filter([$binge['episodes'] > 0 ? $binge['episodes'] . ' ' . ($binge['episodes'] > 1 ? 'épisodes' : 'épisode') : null, $binge['films'] > 0 ? $binge['films'] . ' ' . ($binge['films'] > 1 ? 'films' : 'film') : null])) : '';
?>
<section class="stats-absurdes" aria-labelledby="t-absurdes">
  <div class="conteneur stats-absurdes__dedans">
    <div class="stats-absurdes__tete">
      <h2 class="stats-section__titre" id="t-absurdes">Les absurdes</h2>
      <p class="stats-absurdes__intro">Tes chiffres, en moins sérieux<?= $periode === 'tout' ? '' : ' (' . e(mb_strtolower(Stats::PERIODES[$periode] ?? '')) . ')' ?>.</p>
    </div>
    <ul class="stats-absurdes__grille" data-graphe>
<?php if ($equivalences !== []): ?>
      <li class="stats-absurde stats-absurde--billet">
        <h3 class="stats-absurde__sur">Avec ce temps-là</h3>
<?php foreach ($equivalences as $e): ?>
        <div class="stats-absurde__partie">
          <p class="stats-absurde__grand"><?= e($e['grand']) ?></p>
          <p class="stats-absurde__phrase"><?= preg_replace('/(\S+-\S+)/u', '<span class="stats-absurde__insec">$1</span>', e($e['phrase'])) ?></p>
        </div>
<?php endforeach ?>
      </li>
<?php endif ?>
<?php if ($binge !== null): ?>
      <li class="stats-absurde stats-absurde--binge<?= $afficheBinge !== null ? ' stats-absurde--affiche' : '' ?>">
        <?= $affiche($afficheBinge, 'stats-absurde__affiche', '6rem') ?>
        <div class="stats-absurde__texte">
          <h3 class="stats-absurde__sur">Ton plus gros binge</h3>
          <p class="stats-absurde__grand"><?= e(Recap::heures((int) $binge['minutes'])) ?></p>
          <p class="stats-absurde__phrase">Le <?= e(Stats::dateLongue((string) $binge['jour'])) ?>, <?= e($quoi) ?> cochés<?= $titreBinge !== null ? ', surtout ' . e((string) $titreBinge['titre']) : '' ?>. Le canapé s'en&nbsp;souvient.</p>
        </div>
      </li>
<?php endif ?>
<?php if ($terminee !== null): ?>
      <li class="stats-absurde stats-absurde--affiche stats-absurde--terminee">
        <?= $affiche($terminee, 'stats-absurde__affiche', '(min-width: 66rem) 8rem, 6rem') ?>
        <div class="stats-absurde__texte">
          <h3 class="stats-absurde__sur">La plus longue terminée</h3>
          <p class="stats-absurde__grand"><?= e(Recap::heures((int) $terminee['minutes'])) ?></p>
          <p class="stats-absurde__phrase"><?= e((string) $terminee['titre']) ?>, <?= (int) $terminee['episodes'] ?>&nbsp;<?= $terminee['episodes'] > 1 ? 'épisodes' : 'épisode' ?> jusqu'au bout. Respect.</p>
        </div>
      </li>
<?php endif ?>
<?php if ($cimetiere !== null || $pile !== null): ?>
      <li class="stats-absurde stats-absurde--remords">
        <h3 class="stats-absurde__sur">Tes remords du moment</h3>
        <dl class="stats-absurde__liste">
<?php if ($cimetiere !== null): ?>
          <div><dt>Le cimetière</dt><dd><span class="stats-absurde__valeur"><?= e(Recap::heures((int) $cimetiere['minutes'])) ?></span> <span class="stats-absurde__detail">pour finir <?= count($noms) > 1 ? 'tes ' . count($noms) . ' séries abandonnées, dont « ' . e($noms[0]) . ' »' : '« ' . e((string) ($noms[0] ?? '')) . ' », abandonnée en&nbsp;route' ?>.</span>
          </dd></div>
<?php endif ?>
<?php if ($pile !== null): ?>
          <div><dt>La pile de la honte</dt><dd><span class="stats-absurde__valeur"><?= e(Recap::heures((int) $pile['minutes'])) ?></span> <span class="stats-absurde__detail"><?= $pile['inconnus'] > 0 ? 'au moins ' : 'soit ' ?><?= e(Recap::jours((int) $pile['minutes'])) ?> sans dormir pour vider ta liste À voir (<?= e(Recap::titresTexte((int) $pile['titres'])) ?>).<?php if ($pile['inconnus'] > 0): ?> <?= $pile['inconnus'] > 1 ? $pile['inconnus'] . ' séries sans nombre d\'épisodes attendront leur&nbsp;tour.' : 'Une série sans nombre d\'épisodes attendra son&nbsp;tour.' ?><?php endif ?></span></dd></div>
<?php endif ?>
        </dl>
      </li>
<?php endif ?>
<?php if ($habitudes !== []): ?>
      <li class="stats-absurde stats-absurde--habitudes">
        <h3 class="stats-absurde__sur">Tes habitudes</h3>
        <dl class="stats-absurde__liste">
<?php foreach ($habitudes as [$libelle, $valeur, $detail]): ?>
          <div><dt><?= e($libelle) ?></dt><dd><span class="stats-absurde__valeur"><?= e($valeur) ?></span> <span class="stats-absurde__detail"><?= e($detail) ?></span></dd></div>
<?php endforeach ?>
        </dl>
      </li>
<?php endif ?>
    </ul>
  </div>
</section>
