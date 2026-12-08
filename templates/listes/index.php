<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Listes par genre (F14, P3 ; maquette docs/maquettes/listes.md) : listes commencées, la plus avancée d'abord (masquées
 * tant qu'aucune n'est commencée ; la plus avancée en grand, avec « Continuer » vers ses titres pas vus), puis la galerie des autres listes (quatre affiches en mosaïque, nom, nombre de
 * titres). Chaque carte est un vrai lien vers la liste. Affiches posées à l'approche (Affiches::differee).
 * @var array<string, array<string, mixed>> $definitions @var array<string, array{vus: int, total: int}> $progressions
 * @var array<string, array{vus: int, total: int}> $commencees @var array<string, list<array<string, mixed>>> $apercus
 */
use App\Core\View;
use App\Listes\Listes;
use App\Listes\ListesController;
use App\Oeuvres\Affiches;

$types = ['film' => 'Films', 'serie' => 'Séries', 'anime' => 'Anime'];
// Galerie : les listes pas encore commencées (les autres sont au-dessus, avec leur progression).
$autres = array_diff_key($definitions, $commencees);
$nombreTitres = static fn (int $n): string => $n . ($n > 1 ? ' titres' : ' titre');
// Quatre affiches côte à côte (bande de pellicule) ; une case sans affiche garde la couleur du type. Tailles mesurées
// (case la plus large : 84 px à 390, 96 à 800, 146 à 1280, 221 à 1920), a500 pour les écrans à densité 2.
$mosaique = static function (string $slug, string $type, string $classe) use ($apercus): void {
    $apercu = $apercus[$slug] ?? [];
?>
          <span class="mosaique mosaique--<?= e($type) ?> <?= e($classe) ?>" aria-hidden="true">
<?php for ($i = 0; $i < 4; $i++):
    $o = $apercu[$i] ?? null;
    $image = $o !== null ? Affiches::attributs('oeuvre', (int) $o['id'], [...Affiches::AFFICHE_PETITE, 'a500'], $o['affiche'], '(min-width: 100rem) 14rem, (min-width: 75rem) 9.5rem, (min-width: 48rem) 6rem, 22vw') : null;
?>
            <span class="mosaique__case"><?php if ($image !== null): ?><?= Affiches::differee('<img ' . $image . ' alt="" width="185" height="278" decoding="async">') ?><?php endif ?></span>
<?php endfor ?>
          </span>
<?php
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/incontournables/', 'Incontournables']]]) ?>
<?php partial('sous-nav', ['espace' => 'decouvrir', 'courante' => '/incontournables/']) ?>
<div class="conteneur listes">
  <header class="listes__tete">
    <h1>Incontournables</h1>
    <p class="listes__intro">Des listes toutes faites par genre. Coche ce que tu as vu, regarde où tu en es.</p>
  </header>
<?php if ($commencees !== []):
    $vedette = (string) array_key_first($commencees);
    $pv = $commencees[$vedette];
    $palier = Listes::palier($pv['vus'], $pv['total']);
?>
  <section class="listes__bloc" aria-labelledby="t-commencees">
    <h2 id="t-commencees">Mes listes commencées</h2>
    <article class="listes-vedette" aria-labelledby="t-vedette">
<?php $mosaique($vedette, (string) $definitions[$vedette]['type'], 'listes-vedette__mosaique') ?>
      <div class="listes-vedette__texte">
        <p class="listes-vedette__sur">La plus avancée</p>
        <h3 id="t-vedette"><?= e((string) $definitions[$vedette]['nom']) ?></h3>
        <p class="listes-vedette__compte"><span class="listes-vedette__chiffre"><?= $pv['vus'] ?></span> / <?= $pv['total'] ?> vus</p>
<?= View::capture('listes/barre', ['vus' => $pv['vus'], 'total' => $pv['total'], 'grande' => true]) ?>
        <p class="p10-sous"><?= $palier['prochain'] === null ? 'Liste complétée. Bravo !' : e('Prochain palier : ' . $palier['prochain'] . "\u{00A0}%, encore " . $palier['reste'] . ($palier['reste'] > 1 ? ' titres.' : ' titre.')) ?></p>
        <a class="bouton" href="<?= e(ListesController::adresse($vedette, 'pas-vus')) ?>">Continuer<span class="sr"> : <?= e((string) $definitions[$vedette]['nom']) ?></span></a>
      </div>
    </article>
<?php if (count($commencees) > 1): ?>
    <ul class="listes-progres">
<?php foreach (array_slice($commencees, 1, null, true) as $slug => $p): $def = $definitions[$slug]; ?>
      <li>
        <a class="listes-progres__carte" href="<?= e(ListesController::adresse($slug)) ?>">
<?php $mosaique($slug, (string) $def['type'], 'listes-progres__mosaique') ?>
          <span class="listes-progres__texte">
            <span class="listes-progres__nom"><?= e((string) $def['nom']) ?></span>
            <span class="listes-progres__compte"><span class="listes-progres__chiffre"><?= $p['vus'] ?></span> / <?= $p['total'] ?> vus</span>
<?= View::capture('listes/barre', ['vus' => $p['vus'], 'total' => $p['total']]) ?>
          </span>
        </a>
      </li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </section>
<?php endif ?>
<?php if ($autres !== []): ?>
  <section class="listes__bloc" aria-labelledby="t-toutes">
    <div class="titre-ligne">
      <h2 id="t-toutes"><?= $commencees !== [] ? 'Les autres listes' : 'Toutes les listes' ?></h2>
      <p class="listes__synthese"><?= count($autres) ?> liste<?= count($autres) > 1 ? 's' : '' ?> de films, séries et anime, tirées de TMDB.</p>
    </div>
    <ul class="listes-galerie">
<?php foreach ($autres as $slug => $def):
    $p = $progressions[$slug] ?? null;
    $type = (string) $def['type'];
?>
      <li>
        <a class="liste-carte" href="<?= e(ListesController::adresse($slug)) ?>">
<?php $mosaique($slug, $type, 'liste-carte__mosaique') ?>
          <span class="liste-carte__texte">
            <span class="liste-carte__nom"><?= e((string) $def['nom']) ?></span>
            <span class="liste-carte__meta"><?= e($types[$type] ?? 'Films') ?><?= $p !== null ? ' · ' . e($nombreTitres($p['total'])) : '' ?></span>
          </span>
        </a>
      </li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
</div>
