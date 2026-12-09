<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Premiers pas d'un nouveau membre (refonte des parcours : accueil.md, @pseudo.md ; App\Suivi\PremiersPas) : trois
 * cartes dans l'ordre, chacune cochée quand elle est faite (coche et « Fait », l'adresse reste ouverte). Remplir ma
 * liste (page /bienvenue/, même nom partout) : « Remplir en 2 minutes » en bouton plein quand $principal (profil vide) ;
 * sur l'accueil, le bouton plein est déjà dans le haut.
 * Feuille premiers-pas.css demandée ici (remontée dans l'en-tête par le gabarit).
 * @var array{remplir: bool, ami: bool, importer: bool} $faits @var bool $principal @var string $titre titre de la section
 */
use App\Core\View;

$principal = !empty($principal);
$pas = [
    'remplir' => ['/bienvenue/', 'Remplir ma liste', 'En 2 minutes : dis Vu ou Pas vu sur les titres les plus connus, ta liste se remplit toute seule.'],
    'ami' => ['/amis/', 'Ajouter un ami', 'Avec son pseudo : vous comparez vos goûts et trouvez quoi regarder ensemble.'],
    'importer' => [App\Import\ImportController::page(), 'Importer mon historique', 'Letterboxd, TV Time ou MyAnimeList : tout ce que tu as déjà vu arrive d\'un coup.'],
];
$nbFaits = count(array_filter($faits));
$coche = View::capture('partials/icone', ['nom' => 'coche']);
$chevron = View::capture('partials/icone', ['nom' => 'chevron']);
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/premiers-pas.css')) ?>">
<section class="conteneur premiers-pas" aria-labelledby="t-premiers-pas">
  <div class="premiers-pas__tete">
    <h2 id="t-premiers-pas"><?= e($titre) ?></h2>
    <p class="premiers-pas__compte"><?= $nbFaits ?> sur 3 fait<?= $nbFaits > 1 ? 's' : '' ?></p>
  </div>
  <ol class="premiers-pas__liste">
<?php $rang = 0; foreach ($pas as $cle => [$href, $nom, $texte]): $rang++; $fait = $faits[$cle]; ?>
    <li class="premiers-pas__pas<?= $fait ? ' premiers-pas__pas--fait' : '' ?>">
      <span class="premiers-pas__rang" aria-hidden="true"><?= $fait ? $coche : $rang ?></span>
      <h3 class="premiers-pas__nom"><?= e($nom) ?><?= $fait ? '<span class="sr"> : fait</span>' : '' ?></h3>
      <p class="premiers-pas__texte"><?= e($texte) ?></p>
<?php if ($fait): ?>
      <p class="premiers-pas__fait"><?= $coche ?>Fait<?php if ($cle !== 'remplir'): ?> · <a class="lien" href="<?= e($href) ?>"><?= $cle === 'ami' ? 'Mes amis' : 'Importer encore' ?></a><?php endif ?></p>
<?php elseif ($cle === 'remplir' && $principal): ?>
      <a class="bouton premiers-pas__action" href="<?= e($href) ?>">Remplir en 2 minutes</a>
<?php else: ?>
      <a class="lien-fleche premiers-pas__action" href="<?= e($href) ?>"><?= e($cle === 'remplir' ? 'Commencer' : ($cle === 'ami' ? 'Trouver un ami' : 'Importer')) ?><span class="sr"> : <?= e($nom) ?></span><?= $chevron ?></a>
<?php endif ?>
    </li>
<?php endforeach ?>
  </ol>
</section>
