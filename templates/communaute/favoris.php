<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Favoris d'un profil /@pseudo/favoris/ (maquettes docs/maquettes/favoris.md, refonte-parcours/@pseudo-sous-pages.md ;
 * « Mes favoris » chez soi, ancienne adresse /favoris/ en 301) : tête compacte et onglets du profil (social/profil-entete),
 * phrase qui résume, puis une seule grille de titres (films,
 * séries et anime mêlés, du plus récent au plus ancien, type et année sous l'affiche, affiches à la taille du profil),
 * filtrée par des liens (Tous, Films, Séries, Anime, Listes : ?type=, vrais liens, page courante marquée ; un film
 * d'animation japonaise est sous Anime, « Film · Anime » sous son affiche), et les listes en
 * favori en cartes de listes. Le dernier titre mis en favori en grand, sur son image de fond (« Dernier coup de cœur ») ;
 * un ou deux titres après lui : affiches agrandies et centrées. Au-delà de 24 titres : « Tout afficher »
 * (?tout=1). Vide : état centré.
 * @var list<array<string, mixed>> $oeuvres titres du filtre @var array<string, int> $comptes groupe => nombre
 * @var list<array<string, mixed>> $listes listes en favori @var string $type filtre (tous, film, serie, anime)
 * @var string $pseudo @var array<int, int> $nombres @var array<int, list<array<string, mixed>>> $apercus
 * @var array<int, array{vus: int, total: int}> $progressions @var bool $tout
 * Défis en favori (?type=defi) : cartes de templates/defis/carte.php, ta progression si tu y participes.
 * @var list<array<string, mixed>> $defis @var array<int, array<string, mixed>> $resumes @var array<int, list<array<string, mixed>>> $apercusDefis @var int $moi
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $profil @var string $relation moi, amis, envoyee, recue, aucun
 * @var ?int $compatibilite ; $pseudo : le lecteur
 */
use App\Communaute\Favoris;
use App\Core\View;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$total = array_sum($comptes);
$noms = ['film' => ['film', 'films'], 'serie' => ['série', 'séries'], 'anime' => ['anime', 'anime'], 'liste' => ['liste', 'listes'], 'defi' => ['défi', 'défis']];
$parties = [];
foreach ($comptes as $g => $n) {
    $parties[] = $n . ' ' . $noms[$g][$n > 1 ? 1 : 0];
}
$titresTotal = array_sum(array_intersect_key($comptes, array_flip(['film', 'serie', 'anime'])));
$filtres = ['tous' => ['Tous', $total]];
foreach (['film', 'serie', 'anime', 'liste', 'defi'] as $g) {
    if (($comptes[$g] ?? 0) > 0) {
        $filtres[$g] = [Favoris::GROUPES[$g], $comptes[$g]];
    }
}
// Le titre mis en favori en dernier en grand (« Dernier coup de cœur », sur son image de fond), les autres en grille.
$une = $oeuvres[0] ?? null;
$grille = $une !== null ? array_slice($oeuvres, 1) : $oeuvres;
$montres = $tout ? $grille : array_slice($grille, 0, 24);
$peu = count($montres) <= 2;
$sizes = $peu ? '14rem' : Affiches::sizesRemplissage(10.5, 1.5);
$coeur = View::capture('communaute/icone', ['nom' => 'coeur', 'plein' => true]);
$chezMoi = $relation === 'moi';
$profilAdresse = '/@' . rawurlencode((string) $profil['pseudo']) . '/';
$adresse = static fn (string $t, bool $tout = false): string => $profilAdresse . 'favoris/' . (($q = http_build_query(array_filter(['type' => $t !== 'tous' ? $t : null, 'tout' => $tout ? '1' : null]))) !== '' ? '?' . $q : '');
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], [$profilAdresse, (string) $profil['pseudo']], [$profilAdresse . 'favoris/', 'Favoris']]]) ?>
<?= View::capture('social/profil-entete', ['profil' => $profil, 'relation' => $relation, 'compatibilite' => $compatibilite, 'titre' => $chezMoi ? 'Mes favoris' : 'Favoris de ' . $profil['pseudo'], 'courante' => 'favoris', 'retour' => $profilAdresse . 'favoris/']) ?>
<div class="conteneur favoris">
<?php if ($total > 0): ?>
  <p class="listes-perso__resume favoris__resume"><?= $total ?> <?= $total > 1 ? 'favoris' : 'favori' ?> : <?= e(implode(', ', $parties)) ?>.<?php if ($chezMoi): ?> <?= $total > 1 ? 'Ils se' : 'Il se' ?> montre<?= $total > 1 ? 'nt' : '' ?> sur <a class="lien" href="<?= e($profilAdresse) ?>">ton profil</a>, à qui peut le voir.<?php endif ?></p>
<?php endif ?>
<?php if ($total === 0 && !$chezMoi): ?>
  <section class="suivi-vide" aria-labelledby="t-vide">
    <span class="suivi-vide__icone" aria-hidden="true"><?= $coeur ?></span>
    <h2 id="t-vide"><?= e((string) $profil['pseudo']) ?> n'a encore rien mis de côté</h2>
    <p class="suivi-vide__texte">Ses films, séries, anime, listes et défis en favori apparaîtront ici.</p>
  </section>
<?php elseif ($total === 0): ?>
  <section class="suivi-vide" aria-labelledby="t-vide">
    <span class="suivi-vide__icone" aria-hidden="true"><?= $coeur ?></span>
    <h2 id="t-vide">Rien de côté pour l'instant</h2>
    <p class="suivi-vide__texte">Touche le cœur d'une fiche ou d'une liste pour la garder ici.</p>
    <p class="actions"><a class="bouton" href="/recherche/"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher un titre</a><a class="lien-fleche" href="/explorer/">Voir les listes des membres<?php partial('icone', ['nom' => 'chevron']) ?></a></p>
  </section>
<?php else: ?>
<?php if (count($filtres) > 2): ?>
    <nav class="favoris__filtres" aria-label="Filtrer les favoris">
      <ul class="segment">
<?php foreach ($filtres as $cle => [$libelle, $n]): ?>
        <li><a href="<?= e($adresse($cle)) ?>"<?= $cle === $type ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="segment__nombre"><?= $n ?></span></a></li>
<?php endforeach ?>
      </ul>
    </nav>
<?php endif ?>
<?php if ($une !== null):
    $t = (string) $une['type'];
    $fond = ($une['fond'] ?? null) !== null ? Affiches::attributs('oeuvre', (int) $une['oeuvre_id'], Affiches::FOND, (string) $une['fond'], '(min-width: 75rem) 64rem, (min-width: 48rem) 80vw, 100vw') : null;
    $affiche = Affiches::attributs('oeuvre', (int) $une['oeuvre_id'], Affiches::AFFICHE, $une['affiche'], '(min-width: 48rem) 12rem, 8rem');
    $langue = Catalogue::langueTitre($une['nom'], $une['langue'] ?? null);
?>
  <section class="favoris-une" aria-labelledby="t-favoris-une" data-apparition>
    <a class="favoris-une__lien<?= $fond !== null ? ' favoris-une__lien--fond' : '' ?>" href="<?= e((string) $une['adresse']) ?>">
<?php if ($fond !== null): ?>
      <span class="favoris-une__fond" aria-hidden="true"><img <?= $fond ?> alt="" width="1280" height="720" decoding="async" fetchpriority="high"></span>
<?php endif ?>
      <span class="affiche affiche--<?= e($t) ?> favoris-une__affiche" aria-hidden="true">
<?php if ($affiche !== null): ?>
        <img <?= $affiche ?> alt="" width="342" height="513" decoding="async">
<?php else: ?>
        <span class="affiche__titre"><?= e((string) $une['nom']) ?></span>
<?php endif ?>
      </span>
      <span class="favoris-une__texte">
        <span class="listes-vedette__sur favoris-une__sur"><?= $coeur ?>Dernier coup de cœur</span>
        <h2 class="favoris-une__nom" id="t-favoris-une"<?= $langue !== null ? ' lang="' . e($langue) . '"' : '' ?>><?= e((string) $une['nom']) ?></h2>
        <span class="favoris-une__meta"><?= e(Format::types($t, (bool) ($une['filmAnime'] ?? false))) ?><?= $une['annee'] !== null ? ' · ' . (int) $une['annee'] : '' ?></span>
        <span class="bouton-secondaire favoris-une__ouvrir" aria-hidden="true">Voir la fiche</span>
      </span>
    </a>
  </section>
<?php if ($chezMoi && $grille === [] && $listes === [] && $defis === []): ?>
  <p class="favoris__suite">Touche le cœur d'autres fiches pour les garder ici. <a class="lien-fleche" href="/recherche/">Chercher un titre<?php partial('icone', ['nom' => 'chevron']) ?></a></p>
<?php endif ?>
<?php endif ?>
<?php if ($grille !== []): ?>
  <section class="favoris__groupe" id="favoris-titres" aria-labelledby="t-favoris-titres">
    <h2 id="t-favoris-titres"<?= ($listes === [] || $type !== 'tous') && $une === null ? ' class="sr"' : '' ?>><?= $une !== null ? ($chezMoi ? 'Tes autres favoris' : 'Ses autres favoris') : 'Titres en favori' ?></h2>
    <ul class="favoris__affiches<?= $peu ? ' favoris__affiches--peu' : '' ?>">
<?php foreach ($montres as $o):
    $image = Affiches::attributs('oeuvre', (int) $o['oeuvre_id'], ['a185', 'a342', 'a500'], $o['affiche'], $sizes);
    $langue = Catalogue::langueTitre($o['nom'], $o['langue'] ?? null);
    $t = (string) $o['type'];
?>
      <li data-apparition>
        <a class="carte-affiche profil-titre favoris__carte" href="<?= e((string) $o['adresse']) ?>">
          <span class="affiche affiche--<?= e($t) ?> profil-titre__affiche">
<?php if ($image !== null): ?>
            <?= Affiches::differee('<img ' . $image . ' alt="" width="342" height="513" decoding="async">') ?>
<?php else: ?>
            <span class="affiche__titre" aria-hidden="true"><?= e((string) $o['nom']) ?></span>
<?php endif ?>
          </span>
          <span class="profil-titre__texte">
            <span class="carte-affiche__nom"<?= $langue !== null ? ' lang="' . e($langue) . '"' : '' ?>><?= e((string) $o['nom']) ?></span>
            <span class="profil-titre__date"><?= e(Format::types($t, (bool) ($o['filmAnime'] ?? false))) ?><?= $o['annee'] !== null ? ' · ' . (int) $o['annee'] : '' ?></span>
          </span>
        </a>
      </li>
<?php endforeach ?>
    </ul>
<?php if (count($montres) < count($grille)): ?>
    <p class="listes-perso__tout"><a class="bouton-secondaire" href="<?= e($adresse($type, true)) ?>#favoris-titres">Tout afficher (<?= count($oeuvres) ?> titres)</a></p>
<?php endif ?>
  </section>
<?php endif ?>
<?php if ($listes !== [] && in_array($type, ['tous', 'liste'], true)): ?>
  <section class="favoris__groupe" id="favoris-listes" aria-labelledby="t-favoris-listes">
    <h2 id="t-favoris-listes">Listes en favori</h2>
    <ul class="listes-perso__grille listes-perso__grille--n<?= min(3, count($listes)) ?>">
<?php foreach ($listes as $o): $l = $o['liste']; ?>
      <li<?= count($listes) === 1 ? ' class="listes-perso__vedette"' : '' ?> data-apparition>
<?= View::capture('communaute/carte-liste', ['liste' => $l, 'nombre' => $nombres[$l['id']] ?? 0, 'apercu' => $apercus[$l['id']] ?? [], 'progression' => $progressions[$l['id']] ?? null,
    'auteur' => true, 'moi' => $l['pseudo'] === $pseudo, 'gestion' => false, 'grande' => count($listes) === 1, 'sur' => count($listes) === 1 ? 'Liste en favori' : '']) ?>
      </li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<?php if ($defis !== [] && in_array($type, ['tous', 'defi'], true)): ?>
  <section class="favoris__groupe" id="favoris-defis" aria-labelledby="t-favoris-defis">
    <h2 id="t-favoris-defis">Défis en favori</h2>
    <ul class="defis-grille<?= in_array(count($defis), [2, 4], true) ? ' defis-grille--deux' : '' ?>">
<?php foreach ($defis as $i => $d): ?>
      <li data-apparition><?= View::capture('defis/carte', ['defi' => $d, 'resume' => $resumes[$i] ?? null, 'lecteur' => $moi, 'apercu' => $apercusDefis[$i] ?? []]) ?></li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<?php endif ?>
</div>
