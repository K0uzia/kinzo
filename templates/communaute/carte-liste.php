<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Carte d'une liste perso (listes d'un profil, Explorer, Mes favoris, profil) : bande de quatre affiches au plus (celle des
 * Incontournables ; moins de quatre titres : les affiches présentes, centrées, à la même taille, jamais de case vide),
 * nom, auteur, nombre de titres, score d'une liste publique en pastille, progression du lecteur (chez soi « 7 / 12 vus »,
 * chez un autre « Tu en as vu 3 sur 20 », gardée à 0 pour des cartes de même hauteur). Chez son auteur, la visibilité
 * écrite en clair (et « Masquée par la modération »). Toute la carte est un lien vers la liste.
 * $grande : carte vedette en largeur ($sur : son sur-titre, « Modifiée en dernier », « En tête du classement »).
 * @var array<string, mixed> $liste @var int $nombre @var list<array<string, mixed>> $apercu
 * Facultatif : ?array{vus: int, total: int} $progression, ?int $score (montré s'il n'est pas nul, ou toujours avec $scoreZero : Explorer), bool $moi (le lecteur est l'auteur),
 * bool $auteur (montrer « par pseudo », « par toi » pour sa propre liste), bool $grande, string $sur, string $titre (h2, h3),
 * bool $gestion (chez son auteur, sur ses pages de listes : visibilité écrite ; ailleurs, même gabarit pour toutes les cartes)
 */
use App\Communaute\ListesPerso;
use App\Communaute\Votes;
use App\Core\View;
use App\Oeuvres\Affiches;

$moi = !empty($moi);
$gestion = $moi && ($gestion ?? true);
$grande = !empty($grande);
$niveau = isset($titre) && in_array($titre, ['h2', 'h3'], true) ? $titre : 'h3';
$progression = isset($progression) && is_array($progression) && $progression['total'] > 0 ? $progression : null;
// Score montré seulement s'il dit quelque chose (une liste publique, au moins un vote net).
$score = isset($score) && is_int($score) && ($score !== 0 || !empty($scoreZero)) && $liste['visibilite'] === 'public' && $liste['masquee_le'] === null ? $score : null;
$sizes = $grande ? '(min-width: 75rem) 12rem, (min-width: 48rem) 9rem, 22vw' : '(min-width: 100rem) 8rem, (min-width: 64rem) 6rem, (min-width: 48rem) 8rem, 22vw';
$apercu = array_slice($apercu, 0, 4);
$n = count($apercu);
?>
<a class="liste-carte liste-perso<?= $grande ? ' liste-perso--grande' : '' ?>" href="<?= e(ListesPerso::adresse((string) $liste['pseudo'], (string) $liste['slug'])) ?>">
  <span class="mosaique liste-perso__mosaique liste-perso__mosaique--n<?= $n ?>" aria-hidden="true">
<?php if ($n === 0): ?>
    <span class="mosaique__case liste-perso__case-vide"><?= View::capture('communaute/icone', ['nom' => 'ajout']) ?></span>
<?php endif ?>
<?php foreach ($apercu as $o):
    $image = Affiches::attributs('oeuvre', (int) $o['id'], [...Affiches::AFFICHE_PETITE, 'a500'], $o['affiche'], $sizes);
?>
    <span class="mosaique__case<?= $o['type'] !== 'film' ? ' mosaique__case--' . e((string) $o['type']) : '' ?>"><?php if ($image !== null): ?><?= Affiches::differee('<img ' . $image . ' alt="" width="185" height="278" decoding="async">') ?><?php endif ?></span>
<?php endforeach ?>
  </span>
  <span class="liste-carte__texte liste-perso__texte">
<?php if ($grande && isset($sur) && is_string($sur) && $sur !== ''): ?>
    <span class="listes-vedette__sur"><?= e($sur) ?></span>
<?php endif ?>
    <<?= $niveau ?> class="liste-carte__nom"><?= e((string) $liste['nom']) ?></<?= $niveau ?>>
<?php if (!empty($auteur)): ?>
    <span class="liste-perso__auteur"><span class="avatar avatar--petit"><?php partial('avatar', ['avatar' => (string) $liste['avatar']]) ?></span><span><?= $moi ? 'par toi' : 'par ' . e((string) $liste['pseudo']) ?></span></span>
<?php endif ?>
    <span class="liste-carte__meta"><span><?= $nombre > 0 ? $nombre . ($nombre > 1 ? ' titres' : ' titre') : 'Aucun titre pour l\'instant' ?></span><?php if ($score !== null): ?><span class="liste-perso__score<?= $score === 0 ? ' liste-perso__score--neutre' : '' ?>"><span class="sr">Score : </span><?= $score !== 0 ? View::capture('communaute/icone', ['nom' => $score > 0 ? 'haut' : 'bas', 'plein' => true]) : '' ?><?= e(Votes::texte($score)) ?><?= $score === 0 ? ' vote' : '' ?></span><?php endif ?></span>
<?php if ($gestion): ?>
    <span class="liste-perso__visibilite<?= $liste['masquee_le'] !== null ? ' liste-perso__visibilite--masquee' : '' ?>"><?php if ($liste['masquee_le'] !== null): ?>Masquée par la modération<?php else: ?><?= View::capture('communaute/visibilite', ['visibilite' => (string) $liste['visibilite'], 'suite' => $liste['sur_profil'] ? '' : ', pas sur ton profil']) ?><?php endif ?></span>
<?php endif ?>
<?php if ($progression !== null): ?>
<?php if ($gestion): ?>
    <span class="liste-perso__progres"><span class="liste-perso__chiffre"><?= (int) $progression['vus'] ?></span> / <?= (int) $progression['total'] ?> <?= $progression['total'] > 1 ? 'vus' : 'vu' ?></span>
<?php else: ?>
    <span class="liste-perso__progres">Tu en as vu <strong class="liste-perso__vus"><?= (int) $progression['vus'] ?></strong> sur <?= (int) $progression['total'] ?></span>
<?php endif ?>
<?= View::capture('listes/barre', ['vus' => (int) $progression['vus'], 'total' => (int) $progression['total']]) ?>
<?php endif ?>
<?php if ($grande): ?>
    <span class="bouton-secondaire liste-perso__ouvrir" aria-hidden="true">Ouvrir la liste</span>
<?php endif ?>
  </span>
</a>
