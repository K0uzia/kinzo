<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Profil /@pseudo/ (F2, F11, F37 à F39 ; maquette docs/maquettes/refonte-parcours/@pseudo.md, petits changements du
 * 2026-12-08), montré seulement à qui peut le voir (sinon 404 identique à un pseudo inconnu). Haut compact rouge fauteuil :
 * avatar, pseudo, lien avec le lecteur, chiffres sur une ligne (lien vers les stats), récap de l'année en talon du billet
 * (du 1er décembre au 15 janvier, sinon années en lien ; selon « Qui voit mon récap », raccourci chez soi), et l'action selon le lien
 * (Modifier, Comparer et menu « … », Accepter, Ajouter en ami) ; onglets du profil ; « En ce moment » (séries en cours
 * puis derniers vus, chez soi comme pour qui voit le profil : décision du 2026-12-08, G) ; son top 10 (App\Avis\Blocs::profil) ; « Vous
 * deux » chez un ami ; ses derniers avis ; listes et favoris (App\Communaute\Blocs::profil) ; défis et badges.
 * Les stats détaillées sont dans l'onglet Stats (plus de résumé ici).
 * @var array{id: int, pseudo: string, avatar: string, visibilite: string} $profil @var string $relation moi, amis, envoyee, recue, aucun
 * @var array{minutes: int, films: int, series: int, episodes: int, types: array<string, int>, genres: array<string, int>} $stats
 * @var ?int $compatibilite @var ?string $amisDepuis AAAA-MM-JJ @var array<string, int> $notes « media:tmdb_id » => note
 * @var list<array{id: int, media: string, tmdb_id: int, type: string, titre: string, affiche: ?string, annee: ?int, vu_le: string}> $derniers
 * @var list<array{id: int, media: string, tmdb_id: int, type: string, titre: string, affiche: ?string, annee: ?int, saison: ?int, episode: ?int}> $enCours séries en cours
 * @var ?array{communs: int, genre: ?string, sorte: string, titres: list<array<string, mixed>>} $vousDeux chez un ami seulement
 * @var string $reglages adresse des réglages du compte
 * Facultatif : string $communaute blocs Listes et Favoris (App\Communaute\Blocs::profil, V3), déjà échappés.
 */
use App\Avis\Avis;
use App\Avis\Blocs;
use App\Core\View;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Suivi\Stats;
use App\Suivi\Suivi;

$p = $profil['pseudo'];
$moi = $relation === 'moi';
$adresse = '/@' . $p . '/';
$pluriel = static fn (int $n, string $un, string $plusieurs): string => $n > 1 ? $plusieurs : $un;
$cadenas = App\Core\View::capture('partials/icone', ['nom' => 'cadenas']);
$etoile = '<svg class="ico" width="1em" height="1em" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.5l2.9 6.6 7.1.7-5.4 4.8 1.6 7-6.2-3.7-6.2 3.7 1.6-7L2 9.8l7.1-.7z" fill="currentColor"/></svg>';
$points = App\Core\View::capture('partials/icone', ['nom' => 'plus']);
$visible = match ($profil['visibilite']) {
    'public' => 'Profil public',
    'amis' => 'Profil réservé aux amis',
    default => 'Profil privé',
};
$mois = static fn (string $jour): string => (string) preg_replace('/^\d+ /', '', Format::date($jour));
$lien = match ($relation) {
    'moi' => $profil['visibilite'] === 'public' ? 'C\'est toi, tel que les membres de Kinzo te voient' : ($profil['visibilite'] === 'amis' ? 'C\'est toi, tel que tes amis te voient' : 'C\'est toi, et toi seul vois cette page'),
    'amis' => 'Dans tes amis' . ($amisDepuis !== null ? ' depuis ' . $mois($amisDepuis) : ''),
    'recue' => 'Veut être ton ami',
    'envoyee' => 'Demande d\'ami envoyée',
    default => 'Pas dans tes amis',
};
$enCours = isset($enCours) && is_array($enCours) ? $enCours : [];
$vousDeux = isset($vousDeux) && is_array($vousDeux) ? $vousDeux : null;
$rien = $derniers === [] && $enCours === [];
$lienStats = $moi ? '/stats/' : $adresse . 'stats/';
$action = static fn (array $d): string => View::capture('social/action', $d);
// « En ce moment » : en cours d'abord, puis les derniers vus qui n'y sont pas, six au plus.
$cles = array_flip(array_map(static fn (array $t): string => $t['media'] . ':' . $t['tmdb_id'], $enCours));
$rangee = [
    ...array_map(static fn (array $t): array => $t + ['en_cours' => true], $enCours),
    ...array_values(array_filter($derniers, static fn (array $t): bool => !isset($cles[$t['media'] . ':' . $t['tmdb_id']]))),
];
$rangee = array_slice($rangee, 0, 6);
// Carte d'affiche d'un titre (En ce moment, Vous deux) : lien vers la fiche, ligne du dessous propre à chaque section.
// $n : titres de la rangée (profil.css : 1 à 3 en cartes, 4 en deux colonnes sur téléphone, sinon trois ; une colonne
// par titre sur grand écran, six au plus). Trois premières affiches chargées tout de suite (première vue), les
// suivantes posées à l'approche (Affiches::differee).
$rangCarte = 0;
$carte = static function (array $t, string $dessous, int $n) use (&$rangCarte): string {
    $sorte = (string) $t['type'];
    $sizes = $n <= 3 ? '(min-width: 48rem) 9rem, 6rem' : Affiches::sizesGrille([[0, $n === 4 ? 2 : 3, 1], [48, min($n, 6), 1]]);
    $image = Affiches::attributs('oeuvre', (int) $t['id'], Affiches::AFFICHE, $t['affiche'], $sizes);
    $img = $image !== null ? '<img ' . $image . ' alt="" width="342" height="513" decoding="async">' : '';
    return '<a class="carte-affiche profil-titre" href="' . e(Catalogue::lien($sorte, (int) $t['tmdb_id'])) . '">'
        . '<span class="affiche affiche--' . e($sorte) . ' profil-titre__affiche">'
        . ($image !== null ? ($rangCarte++ < 3 ? $img : Affiches::differee($img)) : '<span class="affiche__titre" aria-hidden="true">' . e((string) $t['titre']) . '</span>')
        . '<span class="pastille' . ($sorte !== 'film' ? ' pastille--' . e($sorte) : '') . '">' . e(Format::type($sorte)) . '</span></span>'
        . '<span class="profil-titre__texte"><span class="carte-affiche__nom">' . e((string) $t['titre']) . '</span>' . $dessous . '</span></a>';
};
?>
<?php
// Récap annuel (F19) : années ouvertes avec des données (Recap::annees), montrées seulement si le réglage « Qui voit mon
// récap » du membre l'ouvre au lecteur (moi seul au départ, indépendant du profil ; Recap::peutVoir, décision du
// 2026-12-09). Récap mis en avant (du 1er décembre au 15 janvier, Recap::enAvant) : talon du billet du haut, autres
// années dedans, et chez soi le raccourci du réglage ; sinon les années en lien secondaire sous les chiffres.
$recapVu = App\Recap\Recap::visibilite($profil['id']);
$recapOuvert = $moi || $recapVu === 'membres' || ($recapVu === 'amis' && $relation === 'amis');
$recaps = $recapOuvert ? App\Recap\Recap::annees($profil['id']) : [];
$enAvant = App\Recap\Recap::enAvant();
$talon = $enAvant !== null && in_array($enAvant, $recaps, true) ? $enAvant : null;
$passees = $talon !== null ? array_slice(array_values(array_diff($recaps, [$talon])), 0, 3) : [];
$lienRecap = static fn (int $a): string => $moi ? '/stats/recap/' . $a . '/' : $adresse . 'recap/' . $a . '/';
?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], [$adresse, $p]]]) ?>
<section class="conteneur profil-scene<?= $talon !== null ? ' profil-scene--talon' : '' ?>" aria-labelledby="t-profil">
  <div class="profil-scene__grille">
  <span class="avatar profil-scene__avatar"><?php partial('avatar', ['avatar' => $profil['avatar']]) ?></span>
  <div class="profil-scene__texte">
    <h1 id="t-profil"><?= e($p) ?></h1>
    <p class="profil-scene__lien"><span><?= e($lien) ?></span><?php if (!$moi): ?> <span class="profil-scene__visibilite"><?php if ($profil['visibilite'] !== 'public'): ?><?= $cadenas ?><?php endif ?><?= e($visible) ?></span><?php endif ?></p>
<?php if (!$rien): ?>
    <a class="profil-scene__chiffres" href="<?= e($lienStats) ?>"><span class="sr"><?= $moi ? 'Mes stats' : 'Ses stats' ?> : </span>
      <span><strong data-monte="250"><?= e(Stats::jours($stats['minutes'])) ?></strong> <?= $stats['minutes'] < 2 * 1440 ? 'jour devant l\'écran' : 'jours devant l\'écran' ?></span>
<?php if ($stats['films'] > 0): ?>
      <span><strong data-monte="320"><?= $stats['films'] ?></strong> <?= $pluriel($stats['films'], 'film vu', 'films vus') ?></span>
<?php endif ?>
<?php if ($stats['series'] > 0): ?>
      <span><strong data-monte="390"><?= $stats['series'] ?></strong> <?= $pluriel($stats['series'], 'série', 'séries') ?></span>
      <span><strong data-monte="460"><?= $stats['episodes'] ?></strong> <?= $pluriel($stats['episodes'], 'épisode', 'épisodes') ?></span>
<?php endif ?>
    </a>
<?php endif ?>
<?php if ($talon === null && $recaps !== []): ?>
    <p class="profil-scene__recap"><a class="lien-fleche" href="<?= e($lienRecap($recaps[0])) ?>"><?= $moi ? 'Ton récap ' : 'Son récap ' ?><?= $recaps[0] ?><?php partial('icone', ['nom' => 'chevron']) ?></a><?php foreach (array_slice($recaps, 1, 3) as $a): ?> <a class="profil-scene__annee" href="<?= e($lienRecap($a)) ?>"><span class="sr">Récap </span><?= $a ?></a><?php endforeach ?></p>
<?php endif ?>
  </div>
  <div class="profil-scene__relation">
<?php if (!$moi && $compatibilite === 0 && !$rien): ?>
    <p class="profil-scene__commun">Rien en commun pour l'instant</p>
<?php elseif (!$moi && $compatibilite !== null && $compatibilite > 0): ?>
    <p class="anneau anneau--scene"><span class="anneau__rond"><svg class="anneau__dessin" viewBox="0 0 40 40" aria-hidden="true" focusable="false"><circle class="anneau__fond" cx="20" cy="20" r="17" pathLength="100"/><circle class="anneau__part" cx="20" cy="20" r="17" pathLength="100" stroke-dasharray="<?= $compatibilite ?> 100"/></svg><span class="anneau__chiffre<?= $compatibilite >= 100 ? ' anneau__chiffre--cent' : '' ?>" data-monte="300"><?= $compatibilite ?>&nbsp;%</span></span> <span class="anneau__libelle">en commun avec toi</span></p>
<?php endif ?>
    <div class="profil-scene__actions">
<?php if ($moi): ?>
      <a class="bouton-secondaire" href="<?= e($reglages) ?>#profil">Modifier mon profil</a>
<?php elseif ($relation === 'amis'): ?>
<?php // « Comparer » une seule fois, dans les onglets (décision du 2026-12-08). ?>
      <details class="ami-menu profil-scene__menu" data-amis-menu data-menu><summary class="ami-menu__bouton"><?= $points ?><span class="sr">Plus d'actions pour <?= e($p) ?></span></summary>
        <div class="ami-menu__panneau">
<?= $action(['action' => '/amis/retirer/', 'pseudo' => $p, 'bouton' => 'ami-menu__entree', 'libelle' => 'Retirer de mes amis', 'sr' => ' : ' . $p]) ?>
<?= $action(['action' => '/amis/bloquer/', 'pseudo' => $p, 'bouton' => 'ami-menu__entree ami-menu__entree--danger', 'libelle' => 'Bloquer', 'sr' => ' ' . $p]) ?>
          <p class="ami-menu__aide">Retiré ou bloqué, les « vu avec » entre vous sont effacés. Bloqué, il ne voit plus rien de toi.</p>
        </div>
      </details>
<?php elseif ($relation === 'recue'): ?>
<?= $action(['action' => '/amis/accepter/', 'pseudo' => $p, 'bouton' => 'bouton', 'libelle' => 'Accepter', 'sr' => ' la demande de ' . $p, 'retour' => $adresse]) ?>
<?= $action(['action' => '/amis/refuser/', 'pseudo' => $p, 'bouton' => 'bouton-secondaire', 'libelle' => 'Refuser', 'sr' => ' la demande de ' . $p, 'retour' => $adresse]) ?>
<?php elseif ($relation === 'envoyee'): ?>
      <p class="profil-scene__etat">Demande envoyée</p>
<?php else: ?>
<?= $action(['action' => '/amis/demander/', 'pseudo' => $p, 'bouton' => 'bouton', 'libelle' => 'Ajouter en ami', 'sr' => ' : ' . $p, 'retour' => $adresse]) ?>
<?php endif ?>
    </div>
  </div>
  </div>
<?php if ($talon !== null): ?>
<?php // Talon du billet : le récap de l'année, détachable, dans l'univers du récap (billet, faisceau du projecteur). Demande
// reçue ou profil sans lien : talon du rouge du billet, Accepter ou Ajouter en ami reste le seul appel plein. ?>
  <div class="profil-talon<?= in_array($relation, ['recue', 'aucun'], true) ? ' profil-talon--calme' : '' ?>" id="recap">
    <span class="profil-talon__faisceau" aria-hidden="true"></span>
    <a class="profil-talon__lien" href="<?= e($lienRecap($talon)) ?>">
      <span class="profil-talon__sur"><?= $moi ? 'Ton récap' : 'Son récap' ?></span>
      <strong class="profil-talon__annee"><?= $talon ?></strong>
      <span class="profil-talon__phrase"><?= $moi ? 'Ton année' : 'Son année' ?>, écran par écran<?php partial('icone', ['nom' => 'chevron']) ?></span>
    </a>
<?php if ($passees !== []): ?>
    <p class="profil-talon__passees">Avant : <?php foreach ($passees as $i => $a): ?><span class="profil-talon__an"><a href="<?= e($lienRecap($a)) ?>"><span class="sr">Récap </span><?= $a ?></a><?= $i < count($passees) - 1 ? ',' : '' ?></span> <?php endforeach ?></p>
<?php endif ?>
<?php if ($moi): // Raccourci du réglage « Qui voit mon récap » (le même dans les Réglages, rubrique Profil). ?>
    <form class="profil-talon__qui" method="post" action="/stats/recap/visibilite/">
      <?= App\Core\Csrf::field() ?>
      <label for="talon-qui">Qui le voit</label>
      <select id="talon-qui" name="recap_visibilite">
<?php foreach (App\Recap\Recap::VISIBILITES_COURTES as $valeur => $libelle): ?>
        <option value="<?= e($valeur) ?>"<?= $valeur === $recapVu ? ' selected' : '' ?>><?= e($libelle) ?></option>
<?php endforeach ?>
      </select>
      <button type="submit">OK<span class="sr"> : enregistrer qui voit ton récap</span></button>
    </form>
<?php endif ?>
  </div>
<?php endif ?>
</section>
<?= View::capture('social/profil-onglets', ['pseudo' => $p, 'moi' => $moi, 'ami' => $relation === 'amis', 'courante' => 'profil']) ?>
<?php if ($moi && $profil['visibilite'] === 'prive'): ?>
<p class="conteneur profil-note"><?= $cadenas ?><span>Ton profil est privé : personne d'autre ne le voit, pas même tes amis. <a class="lien" href="<?= e($reglages) ?>">Changer dans les réglages</a></span></p>
<?php endif ?>
<?php if ($rien && $moi): ?>
<?php // Profil vide chez soi (refonte des parcours, @pseudo.md) : les trois premiers pas en cartes, Remplir en bouton plein. ?>
<?php partial('membre/premiers-pas', ['faits' => App\Suivi\PremiersPas::faits($profil['id']), 'principal' => true, 'titre' => 'Ton profil se remplit à chaque titre coché']) ?>
<?php elseif ($rien): ?>
<section class="conteneur profil-vide" aria-labelledby="t-vide">
  <h2 id="t-vide"><?= e($p) ?> n'a encore rien coché</h2>
  <p>Ses titres, son top 10 et ses chiffres apparaîtront ici dès son premier titre vu.</p>
</section>
<?php endif ?>
<?php if ($rangee !== []): ?>
<section class="conteneur profil-section" aria-labelledby="t-derniers">
  <div class="titre-ligne" data-apparition>
    <h2 id="t-derniers">En ce moment</h2>
<?php if ($moi): ?>
    <a class="lien-fleche" href="/liste/">Ma liste<?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php endif ?>
  </div>
  <ul class="profil-rail profil-rail--n<?= count($rangee) ?>">
<?php foreach ($rangee as $t):
    if (!empty($t['en_cours'])) {
        $dessous = '<span class="profil-titre__date profil-titre__encours">En cours' . ($t['saison'] !== null ? '<span class="sr">, dernier épisode vu :</span> <span class="profil-titre__code">' . e(Suivi::code((int) $t['saison'], (int) $t['episode'])) . '</span>' : '') . '</span>';
    } else {
        $note = $notes[$t['media'] . ':' . $t['tmdb_id']] ?? null;
        $dessous = ($t['vu_le'] !== '' ? '<span class="profil-titre__date"><span class="sr">Vu le </span>' . e(Format::date(substr($t['vu_le'], 0, 10))) . '</span>' : '')
            . ($note !== null ? '<span class="profil-eval">' . $etoile . '<span class="sr">' . ($moi ? 'Ta note' : 'Sa note') . ' : </span><strong>' . e(Avis::chiffre($note)) . '</strong><span class="profil-eval__sur"> sur 5</span></span>' : '');
    }
?>
    <li data-apparition><?= $carte($t, $dessous, count($rangee)) ?></li>
<?php endforeach ?>
  </ul>
</section>
<?php endif ?>
<?= $rien && $moi ? '' : Blocs::profil($profil, 'top') ?>
<?php if ($vousDeux !== null): ?>
<section class="conteneur profil-section profil-vous" aria-labelledby="t-vous">
  <div class="titre-ligne" data-apparition>
    <h2 id="t-vous">Vous deux</h2>
  </div>
  <div class="profil-vous__corps">
  <p class="profil-vous__phrase" data-apparition><?php if ($vousDeux['communs'] > 0): ?>Vous avez <?= $vousDeux['communs'] ?> <?= $pluriel($vousDeux['communs'], 'titre', 'titres') ?> en commun<?= $vousDeux['genre'] !== null ? ', surtout en ' . e(mb_strtolower((string) $vousDeux['genre'])) : '' ?>.<?php else: ?>Pas encore de titre en commun, mais des envies partagées.<?php endif ?></p>
<?php if ($vousDeux['titres'] !== []): ?>
  <div class="profil-vous__titres">
  <h3 class="profil-vous__titre"><?= $vousDeux['sorte'] === 'a_regarder' ? 'À regarder ensemble' : 'Vus tous les deux' ?></h3>
  <ul class="profil-rail profil-rail--n<?= count($vousDeux['titres']) ?>">
<?php foreach ($vousDeux['titres'] as $t): ?>
    <li data-apparition><?= $carte($t, $vousDeux['sorte'] === 'a_regarder' ? '<span class="profil-titre__date">À voir pour vous deux</span>' : '', count($vousDeux['titres'])) ?></li>
<?php endforeach ?>
  </ul>
  </div>
<?php endif ?>
  </div>
</section>
<?php endif ?>
<?= Blocs::profil($profil, 'avis') ?>
<?= isset($communaute) && is_string($communaute) ? $communaute : '' ?>
<?= View::capture('defis/badges', ['profil' => $profil]) ?>
