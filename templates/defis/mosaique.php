<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Bande de quatre affiches d'un défi (Defis::apercu : idées, puis titres comptés). Chaque affiche est un lien vers la fiche
 * de son titre, pour aller le cocher (décision du 2026-12-08), nommé par le titre en texte masqué (l'image, posée à
 * l'approche, a un texte de remplacement vide : le lien a son nom avant elle) ;
 * une case sans titre reste un décor à la couleur du type. Mosaïque des Incontournables (listes.css), affiches posées à
 * l'approche. Dans une carte de défi (carte.php), les affiches passent au-dessus du lien de la carte.
 * @var list<array{id: int, type: string, tmdb_id: int, titre: string, langue: ?string, affiche: ?string}> $apercu
 * @var string $classe @var string $sizes
 * Facultatif : ?string $type (couleur des cases vides), ?string $zone (page d'un défi : la bande est une zone relue après
 * une coche, zones.js), list<string> $formats (Affiches::FORMATS ; par défaut jusqu'à a500, pour les grandes cases)
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;

$type = isset($type) && is_string($type) && in_array($type, ['serie', 'anime'], true) ? $type : 'film';
$zone = isset($zone) && is_string($zone) && $zone !== '' ? $zone : null;
$formats = isset($formats) && is_array($formats) && $formats !== [] ? $formats : [...Affiches::AFFICHE_PETITE, 'a500'];
?>
<span class="mosaique mosaique--<?= e($type) ?> <?= e($classe) ?>"<?= $zone !== null ? ' data-zone="' . e($zone) . '"' : '' ?>>
<?php for ($i = 0; $i < 4; $i++):
    $o = $apercu[$i] ?? null;
    if ($o === null): ?>
  <span class="mosaique__case" aria-hidden="true"></span>
<?php continue; endif;
    $image = Affiches::attributs('oeuvre', (int) $o['id'], $formats, $o['affiche'], $sizes);
    $langue = Catalogue::langueTitre((string) $o['titre'], $o['langue'] ?? null);
    $lang = $langue !== null ? ' lang="' . e($langue) . '"' : '';
?>
  <a class="mosaique__case mosaique__lien" href="<?= e(Catalogue::lien((string) $o['type'], (int) $o['tmdb_id'])) ?>"><?= $image !== null ? Affiches::differee('<img ' . $image . ' alt="" width="185" height="278" decoding="async">') : '' ?><span class="sr"<?= $lang ?>><?= e((string) $o['titre']) ?></span></a>
<?php endfor ?>
</span>
