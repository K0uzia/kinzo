<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Rangée de titres liés à une fiche (saga, recommandés, similaires), dans la section « À voir ensuite » : affiches en
 * vrais liens vers les fiches, sur une rangée qui défile au doigt ou à la barre (la page ne s'allonge pas). Masquée sans
 * titre. Affiches posées à l'approche (Affiches::differee), en noscript sans JavaScript.
 * @var list<array<string, mixed>> $titres @var string $id identifiant du titre de section @var string $nom titre de section
 * Facultatif : string $intro (phrase sous le titre), bool $replie (rangée repliée sous « Voir les N titres »),
 * int $niveau (2 : titre de section, bloc posé dans la bande des volets repliés ; 3 par défaut).
 * Un ou deux titres (non repliés) : cartes mises en avant sur toute la ligne au lieu d'une rangée à moitié vide.
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;

$titres = isset($titres) && is_array($titres) ? $titres : [];
if ($titres === []) {
    return;
}
$h = isset($niveau) && $niveau === 2 ? 'h2' : 'h3';
$courte = empty($replie) && count($titres) <= 2;
?>
<div class="<?= $h === 'h2' ? 'fiche-repli' : 'fiche-suite' ?>" role="group" aria-labelledby="<?= e($id) ?>">
    <<?= $h ?> id="<?= e($id) ?>"><?= e($nom) ?></<?= $h ?>>
<?php if (!empty($intro)): ?>
    <p class="fiche-bloc__intro"><?= e((string) $intro) ?></p>
<?php endif ?>
<?php if (!empty($replie)): ?>
    <details class="fiche-plus">
      <summary>Voir les <?= count($titres) ?> titres<span class="sr"> : <?= e($nom) ?></span></summary>
<?php endif ?>
    <ul class="rangee<?= $courte ? ' rangee--courte' : '' ?>">
<?php foreach ($titres as $o):
    $sorte = (string) $o['type'];
    $image = Affiches::attributs('oeuvre', (int) $o['id'], ['a185', 'a342', 'a500'], is_string($o['affiche']) ? $o['affiche'] : null, '(min-width: 48rem) 9rem, 8rem');
?>
      <li><a class="carte-affiche" href="<?= e(Catalogue::lien($sorte, (int) $o['tmdb_id'])) ?>"><span class="affiche affiche--<?= e($sorte) ?>"><?php if ($image !== null): ?><?= Affiches::differee('<img ' . $image . ' alt="" width="342" height="513" decoding="async">') ?><?php endif ?></span><span class="carte-affiche__nom"><?= e((string) $o['titre']) ?></span><?php if ($o['annee'] !== null): ?><span class="carte-affiche__annee"><?= (int) $o['annee'] ?></span><?php endif ?></a></li>
<?php endforeach ?>
    </ul>
<?php if (!empty($replie)): ?>
    </details>
<?php endif ?>
</div>
