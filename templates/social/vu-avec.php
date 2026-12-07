<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Vu avec… » (F23) : une case par ami, cochée s'il est déjà marqué sur ce titre ; Enregistrer remplace la liste (tout
 * décocher l'efface). Page à part pour que la fiche reste légère, sans script ; retour à la page d'origine.
 * @var array<string, mixed> $oeuvre @var string $media @var int $tmdb @var string $retour
 * @var list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}> $amis @var list<string> $avec
 */
use App\Core\Csrf;
use App\Oeuvres\Catalogue;

$titre = (string) $oeuvre['titre'];
$fiche = Catalogue::lien((string) $oeuvre['type'], $tmdb);
$retour = $retour !== '/' ? $retour : $fiche;
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/liste/', 'Ma liste'], [$fiche, $titre], ['/suivi/vu-avec/', 'Vu avec']]]) ?>
<section class="conteneur vu-avec" aria-labelledby="t-vu-avec">
  <h1 id="t-vu-avec">Vu avec qui ?</h1>
  <p class="vu-avec__intro"><strong><?= e($titre) ?></strong> : coche les amis avec qui tu l'as regardé. Ton binôme de canapé apparaît dans tes stats.</p>
<?php if ($amis === []): ?>
  <p class="vu-avec__intro">Tu n'as pas encore d'ami sur Kinzo. <a class="lien" href="/amis/">Ajouter un ami</a></p>
<?php else: ?>
  <form class="vu-avec__formulaire" method="post" action="/suivi/vu-avec/">
<?= Csrf::field() ?>
    <input type="hidden" name="media" value="<?= e($media) ?>">
    <input type="hidden" name="id" value="<?= $tmdb ?>">
    <input type="hidden" name="retour" value="<?= e($retour) ?>">
    <fieldset>
      <legend class="sr">Tes amis</legend>
      <ul class="vu-avec__amis">
<?php foreach ($amis as $a): $id = 'avec-' . $a['pseudo']; ?>
        <li>
          <input id="<?= e($id) ?>" type="checkbox" name="avec[]" value="<?= e($a['pseudo']) ?>"<?= in_array($a['pseudo'], $avec, true) ? ' checked' : '' ?>>
          <label for="<?= e($id) ?>"><span class="avatar amis__avatar"><?php partial('avatar', ['avatar' => $a['avatar']]) ?></span><?= e($a['pseudo']) ?></label>
        </li>
<?php endforeach ?>
      </ul>
    </fieldset>
    <div class="vu-avec__actions">
      <button class="bouton" type="submit">Enregistrer</button>
      <a class="lien" href="<?= e($retour) ?>">Retour sans changer</a>
    </div>
  </form>
<?php endif ?>
</section>
