<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Graphique en barres sur 30 jours (une ou deux séries côte à côte), rendu par le serveur sans bibliothèque (maquette
 * docs/maquettes/admin/maquette/generer.mjs, sections/admin-statistiques) : seules les barres sont en SVG (aria-hidden,
 * étiré à la largeur), graduations, dates, légende et total en texte ; le tableau de données (caption, th scope) est la
 * version lue, dans un dépliant. Couleur jamais seule : légende écrite et tableau.
 * @var string $id @var string $titre @var string $desc (HTML) @var list<string> $jours AAAA-MM-JJ
 * @var list<array{nom: string, valeurs: list<int>}> $series @var string $total (HTML) @var ?string $note
 */
use App\Admin\Indicateurs;
use App\Admin\Icones;

$mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
$court = static fn (string $j): string => (int) substr($j, 8, 2) . "\u{00A0}" . $mois[(int) substr($j, 5, 2) - 1];
$n = count($jours);
$W = $n * 10;
$plus = 0;
foreach ($series as $s) {
    $plus = max($plus, ...$s['valeurs']);
}
$max = Indicateurs::echelle(max(1, $plus));
$graduations = [$max, intdiv($max * 2, 3), intdiv($max, 3), 0];
$largeur = count($series) === 1 ? 6.4 : 3.6;
$reperes = [0, 7, 14, 21, $n - 1];
$nb = static fn (int $v): string => number_format($v, 0, ',', "\u{202F}");
?>
          <section class="adm-carte" aria-labelledby="<?= e($id) ?>">
            <div class="adm-carte__entete">
              <div>
                <h2 class="adm-carte__titre" id="<?= e($id) ?>"><?= e($titre) ?></h2>
                <p class="adm-meta"><?= $desc ?></p>
              </div>
            </div>
            <figure class="kza-graph">
              <figcaption class="kza-graph__legende"><?php if (count($series) > 1): foreach ($series as $k => $s): ?><span class="kza-graph__cle<?= $k > 0 ? ' kza-graph__cle--2' : '' ?>"><?= e($s['nom']) ?></span><?php endforeach; endif ?><span class="kza-graph__total"><?= $total ?></span></figcaption>
              <div class="kza-graph__zone" aria-hidden="true">
                <div class="kza-graph__axe-y"><?php foreach ($graduations as $g): ?><span><?= $nb($g) ?></span><?php endforeach ?></div>
                <div class="kza-graph__trace"><svg viewBox="0 0 <?= $W ?> 100" preserveAspectRatio="none" focusable="false"><?php foreach ($graduations as $g): $y = 100 - $g / $max * 100; ?><line class="<?= $g === 0 ? 'kza-graph__base' : 'kza-graph__grille' ?>" x1="0" x2="<?= $W ?>" y1="<?= round($y, 2) ?>" y2="<?= round($y, 2) ?>"/><?php endforeach ?><?php foreach ($series as $k => $s): foreach ($s['valeurs'] as $i => $v): if ($v <= 0) { continue; } $h = $v / $max * 100; $x = count($series) === 1 ? $i * 10 + 1.8 : $i * 10 + 1.2 + $k * ($largeur + 0.4); ?><rect class="kza-graph__barre<?= $k > 0 ? ' kza-graph__barre--2' : '' ?>" x="<?= number_format($x, 1, '.', '') ?>" y="<?= number_format(100 - $h, 2, '.', '') ?>" width="<?= $largeur ?>" height="<?= number_format($h, 2, '.', '') ?>" rx="0.6"/><?php endforeach; endforeach ?></svg></div>
                <div class="kza-graph__axe-x"><?php foreach ($jours as $i => $j): ?><span><?= in_array($i, $reperes, true) ? e(str_replace("\u{00A0}", ' ', $court($j))) : '' ?></span><?php endforeach ?></div>
              </div>
<?php if (!empty($note)): ?>
              <p class="kza-graph__note"><?= e($note) ?></p>
<?php endif ?>
              <details class="kza-donnees">
                <summary><?= Icones::svg('chevron') ?>Voir les données</summary>
                <div class="kza-donnees__cadre" tabindex="0" role="region" aria-label="<?= e($titre) ?>, données">
                  <table>
                    <caption><?= e($titre) ?>, par jour</caption>
                    <thead><tr><th scope="col">Jour</th><?php foreach ($series as $s): ?><th scope="col"><?= e($s['nom']) ?></th><?php endforeach ?></tr></thead>
                    <tbody>
<?php foreach ($jours as $i => $j): ?>
                      <tr><th scope="row"><time datetime="<?= e($j) ?>"><?= e($court($j)) ?></time></th><?php foreach ($series as $s): ?><td><?= (int) $s['valeurs'][$i] ?></td><?php endforeach ?></tr>
<?php endforeach ?>
                    </tbody>
                  </table>
                </div>
              </details>
            </figure>
          </section>
