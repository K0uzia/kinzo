<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Haut de page plein écran (accueils) : carrousel de titres sur leur grande image, motif APG Carousel, sans défilement
 * automatique (brique sections/carrousel de la boîte à outils, variante héros adaptée à Kinzo).
 * Sans JavaScript : piste de vrais liens qui défile au doigt ou à la barre (scroll-snap) ; carrousel.js ajoute
 * « Précédent », « Suivant » (en boucle : de la dernière à la première) et « 2 sur 5 », annoncé après chaque clic. Les commandes sont posées sur la bande de pellicule de la charte
 * (composant Cover : perforations en squircle), en filigrane sur l'image, dans leur pastille sombre (lisible sur toute image) ;
 * à droite sur grand écran, en bas sur téléphone.
 * Image : fond de l'œuvre en paysage, affiche en portrait (téléphone) ; la première en fetchpriority="high" (élément LCP) ;
 * les suivantes dans un template, posées par carrousel.js à l'approche (rien de lourd hors de la première vue), en
 * noscript sans JavaScript. Texte posé sur un dégradé (décision du 2026-12-04) ; la scène reste sombre dans les deux thèmes.
 * @var list<array{oeuvre: array<string, mixed>, raison: string}> $diapos
 * @var string $nom nom du carrousel (lu par les lecteurs d'écran) @var string $accroche HTML déjà échappé, avec le h1
 * @var string $variante public ou membre @var string $retour adresse de retour des formulaires (membre)
 * Facultatif : bool $court (scène raccourcie pour laisser voir le haut de la section suivante, « À cocher »).
 * Membre : « Ajouter à Ma liste » (À voir) sans rechargement avec JavaScript ; le bouton cède la place à « Dans Ma liste »
 * (lien vers Ma liste) et la phrase « … ajouté à Ma liste, dans « À voir » » suit, avec « Annuler » (décision du
 * 2026-12-08). Sans JavaScript, la page relue dit la même phrase sous le titre (le titre ajouté quitte « Pour toi »).
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$diapos = isset($diapos) && is_array($diapos) ? $diapos : [];
$membre = $variante === 'membre';
$court = !empty($court);
$n = count($diapos);
ob_start();
partial('icone', ['nom' => 'chevron']);
$chevron = (string) ob_get_clean();
$iconeAjout = $membre ? App\Core\View::capture('communaute/icone', ['nom' => 'ajout']) : '';
// Une phrase : la première du résumé, coupée au mot près au-delà de 170 caractères.
$phrase = static function (?string $resume): string {
    $t = trim((string) $resume);
    if ($t === '') {
        return '';
    }
    if (preg_match('/^(.{20,}?[.!?])(\s|$)/u', $t, $m) === 1) {
        $t = $m[1];
    }
    if (mb_strlen($t) > 170) {
        $t = rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($t, 0, 170)), ' ,;:') . '…';
    }
    return $t;
};
?>
<section class="heros heros--<?= e($variante) ?><?= $court ? ' heros--court' : '' ?><?= $n === 0 ? ' heros--sans-image' : '' ?>" aria-labelledby="heros-titre">
  <div class="heros__accroche">
    <div class="conteneur heros__accroche-texte"><?= $accroche ?></div>
  </div>
<?php if ($n > 0): ?>
  <section class="heros__carrousel" aria-roledescription="carrousel" aria-label="<?= e($nom) ?>" data-carrousel>
    <div class="heros__pellicule">
      <div class="heros__commandes" hidden>
        <button class="heros__bouton heros__bouton--precedent" type="button" data-carrousel-precedent><?= $chevron ?><span class="sr">Titre précédent</span></button>
        <p class="heros__position" data-carrousel-position aria-hidden="true"><span>1</span> sur <?= $n ?></p>
        <button class="heros__bouton" type="button" data-carrousel-suivant><?= $chevron ?><span class="sr">Titre suivant</span></button>
      </div>
      <p class="heros__nombre" data-carrousel-sans-js><?= $n ?> titres</p>
    </div>
    <p class="sr" aria-live="polite" data-carrousel-annonce></p>
    <div class="heros__piste">
<?php foreach ($diapos as $i => ['oeuvre' => $o, 'raison' => $raison]):
    $type = (string) $o['type'];
    $titre = (string) $o['titre'];
    $lien = Catalogue::lien($type, (int) $o['tmdb_id']);
    $fond = is_string($o['fond']) ? $o['fond'] : null;
    $affiche = is_string($o['affiche']) ? $o['affiche'] : null;
    // Largeur réelle de l'image (object-fit: cover sur toute la scène) : la largeur de l'écran en paysage ; en portrait,
    // l'affiche 2:3 couvre la hauteur de la scène (écran moins l'en-tête de 4 rem au téléphone).
    $paysage = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::FOND, $fond, '100vw');
    $portrait = Affiches::sources('oeuvre', (int) $o['id'], Affiches::AFFICHE_GRANDE, $affiche, 'calc((100vh - 4rem) * 0.667)');
    $meta = array_filter([$o['annee'] !== null ? (string) $o['annee'] : '', implode(', ', array_slice($o['genres'], 0, 2))]);
    $texte = $phrase(is_string($o['resume']) ? $o['resume'] : null);
    $image = $paysage === null ? '' : '<picture class="heros__image">'
        . ($portrait !== null ? '<source media="(orientation: portrait)" ' . $portrait . '>' : '')
        . '<img ' . $paysage . ' alt="" width="1280" height="720" ' . ($i === 0 ? 'fetchpriority="high"' : 'loading="lazy"') . ' decoding="async"></picture>';
?>
      <div class="heros__diapo" role="group" aria-roledescription="diapositive" aria-label="<?= $i + 1 ?> sur <?= $n ?> : <?= e($titre) ?>">
<?php if ($i === 0 || $image === ''): ?>
        <?= $image ?>
<?php else: // Image des diapositives suivantes : posée par carrousel.js quand on approche, jamais au chargement (poids). ?>
        <template data-heros-image><?= $image ?></template>
        <noscript><?= $image ?></noscript>
<?php endif ?>
        <div class="heros__bas">
        <div class="conteneur heros__legende">
          <p class="heros__raison"><?= e($raison) ?></p>
          <h2 class="heros__titre"<?= ($l = Catalogue::langueTitre($o['titre'] ?? null, $o['langue'] ?? null)) !== null ? ' lang="' . e($l) . '"' : '' ?>><?= Format::mots($titre) ?></h2>
          <p class="heros__meta"><span class="pastille<?= $type !== 'film' ? ' pastille--' . e($type) : '' ?>"><?= e(Format::type($type)) ?></span><?= $meta !== [] ? ' ' . e(implode(' · ', $meta)) : '' ?></p>
<?php if ($texte !== ''): ?>
          <p class="heros__phrase"><?= e($texte) ?></p>
<?php endif ?>
          <div class="heros__actions">
<?php if ($membre): ?>
<?php partial('suivi/dans-liste', ['oeuvre' => $o['media'] . ':' . (int) $o['tmdb_id'], 'statut' => null, 'nomSr' => e($titre), 'classe' => 'bouton-secondaire heros__ajouter']) ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/statut/', 'retour' => $retour, 'champs' => ['media' => (string) $o['media'], 'id' => (int) $o['tmdb_id'], 'statut' => 'a_voir'],
    'bouton' => 'bouton-secondaire heros__ajouter', 'siAbsent' => true,
    'contenu' => $iconeAjout . 'Ajouter à Ma liste<span class="sr"> : ' . e($titre) . ', dans À voir</span>',
]) ?>
<?php endif ?>
            <a class="lien-fleche" href="<?= e($lien) ?>">Voir la fiche<span class="sr"> de <?= e($titre) ?></span><?= $chevron ?></a>
          </div>
        </div>
        </div>
      </div>
<?php endforeach ?>
    </div>
  </section>
<?php else: ?>
  <div class="heros__couverture"><?php partial('couverture') ?></div>
<?php endif ?>
</section>
