<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Fiche film (F5) avec le suivi : haut de fiche plein cadre, panneau « Ton suivi » (Vu, statut), journal des
 * visionnages (F8), puis ce que TMDB dit du film (partials/oeuvres/details).
 * @var array<string, mixed> $oeuvre @var array<string, mixed> $riche de OeuvresController::riche() @var array<string, mixed> $suivi état de Suivi::etatFilm() @var string $retour
 * @var bool $visiteur visiteur sans compte (suivi vide) @var array{inscription: string, connexion: string} $entrees
 */
use App\Oeuvres\Format;
use App\Suivi\Suivi;

$meta = array_values(array_filter([
    $oeuvre['annee'] !== null ? (string) $oeuvre['annee'] : '',
    Format::duree($oeuvre['duree'] !== null ? (int) $oeuvre['duree'] : null),
    mb_strtolower(implode(', ', $oeuvre['genres'])),
]));
$meta = array_map(static fn (string $m): string => mb_strtoupper(mb_substr($m, 0, 1)) . mb_substr($m, 1), $meta);
?>
<?php partial('oeuvres/une', ['oeuvre' => $oeuvre, 'meta' => $meta, 'suivi' => $suivi, 'retour' => $retour, 'visiteur' => $visiteur, 'entrees' => $entrees,
    'etapes' => [['/', 'Accueil'], ...($visiteur ? [] : [['/liste/', 'Ma liste']]), [current_path(), (string) $oeuvre['titre']]]]) ?>
<?php if ($suivi['dates'] !== []): $nb = count($suivi['dates']); ?>
<section class="p10-bloc" aria-labelledby="t-visionnages">
  <div class="conteneur">
    <h2 id="t-visionnages">Mes visionnages</h2>
    <ol class="visionnages">
<?php foreach ($suivi['dates'] as $i => $date): ?>
      <li><span class="visionnages__rang"><?= e(Suivi::ordinal($nb - $i)) ?> fois</span> <span><?= e(Format::date(substr((string) $date, 0, 10))) ?></span></li>
<?php endforeach ?>
    </ol>
  </div>
</section>
<?php endif ?>
<?php partial('oeuvres/details', ['oeuvre' => $oeuvre, 'riche' => $riche]) ?>
