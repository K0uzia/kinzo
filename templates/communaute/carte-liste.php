<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Carte d'une liste perso (listes d'un profil, Explorer, Mes favoris, profil) : bande de quatre affiches entières (une ou
 * deux : sur l'image de fond d'un des titres ; liste vide : une affiche en pointillé), sur-titre facultatif, nom, auteur,
 * nombre de titres, score d'une liste publique en pastille s'il n'est pas nul, progression du lecteur en grand chiffre
 * (chez soi « 7 / 12 vus », chez un autre « 3 / 20 vus par toi », barre comprise). Chez son auteur, la
 * visibilité écrite en clair (et « Masquée par la modération »). Toute la carte est un lien vers la liste.
 * $grande : carte vedette en largeur, posée sur l'image de fond d'un des premiers titres (dégradé sous le texte, scène
 * sombre), les affiches en grand à droite ($sur : son sur-titre, « Modifiée en dernier », « En tête du classement »).
 * @var array<string, mixed> $liste @var int $nombre @var list<array<string, mixed>> $apercu
 * Facultatif : ?array{vus: int, total: int} $progression, ?int $score (montré s'il n'est pas nul, ou toujours avec $scoreZero : Explorer), bool $moi (le lecteur est l'auteur),
 * bool $auteur (montrer « par pseudo », « par toi » pour sa propre liste), bool $grande, string $sur, string $titre (h2, h3),
 * bool $gestion (chez son auteur, sur ses pages de listes : visibilité écrite ; ailleurs, même gabarit pour toutes les cartes),
 * ?int $rang (place au classement d'Explorer, en grand chiffre à côté de la pile), bool $podium (grande carte en colonne),
 * bool $compacte (carte sans cadre ni barre, pour une longue suite),
 * bool $top (Explorer, places 4 à 10 : une grande affiche, la place en chiffre), bool $dense (Explorer, la suite : une
 * rangée, une affiche), bool $jauge (Explorer : petite jauge dans la ligne « vus par toi » au lieu de la barre en
 * largeur), bool $surDiscret (sur-titre en gris : une date),
 * bool $prioritaire (image de fond de la
 * vedette chargée tout de suite : haut de page)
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
// sizes des affiches de la pile, d'après les largeurs mesurées (grande carte et podium : 84 à 223 px selon l'écran).
$sizes = $grande || !empty($podium) ? '(min-width: 116.28rem) 14rem, (min-width: 48rem) 10rem, 27vw' : '(min-width: 48rem) 6rem, 24vw';
$rang = isset($rang) && is_int($rang) && $rang > 0 ? $rang : null;
$fond = null;
if ($grande) {
    // Image de fond : un des quatre premiers titres qui en a une, choisi par le numéro de la liste (deux listes voisines
    // n'ont pas la même image).
    $candidats = array_values(array_filter(array_slice($apercu, 0, 4), static fn (array $o): bool => ($o['fond'] ?? null) !== null));
    if ($candidats !== []) {
        $o = $candidats[(int) $liste['id'] % count($candidats)];
        $fond = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::FOND, (string) $o['fond'], '(min-width: 75rem) 64rem, (min-width: 48rem) 80vw, 100vw');
    }
}
$podium = !$grande && !empty($podium);
$compacte = !$grande && !$podium && !empty($compacte);
$top = !$grande && !$podium && !$compacte && !empty($top);
$dense = !$grande && !$podium && !$compacte && !$top && !empty($dense);
// Rangée du classement (top, suite) : la première affiche seule, à sa taille (le nom dit le reste).
if ($top || $dense) {
    $apercu = array_slice($apercu, 0, 1);
    $sizes = $top ? '(min-width: 64rem) 7rem, 5rem' : '4rem';
}
$jauge = !empty($jauge);
$prioritaire = !empty($prioritaire);
?>
<a class="liste-carte liste-perso<?= $grande ? ' liste-perso--grande' : '' ?><?= $fond !== null ? ' liste-perso--fond' : '' ?><?= $rang !== null ? ' liste-perso--rang' : '' ?><?= $podium ? ' liste-perso--podium' : '' ?><?= $compacte ? ' liste-perso--compacte' : '' ?><?= $top ? ' liste-perso--top' : '' ?><?= $dense ? ' liste-perso--dense' : '' ?>" href="<?= e(ListesPerso::adresse((string) $liste['pseudo'], (string) $liste['slug'])) ?>">
<?php if ($fond !== null): ?>
  <span class="liste-perso__fond" aria-hidden="true"><?php $img = '<img ' . $fond . ' alt="" width="1280" height="720" decoding="async"' . ($prioritaire ? ' fetchpriority="high"' : '') . '>'; ?><?= $prioritaire ? $img : Affiches::differee($img) ?></span>
<?php endif ?>
  <span class="liste-perso__scene" aria-hidden="true">
<?php if ($rang !== null): ?>
    <span class="liste-perso__rang"><?= $rang ?></span>
<?php endif ?>
<?= View::capture('communaute/pile', ['apercu' => $apercu, 'sizes' => $sizes, 'differee' => !($grande && $prioritaire), 'fond' => !$grande && !$top && !$dense, 'fondMax' => $podium ? 3 : 2]) ?>
  </span>
  <span class="liste-carte__texte liste-perso__texte">
<?php if (isset($sur) && is_string($sur) && $sur !== ''): ?>
    <span class="<?= !empty($surDiscret) ? 'liste-perso__date' : 'listes-vedette__sur' ?>"><?= e($sur) ?></span>
<?php endif ?>
<?php if ($rang !== null): ?>
    <span class="sr">Numéro <?= $rang ?> du classement :</span>
<?php endif ?>
    <<?= $niveau ?> class="liste-carte__nom"><?= e((string) $liste['nom']) ?></<?= $niveau ?>>
<?php if (!empty($auteur)): // Auteur, nombre et score sur une même rangée : la pastille n'est jamais seule sur sa ligne. ?>
    <span class="liste-perso__ligne">
    <span class="liste-perso__auteur"><span class="avatar avatar--petit"><?php partial('avatar', ['avatar' => (string) $liste['avatar']]) ?></span><span><?= $moi ? 'par toi' : 'par @' . e((string) $liste['pseudo']) ?></span></span>
<?php endif ?>
    <span class="liste-carte__meta"><?php if ($progression === null): ?><span><?= $nombre > 0 ? $nombre . ($nombre > 1 ? ' titres' : ' titre') : 'Aucun titre pour l\'instant' ?></span><?php endif ?><?php if ($score !== null): ?><span class="liste-perso__score<?= $score === 0 ? ' liste-perso__score--neutre' : '' ?>"><span class="sr">Score : </span><?= $score !== 0 ? View::capture('communaute/icone', ['nom' => $score > 0 ? 'haut' : 'bas', 'plein' => true]) : '' ?><?= e(Votes::texte($score)) ?><?= $score === 0 ? ' vote' : '' ?></span><?php endif ?></span>
<?php if (!empty($auteur)): ?>
    </span>
<?php endif ?>
<?php if ($gestion): ?>
    <span class="liste-perso__visibilite<?= $liste['masquee_le'] !== null ? ' liste-perso__visibilite--masquee' : '' ?>"><?php if ($liste['masquee_le'] !== null): ?>Masquée par la modération<?php else: ?><?= View::capture('communaute/visibilite', ['visibilite' => (string) $liste['visibilite'], 'suite' => $liste['sur_profil'] ? '' : ', pas sur ton profil']) ?><?php endif ?></span>
<?php endif ?>
<?php if ($progression !== null): ?>
    <span class="liste-perso__progres"><?= $gestion ? '' : '<span class="sr">Tu en as vu </span>' ?><span class="liste-perso__chiffre<?= $progression['vus'] === 0 ? ' liste-perso__chiffre--zero' : '' ?>"><?= (int) $progression['vus'] ?></span> / <?= (int) $progression['total'] ?> <?= $progression['total'] > 1 ? 'vus' : 'vu' ?><?= $gestion ? '' : '<span aria-hidden="true"> par toi</span>' ?><?php if ($jauge): ?><svg class="liste-perso__jauge" viewBox="0 0 100 1" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="listes-barre__fond" width="100" height="1"/><rect class="listes-barre__part" width="<?= $progression['vus'] > 0 ? min(100, max(4, (int) round(100 * $progression['vus'] / $progression['total']))) : 0 ?>" height="1"/></svg><?php endif ?></span>
<?php if (!$compacte && !$jauge): ?>
<?= View::capture('listes/barre', ['vus' => (int) $progression['vus'], 'total' => (int) $progression['total']]) ?>
<?php endif ?>
<?php endif ?>
<?php if ($grande): ?>
    <span class="bouton-secondaire liste-perso__ouvrir" aria-hidden="true">Ouvrir la liste</span>
<?php endif ?>
  </span>
</a>
