<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fiche série ou anime (F5, F7, F26), refonte du 2026-12-06 (docs/maquettes/fiches.md) : haut de fiche et « Ton suivi »
 * (socle), puis Épisodes (point focal : choix de la saison en pastilles avec progression, résumé de la saison ouverte,
 * épisodes à cocher, celle de l'épisode suivant ouverte), notes et avis, puis ce que TMDB dit de la série
 * (oeuvres/morceaux/details). La barre « Prochain épisode » (F28) est posée par le gabarit.
 * Saison de plus de 12 épisodes : 10 seulement, à partir du dernier vu avant l'épisode suivant ; la liste entière est
 * sur la page de la saison, par pages (lien « Voir les N épisodes » vers la page de l'épisode suivant).
 * Zones (data-zone, zones.js) : haut de fiche et « Ton suivi », épisodes, notes et avis ; relues après une action sans
 * rechargement (docs/maquettes/fiches.md, « Mise à jour après une action ») ; suivi.js et zones.js demandés au premier geste par
 * fiche.js (data-suivi-script, data-zones-script), jamais avec la page.
 * Choix d'une saison (data-fiche-saisons, fiche.js puis saisons.js) : avec JavaScript, la fiche reste ouverte, seule la zone des épisodes
 * est relue (?saison=n, adresse suivie dans l'historique) et l'affiche de la saison passe en haut de fiche en portrait ;
 * sans JavaScript, les pastilles mènent à la page de la saison. Facultatif : ?array $choisie (saison demandée par ?saison=n).
 * @var array<string, mixed> $oeuvre @var ?array<string, mixed> $saison @var bool $erreurEpisodes @var array<string, mixed> $riche
 * @var array<string, mixed> $suivi état de Suivi::etatSerie() @var string $retour
 * @var bool $visiteur visiteur sans compte (suivi vide, cases en liens vers la création de compte) @var array{inscription: string, connexion: string} $entrees
 */
use App\Core\View;
use App\Oeuvres\Format;
use App\Oeuvres\OeuvresController;
use App\Suivi\SuiviController;

$id = (int) $oeuvre['tmdb_id'];
$nbSaisons = count(array_filter($oeuvre['saisons'], static fn (array $s): bool => (int) $s['numero'] >= 1));
$genres = mb_strtolower(implode(', ', $oeuvre['genres']));
$meta = array_values(array_filter([
    Format::annees($oeuvre['annee'] !== null ? (int) $oeuvre['annee'] : null, $oeuvre['annee_fin'] !== null ? (int) $oeuvre['annee_fin'] : null),
    $genres !== '' ? mb_strtoupper(mb_substr($genres, 0, 1)) . mb_substr($genres, 1) : '',
    $nbSaisons > 0 ? $nbSaisons . ($nbSaisons > 1 ? ' saisons' : ' saison') : '',
]));
$ouverte = $saison !== null ? (int) $saison['numero'] : null;
$episodes = $saison !== null ? $saison['episodes'] : [];
$total = count($episodes);
$borne = $total > 12;
if ($borne) {
    $debut = 0;
    $prochain = $suivi['suivant'] ?? null;
    if ($prochain !== null && (int) $prochain['saison'] === $ouverte) {
        foreach ($episodes as $i => $ep) {
            if ((int) $ep['numero'] === (int) $prochain['episode']) {
                $debut = max(0, $i - 1);
                break;
            }
        }
    }
    $episodes = array_slice($episodes, min($debut, $total - 10), 10);
}
// « Voir les N épisodes » : la page de la saison qui montre l'épisode suivant (OeuvresController::EPISODES_PAR_PAGE).
$pageSuivant = 1;
if ($borne && ($suivi['suivant'] ?? null) !== null && (int) $suivi['suivant']['saison'] === $ouverte) {
    foreach ($saison['episodes'] as $i => $ep) {
        if ((int) $ep['numero'] === (int) $suivi['suivant']['episode']) {
            $pageSuivant = intdiv((int) $i, OeuvresController::EPISODES_PAR_PAGE) + 1;
            break;
        }
    }
}
$dureeDefaut = (int) ($oeuvre['duree'] ?? 45);
?>
<div data-zone="haut"<?= $visiteur ? '' : ' data-suivi-script="' . e(asset('/assets/js/suivi.js')) . '" data-zones-script="' . e(asset('/assets/js/zones.js')) . '"' ?>>
<?php partial('oeuvres/une', ['oeuvre' => $oeuvre, 'meta' => $meta, 'suivi' => $suivi, 'retour' => $retour, 'visiteur' => $visiteur, 'entrees' => $entrees,
    'saisonAffiche' => isset($choisie) && is_array($choisie) && is_string($choisie['affiche']) && $choisie['affiche'] !== '' ? $choisie : null,
    'etapes' => [['/', 'Accueil'], ...($visiteur ? [] : [['/liste/', 'Ma liste']]), [current_path(), (string) $oeuvre['titre']]]]) ?>
</div>
<?php if ($oeuvre['saisons'] !== []): ?>
<section class="fiche-section fiche-episodes" id="episodes" aria-labelledby="t-episodes" data-zone="episodes" data-fiche-saisons="<?= $saison !== null ? e(OeuvresController::nomSaison((int) $saison['numero']) . ', ' . ($total === 0 ? 'pas encore d\'épisode' : $total . ($total > 1 ? ' épisodes' : ' épisode'))) : '' ?>" data-saisons-module="<?= e(asset('/assets/js/saisons.js')) ?>">
  <div class="conteneur">
    <div class="fiche-tete" data-apparition>
      <h2 id="t-episodes">Épisodes</h2>
<?php if ($borne): ?>
      <p class="fiche-tete__compte"><?= e(OeuvresController::nomSaison((int) $saison['numero'])) ?>, épisodes <?= (int) $episodes[0]['numero'] ?> à <?= (int) $episodes[count($episodes) - 1]['numero'] ?> sur <?= $total ?></p>
<?php endif ?>
    </div>
<?= View::capture('oeuvres/morceaux/saisons', ['oeuvre' => $oeuvre, 'ouverte' => $ouverte, 'suivi' => $suivi, 'visiteur' => $visiteur, 'fiche' => true]) ?>
<?php if ($saison !== null): ?>
<?= View::capture('oeuvres/morceaux/progression', ['oeuvre' => $oeuvre, 'saison' => $saison, 'suivi' => $suivi, 'visiteur' => $visiteur, 'dureeDefaut' => $dureeDefaut]) ?>
<?php if ($episodes !== []): ?>
<?= View::capture('oeuvres/morceaux/episodes', ['episodes' => $episodes, 'suivi' => $suivi, 'tmdb' => $id, 'saison' => (int) $saison['numero'], 'retour' => $retour, 'dureeDefaut' => $dureeDefaut, 'inscription' => $visiteur ? $entrees['inscription'] : null, 'titreOeuvre' => (string) $oeuvre['titre']]) ?>
<?php else: ?>
    <p class="etat-oeuvres">Pas encore d'épisode annoncé pour cette saison.</p>
<?php endif ?>
    <div class="fiche-episodes__pied">
<?php if ($saison['episodes'] !== [] && !$visiteur): ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'suivi-tout',
    'champs' => ['media' => 'serie', 'id' => $id, 'portee' => 'saison', 'saison' => (int) $saison['numero']],
    'confirmer' => SuiviController::toutCocher((int) $saison['numero']) . ' ?', 'date' => 'le-saison-' . (int) $saison['numero'],
    'bouton' => 'bouton-secondaire', 'contenu' => e(SuiviController::toutCocher((int) $saison['numero'])),
]) ?>
<?php $vusSaison = count(array_filter(array_keys($suivi['vusPassage']), static fn (string $k): bool => str_starts_with($k, (int) $saison['numero'] . ':'))); ?>
<?php if ($vusSaison > 0): ?>
<?php partial('suivi/retirer', ['tmdb' => $id, 'portee' => 'saison', 'saison' => (int) $saison['numero'], 'nombre' => $vusSaison, 'retour' => $retour, 'titre' => (string) $oeuvre['titre']]) ?>
<?php endif ?>
<?php endif ?>
      <a class="lien-fleche fiche-episodes__page" href="/serie/<?= $id ?>/saison/<?= (int) $saison['numero'] ?>/<?= $pageSuivant > 1 ? '?page=' . $pageSuivant . '#episodes' : '' ?>"><?= $borne ? 'Voir les ' . $total . ' épisodes' . ((int) $saison['numero'] === 0 ? ' spéciaux' : ' de la saison ' . (int) $saison['numero']) : ((int) $saison['numero'] === 0 ? 'Page des épisodes spéciaux' : 'Page de la saison ' . (int) $saison['numero']) ?><?php partial('icone', ['nom' => 'chevron']) ?></a>
    </div>
<?php elseif ($erreurEpisodes): ?>
    <p class="etat-oeuvres" role="status">Les épisodes viennent de TMDB, qui ne répond pas pour le moment. Recharge la page dans une minute.</p>
<?php endif ?>
  </div>
</section>
<?php if ($visiteur): ?>
<p class="sr" role="status" data-suivi-annonce></p>
<?php endif ?>
<?php endif ?>
<?= App\Avis\Blocs::fiche($oeuvre, 0, $retour) ?>
<?= View::capture('oeuvres/morceaux/details', ['oeuvre' => $oeuvre, 'riche' => $riche]) ?>
