<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Barre « Prochain épisode » (F28), téléphone seulement : placée par le gabarit sous la zone qui défile, juste au-dessus
 * des onglets du bas, dans le flux : elle ne recouvre jamais le contenu. Titre caché si l'épisode n'a jamais été vu.
 * @var array<string, mixed> $oeuvre @var array<string, mixed> $etat état de Suivi::etatSerie() @var string $retour
 */
use App\Oeuvres\Format;

$s = $etat['suivant'];
if ($s === null) {
    return;
}
$cleOeuvre = 'serie:' . (int) $oeuvre['tmdb_id'];
ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
?>
<aside class="prochain-barre" aria-label="Prochain épisode à cocher">
  <p class="prochain-barre__texte"><span class="prochain-barre__libelle">À cocher</span> <strong data-suivi-champ="code" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e($s['code']) ?></strong> <span class="prochain-barre__titre" data-suivi-champ="titre" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e($s['titre'] ?? 'Titre caché') ?></span></p>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'suivant' => true, 'lieu' => 'barre',
    'champs' => ['media' => 'serie', 'id' => (int) $oeuvre['tmdb_id'], 'portee' => 'episode', 'saison' => $s['saison'], 'episode' => $s['episode']],
    'bouton' => 'bouton-vu',
    'contenu' => $iconeCoche . 'Vu<span class="sr" data-suivi-champ="nom" data-suivi-oeuvre="' . e($cleOeuvre) . '"> : ' . e((string) $oeuvre['titre'] . ' ' . $s['code']) . '</span>',
]) ?>
</aside>
