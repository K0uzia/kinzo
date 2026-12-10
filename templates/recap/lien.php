<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * « Partager le lien » du dernier écran de son propre récap (App\Recap\Liens ; décision du 2026-12-09), à côté de
 * « Partager l'image » (même rangée : .recap-lien ne fait pas de boîte, recap.css). Trois états : aucun lien (Partager le
 * lien) ; lien tout juste créé (adresse affichée une seule fois sans JavaScript : seule son empreinte est gardée) ; lien
 * actif dont l'adresse n'est plus connue (Nouveau lien, qui coupe l'ancien). « Couper le lien » dès qu'un lien existe.
 * Sans JavaScript : deux formulaires ordinaires, retour sur cet écran. Avec JavaScript (recap-partage.js) : envoi sans
 * recharger, puis partage du navigateur ou copie, confirmés sur le bouton lui-même ; l'adresse ne s'affiche que si ni
 * l'un ni l'autre n'a marché ; les états passent par hidden.
 * @var array{annee: int, adresse: ?string, depuis: ?string, message?: ?string} $lien
 */
use App\Core\Csrf;
use App\Suivi\Stats;

$adresse = $lien['adresse'];
$etat = $adresse !== null ? 'nouveau' : ($lien['depuis'] !== null ? 'actif' : 'aucun');
$action = App\Recap\Recap::adresse((int) $lien['annee']) . 'lien/';
$phrases = [
    'nouveau' => 'Lien actif : il ouvre ce Wrapped, même sans compte.',
    'actif' => $lien['depuis'] !== null ? 'Lien actif depuis le ' . Stats::dateLongue(substr($lien['depuis'], 0, 10)) . '.' : '',
];
?>
        <div class="recap-lien" data-recap-lien data-phrase-nouveau="<?= e($phrases['nouveau']) ?>">
          <form class="recap-lien__creer" method="post" action="<?= e($action) ?>" data-recap-lien-creer<?= $etat === 'nouveau' ? ' hidden' : '' ?>>
            <?= Csrf::field() ?>
            <button class="bouton-secondaire" type="submit" data-recap-lien-bouton><?= $etat === 'actif' ? 'Nouveau lien' : 'Partager le lien' ?></button>
          </form>
          <p class="recap-lien__champ" data-recap-lien-montre<?= $etat !== 'nouveau' ? ' hidden' : '' ?>>
            <label for="recap-lien-adresse">Ton lien secret<?= $etat === 'nouveau' ? ', à garder : il ne s\'affichera plus ici' : '' ?></label>
            <input id="recap-lien-adresse" type="url" readonly value="<?= e($adresse ?? '') ?>" data-recap-lien-adresse>
          </p>
          <div class="recap-lien__etat" data-recap-lien-etat<?= $etat === 'aucun' ? ' hidden' : '' ?>>
            <span data-recap-lien-phrase><?= e($phrases[$etat] ?? '') ?></span>
            <form method="post" action="<?= e($action) ?>couper/" data-recap-lien-couper>
              <?= Csrf::field() ?>
              <button class="recap-lien__bouton-couper" type="submit">Couper le lien</button>
            </form>
          </div>
          <p class="recap__note" role="status" data-recap-lien-statut><?= e((string) ($lien['message'] ?? '')) ?></p>
        </div>
