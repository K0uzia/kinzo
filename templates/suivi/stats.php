<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Mes stats (F10 ; maquette docs/maquettes/stats.md, « Refonte 2026-12-06 ») : période en trois liens, billet de cinéma
 * (temps en très grand, talon des compteurs), « Ce que tu regardes » (types en une barre coupée, genre en tête puis
 * classement), « Quand tu regardes » (bande pleine largeur : mois ou semaines, jours de la semaine), binôme, notes.
 * Graphiques : listes dont chaque élément se lit en entier ; dessins en SVG décoratifs (positions en %, aucune règle de
 * style en ligne). Entrées des barres au défilement par stats.js ; sans JavaScript, tout est à sa place.
 * V3 : accès au récap annuel (F19) sous le billet, « Les absurdes » (F18) entre « Quand tu regardes » et le binôme
 * (App\Recap\Blocs, templates/recap/acces et absurdes). « Tes revisionnages » (F8, section 8) en fin de « Ce que tu
 * regardes » : billet en trois parties (titre le plus revu, heures à revoir, part du temps), absent sans revisionnage.
 * Haut commun de la famille du profil (bandeau compact « Mes stats » et onglets, social/profil-entete).
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $profil le membre connecté @var string $periode
 * Colonnes : points {long, court, valeur, texte (court, visible), lu (complet, lu par les lecteurs d'écran)}.
 * @var array{minutes: int, films: int, series: int, episodes: int, types: array<string, int>, genres: array<string, int>, semaine: array<int, int>, chrono: array{pas: string, points: list<array{cle: string, court: string, long: string, minutes: int}>}, premier: ?string, parSemaine: ?int, revus: ?array<string, mixed>, sansDate: int} $stats
 * @var bool $jamais aucun visionnage, toutes périodes confondues
 */
use App\Oeuvres\Format;
use App\Suivi\Stats;

$m = $stats['minutes'];
$pluriel = static fn (int $n, string $un, string $plusieurs): string => $n > 1 ? $plusieurs : $un;
$pc = static fn (int $part, int $tout): float => $tout > 0 ? round(100 * $part / $tout, 1) : 0.0;
$duree = static fn (int $min): string => Stats::heures($min);

/** Colonnes (ou lignes en colonne étroite) : chaque élément porte son nom complet et sa valeur, lus ensemble. */
$colonnes = static function (array $points, string $classe = '') use ($pc): void {
    $max = max(1, ...array_column($points, 'valeur'));
    $haut = max(array_column($points, 'valeur'));
?>
      <ol class="stats-colonnes <?= e($classe) ?>" data-graphe>
<?php foreach ($points as $p): $h = $p['valeur'] > 0 ? max(2.0, $pc($p['valeur'], $max)) : 0.0; ?>
        <li class="stats-colonnes__point<?= $p['valeur'] > 0 && $p['valeur'] === $haut ? ' stats-colonnes__point--haut' : '' ?><?= $p['valeur'] === 0 ? ' stats-colonnes__point--vide' : '' ?>">
          <span class="stats-colonnes__nom"><span class="sr"><?= e($p['long']) ?></span><span aria-hidden="true"><?= e($p['court']) ?></span></span>
          <span class="stats-colonnes__valeur"><span class="sr"> : <?= e($p['lu']) ?></span><span aria-hidden="true"><?= e($p['texte']) ?></span></span>
          <svg class="stats-colonnes__dessin" width="100%" height="100%" aria-hidden="true" focusable="false"><?php if ($h > 0): ?><rect class="stats-colonnes__v" x="0" y="<?= 100 - $h ?>%" width="100%" height="<?= $h ?>%" rx="3"/><rect class="stats-colonnes__h" x="0" y="0" width="<?= $h ?>%" height="100%" rx="3"/><?php endif ?></svg>
        </li>
<?php endforeach ?>
      </ol>
<?php
};
?>
<?php $pseudo = (string) $profil['pseudo']; ?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/@' . $pseudo . '/', $pseudo], ['/stats/', 'Mes stats']]]) ?>
<?= App\Core\View::capture('social/profil-entete', ['profil' => $profil, 'relation' => 'moi', 'compatibilite' => null, 'titre' => 'Mes stats', 'courante' => 'stats', 'retour' => '/stats/']) ?>
<div class="conteneur stats">
<?php if (!$jamais): ?>
  <div class="stats-tete">
    <nav class="stats-periodes" aria-label="Période">
      <ul class="segment">
<?php foreach (Stats::PERIODES as $cle => $libelle): ?>
        <li><a href="/stats/<?= $cle === 'tout' ? '' : '?periode=' . e($cle) ?>"<?= $cle === $periode ? ' aria-current="true"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
      </ul>
    </nav>
  </div>
<?php endif ?>

  <section class="stats-billet<?= $m === 0 ? ' stats-billet--vide' : '' ?>" aria-labelledby="t-billet">
    <div class="stats-billet__principal">
      <div class="stats-billet__chiffre">
      <h2 class="stats-billet__sur" id="t-billet"><?= $jamais ? 'Ton compteur' : e(Stats::PERIODES[$periode]) ?><span class="sr"> : ton temps devant l'écran</span></h2>
      <p class="stats-billet__temps"><?php if ($m < 60): ?><span class="stats-billet__nombre"><?= $m ?></span><span class="stats-billet__unite"><?= $m > 0 ? "\u{00A0}min" : "\u{00A0}h" ?></span><?php else: ?><span class="stats-billet__nombre" data-monte="100"><?= intdiv($m, 60) ?></span><span class="stats-billet__unite">&nbsp;h</span><?php if ($m % 60 > 0): ?><span class="stats-billet__nombre stats-billet__nombre--minutes">&nbsp;<?= sprintf('%02d', $m % 60) ?></span><?php endif ?><?php endif ?> <span class="stats-billet__legende">devant l'écran</span></p>
      </div>
      <div class="stats-billet__suite">
<?php if ($jamais): ?>
      <p class="stats-billet__contexte">Coche un premier titre pour voir tes stats : ton temps devant l'écran, tes films, tes séries, tes genres.</p>
      <a class="bouton" href="/recherche/"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher un titre</a>
<?php elseif ($m === 0): ?>
      <p class="stats-billet__contexte" role="status">Rien de coché <?= $periode === 'mois' ? 'ce mois-ci' : 'cette année' ?> pour l'instant.</p>
      <a class="lien stats-billet__action" href="/stats/">Voir depuis toujours</a>
<?php else: ?>
      <p class="stats-billet__contexte">Soit <strong><?= e(Stats::jours($m)) ?>&nbsp;<?= $m < 2 * 1440 ? 'jour' : 'jours' ?></strong> de ta vie.</p>
<?php if ($stats['parSemaine'] !== null && $stats['parSemaine'] > 0 && $stats['premier'] !== null): ?>
      <p class="stats-billet__contexte">En moyenne <strong><?= e($duree($stats['parSemaine'])) ?></strong> par semaine depuis le <?= e(Stats::dateLongue($stats['premier'])) ?>.</p>
<?php endif ?>
<?php endif ?>
<?php if (!$jamais && ($stats['sansDate'] ?? 0) > 0): $n = (int) $stats['sansDate']; ?>
      <p class="stats-billet__contexte"><?= $n > 1 ? number_format($n, 0, ',', "\u{202F}") . ' visionnages importés sans date comptent' : '1 visionnage importé sans date compte' ?> dans tes totaux, mais pas dans les périodes.</p>
<?php endif ?>
      </div>
    </div>
    <dl class="stats-billet__talon">
      <div><dt><?= $pluriel($stats['films'], 'film vu', 'films vus') ?></dt><dd class="stats-billet__compte" data-monte="300"><?= $stats['films'] ?></dd></div>
      <div><dt><?= $pluriel($stats['series'], 'série regardée', 'séries regardées') ?></dt><dd class="stats-billet__compte" data-monte="380"><?= $stats['series'] ?></dd></div>
      <div><dt><?= $pluriel($stats['episodes'], 'épisode vu', 'épisodes vus') ?></dt><dd class="stats-billet__compte" data-monte="460"><?= $stats['episodes'] ?></dd></div>
    </dl>
  </section>
<?= $jamais ? '' : App\Recap\Blocs::acces() ?>
<?php if ($m > 0):
    $types = ['film' => 'Films', 'serie' => 'Séries', 'anime' => 'Anime'];
    $x = 0.0;
    $genres = $stats['genres'];
    $champion = array_key_first($genres);
    $maxGenre = $genres[$champion] ?? 1;
?>
  <section class="stats-section" aria-labelledby="t-regardes">
    <h2 class="stats-section__titre" id="t-regardes">Ce que tu regardes</h2>
    <div class="stats-types">
      <h3 class="sr">Par type</h3>
      <svg class="stats-types__barre" width="100%" height="100%" aria-hidden="true" focusable="false" data-graphe>
<?php foreach ($types as $cle => $nom): $part = $pc($stats['types'][$cle], $m); if ($part <= 0) { continue; } ?>
        <rect class="stats-types__part stats-types__part--<?= $cle ?>" x="<?= $x ?>%" y="0" width="<?= max(0.5, $part - ($x + $part < 99.95 ? 0.6 : 0)) ?>%" height="100%" rx="4"/>
<?php $x += $part; endforeach ?>
      </svg>
      <ul class="stats-types__legende">
<?php foreach ($types as $cle => $nom): $min = $stats['types'][$cle]; ?>
        <li class="stats-type stats-type--<?= $cle ?><?= $min === 0 ? ' stats-type--vide' : '' ?>"><span class="stats-type__forme" aria-hidden="true"></span><span class="stats-type__nom"><?= e($nom) ?></span> <strong class="stats-type__duree"><?= e($duree($min)) ?></strong><?php if ($min > 0): ?> <span class="stats-type__part"><span class="sr">soit </span><?= (int) round($pc($min, $m)) ?>&nbsp;%</span><?php else: ?> <span class="stats-type__part" aria-hidden="true">0&nbsp;%</span><?php endif ?></li>
<?php endforeach ?>
      </ul>
    </div>
<?php if ($genres !== []): ?>
    <div class="stats-genres<?= count($genres) === 1 ? ' stats-genres--seul' : '' ?>">
      <h3 class="stats-genres__titre">Tes genres</h3>
      <div class="stats-champion" data-apparition>
        <p class="stats-champion__sur">Ton genre n°&nbsp;1</p>
        <p class="stats-champion__nom"><?= e((string) $champion) ?></p>
        <p class="stats-champion__duree"><?= e($duree($maxGenre)) ?></p>
        <p class="stats-champion__part">présent dans <?= (int) round($pc($maxGenre, $m)) ?>&nbsp;% de ton temps</p>
      </div>
<?php if (count($genres) > 1): ?>
      <ol class="stats-classement" data-graphe>
<?php $rang = 1; foreach (array_slice($genres, 1, null, true) as $nom => $min): $rang++; $autres = $nom === 'Autres genres'; ?>
        <li class="stats-classement__ligne">
          <span class="stats-classement__rang"><?= $autres ? '' : $rang ?></span>
          <span class="stats-classement__nom"><?= e((string) $nom) ?></span>
          <svg class="stats-classement__barre" width="100%" height="100%" aria-hidden="true" focusable="false"><?php if ($min > 0): ?><rect x="0" y="0" width="<?= max(1.5, $pc($min, $maxGenre)) ?>%" height="100%" rx="3"/><?php endif ?></svg>
          <span class="stats-classement__duree"><?= e($duree((int) $min)) ?></span>
        </li>
<?php endforeach ?>
      </ol>
<?php endif ?>
      <p class="stats-note">Un titre compte dans chacun de ses genres. Chaque visionnage compte, revisionnages compris.</p>
    </div>
<?php endif ?>
<?php if ($stats['revus'] !== null): $revus = $stats['revus']; $revu = $revus['titre']; ?>
    <div class="stats-revus">
      <h3 class="stats-revus__titre">Tes revisionnages</h3>
      <dl class="stats-revus__billet<?= $revu === null ? ' stats-revus__billet--deux' : '' ?>" data-apparition>
<?php if ($revu !== null): ?>
        <div class="stats-revus__partie stats-revus__partie--titre">
          <dt>Ton titre le plus revu</dt>
          <dd class="stats-revus__nom"><a href="<?= e(App\Oeuvres\Catalogue::lien($revu['type'], $revu['tmdb_id'])) ?>"><?= e($revu['titre']) ?></a></dd>
          <dd class="stats-revus__detail"><?= $revu['media'] === 'film' ? 'revu ' . ($revu['fois'] > 1 ? $revu['fois'] . "\u{00A0}fois" : 'une fois') : $revu['fois'] . "\u{00A0}" . $pluriel($revu['fois'], 'épisode revu', 'épisodes revus') ?><?= $revu['minutes'] < $revus['minutes'] ? ', ' . e($duree($revu['minutes'])) : '' ?></dd>
        </div>
<?php endif ?>
        <div class="stats-revus__partie">
          <dt>Heures passées à revoir</dt>
          <dd class="stats-revus__chiffre"><?= e($duree($revus['minutes'])) ?></dd>
          <dd class="stats-revus__detail">en connaissant déjà la&nbsp;fin</dd>
        </div>
        <div class="stats-revus__partie">
          <dt>Part de ton temps</dt>
          <dd class="stats-revus__chiffre"><?= $revus['part'] < 1 ? "moins de 1\u{00A0}%" : $revus['part'] . "\u{00A0}%" ?></dd>
          <dd class="stats-revus__detail">passée à revoir</dd>
        </div>
      </dl>
    </div>
<?php endif ?>
  </section>
</div>
<?php
    $points = $stats['chrono']['points'];
    $actifs = array_values(array_filter($points, static fn (array $p): bool => $p['minutes'] > 0));
    $parMois = $stats['chrono']['pas'] === 'mois';
    $jours = array_filter($stats['semaine']);
    arsort($jours);
    $jourFort = array_key_first($jours);
    $enHeures = static fn (array $p): array => $p + ['valeur' => $p['minutes'], 'texte' => Stats::heuresCourtes($p['minutes']), 'lu' => Stats::heures($p['minutes'])];
?>
<?php
    $fort = $actifs[0] ?? null;
    foreach ($actifs as $p) { if ($p['minutes'] > $fort['minutes']) { $fort = $p; } }
    $courbe = count($actifs) >= 2;
    $semaine = count($jours) > 1;
    $phraseChrono = $courbe
        ? ($parMois ? 'Ton plus gros mois' : 'Ta plus grosse semaine') . ' : <strong>' . e($fort['long']) . '</strong>, ' . e($duree($fort['minutes'])) . '.'
        : ($fort !== null ? 'Tout s\'est passé ' . ($parMois ? 'en ' : '') . '<strong>' . e($fort['long']) . '</strong> : la courbe viendra avec les ' . ($parMois ? 'mois suivants' : 'semaines suivantes') . '.' : '');
    $phraseJours = $jourFort === null ? '' : ($semaine
        ? 'Ton jour : le <strong>' . e(Stats::JOURS[$jourFort]) . '</strong>, ' . e($duree($stats['semaine'][$jourFort])) . '.'
        : 'Tout s\'est passé un <strong>' . e(Stats::JOURS[$jourFort]) . '</strong>.');
?>
<section class="stats-bande<?= $courbe || $semaine ? '' : ' stats-bande--calme' ?><?= $courbe ? '' : ' stats-bande--une' ?>" aria-labelledby="t-quand">
  <div class="conteneur stats-bande__dedans">
    <h2 class="stats-section__titre" id="t-quand">Quand tu regardes</h2>
    <div class="stats-quand">
<?php if (!$courbe && !$semaine): ?>
      <div class="stats-carte" data-apparition>
        <p class="stats-carte__phrase"><?= $phraseChrono ?></p>
<?php if ($phraseJours !== ''): ?>
        <p class="stats-carte__phrase"><?= $phraseJours ?></p>
<?php endif ?>
      </div>
<?php else: ?>
<?php if ($courbe): ?>
      <div class="stats-carte stats-carte--large" data-apparition>
        <h3 class="stats-carte__titre"><?= $parMois ? 'Mois par mois' : 'Semaine par semaine' ?></h3>
        <p class="stats-carte__phrase"><?= $phraseChrono ?></p>
        <p class="stats-unite" aria-hidden="true">en heures</p>
<?php $colonnes(array_map($enHeures, $points), 'stats-colonnes--chrono') ?>
      </div>
<?php endif ?>
      <div class="stats-carte" data-apparition>
        <h3 class="stats-carte__titre"><?= $courbe ? 'Tes jours' : 'Ton rythme' ?></h3>
<?php if (!$courbe && $phraseChrono !== ''): ?>
        <p class="stats-carte__phrase"><?= $phraseChrono ?></p>
<?php endif ?>
        <p class="stats-carte__phrase"><?= $phraseJours ?></p>
<?php if ($semaine): ?>
        <p class="stats-unite" aria-hidden="true">en heures</p>
<?php $colonnes(array_map(static fn (int $j): array => $enHeures(['long' => Stats::JOURS[$j], 'court' => Stats::JOURS_COURTS[$j], 'minutes' => $stats['semaine'][$j]]), range(1, 7)), 'stats-colonnes--jours') ?>
<?php endif ?>
      </div>
<?php endif ?>
    </div>
  </div>
</section>
<?= App\Recap\Blocs::stats($periode) ?>
<div class="conteneur stats stats--suite">
<?= App\Social\VuAvec::bloc($periode) ?>
<?= App\Avis\Blocs::stats() ?>
</div>
<?php else: ?>
</div>
<?php endif ?>
<script src="<?= e(asset('/assets/js/stats.js')) ?>" defer></script>
