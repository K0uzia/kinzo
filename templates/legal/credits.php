<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/** Crédits : TMDB (API Terms §3), bases de données de tiers (AnimeAPI, ODbL), sons du récap (CC0 et CC BY, config/recap.php), polices, conception. @var string $page_titre @var list<array<string, mixed>> $polices */
$credit = config('credit');
$original = (string) config('legal.credits.tmdb_texte_original', '');
$donnees = array_values(array_filter((array) config('legal.credits.donnees', []), 'is_array'));
$sons = array_values(array_filter((array) config('recap.sons', []), 'is_array'));
// Source citée pour plusieurs sons (Freesound) : chaque lien nomme aussi son son, pour ne pas avoir vingt liens au même nom.
$parSource = array_count_values(array_map(static fn (array $s): string => (string) ($s['source_nom'] ?? ''), $sons));
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/credits/', $page_titre]]]) ?>
<article class="legal conteneur">
  <h1><?= e($page_titre) ?></h1>
  <section aria-labelledby="cr-tmdb">
    <h2 id="cr-tmdb">Fiches et affiches</h2>
    <p><a class="legal__tmdb" href="https://www.themoviedb.org"><img src="<?= e(asset('/assets/img/tmdb.svg')) ?>" width="108" height="14" alt="TMDB"></a></p>
    <p>Les fiches, les épisodes et les affiches des films, séries et anime viennent de <a href="https://www.themoviedb.org">TMDB</a> (The Movie Database), une base tenue par sa communauté.</p>
    <p>Ce site utilise TMDB et les API de TMDB, mais n'est ni approuvé, ni certifié, ni autrement validé par TMDB.</p>
<?php if ($original !== ''): ?>
    <p>Texte d'origine : <span lang="en"><?= e($original) ?></span></p>
<?php endif ?>
  </section>
<?php if ($donnees !== []): ?>
  <section aria-labelledby="cr-donnees">
    <h2 id="cr-donnees">Correspondances des anime</h2>
    <ul class="legal__liste">
<?php foreach ($donnees as $d): ?>
      <li><a href="<?= e((string) ($d['url'] ?? '')) ?>"><?= e((string) ($d['nom'] ?? '')) ?></a>, par <?= e((string) ($d['auteur'] ?? '')) ?>, sous <a href="<?= e((string) ($d['licence_url'] ?? '')) ?>"><?= e((string) ($d['licence'] ?? '')) ?></a>&nbsp;: <?= e((string) ($d['usage'] ?? '')) ?>.</li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
  <section aria-labelledby="cr-polices">
    <h2 id="cr-polices">Polices</h2>
    <ul class="legal__liste">
<?php foreach ($polices as $p): ?>
      <li><?php if (isset($p['url'])): ?><a href="<?= e((string) $p['url']) ?>"><?= e((string) ($p['nom'] ?? '')) ?></a><?php else: ?><?= e((string) ($p['nom'] ?? '')) ?><?php endif ?>, par <?= e((string) ($p['auteur'] ?? '')) ?>, sous <?= e((string) ($p['licence'] ?? '')) ?>.</li>
<?php endforeach ?>
    </ul>
    <p>Les icônes et le logo sont dessinés pour Kinzo.</p>
  </section>
<?php if ($sons !== []): ?>
  <section aria-labelledby="cr-sons">
    <h2 id="cr-sons">Sons du Wrapped</h2>
    <p>La musique et les bruitages du Wrapped (le récap de ton année) sont sous licences Creative Commons&nbsp;: chacun est cité ci-dessous avec sa source, sa licence et ce que Kinzo y a changé. Ils sont coupés au départ et ne se chargent qu'au clic sur «&nbsp;Son&nbsp;».</p>
    <ul class="legal__liste">
<?php foreach ($sons as $s): ?>
      <li><?= e((string) $s['role']) ?>&nbsp;: <?php if (isset($s['langue'])): ?><span lang="<?= e((string) $s['langue']) ?>"><?= e((string) $s['titre']) ?></span><?php else: ?>«&nbsp;<?= e((string) $s['titre']) ?>&nbsp;»<?php endif ?>, par <?= e((string) $s['auteur']) ?> (<a href="<?= e((string) $s['source']) ?>"><?= e((string) $s['source_nom']) ?><?php if (($parSource[(string) $s['source_nom']] ?? 0) > 1): ?><span class="sr"> : <?= e(mb_strtolower((string) $s['role'])) ?></span><?php endif ?></a><?php if (isset($s['origine'])): ?>, d'abord publié sur <a href="<?= e((string) $s['origine']) ?>"><?= e((string) $s['origine_nom']) ?></a><?php endif ?>), sous <a href="<?= e((string) $s['licence_url']) ?>"><?= e((string) $s['licence']) ?></a> (licence lue le <?= e(App\Oeuvres\Format::date((string) $s['lu_le'])) ?>)&nbsp;; modifié pour Kinzo&nbsp;: <?= e((string) $s['modif']) ?>.</li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
  <section aria-labelledby="cr-conception">
    <h2 id="cr-conception">Conception</h2>
<?php if (is_array($credit)): ?>
    <p><?= e((string) $credit['avant']) ?><a href="<?= e((string) $credit['lien']['url']) ?>"><?= e((string) $credit['lien']['texte']) ?></a><?= e((string) $credit['apres']) ?>.</p>
<?php endif ?>
    <p>Le code est publié sous licence GPL version 3 ou ultérieure.</p>
  </section>
</article>
