<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Récap annuel (F19 ; maquette docs/maquettes/recap.md). Sans JavaScript : les écrans les uns sous les autres, en bandes
 * pleine largeur. Avec JavaScript (recap.js) : un écran à la fois, barres de progression, toucher à gauche ou à droite,
 * flèches du clavier, boutons Précédent et Suivant ; aucun défilement automatique (rien à mettre en pause).
 * Chaque écran : sur-titre (h1 pour l'ouverture, h2 ensuite), un grand chiffre ou une grande affiche, une phrase.
 * Images : affiches et fonds servis par Kinzo (App\Oeuvres\Affiches) ; seule l'image de l'ouverture est chargée d'emblée.
 * @var string $etat ouvert|bientot @var int $annee @var bool $moi @var string $pseudo
 * @var array{ecrans: list<array<string, mixed>>, fin: ?array<string, mixed>, minutes: int} $recap
 * @var list<array{0: string, 1: string}> $ariane
 */
use App\Oeuvres\Affiches;
use App\Recap\Recap;

$ecrans = $recap['ecrans'];
$fin = $recap['fin'];
$retour = $moi ? '/stats/' : $ariane[1][0];
$retourNom = $moi ? 'Retour à mes stats' : 'Retour au profil de ' . $pseudo;
$affiche = static function (?array $o, string $classe, string $sizes, bool $tot = false): void {
    if ($o === null) {
        return;
    }
    $img = $o['oeuvre_id'] !== null ? Affiches::attributs('oeuvre', (int) $o['oeuvre_id'], Affiches::AFFICHE, $o['affiche'], $sizes) : null;
?>
      <span class="affiche affiche--<?= e((string) $o['type']) ?> <?= e($classe) ?>"><?php if ($img !== null): ?><img <?= $img ?> alt="" width="500" height="750"<?= $tot ? '' : ' loading="lazy"' ?> decoding="async"><?php else: ?><span class="affiche__titre" aria-hidden="true"><?= e((string) $o['titre']) ?></span><?php endif ?></span>
<?php
};
?>
<?php partial('ariane', ['etapes' => $ariane]) ?>
<?php if ($ecrans === []): ?>
<div class="conteneur recap-vide">
<?php if ($etat === 'bientot'): ?>
  <h1>Ton récap <?= $annee ?> arrive bientôt</h1>
  <p class="recap-vide__phrase">Il ouvre le <?= e(Recap::ouverture($annee)) ?>. D'ici là, chaque épisode coché compte : pas de pression.</p>
<?php else: ?>
  <h1>Récap <?= $annee ?></h1>
  <p class="recap-vide__phrase">Rien de coché en <?= $annee ?><?= (int) date('Y') === $annee ? ' pour l\'instant' : '' ?>. Une année de repos, ça arrive.</p>
<?php endif ?>
  <a class="bouton" href="<?= e($retour) ?>"><?= e($moi ? 'Voir mes stats' : $retourNom) ?></a>
</div>
<?php else: ?>
<div class="recap" data-recap data-annee="<?= $annee ?>">
<div class="recap__cadre">
  <div class="recap__scene" data-recap-scene>
    <ol class="recap__progres" aria-hidden="true" hidden data-recap-progres>
<?php foreach ($ecrans as $e): ?>
      <li class="recap__barre"></li>
<?php endforeach ?>
      <li class="recap__barre"></li>
    </ol>
<?php foreach ($ecrans as $i => $e):
    $premier = $i === 0;
    $t = $premier ? 'h1' : 'h2';
    $grand = isset($e['grand']) ? (string) $e['grand'] : null;
    $classes = 'recap__ecran recap__ecran--' . $e['ton'] . ' recap__ecran--' . $e['place']
        . (isset($e['affiche']) ? ' recap__ecran--affiche' : '') . (!empty($e['long']) ? ' recap__ecran--long' : '')
        . ($grand !== null && mb_strlen($grand) <= 4 ? ' recap__ecran--court' : '');
?>
    <section class="<?= e($classes) ?>" id="ecran-<?= e((string) $e['id']) ?>" aria-labelledby="t-<?= e((string) $e['id']) ?>" data-ecran>
<?php if ($premier && ($f = $e['fond'] ?? null) !== null):
    // Ouverture : l'image de fond du titre le plus regardé (sans texte incrusté), sinon son affiche.
    $img = Affiches::attributs('oeuvre', (int) $f['oeuvre_id'], Affiches::FOND, $f['fond'], '(min-width: 52rem) 60vh, 100vw')
        ?? Affiches::attributs('oeuvre', (int) $f['oeuvre_id'], Affiches::AFFICHE_GRANDE, $f['affiche'], '(min-width: 52rem) 60vh, 100vw');
    if ($img !== null): ?>
      <span class="recap__fond" aria-hidden="true"><img <?= $img ?> alt="" width="1280" height="720" fetchpriority="high" decoding="async"></span>
<?php endif; endif ?>
      <<?= $t ?> class="recap__sur" id="t-<?= e((string) $e['id']) ?>"><?= e((string) $e['sur']) ?></<?= $t ?>>
<?php if (!empty($e['affiches'])): ?>
      <span class="recap__visuel recap__rangee recap__rangee--<?= count($e['affiches']) ?><?= !empty($e['gris']) ? ' recap__rangee--gris' : '' ?>" aria-hidden="true">
<?php foreach ($e['affiches'] as $o) { $affiche($o, 'recap__rangee-affiche', '(min-width: 52rem) 9rem, 30vw'); } ?>
      </span>
<?php elseif (!empty($e['barres'])): ?>
      <span class="recap__visuel recap__mois" aria-hidden="true">
        <svg class="recap__barres" viewBox="0 0 <?= count($e['barres']) * 10 ?> 60" preserveAspectRatio="none" width="100%" height="100%" focusable="false"><?php foreach ($e['barres'] as $k => $b): $h = max($b['part'] > 0 ? 3 : 0, $b['part'] * 0.6); ?><rect class="<?= $b['haut'] ? 'recap__barres-haut' : '' ?>" x="<?= $k * 10 + 1.5 ?>" y="<?= 60 - $h ?>" width="7" height="<?= $h ?>" rx="1.5"/><?php endforeach ?></svg>
        <span class="recap__mois-noms"><?php foreach ($e['barres'] as $b): ?><span<?= $b['haut'] ? ' class="recap__mois-haut"' : '' ?>><?= e(mb_substr((string) $b['court'], 0, 1)) ?></span><?php endforeach ?></span>
      </span>
<?php elseif (isset($e['journee'])): ?>
      <span class="recap__visuel recap__journee" aria-hidden="true">
        <svg viewBox="0 0 120 120" width="100%" height="100%" focusable="false"><circle class="recap__journee-fond" cx="60" cy="60" r="52"/><circle class="recap__journee-part" cx="60" cy="60" r="52" pathLength="100" stroke-dasharray="<?= min(100, (int) $e['journee']) ?> 100"/></svg>
        <span class="recap__journee-texte"><?= (int) $e['journee'] ?>&nbsp;%<small>de la journée</small></span>
      </span>
<?php elseif (!empty($e['photo']) && ($ph = Affiches::attributs('personne', (int) $e['photo']['id'], ['a185', 'a342'], $e['photo']['affiche'], '(min-width: 52rem) 12rem, 45vw')) !== null): ?>
      <span class="recap__visuel recap__photo" aria-hidden="true"><img <?= $ph ?> alt="" width="342" height="513" loading="lazy" decoding="async"></span>
<?php elseif (isset($e['avatar'])): ?>
      <span class="recap__visuel avatar recap__avatar"><?php partial('avatar', ['avatar' => (string) $e['avatar']['avatar']]) ?></span>
<?php endif ?>
<?php if (isset($e['affiche'])): ?>
<?php $affiche($e['affiche'], 'recap__affiche', '(min-width: 52rem) 16rem, 66vw') ?>
<?php else: ?>
      <p class="recap__grand"><?= e((string) $grand) ?></p>
<?php endif ?>
      <p class="recap__phrase"><?= e((string) $e['phrase']) ?></p>
<?php if ($premier): ?>
      <p class="recap__aide" hidden data-recap-aide>Touche à droite, ou appuie sur la flèche, pour la suite.</p>
<?php endif ?>
    </section>
<?php endforeach ?>
    <section class="recap__ecran recap__ecran--fin" id="ecran-fin" aria-labelledby="t-fin" data-ecran data-recap-fin
      data-pseudo="<?= e($pseudo) ?>" data-entete="<?= e($moi ? 'Mon année ' . $annee : 'L\'année ' . $annee . ' de ' . $pseudo) ?>" data-heures="<?= e((string) $fin['heures']) ?>" data-films="<?= (int) $fin['films'] ?>" data-episodes="<?= (int) $fin['episodes'] ?>" data-genre="<?= e((string) ($fin['genre'] ?? '')) ?>" data-jours="<?= e((string) $fin['jours']) ?>" data-podium="<?= e((string) json_encode($fin['podium'], JSON_UNESCAPED_UNICODE)) ?>"
      data-titre="<?= e((string) ($fin['tete']['titre'] ?? '')) ?>"<?php if (($fin['tete']['oeuvre_id'] ?? null) !== null && ($u = Affiches::url('oeuvre', (int) $fin['tete']['oeuvre_id'], 'a500', $fin['tete']['affiche'])) !== null): ?> data-affiche="<?= e($u) ?>"<?php endif ?>>
      <h2 class="recap__sur" id="t-fin"><?= $moi ? 'Ton année' : 'L\'année de ' . e($pseudo) ?> <?= $annee ?></h2>
      <div class="recap-billet">
        <div class="recap-billet__haut">
<?php $affiche($fin['tete'], 'recap-billet__affiche', '9rem') ?>
          <p class="recap-billet__temps"><span class="recap-billet__nombre"><?= e((string) $fin['heures']) ?></span> <span class="recap-billet__legende">devant l'écran, soit <?= e((string) $fin['jours']) ?></span></p>
        </div>
        <dl class="recap-billet__talon">
          <div><dt><?= $fin['films'] > 1 ? 'films' : 'film' ?></dt><dd><?= (int) $fin['films'] ?></dd></div>
          <div><dt><?= $fin['episodes'] > 1 ? 'épisodes' : 'épisode' ?></dt><dd><?= (int) $fin['episodes'] ?></dd></div>
<?php if ($fin['genre'] !== null): ?>
          <div class="recap-billet__genre"><dt>genre n°&nbsp;1</dt><dd><?= e((string) $fin['genre']) ?></dd></div>
<?php endif ?>
        </dl>
<?php if ($fin['podium'] !== []): ?>
        <div class="recap-billet__podium">
          <p class="recap-billet__podium-titre">Les plus regardés</p>
          <ol>
<?php foreach ($fin['podium'] as $titrePodium): ?>
            <li><?= e((string) $titrePodium) ?></li>
<?php endforeach ?>
          </ol>
        </div>
<?php endif ?>
      </div>
      <div class="recap__actions">
        <button class="bouton" type="button" hidden data-recap-image>Télécharger l'image</button>
        <p class="recap__note" data-recap-sans-js>L'image à télécharger demande JavaScript : sans lui, une capture d'écran fera l'affaire.</p>
        <p class="recap__liens"><a class="lien" href="#ecran-ouverture" hidden data-recap-debut>Revoir depuis le début</a> <a class="lien" href="<?= e($retour) ?>"><?= e($retourNom) ?></a></p>
      </div>
    </section>
  </div>
  <button class="recap__fleche recap__fleche--prec" type="button" hidden data-recap-prec><?php partial('icone', ['nom' => 'chevron']) ?><span>Précédent</span></button>
  <button class="recap__fleche recap__fleche--suiv" type="button" hidden data-recap-suiv><span>Suivant</span><?php partial('icone', ['nom' => 'chevron']) ?></button>
  <p class="sr" aria-live="polite" data-recap-annonce></p>
</div>
</div>
<?php endif ?>
