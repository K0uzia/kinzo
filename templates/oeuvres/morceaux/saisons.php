<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Choix de la saison (docs/maquettes/fiches.md, point 3) : pastilles en liens réels vers la page de chaque saison, la
 * saison affichée marquée (aria-current), avec la progression du membre sous le nom (« 4 / 10 ») et une barre fine ;
 * saison finie : coche. Jusqu'à 7 saisons, une rangée de pastilles ; au-delà, un sélecteur repliable (details) qui ouvre
 * la grille des mêmes pastilles (règle « choix nombreux »), sans JavaScript. Saison choisie : contour marqué et fond teinté,
 * comme le statut choisi de « Ton suivi » (plus de carte claire en thème sombre). Sur la fiche, avec JavaScript, une pastille
 * (data-saison) relit la zone des épisodes sans quitter la fiche (fiche.js) ; facultatif : bool $fiche (pastilles de la
 * fiche, jamais préchargées : avec JavaScript, elles ne mènent pas à la page de la saison).
 * @var array<string, mixed> $oeuvre saisons déjà dans l'ordre (OeuvresController::ordreSaisons) @var ?int $ouverte
 * @var array<string, mixed> $suivi état de Suivi::etatSerie() @var bool $visiteur
 */
use App\Oeuvres\OeuvresController;

$id = (int) $oeuvre['tmdb_id'];
$saisons = OeuvresController::ordreSaisons($oeuvre['saisons']);
if ($saisons === []) {
    return;
}
$vus = [];
foreach (array_keys($suivi['vusPassage']) as $k) {
    $num = (int) explode(':', (string) $k)[0];
    $vus[$num] = ($vus[$num] ?? 0) + 1;
}
ob_start();
partial('icone', ['nom' => 'coche']);
$coche = (string) ob_get_clean();
ob_start();
partial('icone', ['nom' => 'chevron']);
$chevron = (string) ob_get_clean();
$nombre = count($saisons);
$numerotees = count(array_filter($saisons, static fn (array $s): bool => (int) $s['numero'] > 0));
$surFiche = !empty($fiche);
// Membre : compte sur les épisodes déjà diffusés, comme le haut de fiche et la saison ouverte (« 3 / 5 », pas « 3 / 8 »
// d'une saison en cours de diffusion) ; saison dont les épisodes ne sont pas encore lus : son nombre d'épisodes.
$diffuses = $suivi['diffusesSaison'] ?? [];
$pastilles = static function () use ($saisons, $vus, $visiteur, $ouverte, $id, $coche, $surFiche, $diffuses): void {
    foreach ($saisons as $s):
        $n = (int) $s['numero'];
        $nb = $s['nb_episodes'] !== null ? (int) $s['nb_episodes'] : 0;
        if (!$visiteur && isset($diffuses[$n])) {
            $nb = (int) $diffuses[$n];
        }
        $v = min($vus[$n] ?? 0, $nb);
        $fini = !$visiteur && $nb > 0 && $v >= $nb;
?>
          <li><a class="saison-pastille<?= $fini ? ' saison-pastille--finie' : '' ?>" href="/serie/<?= $id ?>/saison/<?= $n ?>/" data-saison="<?= $n ?>"<?= $surFiche ? ' data-sans-prechargement' : '' ?><?= $n === $ouverte ? ' aria-current="true"' : '' ?>><span class="saison-pastille__nom"><?= e(OeuvresController::nomSaison($n)) ?><?php if ($fini): ?><?= $coche ?><span class="sr">, vue</span><?php endif ?></span><?php if (!$visiteur && $nb > 0): ?><span class="saison-pastille__compte"><?php if ($n === $ouverte): ?><span data-saison-vus="serie:<?= $id ?>:<?= $n ?>"><?= $v ?></span><?php else: ?><?= $v ?><?php endif ?> / <?= $nb ?><span class="sr"> vus</span></span><svg class="saison-pastille__barre" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect width="100" height="1"/><rect class="saison-pastille__part" width="<?= (int) round(100 * $v / $nb) ?>" height="1"<?= $n === $ouverte ? ' data-saison-barre="serie:' . $id . ':' . $n . '" data-total="' . $nb . '"' : '' ?>/></svg><?php elseif ($nb > 0): ?><span class="saison-pastille__compte"><?= $nb ?> épisode<?= $nb > 1 ? 's' : '' ?></span><?php endif ?></a></li>
<?php
    endforeach;
};
?>
<?php if ($nombre <= 7): ?>
      <nav class="saisons-choix" aria-label="Saisons">
        <ul class="saisons-choix__liste">
<?php $pastilles() ?>
        </ul>
      </nav>
<?php else: ?>
      <details class="saisons-repli">
        <summary><span><?= e($ouverte !== null ? OeuvresController::nomSaison($ouverte) : 'Saisons') ?></span> <span class="saisons-repli__nombre"><?= $numerotees ?> saison<?= $numerotees > 1 ? 's' : '' ?><?= $numerotees < $nombre ? ' et spéciaux' : '' ?></span><?= $chevron ?></summary>
        <nav class="saisons-choix saisons-choix--grille" aria-label="Saisons">
          <ul class="saisons-choix__liste">
<?php $pastilles() ?>
          </ul>
        </nav>
      </details>
<?php endif ?>
