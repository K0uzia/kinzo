<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Listes des membres /explorer/ (ancien nom « Explorer » ; maquettes docs/maquettes/explorer.md et
 * refonte-parcours/decouvrir.md, onglet de Découvrir) : listes publiques des membres, classées par score ou par
 * date (deux onglets en vrais liens), 24 par page, « Listes suivantes » et « Listes précédentes » en vrais liens.
 * Page 1 : la première liste en vedette (sur son image de fond), les deux suivantes en grand (podium), sept listes en
 * rangée d'affiches (places 4 à 10) ; puis, à toute page, la suite en rangées serrées sur colonnes.
 * La place au classement en chiffre, de plus en plus petit (vedette avec un score positif, podium, rangée, suite).
 * Vide : état centré.
 * Page 1, après le classement des listes (avant les numéros de page) : « Défis publics » (Defis::publics, les mieux votés d'abord), cartes de templates/defis/carte.php.
 * @var list<array<string, mixed>> $defis @var array<int, int> $participants @var array<int, list<array<string, mixed>>> $apercusDefis
 * @var list<array<string, mixed>> $listes @var string $pseudo @var int $total @var string $tri @var int $page @var int $pages @var int $moi
 * @var array<int, list<array<string, mixed>>> $apercus @var array<int, array{vus: int, total: int}> $progressions
 */
use App\Communaute\CommunauteController as C;
use App\Core\View;
use App\Oeuvres\Format;

$n = count($listes);
// Place au classement (« Les mieux notées ») : page 1, la vedette et 24 autres ; ensuite 24 par page.
$decalage = $page <= 1 ? 0 : App\Communaute\ListesPerso::PAR_PAGE_EXPLORER + 1 + ($page - 2) * App\Communaute\ListesPerso::PAR_PAGE_EXPLORER;
// Défis publics (page 1) : après tout le classement des listes (qui reste d'un seul tenant), avant les numéros de page ;
// lien d'accès depuis le décompte du haut.
$sectionDefis = static function () use ($defis, $participants, $apercusDefis, $moi): void {
    if ($defis === []) {
        return;
    }
?>
  <section class="listes-perso__section explorer__defis" id="defis-publics" aria-labelledby="t-defis">
    <div class="listes-perso__section-tete">
      <h2 id="t-defis">Défis publics</h2>
      <a class="lien-fleche" href="/defis/">Tous les défis<?php partial('icone', ['nom' => 'chevron']) ?></a>
    </div>
    <p class="p10-sous defis__synthese"><?= count($defis) ?> <?= count($defis) > 1 ? 'défis des membres, en cours ou à venir, les mieux votés d\'abord. Rejoins-en un depuis sa page.' : 'défi d\'un membre, en cours ou à venir. Rejoins-le depuis sa page.' ?></p>
    <ul class="defis-grille<?= in_array(count($defis), [2, 4], true) ? ' defis-grille--deux' : '' ?>">
<?php foreach ($defis as $i => $d): ?>
      <li data-apparition><?= View::capture('defis/carte', ['defi' => $d, 'score' => (int) $d['score'], 'participants' => $participants[$d['id']] ?? 0, 'lecteur' => $moi, 'apercu' => $apercusDefis[$i] ?? []]) ?></li>
<?php endforeach ?>
    </ul>
  </section>
<?php
};
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/explorer/', App\Navigation\Navigation::LISTES_MEMBRES]]]) ?>
<?php partial('sous-nav', ['espace' => 'decouvrir', 'courante' => '/explorer/']) ?>
<div class="conteneur explorer">
  <header class="page-tete">
    <h1><?= e(App\Navigation\Navigation::LISTES_MEMBRES) ?></h1>
    <p class="page-tete__intro">Les listes<?= $defis !== [] ? ' et les défis publics' : ' publiques' ?> des membres de Kinzo. Vote pour <?= $defis !== [] ? 'ce qui te plaît' : 'celles qui te plaisent' ?>, signale ce qui n'a rien à faire ici.</p>
    <p class="explorer__conditions"><a class="lien" href="/mentions/#publier">Conditions de publication</a></p>
  </header>
<?php if ($total === 0): ?>
  <section class="suivi-vide" aria-labelledby="t-vide">
    <span class="suivi-vide__icone" aria-hidden="true"><?php partial('icone', ['nom' => 'listes']) ?></span>
    <h2 id="t-vide">Aucune liste publique pour l'instant</h2>
    <p class="suivi-vide__texte">Rends une de tes listes publique pour ouvrir le bal : elle arrivera ici.</p>
    <p class="actions"><a class="bouton" href="/@<?= e(rawurlencode($pseudo)) ?>/listes/">Mes listes</a></p>
  </section>
<?php $sectionDefis() ?>
<?php else: ?>
  <nav class="explorer__tris" aria-label="Classer les listes">
    <ul class="segment">
<?php foreach (C::TRIS as $cle => $libelle): ?>
      <li><a href="<?= e(C::adresse($cle)) ?>"<?= $cle === $tri ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a></li>
<?php endforeach ?>
    </ul>
  </nav>
  <p class="explorer__synthese"><?= $total ?> <?= $total > 1 ? 'listes publiques' : 'liste publique' ?><?= $pages > 1 ? ', page ' . $page . ' sur ' . $pages : '' ?>.<?php if ($defis !== []): ?> <a class="lien" href="#defis-publics"><?= count($defis) ?> <?= count($defis) > 1 ? 'défis publics' : 'défi public' ?> après <?= $tri === 'recentes' ? 'les listes' : 'le classement' ?></a><?php endif ?></p>
<?php
$carte = static function (array $l, int $i, string $forme) use ($apercus, $progressions, $tri, $moi, $decalage): string {
    $place = $decalage + $i + 1;
    // La place en chiffre au classement, partout sauf sur une vedette sans vote (un classement à 0 vote ne classe rien).
    $chiffre = $tri === 'mieux' && ($forme !== 'vedette' || (int) $l['score'] > 0);
    $sur = match (true) {
        $forme === 'vedette' => $tri === 'recentes' ? 'La plus récente' : 'En tête du classement',
        $tri === 'recentes' => 'Publiée le ' . Format::date(substr((string) $l['cree_le'], 0, 10)),
        default => '',
    };
    return View::capture('communaute/carte-liste', ['liste' => $l, 'nombre' => (int) $l['nb'], 'apercu' => $apercus[$l['id']] ?? [], 'progression' => $progressions[$l['id']] ?? null,
        'sur' => $sur, 'score' => (int) $l['score'], 'auteur' => true, 'moi' => $l['membre_id'] === $moi, 'gestion' => false,
        'grande' => $forme === 'vedette', 'podium' => $forme === 'podium', 'top' => $forme === 'top', 'dense' => $forme === 'dense', 'jauge' => true, 'surDiscret' => $tri === 'recentes' && $forme !== 'vedette',
        'titre' => $forme === 'vedette' ? 'h2' : 'h3', 'prioritaire' => $forme === 'vedette',
        'rang' => $chiffre ? $place : null]);
};
// Page 1 : vedette, puis deux listes en grand quand il en reste au moins quatre (jamais une carte seule sur sa rangée).
// Ensuite : une rangée de sept affiches (places 4 à 10, page 1), puis la suite en rangées serrées.
$vedette = $page === 1 ? array_slice($listes, 0, 1) : [];
$podium = $page === 1 && $n >= 4 ? array_slice($listes, 1, 2, true) : [];
$reste = array_slice($listes, count($vedette) + count($podium), null, true);
// Pages suivantes : les rangées serrées seules (la taille des chiffres suit le rang d'une page à l'autre).
$top = $page === 1 ? array_slice($reste, 0, 7, true) : [];
$suite = array_slice($reste, count($top), null, true);
$premiere = $decalage + count($vedette) + count($podium) + 1;
$places = static fn (int $de, int $a): string => $tri === 'mieux' ? '<span class="explorer__places">' . ($de === $a ? 'place ' . $de : $de . ' à ' . $a) . '</span>' : '';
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
<?php if ($top !== []): ?>
  <section class="listes-perso__section explorer__top" aria-labelledby="t-top">
    <h2 id="t-top"><?= $tri === 'recentes' ? 'Les précédentes' : ($podium !== [] && $page === 1 ? 'Le reste du top 10' : 'La suite du classement') ?><?= $places($premiere, $premiere + count($top) - 1) ?></h2>
<?php // Une rangée de grandes affiches, la place en chiffre à côté ; colonne étroite : une rangée par liste. ?>
    <ol class="explorer__rangee explorer__rangee--n<?= count($top) ?>" start="<?= $premiere ?>">
<?php foreach ($top as $i => $l): ?>
      <li data-apparition>
<?= $carte($l, $i, 'top') ?>
      </li>
<?php endforeach ?>
    </ol>
  </section>
<?php endif ?>
<?php if ($suite !== []): ?>
  <section class="listes-perso__section explorer__suite" aria-labelledby="t-suite">
    <h2 id="t-suite"><?= $tri === 'recentes' ? 'Plus anciennes' : 'La suite du classement' ?><?= $places($premiere + count($top), $decalage + $n) ?></h2>
<?php // Rangées serrées en colonnes de journal (lues de haut en bas, aucune rangée à moitié vide). ?>
    <ol class="explorer__colonnes<?= count($suite) < 9 ? ' explorer__colonnes--peu' : '' ?>" data-apparition start="<?= $premiere + count($top) ?>">
<?php foreach ($suite as $i => $l): ?>
      <li>
<?= $carte($l, $i, 'dense') ?>
      </li>
<?php endforeach ?>
    </ol>
  </section>
<?php endif ?>
<?php $sectionDefis() ?>
<?php if ($pages > 1): ?>
  <nav class="explorer__pages" aria-label="Pages des listes des membres">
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
