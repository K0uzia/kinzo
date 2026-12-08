<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Profil /@pseudo/ (F2, F11, F37 à F39 ; maquette docs/maquettes/profil.md, « Refonte 2026-12-06 »), montré seulement à
 * qui peut le voir (sinon 404 identique à un pseudo inconnu). Bandeau rouge fauteuil : avatar, visibilité, pseudo, lien
 * avec le lecteur, chiffres, et l'action selon le lien (Modifier, Comparer et menu « … », Accepter, Ajouter en ami) ;
 * onglets du profil ; son top 10 en vitrine et ses derniers avis (App\Avis\Blocs::profil) ; activité récente (notes
 * seulement pour qui peut les lire) ; stats en bref.
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $profil @var string $relation moi, amis, envoyee, recue, aucun
 * @var array{minutes: int, films: int, series: int, episodes: int, types: array<string, int>, genres: array<string, int>} $stats
 * @var ?int $compatibilite @var ?string $amisDepuis AAAA-MM-JJ @var array<string, int> $notes « media:tmdb_id » => note
 * @var list<array{id: int, media: string, tmdb_id: int, type: string, titre: string, affiche: ?string, annee: ?int, vu_le: string}> $derniers
 * @var string $reglages adresse des réglages du compte
 * Facultatif : string $communaute blocs Listes et Favoris (App\Communaute\Blocs::profil, V3), déjà échappés.
 */
use App\Avis\Avis;
use App\Avis\Blocs;
use App\Core\View;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Suivi\Stats;

$p = $profil['pseudo'];
$moi = $relation === 'moi';
$adresse = '/@' . $p . '/';
$pluriel = static fn (int $n, string $un, string $plusieurs): string => $n > 1 ? $plusieurs : $un;
$cadenas = App\Core\View::capture('partials/icone', ['nom' => 'cadenas']);
$etoile = '<svg class="ico" width="1em" height="1em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.5l2.9 6.6 7.1.7-5.4 4.8 1.6 7-6.2-3.7-6.2 3.7 1.6-7L2 9.8l7.1-.7z" fill="currentColor"/></svg>';
$points = App\Core\View::capture('partials/icone', ['nom' => 'plus']);
$visible = match ($profil['visibilite']) {
    'public' => 'Profil public',
    'amis' => 'Profil réservé aux amis',
    default => 'Profil privé',
};
$mois = static fn (string $jour): string => (string) preg_replace('/^\d+ /', '', Format::date($jour));
$lien = match ($relation) {
    'moi' => $profil['visibilite'] === 'public' ? 'C\'est toi, tel que les membres de Kinzo te voient' : ($profil['visibilite'] === 'amis' ? 'C\'est toi, tel que tes amis te voient' : 'C\'est toi, et toi seul vois cette page'),
    'amis' => 'Dans tes amis' . ($amisDepuis !== null ? ' depuis ' . $mois($amisDepuis) : ''),
    'recue' => 'Veut être ton ami',
    'envoyee' => 'Demande d\'ami envoyée',
    default => 'Pas dans tes amis',
};
$rien = $derniers === [];
$lienStats = $moi ? '/stats/' : $adresse . 'stats/';
$action = static fn (array $d): string => View::capture('social/action', $d);
// Genres les plus regardés (le reste groupé par Stats n'est pas un genre) et parts par type, en minutes.
$genres = array_slice(array_filter($stats['genres'], static fn (string $g): bool => $g !== 'Autres genres', ARRAY_FILTER_USE_KEY), 0, 4, true);
$maxGenre = max(1, ...array_values($genres ?: [0]));
$types = array_filter(['film' => $stats['types']['film'] ?? 0, 'serie' => $stats['types']['serie'] ?? 0, 'anime' => $stats['types']['anime'] ?? 0]);
$totalTypes = max(1, array_sum($types));
$part = static function (int $minutes) use ($totalTypes): string {
    $pc = (int) round(100 * $minutes / $totalTypes);
    return $pc === 0 ? 'moins de 1&nbsp;%' : $pc . '&nbsp;%';
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], [$adresse, $p]]]) ?>
<section class="conteneur profil-scene" aria-labelledby="t-profil">
  <span class="avatar profil-scene__avatar"><?php partial('avatar', ['avatar' => $profil['avatar']]) ?></span>
  <div class="profil-scene__texte">
    <p class="profil-scene__visibilite"><?php if ($profil['visibilite'] !== 'public'): ?><?= $cadenas ?><?php endif ?><?= e($visible) ?></p>
    <h1 id="t-profil"><?= e($p) ?></h1>
    <p class="profil-scene__lien"><?= e($lien) ?></p>
<?php if (!$rien): ?>
    <dl class="profil-scene__chiffres">
      <div><dt><?= $stats['minutes'] < 2 * 1440 ? 'jour devant l\'écran' : 'jours devant l\'écran' ?></dt><dd><?= e(Stats::jours($stats['minutes'])) ?></dd></div>
<?php if ($stats['films'] > 0): ?>
      <div><dt><?= $pluriel($stats['films'], 'film vu', 'films vus') ?></dt><dd><?= $stats['films'] ?></dd></div>
<?php endif ?>
<?php if ($stats['series'] > 0): ?>
      <div><dt><?= $pluriel($stats['series'], 'série regardée', 'séries regardées') ?></dt><dd><?= $stats['series'] ?></dd></div>
      <div><dt><?= $pluriel($stats['episodes'], 'épisode', 'épisodes') ?></dt><dd><?= $stats['episodes'] ?></dd></div>
<?php endif ?>
    </dl>
<?php endif ?>
<?php // Récap annuel (F19) : années ouvertes avec des données (Recap::annees) ; ce profil est déjà visible du lecteur (Profils::visible). ?>
<?php $recaps = App\Recap\Recap::annees($profil['id']); ?>
<?php if ($recaps !== []): ?>
    <p class="profil-scene__recap"><a class="lien-fleche" href="<?= e($moi ? '/stats/recap/' . $recaps[0] . '/' : $adresse . 'recap/' . $recaps[0] . '/') ?>"><?= $moi ? 'Ton récap ' : 'Son récap ' ?><?= $recaps[0] ?><?php partial('icone', ['nom' => 'chevron']) ?></a><?php foreach (array_slice($recaps, 1, 3) as $a): ?> <a class="profil-scene__annee" href="<?= e($moi ? '/stats/recap/' . $a . '/' : $adresse . 'recap/' . $a . '/') ?>"><span class="sr">Récap </span><?= $a ?></a><?php endforeach ?></p>
<?php endif ?>
  </div>
  <div class="profil-scene__relation">
<?php if (!$moi && $compatibilite === 0 && !$rien): ?>
    <p class="profil-scene__commun">Rien en commun pour l'instant</p>
<?php elseif (!$moi && $compatibilite !== null && $compatibilite > 0): ?>
    <p class="anneau anneau--scene"><span class="anneau__rond"><svg class="anneau__dessin" viewBox="0 0 40 40" aria-hidden="true" focusable="false"><circle class="anneau__fond" cx="20" cy="20" r="17" pathLength="100"/><circle class="anneau__part" cx="20" cy="20" r="17" pathLength="100" stroke-dasharray="<?= $compatibilite ?> 100"/></svg><span class="anneau__chiffre"><?= $compatibilite ?>&nbsp;%</span></span> <span class="anneau__libelle">en commun avec toi</span></p>
<?php endif ?>
    <div class="profil-scene__actions">
<?php if ($moi): ?>
      <a class="bouton-secondaire" href="<?= e($reglages) ?>">Modifier mon profil</a>
<?php elseif ($relation === 'amis'): ?>
      <a class="bouton" href="<?= e($adresse) ?>vs/">Comparer<span class="sr"> tes titres avec <?= e($p) ?></span></a>
      <details class="ami-menu profil-scene__menu" data-amis-menu data-menu><summary class="ami-menu__bouton"><?= $points ?><span class="sr">Plus d'actions pour <?= e($p) ?></span></summary>
        <div class="ami-menu__panneau">
<?= $action(['action' => '/amis/retirer/', 'pseudo' => $p, 'bouton' => 'ami-menu__entree', 'libelle' => 'Retirer de mes amis', 'sr' => ' : ' . $p]) ?>
<?= $action(['action' => '/amis/bloquer/', 'pseudo' => $p, 'bouton' => 'ami-menu__entree ami-menu__entree--danger', 'libelle' => 'Bloquer', 'sr' => ' ' . $p]) ?>
          <p class="ami-menu__aide">Retiré ou bloqué, les « vu avec » entre vous sont effacés. Bloqué, il ne voit plus rien de toi.</p>
        </div>
      </details>
<?php elseif ($relation === 'recue'): ?>
<?= $action(['action' => '/amis/accepter/', 'pseudo' => $p, 'bouton' => 'bouton', 'libelle' => 'Accepter', 'sr' => ' la demande de ' . $p, 'retour' => $adresse]) ?>
<?= $action(['action' => '/amis/refuser/', 'pseudo' => $p, 'bouton' => 'bouton-secondaire', 'libelle' => 'Refuser', 'sr' => ' la demande de ' . $p, 'retour' => $adresse]) ?>
<?php elseif ($relation === 'envoyee'): ?>
      <p class="profil-scene__etat">Demande envoyée</p>
<?php else: ?>
<?= $action(['action' => '/amis/demander/', 'pseudo' => $p, 'bouton' => 'bouton', 'libelle' => 'Ajouter en ami', 'sr' => ' : ' . $p, 'retour' => $adresse]) ?>
<?php endif ?>
    </div>
  </div>
</section>
<?= View::capture('social/profil-onglets', ['pseudo' => $p, 'moi' => $moi, 'ami' => $relation === 'amis', 'courante' => 'profil']) ?>
<?php if ($moi && $profil['visibilite'] === 'prive'): ?>
<p class="conteneur profil-note"><?= $cadenas ?><span>Ton profil est privé : personne d'autre ne le voit, pas même tes amis. <a class="lien" href="<?= e($reglages) ?>">Changer dans les réglages</a></span></p>
<?php endif ?>
<?php if ($rien): ?>
<section class="conteneur profil-vide" aria-labelledby="t-vide">
<?php if ($moi): ?>
  <h2 id="t-vide">Ton profil se remplit à chaque titre coché</h2>
  <p>Coche tes films, séries et anime : tes chiffres, ton activité et ton top 10 apparaissent ici, et tes amis peuvent comparer.</p>
  <p class="profil-vide__actions"><a class="bouton" href="/bienvenue/">Remplir en 2 minutes</a><a class="lien-fleche" href="/recherche/">Chercher un titre<?php partial('icone', ['nom' => 'chevron']) ?></a></p>
<?php else: ?>
  <h2 id="t-vide"><?= e($p) ?> n'a encore rien coché</h2>
  <p>Ses titres, son top 10 et ses chiffres apparaîtront ici dès son premier titre vu.</p>
<?php endif ?>
</section>
<?php endif ?>
<?= $rien && $moi ? '' : Blocs::profil($profil, 'top') ?>
<?php if (!$rien): ?>
<section class="conteneur profil-section" aria-labelledby="t-derniers">
  <div class="titre-ligne" data-apparition>
    <h2 id="t-derniers">Derniers titres vus</h2>
    <a class="lien-fleche" href="<?= e($lienStats) ?>"><?= $moi ? 'Mes stats' : 'Ses stats' ?><?php partial('icone', ['nom' => 'chevron']) ?></a>
  </div>
  <ul class="profil-rail profil-rail--n<?= min(6, count($derniers)) ?>">
<?php foreach ($derniers as $t):
    $sorte = $t['type'];
    $note = $notes[$t['media'] . ':' . $t['tmdb_id']] ?? null;
    $image = Affiches::attributs('oeuvre', $t['id'], Affiches::AFFICHE, $t['affiche'], '(min-width: 48rem) 11rem, 9rem');
?>
    <li data-apparition>
      <a class="carte-affiche profil-titre" href="<?= e(Catalogue::lien($sorte, $t['tmdb_id'])) ?>">
        <span class="affiche affiche--<?= e($sorte) ?> profil-titre__affiche">
<?php if ($image !== null): ?>
          <img <?= $image ?> alt="" width="342" height="513" loading="lazy" decoding="async">
<?php else: ?>
          <span class="affiche__titre" aria-hidden="true"><?= e($t['titre']) ?></span>
<?php endif ?>
          <span class="pastille<?= $sorte !== 'film' ? ' pastille--' . e($sorte) : '' ?>"><?= e(Format::type($sorte)) ?></span>
        </span>
        <span class="profil-titre__texte">
          <span class="carte-affiche__nom"><?= e($t['titre']) ?></span>
          <span class="profil-titre__date"><span class="sr">Vu le </span><?= e(Format::date(substr($t['vu_le'], 0, 10))) ?></span>
<?php if ($note !== null): ?>
          <span class="profil-eval"><?= $etoile ?><span class="sr"><?= $moi ? 'Ta note' : 'Sa note' ?> : </span><strong><?= e(Avis::chiffre($note)) ?></strong><span class="profil-eval__sur"> sur 5</span></span>
<?php endif ?>
        </span>
      </a>
    </li>
<?php endforeach ?>
  </ul>
</section>
<section class="conteneur profil-section profil-bref" aria-labelledby="t-bref">
  <div class="titre-ligne" data-apparition>
    <h2 id="t-bref">En bref</h2>
    <a class="lien-fleche" href="<?= e($lienStats) ?>"><?= $moi ? 'Toutes mes stats' : 'Toutes ses stats' ?><?php partial('icone', ['nom' => 'chevron']) ?></a>
  </div>
  <div class="profil-bref__grille">
<?php if ($genres !== []): ?>
    <div class="profil-bref__bloc" data-apparition>
      <h3><?= $moi ? 'Tes genres' : 'Ses genres' ?></h3>
      <ol class="profil-genres">
<?php foreach ($genres as $nom => $minutes): ?>
        <li><span class="profil-genres__nom"><?= e((string) $nom) ?></span><svg class="profil-genres__barre" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect width="<?= max(2, (int) round(100 * $minutes / $maxGenre)) ?>" height="1"/></svg><span class="profil-genres__valeur"><?= e(Stats::heures((int) $minutes)) ?></span></li>
<?php endforeach ?>
      </ol>
    </div>
<?php endif ?>
<?php if ($types !== []): ?>
    <div class="profil-bref__bloc" data-apparition>
      <h3>Par type</h3>
      <svg class="profil-types" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><?php $x = 0.0; foreach ($types as $type => $minutes): $l = 100 * $minutes / $totalTypes; ?><rect class="profil-types__<?= e($type) ?>" x="<?= round($x, 2) ?>" width="<?= round($l, 2) ?>" height="1"/><?php $x += $l; endforeach ?></svg>
      <ul class="profil-types__legende">
<?php foreach ($types as $type => $minutes): ?>
        <li><span class="profil-types__point profil-types__point--<?= e($type) ?>" aria-hidden="true"></span><strong><?= match ($type) { 'film' => 'Films', 'serie' => 'Séries', default => 'Anime' } ?></strong><span><?= $part($minutes) ?>, <?= e(Stats::heures((int) $minutes)) ?></span></li>
<?php endforeach ?>
      </ul>
    </div>
<?php endif ?>
  </div>
</section>
<?php endif ?>
<?= Blocs::profil($profil, 'avis') ?>
<?= isset($communaute) && is_string($communaute) ? $communaute : '' ?>
<?= View::capture('defis/badges', ['profil' => $profil]) ?>
