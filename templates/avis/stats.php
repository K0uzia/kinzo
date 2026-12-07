<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Mes stats, notes (F38), posé par App\Avis\Blocs::stats (refonte du 2026-12-06, docs/maquettes/stats.md, points 7 et 8).
 * « Tes notes » : ta moyenne en grand et l'histogramme de tes notes de 0,5 à 5 ; « Ta note moyenne par genre » : une
 * seule règle chiffrée de 1 à 5 en tête, un point par genre, le trait pointillé de ta moyenne nommé sur la règle.
 * « Toi vs tes amis » : face-à-face sur une règle commune (point plein : toi ; rond vide : eux), phrase de synthèse, puis
 * une carte par ami (écart en clair, vos deux points, titres en commun, « Comparer » en bas) ; au-delà de quatre amis,
 * la suite repliée derrière « Tout afficher ». Notes des titres, toutes périodes. Styles : stats.css.
 * Dessins en SVG sans viewBox (positions en %), décoratifs : chaque valeur est écrite.
 * @var list<array{genre: string, moyenne: float, nombre: int}> $genres
 * @var array{moi: array{nombre: int, moyenne: ?float}, amis: array{nombre: int, moyenne: ?float}, duos: list<array{ami: array{id: int, pseudo: string, avatar: string}, communs: int, moi: float, lui: float}>, nbAmis: int} $versus
 * @var array<int, int> $repartition titres par note, de 1 (0,5 sur 5) à 10 (5 sur 5)
 */
use App\Avis\Avis;

$titres = static fn (int $n): string => $n . ($n > 1 ? ' titres' : ' titre');
$moi = $versus['moi'];
$amis = $versus['amis'];
$general = (float) $moi['moyenne'];
// Position sur l'échelle de 1 à 5 (une moyenne sous 1, rare, se pose au bord gauche).
$pc = static fn (float $note): string => (string) round(max(0, min(100, ($note - 1) * 25)), 1);
$note = static fn (float $n): string => Avis::moyenneTexte($n);

/** Rail de 1 à 5 : crans, trait de ta moyenne, puis les marques (plein : toi ; anneau plus large : l'autre, visible même à égalité). @param list<array{0: float, 1: string}> $marques */
$rail = static function (array $marques, bool $repere = true) use ($pc, $general): string {
    $s = '<svg class="stats-rail" width="100%" height="28" aria-hidden="true" focusable="false"><line class="stats-rail__axe" x1="0" x2="100%" y1="14" y2="14"/>';
    foreach ([0, 25, 50, 75, 100] as $x) {
        $s .= '<line class="stats-rail__cran" x1="' . $x . '%" x2="' . $x . '%" y1="10" y2="18"/>';
    }
    if ($repere) {
        $s .= '<line class="stats-rail__moyenne" x1="' . $pc($general) . '%" x2="' . $pc($general) . '%" y1="2" y2="26"/>';
    }
    foreach ($marques as [$valeur, $qui]) {
        $s .= '<circle class="stats-rail__point stats-rail__point--' . $qui . '" cx="' . $pc($valeur) . '%" cy="14" r="' . ($qui === 'moi' ? 6 : 10) . '"/>';
    }
    return $s . '</svg>';
};
/** Règle chiffrée de 1 à 5 au-dessus d'un ou plusieurs rails, avec ou sans le nom du trait de ta moyenne. */
$regle = static function (bool $moyenne, string $classe = '') use ($pc, $general, $note): string {
    $s = '<div class="stats-regle ' . $classe . '" aria-hidden="true"><svg class="stats-regle__dessin" width="100%" height="' . ($moyenne ? 40 : 22) . '" focusable="false">';
    if ($moyenne) {
        $s .= '<text class="stats-regle__moyenne" x="' . $pc($general) . '%" y="12" text-anchor="' . ($general < 1.6 ? 'start' : ($general > 4.4 ? 'end' : 'middle')) . '">ta moyenne ' . e($note($general)) . '</text>';
    }
    foreach ([1, 2, 3, 4, 5] as $i => $v) {
        $s .= '<text class="stats-regle__chiffre" x="' . ($i * 25) . '%" y="' . ($moyenne ? 34 : 16) . '" text-anchor="' . ($i === 0 ? 'start' : ($i === 4 ? 'end' : 'middle')) . '">' . $v . '</text>';
    }
    return $s . '</svg></div>';
};
$ecart = static function (float $moiN, float $luiN): string {
    $d = round($moiN - $luiN, 1);
    if (abs($d) < 0.25) {
        return 'Vous notez pareil.';
    }
    $points = Avis::moyenneTexte(abs($d)) . (abs($d) >= 2 ? ' points' : ' point');
    return 'Tu mets ' . $points . ($d > 0 ? ' de plus' : ' de moins') . ' en moyenne.';
};
$carte = static function (array $d) use ($titres, $ecart, $rail, $note): void {
    $p = $d['ami']['pseudo'];
?>
        <li class="stats-duo" data-apparition>
          <a class="stats-duo__ami" href="/@<?= e($p) ?>/"><span class="avatar avatar--petit"><?php partial('avatar', ['avatar' => $d['ami']['avatar']]) ?></span><?= e($p) ?></a>
          <p class="stats-duo__ecart"><?= e($ecart($d['moi'], $d['lui'])) ?></p>
          <?= $rail([[$d['lui'], 'ami'], [$d['moi'], 'moi']], false) ?>
          <p class="stats-duo__chiffres"><span class="stats-duo__note"><span class="stats-pastille stats-pastille--moi" aria-hidden="true"></span>Toi <strong><?= e($note($d['moi'])) ?></strong></span><span class="sr">,</span> <span class="stats-duo__note"><span class="stats-pastille stats-pastille--ami" aria-hidden="true"></span><span class="sr"><?= e($p) ?> </span><strong><?= e($note($d['lui'])) ?></strong></span><span class="sr">, sur 5.</span></p>
          <p class="stats-duo__pied"><span class="stats-duo__communs"><?= e($titres($d['communs'])) ?> en commun</span> <a class="lien" href="/@<?= e($p) ?>/vs/">Comparer<span class="sr"> avec <?= e($p) ?></span></a></p>
        </li>
<?php
};
$premiers = array_slice($versus['duos'], 0, 4);
$suite = array_slice($versus['duos'], 4);
$totalNotes = array_sum($repartition);
$maxNotes = max(1, ...array_values($repartition));
?>
  <section class="stats-section stats-notes" aria-labelledby="t-notes">
    <h2 class="stats-section__titre" id="t-notes">Tes notes</h2>
    <div class="stats-notes__grille">
      <div class="stats-carte stats-notes__moyenne" data-apparition>
        <h3 class="stats-carte__titre">Ta moyenne</h3>
        <p class="stats-grand"><span class="stats-grand__nombre"><?= e($note($general)) ?></span> <span class="stats-grand__unite">sur 5</span></p>
        <p class="stats-carte__phrase">Sur <?= e($titres($moi['nombre'])) ?> <?= $moi['nombre'] > 1 ? 'notés' : 'noté' ?>, depuis toujours.</p>
<?php if ($totalNotes > 1): ?>
        <p class="stats-unite" aria-hidden="true">nombre de titres par note</p>
        <ol class="stats-colonnes stats-colonnes--notes" data-graphe>
<?php foreach ($repartition as $n => $nb): $h = $nb > 0 ? max(4.0, round(100 * $nb / $maxNotes, 1)) : 0.0; ?>
          <li class="stats-colonnes__point<?= $nb > 0 && $nb === $maxNotes ? ' stats-colonnes__point--haut' : '' ?><?= $nb === 0 ? ' stats-colonnes__point--vide' : '' ?>">
            <span class="stats-colonnes__nom"><span class="sr">Note de </span><?= e($note($n / 2)) ?></span>
            <span class="stats-colonnes__valeur"><span class="sr"> : </span><?= $nb ?><span class="sr"><?= $nb > 1 ? ' titres' : ' titre' ?></span></span>
            <svg class="stats-colonnes__dessin" width="100%" height="100%" aria-hidden="true" focusable="false"><?php if ($h > 0): ?><rect class="stats-colonnes__v" x="0" y="<?= 100 - $h ?>%" width="100%" height="<?= $h ?>%" rx="3"/><rect class="stats-colonnes__h" x="0" y="0" width="<?= $h ?>%" height="100%" rx="3"/><?php endif ?></svg>
          </li>
<?php endforeach ?>
        </ol>
<?php else: ?>
        <p class="stats-note">Une seule note pour l'instant : chaque note affine le portrait.</p>
<?php endif ?>
      </div>
      <div class="stats-notes__genres">
        <h3 class="stats-carte__titre" id="t-notes-genres">Ta note moyenne par genre</h3>
        <p class="stats-note">Du genre que tu notes le mieux au moins bien. Un titre compte dans chacun de ses genres.</p>
        <?= $regle(true) ?>
        <ol class="stats-notes__liste">
<?php foreach ($genres as $g): ?>
          <li class="stats-notes__ligne">
            <span class="stats-notes__nom"><?= e($g['genre']) ?> <span class="stats-notes__nombre"><?= e($titres($g['nombre'])) ?></span></span>
            <?= $rail([[$g['moyenne'], 'moi']]) ?>
            <span class="stats-notes__valeur"><span class="sr">, </span><?= e($note($g['moyenne'])) ?><span class="sr"> sur 5</span></span>
          </li>
<?php endforeach ?>
        </ol>
      </div>
    </div>
  </section>
<?php if ($versus['nbAmis'] > 0): ?>
  <section class="stats-section stats-versus" aria-labelledby="t-versus">
    <h2 class="stats-section__titre" id="t-versus">Toi vs tes amis</h2>
    <div class="stats-carte stats-face" data-apparition>
      <dl class="stats-face__chiffres">
        <div class="stats-face__qui"><dt><span class="stats-pastille stats-pastille--moi" aria-hidden="true"></span>Toi</dt><dd><span class="stats-grand__nombre"><?= e($note($general)) ?></span> <span class="stats-grand__unite">sur 5</span> <span class="stats-face__nb"><?= e($titres($moi['nombre'])) ?></span></dd></div>
<?php if ($amis['moyenne'] !== null): ?>
        <div class="stats-face__qui"><dt><span class="stats-pastille stats-pastille--ami" aria-hidden="true"></span>Tes amis</dt><dd><span class="stats-grand__nombre"><?= e($note($amis['moyenne'])) ?></span> <span class="stats-grand__unite">sur 5</span> <span class="stats-face__nb"><?= $amis['nombre'] ?> <?= $amis['nombre'] > 1 ? 'notes' : 'note' ?></span></dd></div>
<?php endif ?>
      </dl>
<?php if ($amis['moyenne'] !== null): ?>
      <div class="stats-face__echelle"><?= $regle(false, 'stats-regle--libre') ?><?= $rail([[(float) $amis['moyenne'], 'ami'], [$general, 'moi']], false) ?></div>
      <p class="stats-face__phrase"><?= $general < $amis['moyenne'] - 0.2 ? "Tu notes plus sévèrement qu'eux." : ($general > $amis['moyenne'] + 0.2 ? "Tu notes plus large qu'eux." : 'Vous notez à peu près pareil.') ?></p>
<?php else: ?>
      <p class="stats-face__phrase">Tes amis n'ont pas encore noté de titre.</p>
<?php endif ?>
    </div>
<?php if ($versus['duos'] !== []): ?>
    <p class="stats-note">Ami par ami, sur les titres que vous avez notés tous les&nbsp;deux.</p>
    <ul class="stats-duos<?= count($versus['duos']) === 1 ? ' stats-duos--seul' : '' ?>">
<?php foreach ($premiers as $d) { $carte($d); } ?>
    </ul>
<?php if ($suite !== []): ?>
    <details class="stats-duos-suite">
      <summary>Tout afficher (<?= count($versus['duos']) ?> amis)</summary>
      <ul class="stats-duos">
<?php foreach ($suite as $d) { $carte($d); } ?>
      </ul>
    </details>
<?php endif ?>
<?php elseif ($amis['moyenne'] !== null): ?>
    <p class="stats-note">Aucun titre noté à la fois par toi et par un ami pour l'instant.</p>
<?php endif ?>
  </section>
<?php endif ?>
