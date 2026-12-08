<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Notes d'une œuvre, pour tous (App\Suivi\Notes) : moyenne des membres de Kinzo dès la première note, avec le nombre de
 * notes entre parenthèses (« 4,5 sur 5 (1 note) », « (3 notes) » ; jamais qui a noté ; aucune note : une phrase à la
 * place), et note de TMDB en indication, avec son nombre de votes entre parenthèses (retour de l'humain du 2026-12-08).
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
    <dd><strong class="notes-oeuvre__chiffre"><?= e(Notes::chiffre($kinzo['moyenne'])) ?></strong> sur 5 <span class="notes-oeuvre__nombre">(<?= e(Notes::nombre($kinzo['nombre'])) ?> <?= $kinzo['nombre'] > 1 ? 'notes' : 'note' ?>)</span></dd>
<?php else: ?>
    <dd class="notes-oeuvre__vide">Pas encore de note sur Kinzo</dd>
<?php endif ?>
  </div>
<?php if ($tmdb !== null): ?>
  <div>
    <dt>Sur TMDB</dt>
    <dd><strong class="notes-oeuvre__chiffre"><?= e(Notes::chiffre($tmdb['note'])) ?></strong> sur 10 <span class="notes-oeuvre__nombre">(<?= e(Notes::nombre($tmdb['votes'])) ?> <?= $tmdb['votes'] > 1 ? 'votes' : 'vote' ?>)</span></dd>
  </div>
<?php endif ?>
</dl>
