<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Bloc « Défis et badges » du profil /@pseudo/ (F18, F24), inclus d'une ligne par templates/social/profil.php :
 *   View::capture('defis/badges', ['profil' => $profil])
 * Ses défis montrés sur le profil (que le lecteur peut voir) et ses badges (Badges::duMembre : jamais le nom d'un défi ou
 * d'une liste fermés au lecteur). Le contrôleur du profil a déjà vérifié que le lecteur voit le profil. Rien avant la
 * migration 510, rien sans défi ni badge (chez soi : une phrase et le lien vers les défis). Feuille defis.css posée avec
 * le bloc (la page du profil ne la demande pas), une fois.
 * @var array{id: int, pseudo: string, visibilite?: string} $profil
 */
use App\Core\View;
use App\Defis\Badges;
use App\Defis\Defis;
use App\Membre\MembreAuth;
use App\Social\Profils;

$lecteur = Defis::actif() ? MembreAuth::current() : null;
if ($lecteur === null || !Profils::peutVoir((int) $lecteur['id'], (int) $profil['id'], (string) ($profil['visibilite'] ?? 'prive'))) {
    return;
}
$l = (int) $lecteur['id'];
$moi = $l === (int) $profil['id'];
Badges::actualiser((int) $profil['id']);
$badges = Badges::duMembre((int) $profil['id'], $l);
// Défis montrés sur le profil, non privés : chez soi aussi, le profil montre ce que voient les autres.
$defis = array_values(array_filter(Defis::duMembre((int) $profil['id'], $l), static fn (array $d): bool => $d['sur_profil'] && $d['masque_le'] === null && ($d['visibilite'] !== 'prive' || !$moi)));
if ($badges === [] && $defis === [] && !$moi) {
    return;
}
?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/defis.css')) ?>">
<section class="conteneur profil-section defis-profil" aria-labelledby="t-defis-badges">
  <div class="titre-ligne" data-apparition>
    <h2 id="t-defis-badges"><?= $moi ? 'Mes défis et badges' : 'Ses défis et badges' ?></h2>
<?php if ($moi): ?>
    <a class="lien-fleche" href="/defis/">Tous les défis<?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php endif ?>
  </div>
<?php if ($badges === [] && $defis === []): ?>
  <p class="profil-communaute__vide">Pas encore de badge. Rejoins un défi ou avance dans un Incontournable : à 25, 50 et 100 %, une médaille. <a class="lien" href="/defis/">Voir les défis</a></p>
<?php endif ?>
<?php if ($badges !== []): ?>
  <p class="p10-sous defis-profil__compte"><?= count($badges) ?> <?= count($badges) > 1 ? 'badges' : 'badge' ?><?= count($badges) > 8 ? ', les 8 plus récents' : '' ?>.</p>
<?= View::capture('defis/liste-badges', ['badges' => $badges, 'max' => 8, 'salue' => $moi]) ?>
<?php endif ?>
<?php if ($defis !== []): ?>
  <h3 class="defis-profil__titre"><?= $moi ? 'Mes défis montrés ici' : 'Ses défis' ?></h3>
  <ul class="defis-grille">
<?php foreach (array_slice($defis, 0, 3) as $d): ?>
    <li data-apparition><?= View::capture('defis/carte', ['defi' => $d, 'lecteur' => $l, 'apercu' => Defis::apercu($d, $l)]) ?></li>
<?php endforeach ?>
  </ul>
<?php endif ?>
</section>
