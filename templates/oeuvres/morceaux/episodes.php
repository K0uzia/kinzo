<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Épisodes d'une saison avec leur coche (F7, F26, F29), refonte du 2026-12-06 (docs/maquettes/fiches.md, point 3).
 * Une ligne par épisode : coche (premier élément, ordre du clavier), numéro en grand, titre, durée et date, étiquettes
 * « À suivre » (épisode suivant, déplacée par suivi.js avec la classe episode--suivant) et « À venir » (pas encore diffusé).
 * Anti-spoiler : titre et résumé des épisodes jamais vus cachés par défaut, « Afficher » par épisode (details, sans
 * JavaScript) ; le texte caché est remplacé par « Titre caché », jamais seulement flouté. Épisodes déjà vus : titre visible.
 * Une coche = un formulaire POST ; recocher un épisode déjà vu demande « Tu l'as revu ? ». data-duree : minutes comptées
 * par suivi.js pour le temps restant de la saison après une coche sans rechargement.
 * @var list<array<string, mixed>> $episodes @var array<string, mixed> $suivi état de Suivi::etatSerie()
 * @var int $tmdb @var int $saison numéro de la saison @var string $retour @var int $dureeDefaut durée d'un épisode sans durée
 * Facultatif : ?string $inscription (visiteur sans compte) : chaque case est un lien vers la création de compte, sans
 * formulaire, qui garde l'épisode (App\Suivi\GesteAttente : coché une fois le compte confirmé, sur cette page) ;
 * string $titreOeuvre (titre et phrase de la fenêtre du compte).
 */
use App\Oeuvres\Format;
use App\Suivi\GesteAttente;

$cleOeuvre = 'serie:' . $tmdb;
$inscription = isset($inscription) && is_string($inscription) ? $inscription : null;
$titreOeuvre = isset($titreOeuvre) && is_string($titreOeuvre) ? $titreOeuvre : '';
$pageVisiteur = $inscription !== null ? App\Membre\MembreController::retour(current_path()) : null;
$suivant = $inscription === null ? ($suivi['suivant'] ?? null) : null; // visiteur : aucun « À suivre »
$aujourdhui = date('Y-m-d');
ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
?>
<ol class="episodes episodes--suivi episodes--fiche" data-suivi-episodes="<?= e($cleOeuvre) ?>">
<?php foreach ($episodes as $ep):
    $n = (int) $ep['numero'];
    $k = $saison . ':' . $n;
    $titre = is_string($ep['titre']) ? $ep['titre'] : '';
    $resume = is_string($ep['resume']) ? $ep['resume'] : '';
    $vuPassage = $suivi['vusPassage'][$k] ?? null;
    $dejaVu = isset($suivi['dejaVus'][$k]);
    $estSuivant = $suivant !== null && $suivant['saison'] === $saison && $suivant['episode'] === $n;
    $date = is_string($ep['date_diffusion']) ? $ep['date_diffusion'] : null;
    $avenir = $vuPassage === null && $date !== null && $date > $aujourdhui;
    $duree = is_numeric($ep['duree']) ? (int) $ep['duree'] : null;
    $meta = array_values(array_filter([
        Format::duree($duree),
        $vuPassage !== null ? 'vu le ' . Format::date(substr((string) $vuPassage, 0, 10)) : Format::date($date),
    ]));
    $classes = 'episode' . ($vuPassage !== null ? ' episode--vu' : '') . ($estSuivant ? ' episode--suivant' : '') . ($avenir ? ' episode--avenir' : '');
?>
  <li class="<?= $classes ?>" data-duree="<?= $duree ?? (int) $dureeDefaut ?>" data-episode="<?= e($k) ?>">
<?php if ($inscription !== null): ?>
    <div class="episode__coche"><a class="case"<?= GesteAttente::invite('episode-' . $saison . '-' . $n, $pageVisiteur, $titreOeuvre) ?> aria-label="Marquer l'épisode <?= $n ?> comme vu : crée ton compte"><?= $iconeCoche ?></a></div>
<?php else: ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'episode__coche',
    'champs' => ['media' => 'serie', 'id' => $tmdb, 'portee' => 'episode', 'saison' => $saison, 'episode' => $n],
    'bouton' => 'case' . ($vuPassage !== null ? ' case--faite' : ''),
    'etiquette' => $vuPassage !== null ? 'Épisode ' . $n . ' vu. Le marquer revu' : 'Marquer l\'épisode ' . $n . ' comme vu',
    'contenu' => $iconeCoche,
]) ?>
<?php endif ?>
    <span class="episode__num" aria-hidden="true"><?= str_pad((string) $n, 2, '0', STR_PAD_LEFT) ?></span>
    <div class="episode__corps">
<?php if ($dejaVu && $titre !== ''): ?>
      <p class="episode__titre"><span class="sr">Épisode <?= $n ?> : </span><?= e($titre) ?></p>
<?php if ($resume !== ''): ?>
      <details class="episode__plus"><summary>Résumé<span class="sr"> de l'épisode <?= $n ?></span></summary><p class="episode__resume"><?= e($resume) ?></p></details>
<?php endif ?>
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
      <p class="episode__etiquettes"><span class="episode__suivre">À suivre</span><?php if ($avenir): ?><span class="episode__avenir">À venir</span><?php endif ?></p>
    </div>
<?php if ($meta !== []): ?>
    <p class="episode__meta"><?= e(implode(' · ', $meta)) ?></p>
<?php endif ?>
  </li>
<?php endforeach ?>
</ol>
