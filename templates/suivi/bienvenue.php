<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Remplir ma liste (page /bienvenue/, F21, P7 ; maquette docs/maquettes/bienvenue.md ; même nom dans le fil d'Ariane,
 * l'onglet, le plan du site et les premiers pas) : les titres les plus connus un par un, « Vu » ou « Pas vu ».
 * « Vu » est un vrai POST vers /suivi/vu/ (film vu, ou série cochée en entier) qui revient sur le titre suivant ; « Pas vu »
 * est un lien vers le titre suivant ; « Passer » mène à la fin. Avec JavaScript (bienvenue.js), ni l'un ni l'autre ne
 * recharge la page : seule la carte [data-bienvenue] est remplacée ; flèche droite = Vu, flèche gauche = Pas vu.
 * Sans barre d'onglets du bas (écran sans distraction). « Vu quand ? » (décision du 2026-12-09) dans la carte, à côté de
 * « Vu », avec ou sans JavaScript : une fenêtre à chaque titre casserait l'enchaînement.
 * @var ?array<string, mixed> $titre fiche légère du titre proposé, null à la fin @var ?int $rang @var int $total
 * @var int $dansListe titres dans la liste du membre
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Format;

ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/bienvenue/', 'Remplir ma liste']]]) ?>
<?php if ($titre === null || $rang === null): ?>
<section class="conteneur suivi-vide bienvenue-fin" aria-labelledby="t-bienvenue" data-bienvenue>
  <img class="suivi-vide__logo" src="/assets/kinzo-mark.svg" width="160" height="160" alt="">
<?php if ($total === 0): ?>
  <h1 id="t-bienvenue">Remplir ma liste</h1>
  <p class="suivi-vide__texte">Les titres à proposer viennent de TMDB, qui ne répond pas pour le moment. Reviens dans un moment, ou cherche directement un titre.</p>
  <a class="bouton" href="/recherche/"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher un titre</a>
<?php else: ?>
  <h1 id="t-bienvenue">C'est noté</h1>
  <p class="bienvenue-fin__nombre"><span class="chiffre"><?= $dansListe ?></span> <?= $dansListe > 1 ? 'titres dans ta liste' : 'titre dans ta liste' ?></p>
  <p class="suivi-vide__texte">Tu peux continuer quand tu veux : les titres déjà dans ta liste ne reviennent pas.</p>
  <a class="bouton" href="/liste/">Voir ma liste</a>
  <a class="lien" href="/bienvenue/">Cocher d'autres titres connus</a>
<?php endif ?>
</section>
<?php else:
    $type = (string) $titre['type'];
    $nom = (string) $titre['titre'];
    $media = (string) $titre['media'];
    $suivant = '/bienvenue/?n=' . ($rang + 1);
    $image = Affiches::attributs('oeuvre', (int) $titre['id'], Affiches::AFFICHE, is_string($titre['affiche']) ? $titre['affiche'] : null, '(min-width: 35.57rem) 16rem, (min-width: 24.45rem) 45vw, 11rem');
?>
<section class="conteneur bienvenue" aria-labelledby="t-bienvenue" data-bienvenue>
  <div class="bienvenue__tete">
    <p class="bienvenue__compteur">Remplir ma liste · <span class="sr">titre </span><?= $rang ?> / <?= $total ?></p>
    <a class="lien" href="/bienvenue/?fin=1">Passer</a>
  </div>
<?php partial('suivi/barre', ['part' => (int) max(1, round(100 * $rang / max(1, $total))), 'oeuvre' => 'bienvenue']) ?>
  <h1 class="bienvenue__question" id="t-bienvenue">Tu l'as vu ?</h1>
<?= App\Suivi\Geste::zone(null, false) ?>
  <div class="bienvenue__titre">
    <span class="affiche affiche--<?= e($type) ?> bienvenue__affiche">
<?php if ($image !== null): ?>
      <img <?= $image ?> alt="" width="342" height="513" fetchpriority="high" decoding="async">
<?php else: ?>
      <span class="affiche__titre" aria-hidden="true"><?= e($nom) ?></span>
<?php endif ?>
      <span class="pastille<?= $type !== 'film' ? ' pastille--' . e($type) : '' ?>"><?= e(Format::type($type)) ?></span>
    </span>
    <p class="bienvenue__nom"><?= e($nom) ?><?php if ($titre['annee'] !== null): ?> <span class="p10-sous"><?= (int) $titre['annee'] ?></span><?php endif ?></p>
  </div>
  <div class="bienvenue__actions">
    <a class="bouton-secondaire bienvenue__pasvu" href="<?= e($suivant) ?>" data-bienvenue-pasvu>Pas vu<span class="sr"> : <?= e($nom) ?></span></a>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $suivant, 'js' => false, 'classe' => 'bienvenue__vu', 'quand' => true, 'quandEnLigne' => true,
    'champs' => ['media' => $media, 'id' => (int) $titre['tmdb_id'], 'portee' => $media === 'film' ? 'film' : 'serie'],
    'bouton' => 'bouton-vu bouton-vu--grand',
    'contenu' => $iconeCoche . 'Vu<span class="sr"> : ' . e($nom) . '</span>',
]) ?>
  </div>
<?php if ($media === 'serie'): ?>
  <p class="p10-sous bienvenue__aide">Vu : toute la série est cochée. Tu pourras décocher ou revoir plus tard.</p>
<?php endif ?>
</section>
<?php endif ?>
