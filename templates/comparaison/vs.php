<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Comparaison /@pseudo/vs/ (F12, F13, F30 ; maquette docs/maquettes/@pseudo-vs.md, piste 10) : bande rouge fauteuil
 * avec les deux avatars et le pourcentage en point focal, sa phrase d'explication et le lien vers le calcul ; billet des
 * trois nombres ; duel par genre ; titres vus tous les deux avec leurs passages ; « À regarder ensemble » et le lien
 * « Ce soir » ; le calcul détaillé en bas de page. Une section sans donnée est masquée. Onglets de la famille du
 * profil sous la bande, affiches en rail du profil (maquette docs/maquettes/profil.md, « Refonte 2026-12-06 ») ;
 * feuilles social, comparaison et profil chargées par le contrôleur (ComparaisonController::vs).
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $ami @var string $monAvatar
 * @var array{pourcent: ?int, toi: int, communs: int, lui: int, union: int} $chiffres
 * @var list<array{genre: string, toi: int, lui: int}> $genres
 * @var list<array{id: int, type: string, tmdb_id: int, titre: string, affiche: ?string, toi: int, lui: int}> $ensemble
 * @var array{titres: list<array{id: int, type: string, tmdb_id: int, titre: string, affiche: ?string}>, total: int} $aRegarder
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$p = $ami['pseudo'];
$adresse = '/@' . $p . '/';
$c = $chiffres;
$titres = static fn (int $n): string => $n . ($n > 1 ? ' titres' : ' titre');
$vus = static fn (int $n): string => $n > 1 ? 'Titres vus' : 'Titre vu';
$moiRien = $c['toi'] + $c['communs'] === 0;
$luiRien = $c['lui'] + $c['communs'] === 0;
$ceSoir = '/ce-soir/?' . http_build_query(['avec' => [$p]]);
$phrase = match (true) {
    $c['union'] === 0 => 'Ni toi ni ' . $p . ' n\'avez encore rien coché : le pourcentage arrive avec le premier titre vu.',
    $moiRien => 'Tu n\'as encore rien coché, ' . $p . ' a déjà vu ' . $titres($c['lui']) . '. À toi de jouer.',
    $luiRien => $p . ' n\'a encore rien coché, toi déjà ' . $titres($c['toi']) . '. Montre-lui l\'exemple.',
    $c['communs'] === 0 =>'Sur ' . $titres($c['union']) . ' vus par l\'un de vous, aucun ne l\'a été par les deux. Tout reste à partager.',
    $c['union'] === 1 && $c['communs'] === 1 => 'Vous avez vu le même titre, et rien d\'autre. Ça commence bien.',
    $c['communs'] === $c['union'] => 'Vous avez vu exactement les mêmes ' . $titres($c['union']) . '. Suspect.',
    default => 'Sur ' . $titres($c['union']) . ' vus par l\'un de vous, vous en avez vu ' . $c['communs'] . ' tous les deux.',
};
/** Rangée d'affiches (rail du profil, même dessin à tout volume) ; $sous : texte sous le titre. */
$galerie = static function (array $liste, callable $sous): void {
?>
    <ul class="profil-rail profil-rail--n<?= min(6, count($liste)) ?>">
<?php foreach ($liste as $t): $img = Affiches::attributs('oeuvre', $t['id'], Affiches::AFFICHE, $t['affiche'], '(min-width: 48rem) 11rem, 9rem'); ?>
      <li data-apparition>
        <a class="carte-affiche profil-titre" href="<?= e(Catalogue::lien($t['type'], $t['tmdb_id'])) ?>">
          <span class="affiche affiche--<?= e($t['type']) ?> profil-titre__affiche">
<?php if ($img !== null): ?>
            <img <?= $img ?> alt="" width="342" height="513" loading="lazy" decoding="async">
<?php else: ?>
            <span class="affiche__titre" aria-hidden="true"><?= e($t['titre']) ?></span>
<?php endif ?>
            <span class="pastille<?= $t['type'] !== 'film' ? ' pastille--' . e($t['type']) : '' ?>"><?= e(Format::type($t['type'])) ?></span>
          </span>
          <span class="profil-titre__texte">
            <span class="carte-affiche__nom"><?= e($t['titre']) ?></span>
<?php $texte = $sous($t); if ($texte !== ''): ?>
            <span class="profil-titre__date"><?= e($texte) ?></span>
<?php endif ?>
          </span>
        </a>
      </li>
<?php endforeach ?>
    </ul>
<?php
};
$maxGenre = $genres === [] ? 1 : max(1, ...array_map(static fn (array $g): int => max($g['toi'], $g['lui']), $genres));
// Largeur de la barre en % de sa cellule : 80 au plus, la place du nombre reste au bout.
$largeur = static fn (int $n): int => $n > 0 ? max(2, (int) round(80 * $n / $maxGenre)) : 0;
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], [$adresse, $p], [$adresse . 'vs/', 'Comparaison']]]) ?>
<div class="conteneur vs">
  <section class="vs-tete" aria-labelledby="t-vs">
    <p class="vs-tete__duo" aria-hidden="true"><span class="vs-tete__qui vs-tete__qui--toi"><span class="avatar vs-tete__avatar"><?php partial('avatar', ['avatar' => $monAvatar]) ?></span><span class="vs-tete__nom">toi</span></span><span class="vs-tete__qui vs-tete__qui--ami"><span class="avatar vs-tete__avatar"><?php partial('avatar', ['avatar' => $ami['avatar']]) ?></span><span class="vs-tete__nom"><?= e($p) ?></span></span></p>
    <div class="vs-tete__texte">
      <h1 id="t-vs">Toi et <?= e($p) ?></h1>
      <p class="vs-tete__phrase"><?= e($phrase) ?></p>
      <p class="vs-tete__liens"><a class="vs-tete__lien" href="#calcul">Comment c'est calculé</a><a class="vs-tete__lien" href="<?= e($adresse) ?>">Son profil</a></p>
    </div>
<?php if ($c['pourcent'] !== null): ?>
    <p class="vs-tete__pourcent"><span class="chiffre"><?= $c['pourcent'] ?>&nbsp;%</span> compatibles</p>
<?php endif ?>
  </section>
<?= App\Core\View::capture('social/profil-onglets', ['pseudo' => $p, 'moi' => false, 'ami' => true, 'courante' => 'vs']) ?>
<?php if ($c['union'] > 0): ?>
  <section class="vs-chiffres" aria-labelledby="t-chiffres">
    <h2 class="sr" id="t-chiffres">Vos titres, en nombres</h2>
    <div class="profil-billet profil-billet--trois">
      <dl class="profil-billet__chiffres">
        <div><dt><span class="sr"><?= $vus($c['toi']) ?> par </span>toi seul</dt><dd class="chiffre"><?= $c['toi'] ?></dd></div>
        <div class="vs-chiffres__commun"><dt><span class="sr"><?= $vus($c['communs']) ?> par </span>vous deux</dt><dd class="chiffre"><?= $c['communs'] ?></dd></div>
        <div><dt><span class="sr"><?= $vus($c['lui']) ?> par </span><?= e($p) ?> seul</dt><dd class="chiffre"><?= $c['lui'] ?></dd></div>
      </dl>
    </div>
  </section>
<?php endif ?>
<?php if ($moiRien || $luiRien): ?>
  <section class="vs-bloc vs-rien" aria-labelledby="t-duel">
    <h2 id="t-duel">Duel par genre</h2>
<?php if ($moiRien): ?>
    <p>Pas de duel tant que tu n'as rien coché. Coche tes premiers titres : <?= e($p) ?> t'attend.</p>
    <p class="vs-rien__liens"><a class="bouton-secondaire" href="/recherche/"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher un titre</a><a class="lien-fleche" href="/bienvenue/">Remplir en 2 minutes<?php partial('icone', ['nom' => 'chevron']) ?></a></p>
<?php else: ?>
    <p>Pas de duel tant que <?= e($p) ?> n'a rien coché. Le jour où ça bouge, ses genres apparaissent ici face aux tiens.</p>
<?php endif ?>
  </section>
<?php elseif ($genres !== []): ?>
  <section class="vs-bloc" aria-labelledby="t-duel">
    <h2 id="t-duel">Duel par genre</h2>
    <p class="p10-sous">Titres vus dans chaque genre ; un titre compte dans chacun de ses genres.</p>
    <p class="duel__legende" aria-hidden="true"><span class="duel__cle duel__cle--toi">Toi</span><span class="duel__cle duel__cle--ami"><?= e($p) ?></span></p>
    <table class="duel">
      <caption class="sr">Titres vus par genre, toi et <?= e($p) ?></caption>
      <thead class="sr"><tr><th scope="col">Toi</th><th scope="col">Genre</th><th scope="col"><?= e($p) ?></th></tr></thead>
      <tbody>
<?php foreach ($genres as $g): $wt = $largeur($g['toi']); $wl = $largeur($g['lui']); ?>
        <tr>
          <td class="duel__toi"><span class="duel__ligne"><span class="duel__nombre"><?= $g['toi'] ?></span><?php if ($wt > 0): ?><svg class="duel__barre" width="<?= $wt ?>%" height="16" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="duel__part duel__part--toi" width="100" height="1"/></svg><?php endif ?></span></td>
          <th scope="row"><?= e($g['genre']) ?></th>
          <td class="duel__ami"><span class="duel__ligne"><?php if ($wl > 0): ?><svg class="duel__barre" width="<?= $wl ?>%" height="16" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="duel__part duel__part--ami" width="100" height="1"/></svg><?php endif ?><span class="duel__nombre"><?= $g['lui'] ?></span></span></td>
        </tr>
<?php endforeach ?>
      </tbody>
    </table>
  </section>
<?php endif ?>
<?php if ($ensemble !== []): ?>
  <section class="vs-bloc" aria-labelledby="t-ensemble">
    <div class="titre-ligne">
      <h2 id="t-ensemble">Vus tous les deux <span class="profil-compte"><span class="sr">: </span><?= $c['communs'] ?><span class="sr"> titre<?= $c['communs'] > 1 ? 's' : '' ?></span></span></h2>
<?php if ($c['communs'] > count($ensemble)): ?>
      <p class="p10-sous vs-bloc__nombre">Les <?= count($ensemble) ?> derniers sur <?= $c['communs'] ?></p>
<?php endif ?>
    </div>
<?php $galerie($ensemble, static fn (array $t): string => $t['toi'] === 1 && $t['lui'] === 1 ? 'Vu une fois chacun' : 'Toi ' . $t['toi'] . '×, ' . $p . ' ' . $t['lui'] . '×') ?>
  </section>
<?php endif ?>
<?php if ($aRegarder['titres'] !== []): ?>
  <section class="vs-bloc" aria-labelledby="t-a-regarder">
    <div class="titre-ligne">
      <h2 id="t-a-regarder">À regarder ensemble</h2>
      <a class="lien-fleche" href="<?= e($ceSoir) ?>">Ce soir<span class="sr"> : choisir avec <?= e($p) ?></span><?php partial('icone', ['nom' => 'chevron']) ?></a>
    </div>
    <p class="p10-sous vs-bloc__aide"><?= $aRegarder['total'] > 1 ? $aRegarder['total'] . ' titres sont' : 'Un titre est' ?> dans vos deux listes À voir<?= $aRegarder['total'] > count($aRegarder['titres']) ? ', voici les ' . count($aRegarder['titres']) . ' derniers que tu as ajoutés' : '' ?>.</p>
<?php $galerie($aRegarder['titres'], static fn (array $t): string => '') ?>
  </section>
<?php endif ?>
  <section class="vs-bloc vs-calcul" id="calcul" aria-labelledby="t-calcul">
    <h2 id="t-calcul">Comment c'est calculé</h2>
<?php if ($c['union'] === 0): ?>
    <p>Le pourcentage compare les titres que vous avez vus : ceux vus par vous deux, parmi tous ceux que l'un de vous a vus. Sans titre coché, il n'y a rien à comparer.</p>
<?php else: ?>
    <p>Kinzo prend tous les titres que l'un de vous a vus au moins une fois (<?= $c['union'] ?> ici), puis compte ceux que vous avez vus tous les deux (<?= $c['communs'] ?>). <?= $c['communs'] ?> sur <?= $c['union'] ?>, arrondi : <?= (int) $c['pourcent'] ?>&nbsp;%.</p>
<?php endif ?>
    <p>Un titre revu compte une fois. Une série compte dès un épisode coché. Les notes et les listes À voir n'entrent pas dans le calcul.</p>
  </section>
</div>
