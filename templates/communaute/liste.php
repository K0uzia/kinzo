<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Une liste perso /@pseudo/listes/{slug}/ (F20 ; maquette docs/maquettes/@pseudo-listes-fiche.md). Tête centrée (auteur,
 * nom, description, méta, progression du lecteur à paliers, comme les Incontournables), actions (cœur ; vote et
 * « Signaler » d'une liste publique d'un autre), chez son auteur : modifier, supprimer, ajouter des titres (recherche),
 * ranger (Monter, Descendre, Retirer). Titres : grille d'affiches numérotées des Incontournables, chaque affiche est le
 * bouton « Vu » d'un vrai formulaire (suivi.js, listes.js met la progression à jour).
 * Volets [data-fenetre-titre] (ajouter des titres, modifier, supprimer, signaler) : en fenêtre avec JavaScript
 * (avis-fenetre.js ; « Ajouter des titres » y reste ouverte pour chercher et ajouter plusieurs titres), dans la page
 * sans lui. Ranger reste un mode de la page (un formulaire par titre, pas un formulaire court).
 * Zones (data-zone, zones.js) : tête, actions, ajout et titres, relues après un envoi sans rechargement ; data-zone-json :
 * une coche ne les relit pas (listes.js suffit).
 * @var array<string, mixed> $liste @var bool $moi @var bool $auteurVisible @var list<array<string, mixed>> $titres titres montrés
 * @var int $nombre titres du filtre @var int $total @var int $vus @var array<string, array{vu: bool, libelle: string, statut: ?string}> $etats
 * @var string $filtre @var bool $tout @var bool $ranger @var ?array<string, mixed> $recherche @var string $retour
 * @var string $coeur @var ?array{mien: int, score: int, message: ?array} $vote @var ?int $score
 * @var ?array{deja: bool, message: ?array} $signaler @var ?array $messageTitres @var ?array $messageAjout @var array<string, mixed> $saisie
 */
use App\Communaute\ListesPerso;
use App\Communaute\ListesPersoController as L;
use App\Communaute\Votes;
use App\Core\Csrf;
use App\Core\View;
use App\Listes\Listes;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

$p = (string) $liste['pseudo'];
$adresseListes = '/@' . $p . '/listes/';
$adresse = ListesPerso::adresse($p, (string) $liste['slug']);
$palier = Listes::palier($vus, $total);
$compte = ['tous' => $total, 'pas-vus' => $total - $vus, 'vus' => $vus];
// Téléphone de moins de 30 rem : trois affiches par rangée (communaute-pages.css), avant la grille commune.
$sizes = '(max-width: 29.99rem) calc((100vw - 3rem) / 3), ' . Affiches::sizesRemplissage(9.5, 1);
$iconeCoche = View::capture('partials/icone', ['nom' => 'coche']);
$phrasePalier = $palier['prochain'] === null
    ? 'Liste complétée. Bravo !'
    : 'Prochain palier : ' . $palier['prochain'] . "\u{00A0}%, encore " . $palier['reste'] . ($palier['reste'] > 1 ? ' titres.' : ' titre.');
$etapes = $auteurVisible
    ? [['/', 'Accueil'], ['/@' . $p . '/', $p], [$adresseListes, 'Listes'], [$adresse, (string) $liste['nom']]]
    : [['/', 'Accueil'], ['/explorer/', App\Navigation\Navigation::LISTES_MEMBRES], [$adresse, (string) $liste['nom']]];
$masquee = $liste['masquee_le'] !== null;
$erreurs = is_array($saisie['erreurs'] ?? null) ? $saisie['erreurs'] : [];
$valeurs = is_array($saisie['valeurs'] ?? null) ? $saisie['valeurs'] : ['nom' => $liste['nom'], 'description' => $liste['description'] ?? '', 'visibilite' => $liste['visibilite'], 'sur_profil' => $liste['sur_profil'] ? '1' : '0'];
$retourRanger = L::adresse($liste, 'tous', false, true);
// Volet « Ajouter des titres » ouvert pour une liste vide, une recherche ou après un ajout.
$ouvrirAjout = $moi && ($total === 0 || ($recherche['texte'] ?? '') !== '' || $messageAjout !== null);
// Scène de la tête : image de fond d'un titre hors de la première rangée de la grille (rang 7 et plus), choisie par le
// numéro de la liste, pour que la même œuvre ne revienne pas au premier écran ; liste courte : le dernier titre.
$bandeau = null;
$avecFond = array_values(array_filter(ListesPerso::titres((int) $liste['id']), static fn (array $t): bool => ($t['oeuvre']['fond'] ?? null) !== null));
$candidats = array_values(array_filter($avecFond, static fn (array $t): bool => $t['rang'] > 6)) ?: array_slice($avecFond, -1);
if ($candidats !== []) {
    $a = $candidats[(int) $liste['id'] % count($candidats)]['oeuvre'];
    $bandeau = Affiches::attributs('oeuvre', (int) $a['id'], Affiches::FOND, (string) $a['fond'], '(min-width: 100rem) 100rem, 92vw');
}
?>
<?php partial('ariane', ['etapes' => $etapes]) ?>
<div class="conteneur liste-genre liste-perso-page" data-listes data-listes-total="<?= $total ?>">
  <header class="liste-genre__tete liste-perso-page__tete<?= $bandeau !== null ? ' liste-perso-page__scene' : '' ?>" data-zone="liste-tete" data-zone-json>
<?php if ($bandeau !== null): ?>
    <span class="liste-perso-page__fond" aria-hidden="true"><img <?= $bandeau ?> alt="" width="1280" height="720" decoding="async" fetchpriority="high"></span>
<?php endif ?>
    <p class="liste-perso-page__auteur"><span class="avatar avatar--petit"><?php partial('avatar', ['avatar' => (string) $liste['avatar']]) ?></span><?php if ($moi): ?><span>Ta liste</span><?php elseif ($auteurVisible): ?><span>par <a class="lien" href="/@<?= e(rawurlencode($p)) ?>/">@<?= e($p) ?></a></span><?php else: ?><span>par @<?= e($p) ?></span><?php endif ?></p>
    <h1><?= e((string) $liste['nom']) ?></h1>
<?php if ($liste['description'] !== null): ?>
    <p class="liste-genre__phrase liste-perso-page__description"><?= e((string) $liste['description']) ?></p>
<?php endif ?>
    <p class="liste-perso-page__meta"><?php if ($masquee): ?><span class="liste-perso-page__visibilite liste-perso__visibilite--masquee">Masquée</span><?php else: ?><span class="liste-perso-page__visibilite"><?= View::capture('communaute/visibilite', ['visibilite' => (string) $liste['visibilite'], 'lecteur' => !$moi]) ?></span><?php endif ?><span><?= $total ?> <?= $total > 1 ? 'titres' : 'titre' ?></span><span>mise à jour le <?= e(Format::date(substr((string) $liste['maj_le'], 0, 10))) ?></span></p>
<?php if ($total > 0): ?>
    <div class="liste-genre__progres">
      <p class="liste-genre__compte"><span class="liste-genre__chiffre" data-listes-vus><?= $vus ?></span> <span class="liste-genre__sur">/ <?= $total ?> <?= $total > 1 ? 'vus' : 'vu' ?></span></p>
<?= View::capture('listes/barre', ['vus' => $vus, 'total' => $total, 'grande' => $total >= 4]) ?>
<?php if ($total >= 4 || $vus >= $total): ?>
      <p class="p10-sous" data-listes-phrase><?= e($phrasePalier) ?></p>
<?php endif ?>
    </div>
<?php endif ?>
  </header>
<?php if ($masquee): ?>
  <div class="liste-perso-page__masquee" role="note">
    <p><strong>Masquée par la modération le <?= e(Format::date(substr((string) $liste['masquee_le'], 0, 10))) ?>.</strong> Raison : <?= e((string) $liste['masquee_raison']) ?></p>
<?php if ($moi): ?>
    <p>Les autres membres ne la voient plus, ni dans les listes des membres, ni sur ton profil. Tu peux la modifier ou la supprimer ; si tu n'es pas d'accord, la décision sera revue.</p>
    <p class="liste-perso-page__masquee-actions"><a class="bouton-secondaire" href="mailto:<?= e((string) config('legal.email', '')) ?>?subject=<?= e(rawurlencode('Contestation : ' . (string) $liste['nom'])) ?>">Contester la décision</a></p>
<?php endif ?>
  </div>
<?php endif ?>
  <div class="liste-perso-page__actions" data-zone="liste-actions" data-zone-json>
<?php // Sa propre liste : pas de cœur (elle est déjà dans Mes listes). ?>
<?= $moi ? '' : $coeur ?>
<?php if ($vote !== null): ?>
<?= View::capture('communaute/vote', ['sorte' => 'liste', 'id' => (int) $liste['id'], 'nom' => (string) $liste['nom'], 'retour' => $retour] + $vote) ?>
<?php elseif ($moi && $score !== null && $score !== 0): ?>
    <p class="liste-perso-page__score"><span class="liste-perso__score"><span class="sr">Score : </span><?= View::capture('communaute/icone', ['nom' => 'haut', 'plein' => true]) ?><?= e(Votes::texte($score)) ?></span><span class="p10-sous">score des votes des membres</span></p>
<?php endif ?>
<?php if ($signaler !== null): ?>
<?= View::capture('communaute/signaler', ['sorte' => 'liste', 'id' => (int) $liste['id'], 'nom' => (string) $liste['nom'], 'retour' => $retour] + $signaler) ?>
<?php endif ?>
  </div>
<?php if ($moi): ?>
  <section class="liste-gestion" aria-labelledby="t-gestion" data-zone="liste-gestion" data-zone-json>
    <h2 class="sr" id="t-gestion">Gérer ta liste</h2>
    <details class="liste-gestion__volet" id="ajout" data-fenetre-titre="Ajouter des titres" data-fenetre-reste<?= $ouvrirAjout ? ' open' : '' ?>>
      <summary class="liste-gestion__ouvrir liste-gestion__ouvrir--principal"><?= View::capture('communaute/icone', ['nom' => 'ajout']) ?>Ajouter des titres</summary>
      <div class="liste-ajout">
        <form class="liste-ajout__recherche" method="get" action="<?= e($adresse) ?>#ajout" role="search">
          <label class="sr" for="liste-q">Titre à ajouter</label>
          <input id="liste-q" name="q" type="search" value="<?= e((string) ($recherche['texte'] ?? '')) ?>" placeholder="Titre à ajouter" autocomplete="off" maxlength="100">
          <button class="bouton-secondaire" type="submit"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher</button>
        </form>
<?php if ($messageAjout !== null): ?>
<?php partial('messages', ['messages' => [$messageAjout]]) ?>
<?php endif ?>
<?php if (($recherche['erreur'] ?? null) !== null): ?>
        <p class="liste-ajout__etat" role="status"><?= e((string) $recherche['erreur']) ?></p>
<?php elseif (($recherche['resultats'] ?? []) !== []): ?>
        <ul class="liste-ajout__resultats">
<?php foreach ($recherche['resultats'] as $o):
    $cle = $o['media'] . ':' . $o['tmdb_id'];
    $dans = isset($recherche['dans'][$cle]);
    $image = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::AFFICHE_PETITE, is_string($o['affiche']) ? $o['affiche'] : null, '3rem');
    $langue = Catalogue::langueTitre($o['titre'], $o['langue'] ?? null);
?>
          <li class="liste-ajout__resultat">
            <span class="affiche affiche--<?= e((string) $o['type']) ?> liste-ajout__affiche"><?php if ($image !== null): ?><img <?= $image ?> alt="" width="92" height="138" loading="lazy" decoding="async"><?php endif ?></span>
            <span class="liste-ajout__texte"><a class="liste-ajout__nom" href="<?= e(Catalogue::lien((string) $o['type'], (int) $o['tmdb_id'])) ?>"<?= $langue !== null ? ' lang="' . e($langue) . '"' : '' ?>><?= e((string) $o['titre']) ?></a><span class="p10-sous"><?= e(Format::types((string) $o['type'], Catalogue::estFilmAnime($o))) ?><?= $o['annee'] !== null ? ' · ' . (int) $o['annee'] : '' ?></span></span>
<?php if ($dans): ?>
            <span class="liste-ajout__deja"><?= $iconeCoche ?>Déjà dans la liste</span>
<?php else: ?>
            <form method="post" action="/suivi/listes/ajouter/">
<?= Csrf::field() ?>
              <input type="hidden" name="liste" value="<?= (int) $liste['id'] ?>">
              <input type="hidden" name="media" value="<?= e((string) $o['media']) ?>">
              <input type="hidden" name="tmdb" value="<?= (int) $o['tmdb_id'] ?>">
              <input type="hidden" name="retour" value="<?= e($retour) ?>">
              <button class="bouton-secondaire" type="submit"><?= View::capture('communaute/icone', ['nom' => 'ajout']) ?><span class="liste-ajout__libelle">Ajouter</span><span class="sr"> <?= e((string) $o['titre']) ?></span></button>
            </form>
<?php endif ?>
          </li>
<?php endforeach ?>
        </ul>
<?php else: ?>
<?php if ($total > 0): ?>
        <p class="champ-aide">Ou depuis la fiche d'un titre : « Ajouter à une liste perso », dans « Ton suivi ».</p>
<?php endif ?>
<?php endif ?>
      </div>
    </details>
    <div class="liste-gestion__outils">
    <details class="liste-gestion__volet" id="modifier" data-fenetre-titre="Modifier ta liste"<?= $saisie !== [] ? ' open' : '' ?>>
      <summary class="liste-gestion__ouvrir">Modifier</summary>
      <form class="formulaire liste-form" method="post" action="/suivi/listes/modifier/">
<?= Csrf::field() ?>
        <input type="hidden" name="liste" value="<?= (int) $liste['id'] ?>">
<?php if (is_string($saisie['message'] ?? null)): ?>
<?php partial('messages', ['messages' => [['message' => $saisie['message'], 'type' => 'erreur']]]) ?>
<?php endif ?>
<?= View::capture('communaute/formulaire-liste', ['prefixe' => 'modifier', 'valeurs' => $valeurs, 'erreurs' => $erreurs]) ?>
        <p class="champ-aide">L'adresse de la liste ne change pas : un lien déjà partagé reste bon.</p>
        <p><button class="bouton" type="submit">Enregistrer</button></p>
      </form>
    </details>
<?php if ($total > 1): ?>
    <a class="liste-gestion__ouvrir liste-gestion__lien" href="<?= e($ranger ? L::adresse($liste) : $retourRanger) ?>#titres"<?= $ranger ? ' aria-current="true"' : '' ?>><?= View::capture('communaute/icone', ['nom' => 'rangement']) ?><?= $ranger ? 'Terminer' : 'Ranger' ?><?= $ranger ? '<span class="sr"> le rangement</span>' : '' ?></a>
<?php endif ?>
    <details class="liste-gestion__volet liste-gestion__volet--danger" data-fenetre-titre="Supprimer ta liste">
      <summary class="liste-gestion__ouvrir">Supprimer</summary>
      <form class="liste-gestion__supprimer" method="post" action="/suivi/listes/supprimer/">
<?= Csrf::field() ?>
        <input type="hidden" name="liste" value="<?= (int) $liste['id'] ?>">
        <p>La liste et son ordre disparaissent<?= $liste['visibilite'] === 'public' ? ', avec ses votes' : '' ?>. Tes titres restent dans ton journal.</p>
        <button class="bouton bouton--danger" type="submit">Supprimer la liste<span class="sr"> « <?= e((string) $liste['nom']) ?> »</span></button>
      </form>
    </details>
    </div>
  </section>
<?php endif ?>
  <section class="liste-perso-page__titres" id="titres" aria-labelledby="t-titres" data-zone="liste-titres" data-zone-json>
    <h2 class="sr" id="t-titres">Titres de la liste</h2>
<?php if ($messageTitres !== null): ?>
<?php partial('messages', ['messages' => [$messageTitres]]) ?>
<?php endif ?>
<?php if ($total === 0): ?>
<?php if ($moi): ?>
    <a class="liste-perso-page__vide" href="#ajout"><span class="liste-perso__case-vide" aria-hidden="true"><?= View::capture('communaute/icone', ['nom' => 'ajout']) ?></span><span>Ta liste est vide : ajoute un premier titre avec la recherche, ou depuis sa fiche.</span></a>
<?php else: ?>
    <p class="liste-genre__etat" role="status">Cette liste est encore vide.</p>
<?php endif ?>
<?php elseif ($ranger): ?>
    <p class="liste-genre__consigne">Monte ou descends chaque titre d'un rang. L'ordre est enregistré à chaque geste.</p>
    <ol class="liste-rangement">
<?php foreach ($titres as $i => $t):
    $o = $t['oeuvre'];
    $nom = $o !== null ? (string) $o['titre'] : 'Fiche à recharger';
    $champs = '<input type="hidden" name="liste" value="' . (int) $liste['id'] . '"><input type="hidden" name="media" value="' . e($t['media']) . '"><input type="hidden" name="tmdb" value="' . (int) $t['tmdb_id'] . '"><input type="hidden" name="retour" value="' . e($retourRanger) . '">';
    $image = $o !== null ? Affiches::attributs('oeuvre', (int) $o['id'], Affiches::AFFICHE_PETITE, $o['affiche'], '3rem') : null;
?>
      <li class="liste-rangement__ligne" id="rang-<?= e($t['media'] . '-' . $t['tmdb_id']) ?>">
        <span class="liste-rangement__rang"><?= (int) $t['rang'] ?></span>
        <span class="affiche affiche--<?= e((string) ($o['type'] ?? 'film')) ?> liste-rangement__affiche"><?php if ($image !== null): ?><img <?= $image ?> alt="" width="92" height="138" loading="lazy" decoding="async"><?php endif ?></span>
        <a class="liste-rangement__nom" href="<?= e(Catalogue::lien((string) ($o['type'] ?? $t['media']), (int) $t['tmdb_id'])) ?>"><?= e($nom) ?></a>
        <span class="liste-rangement__actions">
          <form method="post" action="/suivi/listes/deplacer/"><?= Csrf::field() ?><?= $champs ?><input type="hidden" name="sens" value="haut"><button class="icone-bouton liste-rangement__bouton" type="submit"<?= $i === 0 ? ' disabled' : '' ?>><?= View::capture('communaute/icone', ['nom' => 'haut']) ?><span class="sr">Monter <?= e($nom) ?></span></button></form>
          <form method="post" action="/suivi/listes/deplacer/"><?= Csrf::field() ?><?= $champs ?><input type="hidden" name="sens" value="bas"><button class="icone-bouton liste-rangement__bouton" type="submit"<?= $i === count($titres) - 1 ? ' disabled' : '' ?>><?= View::capture('communaute/icone', ['nom' => 'bas']) ?><span class="sr">Descendre <?= e($nom) ?></span></button></form>
          <form method="post" action="/suivi/listes/retirer/"><?= Csrf::field() ?><?= $champs ?><button class="liste-rangement__retirer" type="submit">Retirer<span class="sr"> <?= e($nom) ?></span></button></form>
        </span>
      </li>
<?php endforeach ?>
    </ol>
<?php else: ?>
<?php if ($total > 1): ?>
    <nav class="liste-genre__filtres onglets-filtre" aria-label="Filtrer les titres">
      <ul>
<?php foreach (L::FILTRES as $cle => $libelle): ?>
        <li><a href="<?= e(L::adresse($liste, $cle)) ?>#titres"<?= $cle === $filtre ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="onglets-filtre__nombre" data-listes-compte="<?= e($cle) ?>"><?= $compte[$cle] ?></span></a></li>
<?php endforeach ?>
      </ul>
    </nav>
<?php endif ?>
<?php if ($titres === []): ?>
    <p class="liste-genre__etat" role="status"><?= $filtre === 'vus' ? 'Aucun titre de cette liste coché pour l\'instant.' : 'Tu as tout vu. Liste complétée !' ?> <a class="lien" href="<?= e(L::adresse($liste)) ?>#titres">Voir toute la liste</a></p>
<?php else: ?>
<?php if ($total > 1): ?>
    <p class="liste-genre__consigne">Touche une affiche pour la cocher.<?= $nombre > count($titres) ? ' Les ' . count($titres) . ' premiers titres sur ' . $nombre . ' sont affichés.' : '' ?></p>
<?php endif ?>
<?php // Un ou deux titres : cartes mises en avant en largeur (affiche, nom, résumé, lien vers la fiche), jamais une affiche seule dans le vide. ?>
<?php $enAvant = count($titres) <= 2; ?>
    <ol class="listes-grille<?= $enAvant ? ' listes-grille--en-avant listes-grille--n' . count($titres) : '' ?>">
<?php foreach ($titres as $t):
    $o = $t['oeuvre'];
    $cle = $t['media'] . ':' . $t['tmdb_id'];
    $etat = L::etat($etats, $t['media'], (int) $t['tmdb_id']);
    $type = (string) ($o['type'] ?? ($t['media'] === 'film' ? 'film' : 'serie'));
    $nom = $o !== null ? (string) $o['titre'] : 'Fiche à recharger';
    $langue = $o !== null ? Catalogue::langueTitre($nom, $o['langue']) : null;
    $image = $o !== null ? Affiches::attributs('oeuvre', (int) $o['id'], ['a185', 'a342', 'a500'], $o['affiche'], $sizes) : null;
    $serie = $t['media'] === 'serie';
    // Nom du bouton : titre, type et année (deux titres homonymes de la liste restent distincts ; listes.js le reprend).
    $precis = $o !== null ? Format::titrePrecis($nom, $type, isset($o['annee']) ? (int) $o['annee'] : null) : $nom;
    $etiquette = $etat['vu'] ? $precis . ', vu. Cocher un nouveau visionnage' : 'Cocher ' . $precis . ($serie ? ' comme vue en entier' : ' comme vu');
?>
      <li class="liste-titre<?= $etat['vu'] ? ' liste-titre--vu' : '' ?>" value="<?= (int) $t['rang'] ?>" data-listes-titre="<?= e($cle) ?>" data-listes-nom="<?= e($precis) ?>">
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'liste-titre__formulaire',
    'champs' => ['media' => $t['media'], 'id' => (int) $t['tmdb_id'], 'portee' => $serie ? 'serie' : 'film'],
    'bouton' => 'liste-titre__cocher',
    'etiquette' => $etiquette,
    'confirmer' => $serie && !$etat['vu'] ? 'Cocher toute la série ?' : null,
    'contenu' => '<span class="affiche affiche--' . e($type) . ' liste-titre__affiche">'
        . ($image !== null ? Affiches::differee('<img ' . $image . ' alt="" width="342" height="513" decoding="async">') : '<span class="affiche__titre" aria-hidden="true">' . e($nom) . '</span>')
        . '<span class="liste-titre__coche" aria-hidden="true">' . $iconeCoche . '<span class="liste-titre__vu">Vu</span></span>'
        . '</span>',
]) ?>
        <span class="liste-titre__ligne">
          <span class="liste-titre__rang" aria-hidden="true"><?= (int) $t['rang'] ?></span>
          <a class="liste-titre__nom" href="<?= e(Catalogue::lien($type, (int) $t['tmdb_id'])) ?>"<?= $langue !== null ? ' lang="' . e($langue) . '"' : '' ?>><?= e($nom) ?></a>
        </span>
        <span class="liste-titre__meta">
<?php if (($o['annee'] ?? null) !== null): ?>
          <span class="p10-sous"><?= (int) $o['annee'] ?></span>
<?php endif ?>
          <span class="statut-titre<?= $etat['statut'] !== null ? ' statut-titre--' . e($etat['statut']) : '' ?>" data-suivi-libelle="<?= e($cle) ?>"><?= e($etat['libelle']) ?></span>
        </span>
<?php if ($enAvant): ?>
<?php if (($o['resume'] ?? null) !== null && trim((string) $o['resume']) !== ''): ?>
        <p class="liste-titre__resume"><?= e((string) $o['resume']) ?></p>
<?php endif ?>
        <a class="lien-fleche liste-titre__fiche" href="<?= e(Catalogue::lien($type, (int) $t['tmdb_id'])) ?>">Voir la fiche<span class="sr"> de <?= e($nom) ?></span><?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php endif ?>
      </li>
<?php endforeach ?>
    </ol>
<?php if ($nombre > count($titres)): ?>
    <p class="liste-genre__tout"><a class="bouton-secondaire" href="<?= e(L::adresse($liste, $filtre, true)) ?>#titres">Tout afficher (<?= $nombre ?> titres)</a></p>
<?php endif ?>
<?php endif ?>
<?php endif ?>
  </section>
</div>
