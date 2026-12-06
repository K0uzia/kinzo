<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Accueil du membre connecté (maquette docs/maquettes/accueil.md, blocs 5 à 7 et 11 ; piste 10 « Soirée » ; proposition
 * du 2026-12-05) : haut de page plein écran « Pour toi » (partials/oeuvres/heros, titres choisis par App\Suivi\PourToi
 * d'après ce que le membre regarde, chacun avec sa raison et « Ajouter »), raccourci pour laisser voir « À cocher » dessous ;
 * « À cocher » : l'épisode suivant de chaque série en cours avec sa case (les presque finies d'abord, la plus récente en
 * tête) ; chiffres des 7 derniers jours ; titres À voir.
 * Aucun titre suivi : tendances de la semaine en haut, puis l'état vide (F31) en bannière de la charte (couverture), une
 * seule action (remplir sa liste en 2 minutes, Bienvenue). Des titres vus (ou en pause) mais rien en cours : « Rien en cours ».
 * « Tout voir » seulement s'il reste des titres non montrés.
 * Un ou deux éléments dans « À cocher » ou « À voir » : disposition en largeur (pas de grille aux deux tiers vide).
 * @var string $pseudo @var string $retour
 * @var list<array{oeuvre: array<string, mixed>, raison: string}> $pourToi
 * @var list<array{oeuvre: array<string, mixed>, etat: array<string, mixed>}> $encours
 * @var list<array<string, mixed>> $avoir @var array{minutes: int, episodes: int, films: int} $semaine
 * @var array<string, int> $statuts nombre de titres suivis par statut
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Suivi\Suivi;

$autres = $encours;
ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
ob_start();
partial('icone', ['nom' => 'chevron']);
$iconeChevron = (string) ob_get_clean();
$suivis = array_sum($statuts);
$vide = $encours === [] && $avoir === [] && $suivis === 0;
ob_start();
?>
<p class="p10-pastille">Salut <?= e($pseudo) ?></p>
<?php if ($vide): ?>
<h1 id="heros-titre">Par quoi tu commences ?</h1>
<p class="heros__intro">Voici ce que tout le monde regarde en ce moment. Ajoute ce qui te tente, ou remplis ta liste en deux minutes juste en dessous.</p>
<?php else: ?>
<h1 id="heros-titre">Pour toi ce soir</h1>
<p class="heros__intro">Trouvés d'après ce que tu regardes, jamais un titre déjà dans ta liste.</p>
<?php endif ?>
<?php
$accroche = (string) ob_get_clean();
?>
<?php partial('oeuvres/heros', [
    'diapos' => $pourToi, 'nom' => $vide ? 'Tendances de la semaine' : 'Pour toi', 'accroche' => $accroche,
    'variante' => 'membre', 'court' => $encours !== [], 'retour' => $retour,
]) ?>
<?php if ($vide): ?>
<section class="banniere conteneur" aria-labelledby="t-vide">
  <div class="banniere__texte">
    <h2 id="t-vide">Ta liste est vide</h2>
    <p>Deux minutes suffisent pour la remplir : dis Vu ou Pas vu sur les titres les plus connus.</p>
    <p class="actions">
      <a class="bouton" href="/bienvenue/">Remplir en 2 minutes</a>
      <a class="lien" href="/recherche/">Chercher un titre</a>
    </p>
  </div>
  <div class="banniere__decor"><?php partial('couverture') ?></div>
</section>
<?php else: ?>
<?php if ($encours === []): ?>
<section class="conteneur suivi-salut p10-bloc" aria-labelledby="t-salut">
  <h2 id="t-salut">Rien en cours</h2>
<?php if ($avoir !== []): ?>
  <p class="p10-sous">Coche un premier épisode ou un film de ta liste, ou <a class="lien" href="/recherche/">cherche un titre</a>.</p>
<?php else: ?>
  <p class="p10-sous">Rien en cours ni à voir pour l'instant. <?= $suivis > 1 ? 'Tes ' . $suivis . ' titres sont rangés' : 'Ton titre est rangé' ?> dans Ma liste : trouve le prochain.</p>
  <div class="p10-actions">
    <a class="bouton" href="/recherche/">Chercher un titre</a>
    <a class="lien-fleche" href="/liste/">Voir Ma liste<?= $iconeChevron ?></a>
  </div>
<?php endif ?>
</section>
<?php endif ?>
<?php if ($autres !== []): ?>
<section class="p10-bloc a-cocher" aria-labelledby="t-reprendre">
  <div class="conteneur">
    <div class="titre-ligne"><h2 id="t-reprendre">À cocher</h2><?php if (($statuts['en_cours'] ?? 0) > count($encours)): ?><a class="lien-fleche" href="/liste/?statut=en_cours">Tout voir<span class="sr"> : séries en cours</span><?= $iconeChevron ?></a><?php endif ?></div>
    <ul class="p10-vignettes<?= count($autres) <= 2 ? ' p10-vignettes--' . count($autres) : '' ?>">
<?php
// Largeur réelle d'une vignette (site.css et suivi.css, .p10-vignettes) : une seule, deux ou trois colonnes.
$tailleVignette = match (true) {
    count($autres) === 1 => '(min-width: 48rem) 26rem, calc(100vw - 2rem)',
    count($autres) === 2 => Affiches::sizesGrille([[0, 2, 0.75], [48, 2, 1.25]]),
    default => Affiches::sizesGrille([[0, 2, 0.75], [48, 2, 1.25], [64, 3, 1.25]]),
};
// Nombre impair de séries (3 ou plus) : la première prend toute la largeur sur deux colonnes (suivi.css), image plus grande.
$enAvant = count($autres) >= 3 && count($autres) % 2 === 1 ? Affiches::sizesGrille([[0, 1, 0], [64, 3, 1.25]]) : null;
foreach ($autres as $i => $a):
    $o = $a['oeuvre'];
    $et = $a['etat'];
    $s = $et['suivant'];
    $cleOeuvre = 'serie:' . (int) $o['tmdb_id'];
    $image = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::FOND, is_string($o['fond']) ? $o['fond'] : null, $i === 0 && $enAvant !== null ? $enAvant : $tailleVignette);
?>
      <li class="p10-vignette" data-suivi-carte="<?= e($cleOeuvre) ?>">
        <a href="<?= e(Catalogue::lien((string) $o['type'], (int) $o['tmdb_id'])) ?>">
          <span class="image169 image169--<?= e((string) $o['type']) ?> p10-vignette__image oeuvre__image">
<?php if ($image !== null): ?>
            <img <?= $image ?> alt="" width="780" height="439" loading="lazy" decoding="async">
<?php else: ?>
            <span class="image169__titre" aria-hidden="true"><?= e((string) $o['titre']) ?></span>
<?php endif ?>
          </span>
<?php partial('suivi/barre', ['part' => $et['total'] > 0 ? (int) round(100 * $et['vus'] / $et['total']) : 0, 'oeuvre' => $cleOeuvre]) ?>
          <span class="p10-vignette__nom"<?= ($l = Catalogue::langueTitre($o['titre'] ?? null, $o['langue'] ?? null)) !== null ? ' lang="' . e($l) . '"' : '' ?>><?= e((string) $o['titre']) ?></span>
          <span class="p10-sous"><span data-suivi-champ="code" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e($s['code']) ?></span> à cocher, <span data-suivi-champ="reste" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e(Suivi::reste((int) $et['reste'])) ?></span></span>
        </a>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'suivant' => true, 'classe' => 'p10-vignette__case',
    'champs' => ['media' => 'serie', 'id' => (int) $o['tmdb_id'], 'portee' => 'episode', 'saison' => $s['saison'], 'episode' => $s['episode']],
    'bouton' => 'case', 'contenu' => $iconeCoche . '<span class="sr">Vu<span data-suivi-champ="nom" data-suivi-oeuvre="' . e($cleOeuvre) . '"> : ' . e((string) $o['titre'] . ' ' . $s['code']) . '</span></span>',
]) ?>
      </li>
<?php endforeach ?>
    </ul>
  </div>
</section>
<?php endif ?>
<?php if ($semaine['minutes'] > 0): ?>
<section class="p10-bloc" aria-labelledby="t-semaine">
  <div class="conteneur">
    <div class="titre-ligne"><h2 id="t-semaine">Tes 7 derniers jours</h2></div>
    <dl class="suivi-semaine">
      <div><dt>regardées</dt><dd class="chiffre"><?= e(Format::duree($semaine['minutes'])) ?></dd></div>
      <div><dt><?= $semaine['episodes'] > 1 ? 'épisodes cochés' : 'épisode coché' ?></dt><dd class="chiffre"><?= $semaine['episodes'] ?></dd></div>
      <div><dt><?= $semaine['films'] > 1 ? 'films vus' : 'film vu' ?></dt><dd class="chiffre"><?= $semaine['films'] ?></dd></div>
    </dl>
  </div>
</section>
<?php endif ?>
<?php if ($avoir !== []): ?>
<section class="p10-bloc" aria-labelledby="t-avoir">
  <div class="conteneur">
    <div class="titre-ligne"><h2 id="t-avoir">Dans ta liste À voir</h2><?php if (($statuts['a_voir'] ?? 0) > count($avoir)): ?><a class="lien-fleche" href="/liste/?statut=a_voir">Tout voir<span class="sr"> : titres à voir</span><?= $iconeChevron ?></a><?php endif ?></div>
    <ul class="p10-grille<?= count($avoir) <= 2 ? ' titres-peu' : '' ?>">
<?php foreach ($avoir as $o):
    $type = (string) $o['type'];
    $image = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::AFFICHE, is_string($o['affiche']) ? $o['affiche'] : null, count($avoir) <= 2 ? '(min-width: 75rem) 9rem, (min-width: 50rem) 12vw, 6rem' : Affiches::sizesGrille([[0, 3, 0.75], [48, 3, 1.25], [64, 6, 1.25]]));
?>
      <li>
        <a class="carte-affiche" href="<?= e(Catalogue::lien($type, (int) $o['tmdb_id'])) ?>">
          <span class="affiche affiche--<?= e($type) ?> suivi-affiche">
<?php if ($image !== null): ?>
            <img <?= $image ?> alt="" width="342" height="513" loading="lazy" decoding="async">
<?php endif ?>
            <span class="pastille<?= $type !== 'film' ? ' pastille--' . e($type) : '' ?>"><?= e(Format::type($type)) ?></span>
          </span>
          <span class="carte-titre__texte">
            <span class="carte-affiche__nom"<?= ($l = Catalogue::langueTitre($o['titre'] ?? null, $o['langue'] ?? null)) !== null ? ' lang="' . e($l) . '"' : '' ?>><?= e((string) $o['titre']) ?></span>
<?php if (count($avoir) <= 2): ?>
            <span class="p10-sous"><?= e(implode(' · ', array_filter([Format::type($type), $o['annee'] !== null ? (string) $o['annee'] : '']))) ?></span>
<?php endif ?>
          </span>
        </a>
      </li>
<?php endforeach ?>
    </ul>
  </div>
</section>
<?php endif ?>
<?php endif ?>
