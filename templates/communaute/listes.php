<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Listes d'un profil /@pseudo/listes/ (F20 ; maquette docs/maquettes/@pseudo-listes.md) : bandeau compact et onglets du
 * profil (social/profil-entete, même haut que les autres pages de la famille du profil), phrase qui
 * résume, volet « Nouvelle liste » chez soi (ouvert sans liste ou après une erreur ; en fenêtre avec JavaScript,
 * avis-fenetre.js), cartes des listes. Volumes : une
 * liste, en vedette ; deux, deux cartes côte à côte ; trois et plus, la dernière modifiée en vedette (sur son image de
 * fond) puis une grille de cartes ; dès 6 listes, tri en vrais liens (récentes, plus avancées, par nom) ; au-delà de 12
 * cartes : « Tout afficher », vrai lien vers ?tout=1 (même nombre sur téléphone et sur grand écran).
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $profil @var bool $moi
 * @var string $relation moi, amis, envoyee, recue, aucun @var ?int $compatibilite
 * @var list<array<string, mixed>> $listes déjà triées @var string $tri @var array<int, int> $nombres
 * @var array<int, list<array<string, mixed>>> $apercus @var array<int, array{vus: int, total: int}> $progressions
 * @var array<int, int> $scores @var bool $tout @var array<string, mixed> $saisie valeurs, erreurs et message gardés
 */
use App\Communaute\ListesPersoController as L;
use App\Core\Csrf;
use App\Core\View;

$p = $profil['pseudo'];
$adresse = '/@' . $p . '/';
$n = count($listes);
$titres = array_sum(array_intersect_key($nombres, array_flip(array_column($listes, 'id'))));
$erreurs = is_array($saisie['erreurs'] ?? null) ? $saisie['erreurs'] : [];
$valeurs = is_array($saisie['valeurs'] ?? null) ? $saisie['valeurs'] : [];
$ouvert = $n === 0 || $saisie !== [];
$vedette = ($n >= 3 && $tri !== 'nom') || $n === 1;
// La vedette puis 12 cartes (6 rangées de 2).
$montrees = $tout ? $listes : array_slice($listes, 0, $vedette ? 13 : 12);
$sur = $tri === 'avancees' ? 'La plus avancée' : 'Modifiée en dernier';
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], [$adresse, $p], [$adresse . 'listes/', 'Listes']]]) ?>
<?= View::capture('social/profil-entete', ['profil' => $profil, 'relation' => $relation, 'compatibilite' => $compatibilite, 'titre' => $moi ? 'Mes listes' : 'Listes de ' . $p, 'courante' => 'listes', 'retour' => $adresse . 'listes/']) ?>
<div class="conteneur listes-perso">
<?php if ($n > 0): ?>
  <header class="listes-perso__tete">
    <p class="listes-perso__resume"><?= $n . ($n > 1 ? ' listes, ' : ' liste, ') . $titres . ($titres > 1 ? ' titres.' : ' titre.') ?></p>
  </header>
<?php endif ?>
<?php if ($n === 0 && $moi): ?>
  <section class="listes-perso__accueil" aria-labelledby="t-premiere">
    <span class="suivi-vide__icone" aria-hidden="true"><?php partial('icone', ['nom' => 'listes']) ?></span>
    <h2 id="t-premiere">Range tes titres à ta façon</h2>
    <p>Une envie, un thème, un marathon à faire : une liste rien qu'à toi, à partager avec tes amis ou avec tous les membres. Par exemple <em>Marathon Ghibli</em>, <em>À voir à deux</em> ou <em>Les films de Noël</em>.</p>
  </section>
<?php elseif ($n === 0): ?>
  <p class="listes-perso__vide"><?= e($p) ?> n'a pas encore de liste à montrer. Elles apparaîtront ici dès qu'une sera montrée sur son profil.</p>
<?php endif ?>
<?php if ($moi): ?>
<?php // Sans liste : le formulaire directement, sans volet (un seul appel à créer). ?>
  <<?= $n === 0 ? 'div class="liste-nouvelle" id="nouvelle"' : 'details class="liste-nouvelle" id="nouvelle" data-fenetre-titre="Nouvelle liste"' . ($ouvert ? ' open' : '') ?>>
<?php if ($n > 0): ?>
    <summary class="bouton-secondaire liste-nouvelle__ouvrir"><?= View::capture('communaute/icone', ['nom' => 'ajout']) ?>Nouvelle liste</summary>
<?php endif ?>
    <form class="formulaire liste-form" method="post" action="/suivi/listes/creer/">
<?= Csrf::field() ?>
<?php if (is_string($saisie['message'] ?? null)): ?>
<?php partial('messages', ['messages' => [['message' => $saisie['message'], 'type' => 'erreur']]]) ?>
<?php endif ?>
<?= View::capture('communaute/formulaire-liste', ['prefixe' => 'nouvelle', 'valeurs' => $valeurs, 'erreurs' => $erreurs]) ?>
      <p><button class="bouton" type="submit">Créer la liste</button></p>
    </form>
  </<?= $n === 0 ? 'div' : 'details' ?>>
<?php endif ?>
<?php if ($n > 0): ?>
<?php
$carte = static fn (array $l, bool $grande, bool $compacte = false): string => View::capture('communaute/carte-liste', ['liste' => $l, 'nombre' => $nombres[$l['id']] ?? 0, 'apercu' => $apercus[$l['id']] ?? [],
    'progression' => $progressions[$l['id']] ?? null, 'score' => $scores[$l['id']] ?? 0, 'moi' => $moi, 'grande' => $grande, 'compacte' => $compacte, 'sur' => $grande && $n > 1 ? $sur : '', 'titre' => $grande ? 'h2' : 'h3', 'prioritaire' => $grande]);
$grille = $vedette ? array_slice($montrees, 1) : $montrees;
// Beaucoup de listes : les quatre premières en cartes, les suivantes en cartes compactes (autre densité, autre rythme).
$cartes = count($grille) > 6 ? array_slice($grille, 0, 4) : $grille;
$compactes = count($grille) > 6 ? array_slice($grille, 4) : [];
?>
<?php if ($vedette): ?>
  <div class="listes-perso__une listes-perso__vedette" data-apparition>
<?= $carte($montrees[0], true) ?>
  </div>
<?php endif ?>
<?php if ($grille !== []): ?>
  <section class="listes-perso__section" aria-labelledby="t-autres-listes">
    <div class="listes-perso__section-tete">
      <h2 id="t-autres-listes"<?= $vedette || $n >= 6 ? '' : ' class="sr"' ?>><?= $vedette ? ($moi ? 'Tes autres listes' : 'Ses autres listes') : ($moi ? 'Tes listes' : 'Ses listes') ?></h2>
<?php if ($n >= 6): ?>
      <nav class="listes-perso__tris" aria-label="Classer les listes">
<?php foreach (L::TRIS as $cle => $libelle): ?>
        <a class="listes-perso__tri" href="<?= e($adresse . 'listes/' . ($cle !== 'recentes' ? '?tri=' . $cle : '')) ?>"<?= $cle === $tri ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a>
<?php endforeach ?>
      </nav>
<?php endif ?>
    </div>
    <ul class="listes-perso__grille">
<?php foreach ($cartes as $l): ?>
      <li data-apparition>
<?= $carte($l, false) ?>
      </li>
<?php endforeach ?>
    </ul>
<?php if ($compactes !== []): ?>
    <ul class="listes-perso__grille listes-perso__grille--compacte">
<?php foreach ($compactes as $l): ?>
      <li data-apparition>
<?= $carte($l, false, true) ?>
      </li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </section>
<?php endif ?>
<?php if (count($montrees) < $n): ?>
  <p class="listes-perso__tout"><a class="bouton-secondaire" href="<?= e($adresse . 'listes/?' . http_build_query(array_filter(['tri' => $tri !== 'recentes' ? $tri : null, 'tout' => '1']))) ?>">Tout afficher (<?= $n ?> listes)</a></p>
<?php endif ?>
<?php if ($moi): ?>
  <p class="listes-perso__tout"><a class="lien-fleche" href="/explorer/">Voir les listes des membres<?php partial('icone', ['nom' => 'chevron']) ?></a></p>
<?php endif ?>
<?php endif ?>
</div>
