<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Tête compacte des sous-pages du profil, /@pseudo/stats/ et /@pseudo/top/ (maquette docs/maquettes/profil.md,
 * « Refonte 2026-12-06 », point 9) : le bandeau rouge du profil en version basse (avatar, titre de la page en h1, lien
 * avec le lecteur et pourcentage en commun, action utile en bouton secondaire crème), puis les onglets du profil.
 * N'affiche rien de plus que le profil lui-même.
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $profil @var string $relation moi, amis, envoyee, recue, aucun
 * @var ?int $compatibilite @var string $titre h1 @var string $courante onglet courant @var string $retour page où revenir après une action
 */
use App\Core\View;

$p = $profil['pseudo'];
$moi = $relation === 'moi';
$visibilite = match ($profil['visibilite']) {
    'public' => $moi ? 'Ton profil est public : tous les membres de Kinzo le voient.' : 'Profil public',
    'amis' => $moi ? 'Ton profil est réservé à tes amis.' : 'Profil réservé aux amis',
    default => 'Ton profil est privé : toi seul le vois.',
};
$lien = match ($relation) {
    'amis' => 'Dans tes amis',
    'recue' => 'Veut être ton ami',
    'envoyee' => 'Demande d\'ami envoyée',
    'aucun' => 'Pas dans tes amis',
    default => null,
};
?>
<header class="conteneur profil-entete">
  <span class="avatar profil-entete__avatar"><?php partial('avatar', ['avatar' => $profil['avatar']]) ?></span>
  <div class="profil-entete__texte">
    <h1 id="t-<?= e($courante) ?>"><?= e($titre) ?></h1>
    <p class="profil-entete__meta"><?php if ($lien !== null): ?><span><?= e($lien) ?></span><?php else: ?><span><?= e($visibilite) ?></span><?php endif ?><?php if (!$moi && $compatibilite !== null): ?><span><?php if ($compatibilite > 0): ?><strong class="profil-entete__pourcent"><?= $compatibilite ?>&nbsp;%</strong> en commun avec toi<?php else: ?>Rien en commun pour l'instant<?php endif ?></span><?php endif ?></p>
  </div>
<?php if ($relation === 'aucun'): ?>
  <div class="profil-entete__action"><?= View::capture('social/action', ['action' => '/amis/demander/', 'pseudo' => $p, 'bouton' => 'bouton-secondaire', 'libelle' => 'Ajouter en ami', 'sr' => ' : ' . $p, 'retour' => $retour]) ?></div>
<?php elseif ($relation === 'recue'): ?>
  <div class="profil-entete__action"><?= View::capture('social/action', ['action' => '/amis/accepter/', 'pseudo' => $p, 'bouton' => 'bouton-secondaire', 'libelle' => 'Accepter sa demande', 'sr' => '', 'retour' => $retour]) ?></div>
<?php endif ?>
</header>
<?= View::capture('social/profil-onglets', ['pseudo' => $p, 'moi' => $moi, 'ami' => $relation === 'amis', 'courante' => $courante]) ?>
