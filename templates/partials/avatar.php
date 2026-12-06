<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Dessin d'un avatar (public/assets/avatars/<avatar>.svg, mis en cache) appelé par <use> : il prend la couleur du texte
 * de son conteneur (.avatar), donc suit les deux thèmes. Décoratif par défaut (à côté du pseudo, ou dans un lien nommé) ;
 * $nom donne un nom accessible quand l'avatar est seul (le pseudo).
 * La marge du dessin est dans le viewBox (-6 -6 60 60) : elle suit la taille de l'avatar, de 2,75 rem à 6 rem.
 * partial('avatar', ['avatar' => $membre['avatar']]); partial('avatar', ['avatar' => $a, 'nom' => $pseudo]);
 * @var string $avatar
 */
use App\Membre\Profil;

$fichier = '/assets/avatars/' . (isset(Profil::avatars()[$avatar]) ? $avatar : Profil::avatarParDefaut(1)) . '.svg';
$nom = isset($nom) && is_string($nom) && $nom !== '' ? $nom : null;
?>
<svg viewBox="-6 -6 60 60" width="100%" height="100%" focusable="false"<?= $nom !== null ? ' role="img" aria-label="' . e($nom) . '"' : ' aria-hidden="true"' ?>><use href="<?= e(asset($fichier)) ?>#a"/></svg>
