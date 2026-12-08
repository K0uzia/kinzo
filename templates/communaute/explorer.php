<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Explorer /explorer/ (maquette docs/maquettes/explorer.md) : listes publiques des membres, classées par score ou par
 * date (deux onglets en vrais liens), 24 par page, « Listes suivantes » et « Listes précédentes » en vrais liens.
 * Page 1 : la première liste en vedette (sur son image de fond), les deux suivantes en grand (podium), le reste en grille
 * de cartes à deux colonnes (la dernière en largeur si leur nombre est impair) ; pages suivantes : la même grille. La place au classement en grand chiffre sur le podium (et sur la
 * vedette quand elle a un score positif), en sur-titre (« N° 4 ») dans la grille. Vide : état centré.
 * @var list<array<string, mixed>> $listes @var string $pseudo @var int $total @var string $tri @var int $page @var int $pages @var int $moi
 * @var array<int, list<array<string, mixed>>> $apercus @var array<int, array{vus: int, total: int}> $progressions
 */
use App\Communaute\CommunauteController as C;
use App\Core\View;
use App\Oeuvres\Format;

$n = count($listes);
// Place au classement (« Les mieux notées ») : page 1, la vedette et 24 autres ; ensuite 24 par page.
$decalage = $page <= 1 ? 0 : App\Communaute\ListesPerso::PAR_PAGE_EXPLORER + 1 + ($page - 2) * App\Communaute\ListesPerso::PAR_PAGE_EXPLORER;
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/explorer/', 'Explorer']]]) ?>
<div class="conteneur explorer">
  <header class="listes-perso__tete">
    <h1>Explorer</h1>
    <p class="listes-perso__resume">Les listes publiques des membres de Kinzo. Vote pour celles qui te plaisent, signale ce qui n'a rien à faire ici.</p>
    <p class="explorer__conditions"><a class="lien" href="/mentions/#publier">Conditions de publication</a></p>
  </header>
<?php if ($total === 0): ?>
  <section class="favoris__vide" aria-labelledby="t-vide">
    <h2 id="t-vide">Aucune liste publique pour l'instant</h2>
    <p>Rends une de tes listes publique pour ouvrir le bal : elle arrivera ici.</p>
    <p class="favoris__vide-actions"><a class="bouton" href="/@<?= e(rawurlencode($pseudo)) ?>/listes/">Mes listes</a></p>
  </section>
<?php else: ?>
  <nav class="liste-genre__filtres explorer__tris" aria-label="Classer les listes">
    <ul>
<?php foreach (C::TRIS as $cle => $libelle): ?>
      <li><a href="<?= e(C::adresse($cle)) ?>"<?= $cle === $tri ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
    </ul>
  </nav>
  <p class="explorer__synthese"><?= $total ?> <?= $total > 1 ? 'listes publiques' : 'liste publique' ?><?= $pages > 1 ? ', page ' . $page . ' sur ' . $pages : '' ?>.</p>
<?php
$carte = static function (array $l, int $i, string $forme) use ($apercus, $progressions, $tri, $moi, $decalage): string {
    $place = $decalage + $i + 1;
    $grand = $tri === 'mieux' && ($forme === 'podium' || ($forme === 'vedette' && (int) $l['score'] > 0));
    $sur = match (true) {
        $forme === 'vedette' => $tri === 'recentes' ? 'La plus récente' : 'En tête du classement',
        $tri === 'recentes' => 'Publiée le ' . Format::date(substr((string) $l['cree_le'], 0, 10)),
        $grand => '',
        default => 'N° ' . $place,
    };
    return View::capture('communaute/carte-liste', ['liste' => $l, 'nombre' => (int) $l['nb'], 'apercu' => $apercus[$l['id']] ?? [], 'progression' => $progressions[$l['id']] ?? null,
        'sur' => $sur, 'score' => (int) $l['score'], 'auteur' => true, 'moi' => $l['membre_id'] === $moi, 'gestion' => false,
        'grande' => $forme === 'vedette', 'podium' => $forme === 'podium', 'compacte' => $forme === 'compacte', 'legere' => $forme === 'grille', 'surDiscret' => $tri === 'recentes' && $forme !== 'vedette',
        'titre' => $forme === 'vedette' ? 'h2' : 'h3', 'prioritaire' => $forme === 'vedette',
        'rang' => $grand ? $place : null]);
};
// Page 1 : vedette, puis deux listes en grand quand il en reste au moins quatre (jamais une carte seule sur sa rangée).
$vedette = $page === 1 ? array_slice($listes, 0, 1) : [];
$podium = $page === 1 && $n >= 4 ? array_slice($listes, 1, 2, true) : [];
$reste = array_slice($listes, count($vedette) + count($podium), null, true);
?>
<?php if ($vedette !== []): ?>
  <div class="listes-perso__une listes-perso__vedette" data-apparition>
<?= $carte($vedette[0], 0, 'vedette') ?>
  </div>
<?php endif ?>
<?php if ($podium !== []): ?>
  <section class="listes-perso__section" aria-labelledby="t-podium">
    <h2 id="t-podium"><?= $tri === 'recentes' ? 'Arrivées juste avant' : 'Juste derrière' ?></h2>
    <ul class="listes-perso__grille listes-perso__grille--podium">
<?php foreach ($podium as $i => $l): ?>
      <li data-apparition>
<?= $carte($l, $i, 'podium') ?>
      </li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<?php if ($reste !== []): ?>
  <section class="listes-perso__section" aria-labelledby="t-reste">
    <h2 id="t-reste"><?= $tri === 'recentes' ? 'Les précédentes' : 'La suite du classement' ?><?php if ($tri === 'mieux'): ?><span class="explorer__places"><?= $decalage + count($vedette) + count($podium) + 1 ?> à <?= $decalage + $n ?></span><?php endif ?></h2>
<?php // Même carte pour toute la suite, à toute page (la taille suit le rang) ; nombre impair : la dernière passe en largeur, en ligne (aucune rangée à moitié vide). ?>
    <ul class="listes-perso__grille listes-perso__grille--suite<?= count($reste) === 1 ? ' listes-perso__grille--n1' : '' ?>">
<?php foreach ($reste as $i => $l): ?>
      <li data-apparition>
<?= $carte($l, $i, 'grille') ?>
      </li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<?php if ($pages > 1): ?>
  <nav class="explorer__pages" aria-label="Pages d'Explorer">
<?php if ($page > 1): ?>
    <a class="bouton-secondaire" href="<?= e(C::adresse($tri, $page - 1)) ?>" rel="prev">Listes précédentes</a>
<?php endif ?>
    <ul class="explorer__numeros">
<?php for ($k = 1; $k <= $pages; $k++): ?>
      <li><a href="<?= e(C::adresse($tri, $k)) ?>"<?= $k === $page ? ' aria-current="page"' : '' ?>><span class="sr">Page </span><?= $k ?></a></li>
<?php endfor ?>
    </ul>
<?php if ($page < $pages): ?>
    <a class="bouton-secondaire" href="<?= e(C::adresse($tri, $page + 1)) ?>" rel="next">Listes suivantes</a>
<?php endif ?>
  </nav>
<?php endif ?>
<?php endif ?>
</div>
