<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Dans Ma liste » (décision du 2026-12-08) : à la place du bouton « Ajouter à Ma liste » d'un titre déjà dans la liste,
 * lien vers Ma liste, sur l'onglet du statut du titre. Confirmation sur le bouton lui-même : posé caché juste avant le
 * formulaire « Ajouter à Ma liste » (data-suivi-si-absent), suivi.js le montre et cache le formulaire après une action
 * réussie sur le titre, sans rechargement ; sans JavaScript, la page relue le montre seul.
 * @var string $oeuvre « film:500 », « serie:1399 » @var ?string $statut statut du titre (null : pas encore dans la liste)
 * @var string $nomSr nom du titre pour les lecteurs d'écran, déjà échappé @var string $classe classe du lien
 */
$cache = $statut === null;
?>
<a class="<?= e($classe) ?> bouton-dans-liste" id="dans-liste-<?= e(str_replace(':', '-', $oeuvre)) ?>" href="/liste/?statut=<?= e($statut ?? 'a_voir') ?>" data-suivi-dans-liste="<?= e($oeuvre) ?>"<?= $cache ? ' hidden' : '' ?>><?php partial('icone', ['nom' => 'coche']) ?>Dans Ma liste<span class="sr"> : <?= $nomSr ?>, ouvrir Ma liste</span></a>
