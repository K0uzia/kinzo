<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Tu l'as revu ? » sans JavaScript (F29) : la coche d'un titre déjà vu s'arrête ici ; « Oui » compte un passage de plus,
 * « Non » ramène à la page d'origine sans rien écrire. Avec JavaScript, la même question s'ouvre dans une fenêtre.
 * @var array<string, mixed> $question question, bouton, texte @var array<string, mixed> $demande @var string $retour
 */
use App\Core\Csrf;
use App\Suivi\Suivi;
?>
<section class="conteneur suivi-revu" aria-labelledby="t-revu">
  <h1 id="t-revu"><?= e((string) $question['question']) ?></h1>
  <p><?= e((string) $question['texte']) ?> Chaque visionnage confirmé s'ajoute à tes heures, aucun n'est écrasé.</p>
  <form class="suivi-revu__actions" method="post" action="/suivi/vu/">
    <?= Csrf::field() ?>
    <input type="hidden" name="cle" value="<?= e(Suivi::cle()) ?>">
    <input type="hidden" name="retour" value="<?= e($retour) ?>">
    <input type="hidden" name="revu" value="1">
    <input type="hidden" name="media" value="<?= e((string) $demande['media']) ?>">
    <input type="hidden" name="id" value="<?= (int) $demande['tmdb'] ?>">
    <input type="hidden" name="portee" value="<?= e((string) $demande['portee']) ?>">
<?php if ($demande['saison'] !== null): ?>
    <input type="hidden" name="saison" value="<?= (int) $demande['saison'] ?>">
<?php endif ?>
<?php if ($demande['episode'] !== null): ?>
    <input type="hidden" name="episode" value="<?= (int) $demande['episode'] ?>">
<?php endif ?>
<?php if (($demande['le'] ?? null) !== null): ?>
    <input type="hidden" name="le" value="<?= e((string) $demande['le']) ?>">
<?php endif ?>
<?php if (($demande['quand'] ?? null) !== null): ?>
    <input type="hidden" name="quand" value="<?= e((string) $demande['quand']) ?>">
<?php endif ?>
    <button class="bouton" type="submit"><?= e((string) $question['bouton']) ?></button>
    <a class="lien" href="<?= e($retour) ?>">Non, annuler</a>
  </form>
</section>
