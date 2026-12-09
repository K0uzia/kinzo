<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Carte d'un défi (Mes défis, défis des membres, profil) : le nom est le lien vers le défi, étendu à toute la carte (CSS) ;
 * les quatre affiches (idées, puis titres comptés) passent au-dessus, chacune lien vers la fiche de son titre (décision
 * du 2026-12-08, jamais un lien dans un lien). Puis l'auteur avec son avatar (ou défi de Kinzo), comme les cartes de
 * listes ; objectif, temps ; rejoint et commencé : « 2 / 6 films », barre, rang parmi les amis ; à venir : pastille
 * « Bientôt » et premier jour ; défi public : score (même pastille que les cartes de listes, seulement s'il n'est pas
 * nul) et nombre de participants.
 * @var array<string, mixed> $defi Facultatif : ?array<string, mixed> $resume (DefisController::resume), ?int $score,
 * ?int $participants, int $lecteur (« Ton défi »), list<array<string, mixed>> $apercu (Defis::apercu)
 */
use App\Communaute\Votes;
use App\Core\View;
use App\Defis\Defis;

$resume = isset($resume) && is_array($resume) ? $resume : null;
$etat = Defis::etat($defi);
// Progression d'un défi rejoint et commencé ; à venir, le premier jour suffit.
$p = $resume !== null && $resume['participe'] && $etat !== 'a_venir' ? $resume['progression'] : null;
$auteur = $defi['origine'] === 'kinzo' ? 'Défi de Kinzo' : ((isset($lecteur) && $lecteur === $defi['membre_id']) ? 'Ton défi' : 'par @' . (string) $defi['pseudo']);
$apercu = isset($apercu) && is_array($apercu) ? $apercu : null;
?>
<div class="defi-carte defi-carte--<?= e($etat) ?>">
<?php // Nom d'abord dans le code (lu et atteint au clavier avant les affiches), affiches en haut à l'écran (order). ?>
  <a class="defi-carte__nom" href="<?= e((string) $defi['adresse']) ?>"><?= e((string) $defi['nom']) ?></a>
<?php if ($apercu !== null): ?>
<?php // Cases de 5,75 rem au plus (22vw sur téléphone) : a342 couvre la densité 3, a500 ne servirait jamais. ?>
<?= View::capture('defis/mosaique', ['apercu' => $apercu, 'type' => $defi['type'], 'classe' => 'defi-carte__mosaique', 'sizes' => '(min-width: 48rem) 5.75rem, 22vw', 'formats' => App\Oeuvres\Affiches::AFFICHE_PETITE]) ?>
<?php endif ?>
  <span class="defi-carte__sur"><?php if ($defi['origine'] === 'membre'): ?><span class="avatar avatar--petit"><?php partial('avatar', ['avatar' => (string) $defi['avatar']]) ?></span><?php else: ?><span class="defi-carte__kinzo" aria-hidden="true"><?php partial('icone', ['nom' => 'coche']) ?></span><?php endif ?><span><?= e($auteur) ?></span><?php if ($etat === 'a_venir'): ?><span class="defi-carte__bientot">Bientôt</span><?php endif ?></span>
  <span class="defi-carte__meta"><span><?= e(Defis::objectifTexte($defi)) ?></span><span><?= e($etat === 'a_venir' ? 'Commence le ' . Defis::jour((string) $defi['debut']) : Defis::temps($defi)) ?></span></span>
<?php if ($p !== null): ?>
  <span class="defi-carte__compte"><span class="defi-carte__chiffre"><?= $defi['mesure'] === 'heures' ? $p['valeur'] . "\u{00A0}h" : $p['valeur'] ?></span> / <?= e(Defis::objectifTexte($defi)) ?></span>
<?= View::capture('listes/barre', ['vus' => min($p['valeur'], $p['objectif']), 'total' => $p['objectif']]) ?>
<?php if ($p['valeur'] >= $p['objectif']): ?>
  <span class="defi-carte__reussi" data-moment="<?= e('defi-reussi-' . $defi['id']) ?>"<?= App\Defis\Badges::nouveau($defi['origine'] === 'kinzo' ? 'defi_kinzo' : 'defi', $defi['origine'] === 'kinzo' ? (string) $defi['slug'] : (string) $defi['id'], [100]) ? ' data-moment-nouveau' : '' ?>><?= View::capture('defis/medaille', ['palier' => 100, 'gagne' => true]) ?>Réussi<?= $p['valeur'] > $p['objectif'] ? ', ' . (int) floor(100 * $p['valeur'] / max(1, $p['objectif'])) . "\u{00A0}%" : '' ?></span>
<?php endif ?>
<?php if ($resume['rang'] !== null): ?>
  <span class="p10-sous defi-carte__pied"><?= $resume['rang'] === 1 ? '1er' : $resume['rang'] . 'e' ?> sur <?= (int) $resume['sur'] ?> dans tes amis</span>
<?php endif ?>
<?php elseif ($etat === 'a_venir' && $resume !== null && $resume['participe']): ?>
  <span class="p10-sous defi-carte__pied">Tu en fais partie.</span>
<?php endif ?>
<?php if (isset($score) && is_int($score)): ?>
  <span class="defi-carte__public defi-carte__pied"><?php if ($score !== 0): ?><span class="liste-perso__score"><span class="sr">Score : </span><?= View::capture('communaute/icone', ['nom' => $score > 0 ? 'haut' : 'bas', 'plein' => true]) ?><?= e(Votes::texte($score)) ?></span><?php endif ?><?php if (isset($participants) && is_int($participants)): ?><span class="p10-sous"><?= $participants ?> <?= $participants > 1 ? 'participants' : 'participant' ?></span><?php endif ?></span>
<?php endif ?>
</div>
