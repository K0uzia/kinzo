<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Défis /defis/ (F24, F18 ; maquette docs/maquettes/defis.md) : défi du mois en vedette (badges à gagner, « Rejoindre »
 * ou progression), mes défis, calendrier de Kinzo (12 mois), défis publics des membres classés par votes, lancer un défi
 * (volet, en fenêtre avec JavaScript comme le lien du haut : avis-fenetre.js ; dans la page sans lui), mes badges.
 * Zones (zones.js) : la vedette, mes défis, mes badges et le calendrier (« Rejoint ») se relisent
 * après « Rejoindre » sans rechargement.
 * @var ?array<string, mixed> $moisCourant @var list<array<string, mixed>> $rejoints @var array<string, array<string, mixed>> $suivis
 * @var list<array<string, mixed>> $calendrier @var list<array<string, mixed>> $publics @var array<int, int> $participants
 * @var int $moi @var string $pseudo @var array<string, mixed> $saisie @var list<array<string, mixed>> $listes
 * @var ?array{message: string, type: string} $message @var list<array<string, mixed>> $badges
 * @var bool $lancer volet « Lancer un défi » ouvert (?lancer=1) @var list<string> $kinzoRejoints adresses des défis de Kinzo rejoints
 * @var array<string, list<array<string, mixed>>> $apercus affiches de chaque défi (DefisController::cle)
 */
use App\Core\Csrf;
use App\Core\View;
use App\Defis\Defis;
use App\Defis\DefisController;
use App\Listes\Listes;

$erreurs = is_array($saisie['erreurs'] ?? null) ? $saisie['erreurs'] : [];
$valeurs = is_array($saisie['valeurs'] ?? null) ? $saisie['valeurs'] : [];
$ouvrirLancer = $saisie !== [] || $lancer;
$autres = array_values(array_filter($rejoints, static fn (array $d): bool => $moisCourant === null || DefisController::cle($d) !== DefisController::cle($moisCourant)));
$retour = '/defis/';
$nombre = static fn (array $d, int $n): string => Defis::objectifTexte($d, $n);
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ['/defis/', 'Défis']]]) ?>
<?php partial('sous-nav', ['espace' => 'decouvrir', 'courante' => '/defis/']) ?>
<div class="conteneur defis">
  <header class="listes__tete">
    <h1>Défis</h1>
    <p class="listes__intro">Un thème, une période, tes amis. Coche ce que tu regardes, décroche des badges.</p>
    <p class="defis__lancer-haut"><a class="bouton-secondaire" href="/defis/?lancer=1#lancer" data-fenetre-volet="lancer"><?= View::capture('communaute/icone', ['nom' => 'ajout']) ?>Lancer un défi</a></p>
  </header>
<?php if ($moisCourant !== null):
    $s = $suivis[DefisController::cle($moisCourant)];
    $p = $s['progression'];
?>
  <section class="defis__bloc" aria-labelledby="t-mois" data-zone="defi-mois">
    <h2 class="sr" id="t-mois">Le défi du mois</h2>
    <article class="defi-vedette">
<?php // sizes : case de la mosaïque mesurée (defis.css, 4 colonnes sur téléphone, 2 dans la colonne 6fr ailleurs), par largeur du conteneur. ?>
<?= View::capture('defis/mosaique', ['apercu' => $apercus[DefisController::cle($moisCourant)] ?? [], 'type' => $moisCourant['type'], 'classe' => 'defi-vedette__mosaique', 'sizes' => '(min-width: 116.28rem) 21rem, (min-width: 69.77rem) calc(18.9vw - 1.7rem), (min-width: 62rem) 11.5rem, (min-width: 48rem) calc(22vw - 2rem), calc((100vw - 6.5rem) / 4)']) ?>
      <div class="defi-vedette__texte">
        <p class="defi-vedette__sur">Le défi du mois · <?= e(Defis::mois($moisCourant)) ?></p>
        <h3 class="defi-vedette__nom"><a href="<?= e((string) $moisCourant['adresse']) ?>"><?= e((string) $moisCourant['nom']) ?></a></h3>
        <p class="defi-vedette__phrase"><?= e((string) $moisCourant['description']) ?></p>
        <p class="defi-vedette__meta"><span>Objectif : <?= e(Defis::objectifTexte($moisCourant)) ?></span><span><?= e(Defis::temps($moisCourant)) ?></span></p>
<?php if ($s['participe']): ?>
        <p class="defi-vedette__compte"><span class="defi-vedette__chiffre"><?= $moisCourant['mesure'] === 'heures' ? $p['valeur'] . "\u{00A0}h" : $p['valeur'] ?></span> / <?= e(Defis::objectifTexte($moisCourant)) ?><?= $s['rang'] !== null ? '<span class="defi-vedette__rang">' . ($s['rang'] === 1 ? '1er' : $s['rang'] . 'e') . ' sur ' . $s['sur'] . ' dans tes amis</span>' : '' ?></p>
<?= View::capture('listes/barre', ['vus' => min($p['valeur'], $p['objectif']), 'total' => $p['objectif']]) ?>
<?php endif ?>
        <ul class="defi-medailles defi-medailles--vedette" aria-label="Badges à gagner">
<?php foreach (Listes::PALIERS as $palier): $gagne = $s['participe'] && $p['part'] >= $palier; ?>
          <li class="defi-medailles__une<?= $gagne ? ' defi-medailles__une--gagnee' : '' ?>">
<?= View::capture('defis/medaille', ['palier' => $palier, 'gagne' => $gagne]) ?>
            <span class="defi-medailles__texte"><strong><?= $palier ?>&nbsp;%</strong> <span class="p10-sous"><?= e($nombre($moisCourant, (int) ceil($p['objectif'] * $palier / 100))) ?><?= $gagne ? ', gagné' : '' ?></span></span>
          </li>
<?php endforeach ?>
        </ul>
<?php if ($s['participe']): ?>
        <a class="bouton" href="<?= e((string) $moisCourant['adresse']) ?>">Voir où j'en suis<span class="sr"> : <?= e((string) $moisCourant['nom']) ?></span></a>
<?php else: ?>
<?= View::capture('defis/rejoindre', ['defi' => $moisCourant, 'participe' => false, 'retour' => $retour]) ?>
<?php endif ?>
<?php if ($message !== null): ?>
<?php partial('messages', ['messages' => [$message]]) ?>
<?php endif ?>
      </div>
    </article>
  </section>
<?php endif ?>
  <div class="defis__zone" data-zone="defis-rejoints">
<?php if ($autres !== []): ?>
  <section class="defis__bloc" aria-labelledby="t-mes-defis">
    <h2 id="t-mes-defis">Mes défis</h2>
    <ul class="defis-grille<?= in_array(count($autres), [2, 4], true) ? ' defis-grille--deux' : '' ?>">
<?php foreach ($autres as $d): ?>
      <li data-apparition><?= View::capture('defis/carte', ['defi' => $d, 'resume' => $suivis[DefisController::cle($d)] ?? null, 'lecteur' => $moi, 'apercu' => $apercus[DefisController::cle($d)] ?? []]) ?></li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
  </div>
  <section class="defis__bloc defis__badges" aria-labelledby="t-badges" data-zone="defis-badges">
    <header class="defis__bande-tete">
      <h2 id="t-badges">Mes badges</h2>
<?php if ($badges !== []): ?>
      <p><?= count($badges) ?> <?= count($badges) > 1 ? 'médailles' : 'médaille' ?>, aussi sur <a class="lien" href="/@<?= e(rawurlencode($pseudo)) ?>/#t-defis-badges">ton profil</a>.</p>
<?php endif ?>
    </header>
<?php if ($badges === []): ?>
    <p class="defis__vide">Pas encore de badge. Avance dans un défi, un <a class="lien" href="/incontournables/">Incontournable</a> ou une de tes listes : à 25, 50 et 100 %, une médaille.</p>
<?php else: ?>
<?= View::capture('defis/liste-badges', ['badges' => $badges, 'salue' => true]) ?>
<?php endif ?>
  </section>
  <section class="defis__bloc" aria-labelledby="t-publics">
    <h2 id="t-publics">Défis des membres</h2>
<?php if ($publics === []): ?>
    <p class="defis__vide defis__vide--centre">Aucun défi public d'un autre membre pour l'instant. Lance le tien : il arrivera ici s'il est public.</p>
<?php else: ?>
    <p class="p10-sous defis__synthese"><?= count($publics) ?> <?= count($publics) > 1 ? 'défis publics d\'autres membres, en cours ou à venir, les mieux votés d\'abord.' : 'défi public d\'un autre membre, en cours ou à venir.' ?></p>
    <ul class="defis-grille<?= in_array(count($publics), [2, 4], true) ? ' defis-grille--deux' : '' ?>">
<?php foreach ($publics as $d): ?>
      <li data-apparition><?= View::capture('defis/carte', ['defi' => $d, 'score' => (int) $d['score'], 'participants' => $participants[$d['id']] ?? 0, 'lecteur' => $moi, 'apercu' => $apercus[DefisController::cle($d)] ?? []]) ?></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
    <details class="liste-gestion__volet defis__volet<?= $publics === [] ? ' defis__volet--centre' : '' ?>" id="lancer" data-fenetre-titre="Lancer un défi"<?= $ouvrirLancer ? ' open' : '' ?>>
      <summary class="liste-gestion__ouvrir"><?= View::capture('communaute/icone', ['nom' => 'ajout']) ?>Lancer un défi</summary>
      <form class="liste-form defi-form" method="post" action="/suivi/defis/creer/" novalidate>
<?= Csrf::field() ?>
<?php if (($saisie['message'] ?? null) !== null): ?>
<?php partial('messages', ['messages' => [['message' => (string) $saisie['message'], 'type' => 'erreur']]]) ?>
<?php endif ?>
        <p class="p10-sous">Tu en fais partie dès qu'il est lancé. La règle ne change plus ensuite : seuls le nom, la description et qui le voit se modifient.</p>
<?= View::capture('defis/formulaire', ['prefixe' => 'nouveau-defi', 'valeurs' => $valeurs, 'erreurs' => $erreurs, 'complet' => true, 'listes' => $listes]) ?>
        <button class="bouton" type="submit">Lancer le défi</button>
      </form>
    </details>
  </section>
<?php if ($calendrier !== []): ?>
  <section class="defis__bloc defis__bande" aria-labelledby="t-calendrier" data-zone="defis-calendrier">
    <header class="defis__bande-tete">
      <h2 id="t-calendrier">Le calendrier de Kinzo</h2>
      <p>Un défi par mois, toute l'année. Rejoins un défi à venir dès maintenant : il comptera dès son premier jour.</p>
    </header>
    <ol class="defis-calendrier">
<?php foreach ($calendrier as $i => $d): ?>
      <li>
        <a class="defis-mois<?= $i === 0 ? ' defis-mois--courant' : '' ?>" href="<?= e((string) $d['adresse']) ?>">
          <span class="defis-mois__quand"><?= e(Defis::moisCourt($d)) ?></span>
          <span class="defis-mois__nom"><?= e((string) $d['nom']) ?></span>
          <span class="p10-sous"><?= e(Defis::objectifTexte($d)) ?><?= Defis::genreTexte($d['genre']) !== '' ? ', ' . e(Defis::genreTexte($d['genre'])) : '' ?></span>
<?php $rejoint = in_array($d['slug'], $kinzoRejoints, true); ?>
<?php if ($i === 0 || $rejoint): ?>
          <span class="defis-mois__etat"><?= $rejoint ? View::capture('partials/icone', ['nom' => 'coche']) : '' ?><?= $i === 0 ? 'En cours' : 'Rejoint' ?><?= $rejoint && $i === 0 ? '<span class="sr">, rejoint</span>' : '' ?></span>
<?php endif ?>
        </a>
      </li>
<?php endforeach ?>
    </ol>
  </section>
<?php endif ?>
</div>
