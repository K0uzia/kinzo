<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Épisodes d'une saison avec leur coche (F7, F26, F29).
 * Anti-spoiler : titre et résumé des épisodes jamais vus cachés par défaut, « Afficher » par épisode (details, sans
 * JavaScript) ; le texte caché est remplacé par « Titre caché », jamais seulement flouté. Épisodes déjà vus : titre visible.
 * Une coche = un formulaire POST ; recocher un épisode déjà vu demande « Tu l'as revu ? ».
 * @var list<array<string, mixed>> $episodes @var array<string, mixed> $suivi état de Suivi::etatSerie()
 * @var int $tmdb @var int $saison numéro de la saison @var string $retour
 * Facultatif : ?string $inscription (visiteur sans compte) : chaque case est un lien vers la création de compte, sans formulaire.
 */
use App\Oeuvres\Format;

$cleOeuvre = 'serie:' . $tmdb;
$inscription = isset($inscription) && is_string($inscription) ? $inscription : null;
$suivant = $suivi['suivant'] ?? null;
ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
?>
<ol class="episodes episodes--suivi" data-suivi-episodes="<?= e($cleOeuvre) ?>">
<?php foreach ($episodes as $ep):
    $n = (int) $ep['numero'];
    $k = $saison . ':' . $n;
    $titre = is_string($ep['titre']) ? $ep['titre'] : '';
    $resume = is_string($ep['resume']) ? $ep['resume'] : '';
    $vuPassage = $suivi['vusPassage'][$k] ?? null;
    $dejaVu = isset($suivi['dejaVus'][$k]);
    $estSuivant = $suivant !== null && $suivant['saison'] === $saison && $suivant['episode'] === $n;
    $meta = array_values(array_filter([
        Format::duree(is_numeric($ep['duree']) ? (int) $ep['duree'] : null),
        $vuPassage !== null ? 'vu le ' . Format::date(substr((string) $vuPassage, 0, 10)) : Format::date(is_string($ep['date_diffusion']) ? $ep['date_diffusion'] : null),
    ]));
?>
  <li class="episode<?= $vuPassage !== null ? ' episode--vu' : '' ?><?= $estSuivant ? ' episode--suivant' : '' ?>" data-episode="<?= e($k) ?>">
<?php if ($inscription !== null): ?>
    <div class="episode__coche"><a class="case" href="<?= e($inscription) ?>" aria-label="Marquer l'épisode <?= $n ?> comme vu : crée ton compte"><?= $iconeCoche ?></a></div>
<?php else: ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'episode__coche',
    'champs' => ['media' => 'serie', 'id' => $tmdb, 'portee' => 'episode', 'saison' => $saison, 'episode' => $n],
    'bouton' => 'case' . ($vuPassage !== null ? ' case--faite' : ''),
    'etiquette' => $vuPassage !== null ? 'Épisode ' . $n . ' vu. Le marquer revu' : 'Marquer l\'épisode ' . $n . ' comme vu',
    'contenu' => $iconeCoche,
]) ?>
<?php endif ?>
    <span class="episode__num" aria-hidden="true">É<?= $n ?></span>
<?php if ($dejaVu && $titre !== ''): ?>
    <div class="episode__texte">
      <p class="episode__titre"><span class="sr">Épisode <?= $n ?> : </span><?= e($titre) ?></p>
<?php if ($resume !== ''): ?>
      <details class="episode__plus"><summary>Résumé</summary><p class="episode__resume"><?= e($resume) ?></p></details>
<?php endif ?>
    </div>
<?php elseif ($titre !== '' || $resume !== ''): ?>
    <details class="episode__cache">
      <summary><span class="sr">Épisode <?= $n ?> : </span><span class="episode__voile">Titre caché</span> <span class="episode__bascule"><span class="episode__afficher">Afficher</span><span class="episode__masquer">Masquer</span></span></summary>
<?php if ($titre !== ''): ?>
      <p class="episode__titre"><?= e($titre) ?></p>
<?php endif ?>
<?php if ($resume !== ''): ?>
      <p class="episode__resume"><?= e($resume) ?></p>
<?php endif ?>
    </details>
<?php else: ?>
    <p class="episode__titre">Épisode <?= $n ?></p>
<?php endif ?>
<?php if ($meta !== []): ?>
    <p class="episode__meta"><?= e(implode(' · ', $meta)) ?></p>
<?php endif ?>
  </li>
<?php endforeach ?>
</ol>
