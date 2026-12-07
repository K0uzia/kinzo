<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Visibilité d'une liste écrite en clair, avec son icône (cadenas : toi seul ; deux silhouettes : amis ; globe : tous les
 * membres), pour son auteur. $lecteur : libellé vu par un autre (« Liste entre amis »). Sans espace autour (posé dans
 * une phrase).
 * @var string $visibilite Facultatif : bool $lecteur, string $suite (texte ajouté au libellé, « , pas sur ton profil »)
 */
use App\Communaute\ListesPerso;
use App\Core\View;

$icone = $visibilite === 'prive' ? View::capture('partials/icone', ['nom' => 'cadenas']) : View::capture('communaute/icone', ['nom' => $visibilite === 'public' ? 'globe' : 'amis']);
$libelle = !empty($lecteur) ? ListesPerso::VISIBILITES_LECTEUR[$visibilite] ?? '' : ListesPerso::VISIBILITES[$visibilite][0] ?? '';
echo trim($icone), '<span>', e($libelle . (isset($suite) && is_string($suite) ? $suite : '')), '</span>';
