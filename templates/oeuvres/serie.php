<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fiche série ou anime (F5, F7, F26) : haut de fiche et suivi, saisons en liens réels, épisodes à cocher de la saison
 * ouverte (celle de l'épisode suivant). La barre « Prochain épisode » (F28) est posée par le gabarit.
 * Saison de plus de 12 épisodes : 10 seulement, à partir du dernier vu avant l'épisode suivant ; la liste entière est
 * sur la page de la saison (lien « Voir les N épisodes »).
 * Puis ce que TMDB dit de la série (partials/oeuvres/details).
 * @var array<string, mixed> $oeuvre @var ?array<string, mixed> $saison @var bool $erreurEpisodes @var array<string, mixed> $riche
 * @var array<string, mixed> $suivi état de Suivi::etatSerie() @var string $retour
 * @var bool $visiteur visiteur sans compte (suivi vide, cases en liens vers la création de compte) @var array{inscription: string, connexion: string} $entrees
 */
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
$liens = [];
$vusSaison = [];
foreach ($oeuvre['saisons'] as $s) {
    $liens[(int) $s['numero']] = '/serie/' . $id . '/saison/' . (int) $s['numero'] . '/';
    $vusSaison[(int) $s['numero']] = 0;
}
foreach (array_keys($suivi['vusPassage']) as $k) {
    $num = (int) explode(':', (string) $k)[0];
    if (isset($vusSaison[$num])) {
        $vusSaison[$num]++;
    }
}
$compte = static function (array $s) use ($vusSaison, $visiteur): string {
    if ($visiteur) {
        return ''; // visiteur : aucun compte d'épisodes vus
    }
    $nb = $s['nb_episodes'] !== null ? (int) $s['nb_episodes'] : 0;
    return $nb > 0 ? ' <small>' . min($vusSaison[(int) $s['numero']] ?? 0, $nb) . ' / ' . $nb . '<span class="sr"> vus</span></small>' : '';
};
$parNumero = array_column($oeuvre['saisons'], null, 'numero');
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
?>
<?php partial('oeuvres/une', ['oeuvre' => $oeuvre, 'meta' => $meta, 'suivi' => $suivi, 'retour' => $retour, 'visiteur' => $visiteur, 'entrees' => $entrees,
    'etapes' => [['/', 'Accueil'], ...($visiteur ? [] : [['/liste/', 'Ma liste']]), [current_path(), (string) $oeuvre['titre']]]]) ?>
<?php if ($liens !== []): ?>
<section class="p10-bloc" aria-labelledby="t-episodes">
  <div class="conteneur">
    <div class="titre-ligne">
      <h2 id="t-episodes">Épisodes</h2>
<?php if (count($liens) <= 7): ?>
      <nav class="saisons p10-saisons" aria-label="Saisons">
        <ul>
<?php foreach ($liens as $n => $href): ?>
          <li><a href="<?= e($href) ?>"<?= $n === $ouverte ? ' aria-current="true"' : '' ?>><?= e(OeuvresController::nomSaison($n)) ?><?= $compte($parNumero[$n]) ?></a></li>
<?php endforeach ?>
        </ul>
      </nav>
<?php else: ?>
      <details class="saisons-liste">
        <summary>Toutes les saisons (<?= count($liens) ?>)</summary>
        <nav class="saisons p10-saisons" aria-label="Saisons">
          <ul>
<?php foreach ($liens as $n => $href): ?>
            <li><a href="<?= e($href) ?>"<?= $n === $ouverte ? ' aria-current="true"' : '' ?>><?= e(OeuvresController::nomSaison($n)) ?><?= $compte($parNumero[$n]) ?></a></li>
<?php endforeach ?>
          </ul>
        </nav>
      </details>
<?php endif ?>
    </div>
<?php if ($saison !== null): ?>
    <h3 class="oeuvre__saison"><?= e(OeuvresController::nomSaison((int) $saison['numero'])) ?><?php if ($borne): ?> <small>· épisodes <?= (int) $episodes[0]['numero'] ?> à <?= (int) $episodes[count($episodes) - 1]['numero'] ?> sur <?= $total ?></small><?php endif ?></h3>
<?php if ($episodes !== []): ?>
<?php partial('oeuvres/episodes', ['episodes' => $episodes, 'suivi' => $suivi, 'tmdb' => $id, 'saison' => (int) $saison['numero'], 'retour' => $retour, 'inscription' => $visiteur ? $entrees['inscription'] : null]) ?>
<?php else: ?>
    <p class="etat-oeuvres">Pas encore d'épisode annoncé pour cette saison.</p>
<?php endif ?>
    <div class="p10-tout suivi-actions-saison">
<?php if ($saison['episodes'] !== [] && !$visiteur): ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'suivi-tout',
    'champs' => ['media' => 'serie', 'id' => $id, 'portee' => 'saison', 'saison' => (int) $saison['numero']],
    'confirmer' => SuiviController::toutCocher((int) $saison['numero']) . ' ?', 'date' => 'le-saison-' . (int) $saison['numero'],
    'bouton' => 'bouton-secondaire', 'contenu' => e(SuiviController::toutCocher((int) $saison['numero'])),
]) ?>
<?php endif ?>
    <a class="lien-fleche" href="<?= e($liens[(int) $saison['numero']]) ?>"><?= $borne ? 'Voir les ' . $total . ' épisodes' . ((int) $saison['numero'] === 0 ? ' spéciaux' : ' de la saison ' . (int) $saison['numero']) : ((int) $saison['numero'] === 0 ? 'Page des épisodes spéciaux' : 'Page de la saison ' . (int) $saison['numero']) ?><?php partial('icone', ['nom' => 'chevron']) ?></a>
    </div>
<?php elseif ($erreurEpisodes): ?>
    <p class="etat-oeuvres" role="status">Les épisodes viennent de TMDB, qui ne répond pas pour le moment. Recharge la page dans une minute.</p>
<?php endif ?>
  </div>
</section>
<?php endif ?>
<?php partial('oeuvres/details', ['oeuvre' => $oeuvre, 'riche' => $riche]) ?>
