<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Rangée de titres liés à une fiche (saga, recommandés, similaires), docs/maquettes/fiches.md, points 2 et 6 : affiches
 * en vrais liens vers les fiches, sur une rangée qui défile au doigt ou à la barre (flèches de fiche.js dans l'en-tête).
 * Masquée sans titre. Affiches posées à l'approche (Affiches::differee), en noscript sans JavaScript.
 * Un ou deux titres : cartes mises en avant sur la ligne au lieu d'une rangée à moitié vide.
 * @var list<array<string, mixed>> $titres @var string $id identifiant du titre @var string $nom @var string $niveau h2 ou h3
 * Facultatif : string $intro (phrase sous le titre).
 */
use App\Core\View;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

if ($titres === []) {
    return;
}
$courte = count($titres) <= 2;
$liste = 'rangee-' . $id;
$h = $niveau === 'h2' ? 'h2' : 'h3';
?>
    <div class="liee" role="group" aria-labelledby="<?= e($id) ?>">
      <div class="fiche-tete fiche-tete--petite">
        <<?= $h ?> class="liee__titre" id="<?= e($id) ?>"><?= e($nom) ?></<?= $h ?>>
<?php if (!$courte): ?>
<?= View::capture('oeuvres/morceaux/commandes', ['liste' => $liste, 'nom' => $nom]) ?>
<?php endif ?>
      </div>
<?php if ($intro !== ''): ?>
      <p class="fiche-tete__intro"><?= e($intro) ?></p>
<?php endif ?>
      <ul class="rangee rangee--titres<?= $courte ? ' rangee--courte' : '' ?>" id="<?= e($liste) ?>">
<?php foreach ($titres as $o):
    $sorte = (string) $o['type'];
    $image = Affiches::attributs('oeuvre', (int) $o['id'], ['a185', 'a342'], is_string($o['affiche']) ? $o['affiche'] : null, $courte ? '7rem' : '(min-width: 48rem) 10rem, 8rem');
    // Année, puis le type en pastille (même composant que les pastilles de type du site).
    $pastille = '<span class="pastille' . ($sorte !== 'film' ? ' pastille--' . e($sorte) : '') . '">' . e(Format::type($sorte)) . '</span>';
?>
        <li><a class="carte-affiche" href="<?= e(Catalogue::lien($sorte, (int) $o['tmdb_id'])) ?>"><span class="affiche affiche--<?= e($sorte) ?>"><?php if ($image !== null): ?><?= Affiches::differee('<img ' . $image . ' alt="" width="342" height="513" decoding="async">') ?><?php else: ?><span class="affiche__titre" aria-hidden="true"><?= e((string) $o['titre']) ?></span><?php endif ?></span><span class="carte-affiche__nom"><?= e((string) $o['titre']) ?></span><span class="carte-affiche__meta"><?php if ($o['annee'] !== null): ?><span class="carte-affiche__annee"><?= (int) $o['annee'] ?></span><?php endif ?><?= $pastille ?></span></a></li>
<?php endforeach ?>
      </ul>
    </div>
