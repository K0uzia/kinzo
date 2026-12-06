<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Notes d'une œuvre, pour tous (App\Suivi\Notes) : moyenne des membres de Kinzo avec le nombre de notes (jamais qui a
 * noté ; sous le seuil, une phrase à la place), et note de TMDB en indication, avec son nombre de votes.
 * @var array<string, mixed> $oeuvre
 */
use App\Suivi\Notes;

$kinzo = Notes::kinzo((string) $oeuvre['media'], (int) $oeuvre['tmdb_id']);
$tmdb = Notes::tmdb($oeuvre);
?>
<dl class="notes-oeuvre">
  <div>
    <dt>Sur Kinzo</dt>
<?php if ($kinzo['moyenne'] !== null): ?>
    <dd><strong class="notes-oeuvre__chiffre"><?= e(Notes::chiffre($kinzo['moyenne'])) ?></strong> sur 5 <span class="notes-oeuvre__nombre"><?= e(Notes::nombre($kinzo['nombre'])) ?> notes</span></dd>
<?php elseif ($kinzo['nombre'] > 0): ?>
    <dd class="notes-oeuvre__vide">Pas encore assez de notes pour une moyenne</dd>
<?php else: ?>
    <dd class="notes-oeuvre__vide">Pas encore de note sur Kinzo</dd>
<?php endif ?>
  </div>
<?php if ($tmdb !== null): ?>
  <div>
    <dt>Sur TMDB</dt>
    <dd><strong class="notes-oeuvre__chiffre"><?= e(Notes::chiffre($tmdb['note'])) ?></strong> sur 10 <span class="notes-oeuvre__nombre"><?= e(Notes::nombre($tmdb['votes'])) ?> <?= $tmdb['votes'] > 1 ? 'votes' : 'vote' ?></span></dd>
  </div>
<?php endif ?>
</dl>
