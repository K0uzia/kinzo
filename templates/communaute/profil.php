<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Blocs du profil /@pseudo/ (V3) : ses listes montrées sur le profil (quatre au plus, lien vers toutes) et, chez un autre,
 * ses favoris (six affiches, listes et défis en liens, lien vers l'onglet Favoris), ce que le lecteur peut en voir ;
 * masqués sans contenu, sauf chez soi (une
 * phrase et le lien qui crée la première liste).
 * @var array{id: int, pseudo: string} $profil @var bool $moi @var list<array<string, mixed>> $listes @var int $nombreListes
 * @var array<int, int> $nombres @var array<int, list<array<string, mixed>>> $apercus @var array<int, array{vus: int, total: int}> $progressions
 * @var array<string, list<array<string, mixed>>> $favoris
 */
use App\Core\View;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$p = $profil['pseudo'];
$oeuvres = [...($favoris['film'] ?? []), ...($favoris['serie'] ?? []), ...($favoris['anime'] ?? [])];
$listesFavorites = $favoris['liste'] ?? [];
$defisFavoris = $favoris['defi'] ?? [];
$nombreFavoris = array_sum(array_map('count', $favoris));
?>
<?php if ($listes !== [] || $moi): ?>
<section class="conteneur profil-section" aria-labelledby="t-listes-perso">
  <div class="titre-ligne" data-apparition>
    <h2 id="t-listes-perso"><?= $moi ? 'Tes listes' : 'Ses listes' ?></h2>
<?php if ($listes !== []): ?>
    <a class="lien-fleche" href="/@<?= e(rawurlencode($p)) ?>/listes/"><?= $nombreListes > count($listes) ? 'Toutes (' . $nombreListes . ')' : ($moi ? 'Gérer mes listes' : 'Voir ses listes') ?><?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php endif ?>
  </div>
<?php if ($listes === []): ?>
  <p class="profil-communaute__vide">Range tes titres dans tes propres listes : un thème, une envie, un marathon. <a class="lien" href="/@<?= e(rawurlencode($p)) ?>/listes/#nouvelle">Créer ma première liste</a></p>
<?php else: ?>
  <ul class="listes-perso__grille listes-perso__grille--n<?= min(3, count($listes)) ?>">
<?php foreach ($listes as $l): ?>
    <li data-apparition>
<?= View::capture('communaute/carte-liste', ['liste' => $l, 'nombre' => $nombres[$l['id']] ?? 0, 'apercu' => $apercus[$l['id']] ?? [],
    'progression' => $progressions[$l['id']] ?? null, 'moi' => $moi, 'grande' => count($listes) === 1]) ?>
    </li>
<?php endforeach ?>
  </ul>
<?php endif ?>
</section>
<?php endif ?>
<?php // Favoris : un onglet du profil (/@pseudo/favoris/) ; chez soi la vue d'ensemble ne les répète pas, chez un autre une rangée de six et le lien vers l'onglet. ?>
<?php if ($nombreFavoris > 0 && !$moi): ?>
<section class="conteneur profil-section" aria-labelledby="t-favoris">
  <div class="titre-ligne" data-apparition>
    <h2 id="t-favoris">Ses favoris</h2>
    <a class="lien-fleche" href="/@<?= e(rawurlencode($p)) ?>/favoris/">Tous ses favoris (<?= $nombreFavoris ?>)<?php partial('icone', ['nom' => 'chevron']) ?></a>
  </div>
<?php if ($oeuvres !== []): ?>
  <ul class="profil-rail profil-rail--n<?= min(6, count($oeuvres)) ?>">
<?php foreach (array_slice($oeuvres, 0, 6) as $o):
    $image = Affiches::attributs('oeuvre', (int) $o['oeuvre_id'], Affiches::AFFICHE, $o['affiche'], '(min-width: 48rem) 11rem, 9rem');
?>
    <li data-apparition>
      <a class="carte-affiche profil-titre" href="<?= e((string) $o['adresse']) ?>">
        <span class="affiche affiche--<?= e((string) $o['type']) ?> profil-titre__affiche">
<?php if ($image !== null): ?>
          <img <?= $image ?> alt="" width="342" height="513" loading="lazy" decoding="async">
<?php else: ?>
          <span class="affiche__titre" aria-hidden="true"><?= e((string) $o['nom']) ?></span>
<?php endif ?>
          <span class="pastille<?= $o['type'] !== 'film' ? ' pastille--' . e((string) $o['type']) : '' ?>"><?= e(Format::type((string) $o['type'])) ?></span>
        </span>
        <span class="profil-titre__texte">
          <span class="carte-affiche__nom"<?= ($lg = Catalogue::langueTitre($o['nom'], $o['langue'] ?? null)) !== null ? ' lang="' . e($lg) . '"' : '' ?>><?= e((string) $o['nom']) ?></span>
<?php if ($o['annee'] !== null): ?>
          <span class="profil-titre__date"><?= (int) $o['annee'] ?></span>
<?php endif ?>
        </span>
      </a>
    </li>
<?php endforeach ?>
  </ul>
<?php endif ?>
<?php // Listes et défis en favori : une ligne chacun, six au plus ; chaque entrée d'un bloc (virgule collée, « d' » devant une voyelle). ?>
<?php foreach (['Listes en favori' => $listesFavorites, 'Défis en favori' => $defisFavoris] as $libelle => $objets): if ($objets === []) { continue; } $montres = array_slice($objets, 0, 6); ?>
  <p class="profil-communaute__listes"><span class="p10-sous"><?= e($libelle) ?> :</span>
<?php foreach ($montres as $i => $o): $auteur = (string) ($o['auteur_pseudo'] ?? ''); ?>
    <span><a class="lien" href="<?= e((string) $o['adresse']) ?>"><?= e((string) $o['nom']) ?></a><span class="p10-sous"> <?= preg_match('/^[aeiouy]/i', $auteur) === 1 ? 'd\'' : 'de ' ?><?= e($auteur) ?></span><?= $i < count($montres) - 1 ? ',' : '' ?></span>
<?php endforeach ?>
  </p>
<?php endforeach ?>
</section>
<?php endif ?>
