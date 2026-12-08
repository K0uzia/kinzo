<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Bande d'affiches d'une liste perso (cartes de listes, modération) : quatre affiches entières au plus ; une ou deux
 * affiches : posées sur l'image de fond d'un des titres, qui remplit la place des quatre (jamais une vignette seule dans
 * le vide) ; liste vide : une affiche en pointillé avec « + ». Décor (aria-hidden) : le nom de la liste dit le reste.
 * @var list<array<string, mixed>> $apercu @var string $sizes
 * Facultatif : bool $differee (image posée à l'approche, défaut vrai ; sinon loading="lazy"), string $classe, bool $fond
 * (image de fond pour une ou deux affiches, défaut vrai), int $fondMax (nombre d'affiches jusqu'auquel l'image de fond
 * remplit la bande, défaut 2 ; 3 au podium d'Explorer, dont les affiches partent de la gauche : la bande garde la
 * longueur de ses voisines).
 */
use App\Core\View;
use App\Oeuvres\Affiches;

$apercu = array_slice($apercu, 0, 4);
$n = count($apercu);
$differee = $differee ?? true;
$imageFond = null;
if (($fond ?? true) && $n >= 1 && $n <= (int) ($fondMax ?? 2)) {
    foreach ($apercu as $o) {
        if (($o['fond'] ?? null) !== null) {
            $imageFond = Affiches::attributs('oeuvre', (int) $o['id'], ['f480', 'f780', 'f1280'], (string) $o['fond'], '(min-width: 48rem) 34rem, 92vw');
            break;
        }
    }
}
?>
<span class="pile pile--n<?= $n ?><?= $imageFond !== null ? ' pile--fond' : '' ?><?= isset($classe) && is_string($classe) ? ' ' . e($classe) : '' ?>" aria-hidden="true">
<?php if ($imageFond !== null): $img = '<img ' . $imageFond . ' alt="" width="780" height="439" decoding="async"' . ($differee ? '' : ' loading="lazy"') . '>'; ?>
  <span class="pile__fond"><?= $differee ? Affiches::differee($img) : $img ?></span>
<?php endif ?>
<?php if ($n === 0): ?>
  <span class="pile__affiche pile__affiche--vide"><?= View::capture('communaute/icone', ['nom' => 'ajout']) ?></span>
<?php endif ?>
<?php foreach ($apercu as $o):
    $image = Affiches::attributs('oeuvre', (int) $o['id'], [...Affiches::AFFICHE_PETITE, 'a500'], $o['affiche'], $sizes);
    $img = $image !== null ? '<img ' . $image . ' alt="" width="185" height="278" decoding="async"' . ($differee ? '' : ' loading="lazy"') . '>' : '';
?>
  <span class="pile__affiche pile__affiche--<?= e((string) $o['type']) ?>"><?= $img === '' ? '' : ($differee ? Affiches::differee($img) : $img) ?></span>
<?php endforeach ?>
</span>
