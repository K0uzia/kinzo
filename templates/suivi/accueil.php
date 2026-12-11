<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Accueil du membre connecté (maquette docs/maquettes/accueil.md, « Refonte 2026-12-06 ») : haut de page plein écran
 * « Pour toi » (partials/oeuvres/heros, socle), avec sous le h1 la ligne « Reprendre » de la série en cours la plus
 * récente (petite affiche, épisode suivant, bouton plein « Vu », zone « reprendre » ; refonte des parcours, accueil.md),
 * puis :
 * - « À cocher » : une carte de reprise par autre série en cours (épisode suivant, progression, bouton « Vu ») ; la
 *   première en carte large en tête, les autres en grille dont le nombre de colonnes laisse la dernière rangée pleine ou presque ;
 *   lignes compactes sur téléphone (suivi.css, « Accueil connecté »). Après une coche, suivi.js met la carte à jour
 *   (data-suivi-champ) et pose la phrase du geste après le formulaire : la carte le confirme en CSS (:has(> .geste)).
 * - « Cette semaine » : chiffres des 7 derniers jours et sorties des 7 prochains jours, côte à côte ; une seule des deux
 *   prend toute la largeur ; aucune, bande masquée.
 * - « À voir » : 6 affiches au plus ; en dessous de 6, une tuile « Ajoute ce qui te tente » remplit la rangée.
 * - Raccourcis : Ce soir, Calendrier, Incontournables, et « Amis » tant que le membre n'a pas d'ami (« Ajoute un ami »).
 * Aucun titre suivi : tendances en haut avec « Remplir en 2 minutes » (bouton plein) et « Importer mon historique »,
 * puis les premiers pas (partials/membre/premiers-pas, App\Suivi\PremiersPas : remplir, ajouter un ami, importer),
 * cochés au fur et à mesure ; ensuite, pendant les 30 premiers jours du compte, sous « À cocher » jusqu'aux trois faits.
 * Des titres vus (ou en pause) mais rien en cours : « Rien en cours ».
 * Zones (zones.js) : « À cocher » et « Cette semaine » (data-zone-json) tenues à jour tout de suite par le JSON d'une
 * coche (cartes, data-suivi-semaine) ; « Reprendre » sans data-zone-json : la page est relue après chaque coche, la série
 * cochée dans « À cocher » devient la plus récente et monte dans le haut, comme au rechargement. Sa carte laisse sa case
 * (liste #a-cocher-cartes, data-geste-case) à la phrase du geste et à « Annuler », à la même hauteur, dès la réponse
 * (suivi.js) : la page ne saute pas vers le haut et la phrase ne bouge plus quand la page est relue.
 * Lien vers Ce soir pour tous (décision du 2026-12-09), « avec tes amis » seulement avec un ami. Récap de l'année : pas
 * pendant les premiers pas d'un compte neuf (rien à raconter), sauf après un import.
 * @var string $pseudo @var string $retour
 * @var list<array{oeuvre: array<string, mixed>, raison: string}> $pourToi
 * @var list<array{oeuvre: array<string, mixed>, etat: array<string, mixed>}> $encours
 * @var list<array<string, mixed>> $avoir @var array{minutes: int, episodes: int, films: int} $semaine
 * @var array<string, int> $statuts nombre de titres suivis par statut
 * @var ?array{remplir: bool, ami: bool, importer: bool} $premiersPas null : rien à montrer @var bool $sansAmi
 */
use App\Calendrier\Calendrier;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Suivi\Suivi;

ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
ob_start();
partial('icone', ['nom' => 'chevron']);
$iconeChevron = (string) ob_get_clean();
$suivis = array_sum($statuts);
$premiersPas = isset($premiersPas) && is_array($premiersPas) ? $premiersPas : null;
$sansAmi = !empty($sansAmi);
$vide = $encours === [] && $avoir === [] && $suivis === 0;
$langue = static fn (array $o): string => ($l = Catalogue::langueTitre($o['titre'] ?? null, $o['langue'] ?? null)) !== null ? ' lang="' . e($l) . '"' : '';
// « Reprendre » dans le haut plein cadre (décision du 2026-12-08, question C) : la série la plus récente et son bouton
// « Vu », dans le premier écran ; elle n'est pas répétée dans « À cocher ».
$reprendre = $encours[0] ?? null;
$encours = array_slice($encours, 1);
ob_start();
?>
<p class="p10-pastille">Salut <?= e($pseudo) ?></p>
<?php if ($vide): ?>
<h1 id="heros-titre">Par quoi tu commences ?</h1>
<p class="heros__intro">Dis Vu ou Pas vu sur les titres les plus connus, et ta liste se remplit. Ou ajoute ce que tout le monde regarde en ce moment.</p>
<p class="heros__actions"><a class="bouton" href="/bienvenue/">Remplir en 2 minutes</a><a class="lien-fleche" href="<?= e(\App\Import\ImportController::page()) ?>">Importer mon historique<?= $iconeChevron ?></a></p>
<?php else: ?>
<h1 id="heros-titre">Pour toi ce soir</h1>
<?php if ($reprendre !== null):
    $o = $reprendre['oeuvre'];
    $s = $reprendre['etat']['suivant'];
    $cleOeuvre = 'serie:' . (int) $o['tmdb_id'];
    $champ = static fn (string $nom): string => ' data-suivi-champ="' . $nom . '" data-suivi-oeuvre="' . e($cleOeuvre) . '"';
    $affiche = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::AFFICHE_PETITE, is_string($o['affiche']) ? $o['affiche'] : null, '3rem');
?>
<div class="heros-reprendre" data-zone="reprendre">
  <a class="heros-reprendre__lien" href="<?= e(Catalogue::lien((string) $o['type'], (int) $o['tmdb_id'])) ?>">
    <span class="affiche affiche--<?= e((string) $o['type']) ?> heros-reprendre__affiche"><?php if ($affiche !== null): ?><img <?= $affiche ?> alt="" width="92" height="138" decoding="async"><?php endif ?></span>
    <span class="heros-reprendre__texte"><span class="heros-reprendre__sur">Reprendre</span><span class="heros-reprendre__nom"<?= $langue($o) ?>><?= e((string) $o['titre']) ?></span><span class="heros-reprendre__suivant"><span class="insecable"<?= $champ('code') ?>><?= e($s['code']) ?></span><?php if ((int) $reprendre['etat']['reste'] > 0): ?> · <span class="insecable"<?= $champ('reste') ?>><?= e(Suivi::reste((int) $reprendre['etat']['reste'])) ?></span><?php endif ?></span></span>
  </a>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'suivant' => true, 'classe' => 'heros-reprendre__coche',
    'champs' => ['media' => 'serie', 'id' => (int) $o['tmdb_id'], 'portee' => 'episode', 'saison' => $s['saison'], 'episode' => $s['episode']],
    'bouton' => 'bouton-vu heros-reprendre__vu',
    'contenu' => $iconeCoche . 'Vu<span class="sr"' . $champ('nom') . '> : ' . e(Format::titrePrecis((string) $o['titre'], (string) $o['type'], isset($o['annee']) ? (int) $o['annee'] : null) . ' ' . $s['code']) . '</span>',
]) ?>
</div>
<?php endif ?>
<p class="heros__intro">Trouvés d'après ce que tu regardes, jamais un titre déjà dans ta liste.</p>
<p><a class="lien-fleche" href="/ce-soir/">Que regarder ce soir<?= $sansAmi ? '' : ' avec tes amis' ?><?= $iconeChevron ?></a></p>
<?= $premiersPas === null || $premiersPas['importer'] ? App\Recap\Recap::raccourci($iconeChevron) : '' ?>
<?php endif ?>
<?php
$accroche = (string) ob_get_clean();
?>
<?php partial('oeuvres/heros', [
    'diapos' => $pourToi, 'nom' => $vide ? 'Tendances de la semaine' : 'Pour toi', 'accroche' => $accroche,
    'variante' => 'membre', 'retour' => $retour,
]) ?>
<?php if ($vide): ?>
<?php partial('membre/premiers-pas', ['faits' => $premiersPas ?? ['remplir' => false, 'ami' => false, 'importer' => false], 'principal' => false, 'titre' => 'Tes premiers pas']) ?>
<?php else: ?>
<?php if ($encours === [] && $reprendre !== null): // une seule série en cours : déjà dans le haut ?>
<?php elseif ($encours === []): ?>
<section class="conteneur suivi-salut" aria-labelledby="t-salut" data-zone="a-cocher" data-zone-json>
  <h2 id="t-salut">Rien en cours</h2>
<?php if ($avoir !== []): ?>
  <p class="p10-sous">Coche un premier épisode ou un film de ta liste, ou <a class="lien" href="/recherche/">cherche un titre</a>.</p>
<?php else: ?>
  <p class="p10-sous">Rien en cours ni à voir pour l'instant. <?= $suivis > 1 ? 'Tes ' . $suivis . ' titres sont rangés' : 'Ton titre est rangé' ?> dans Ma liste : trouve le prochain.</p>
  <div class="p10-actions">
    <a class="bouton" href="/recherche/"><?php partial('icone', ['nom' => 'recherche']) ?>Chercher un titre</a>
    <a class="lien-fleche" href="/liste/">Voir Ma liste<?= $iconeChevron ?></a>
  </div>
<?php endif ?>
</section>
<?php else:
    $n = count($encours);
    // Disposition (suivi.css) : 1 et 2 séries en cartes larges ; 3 et plus, la première en tête puis les autres en grille.
    // Colonnes du reste sur grand écran : 3 ou 4, celle qui laisse le moins de places vides sur la dernière rangée
    // (à égalité, 4) ; deux séries derrière la première : 2 colonnes.
    $autres = $n - 1;
    $colonnes = match (true) {
        $n <= 2 => $n,
        $autres === 2 => 2,
        ((3 - $autres % 3) % 3) < ((4 - $autres % 4) % 4) => 3,
        default => 4,
    };
    $disposition = $n === 1 ? 'reprise--une' : ($n === 2 ? 'reprise--deux' : 'reprise--grille reprise--c' . $colonnes);
    // Téléphone (accueil-compte.css) : la carte en tête sur toute la largeur, les autres en vignettes de 8 rem au plus.
    // Images sous le haut plein cadre, donc hors de la première vue : posées à l'approche (Affiches::differee).
    $tailleUne = '(min-width: 48rem) 52vw, calc(100vw - 2rem)';
    $tailleCarte = $n === 2 ? '(min-width: 80rem) 26vw, (min-width: 48rem) 52vw, 8rem' : '(min-width: 64rem) ' . (int) floor(86 / $colonnes) . 'vw, (min-width: 48rem) 45vw, 8rem';
?>
<section class="conteneur reprise-bloc" aria-labelledby="t-reprendre" data-zone="a-cocher" data-zone-json>
  <div class="titre-ligne"><h2 id="t-reprendre">À cocher</h2><?php if (($statuts['en_cours'] ?? 0) > $n + 1): ?><a class="lien-fleche" href="/liste/?statut=en_cours">Tout voir<span class="sr"> : séries en cours</span><?= $iconeChevron ?></a><?php endif ?></div>
  <ul class="reprise <?= e($disposition) ?>" id="a-cocher-cartes" data-geste-case>
<?php foreach ($encours as $i => $a):
    $o = $a['oeuvre'];
    $et = $a['etat'];
    $s = $et['suivant'];
    $cleOeuvre = 'serie:' . (int) $o['tmdb_id'];
    $une = $i === 0 && $n !== 2;
    $image = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::FOND_CARTE, is_string($o['fond']) ? $o['fond'] : null, $une ? $tailleUne : $tailleCarte);
    $champ = static fn (string $nom): string => ' data-suivi-champ="' . $nom . '" data-suivi-oeuvre="' . e($cleOeuvre) . '"';
?>
    <li class="reprise__carte<?= $une ? ' reprise__carte--une' : '' ?>" data-suivi-carte="<?= e($cleOeuvre) ?>" data-apparition>
      <div class="reprise__corps">
        <a class="reprise__lien" href="<?= e(Catalogue::lien((string) $o['type'], (int) $o['tmdb_id'])) ?>">
          <span class="image169 image169--<?= e((string) $o['type']) ?> reprise__image">
<?php if ($image !== null): ?>
            <?= Affiches::differee('<img ' . $image . ' alt="" width="780" height="439" decoding="async">') ?>
<?php else: ?>
            <span class="image169__titre" aria-hidden="true"><?= e((string) $o['titre']) ?></span>
<?php endif ?>
          </span>
<?php partial('suivi/barre', ['part' => $et['total'] > 0 ? (int) round(100 * $et['vus'] / $et['total']) : 0, 'oeuvre' => $cleOeuvre]) ?>
          <span class="reprise__texte">
<?php if ($une): ?>
            <span class="reprise__surtitre">Aussi en cours</span>
<?php endif ?>
            <span class="reprise__nom"<?= $langue($o) ?>><?= e((string) $o['titre']) ?></span>
            <span class="reprise__suivant"><span class="reprise__code"<?= $champ('code') ?>><?= e($s['code']) ?></span><?php if (($duree = Format::duree($s['duree'] ?? null)) !== ''): ?><span class="reprise__duree"<?= $champ('duree') ?>><?= e($duree) ?></span><?php endif ?></span>
            <span class="reprise__meta"><span class="insecable"><span<?= $champ('vus') ?>><?= (int) $et['vus'] ?></span> / <span<?= $champ('total') ?>><?= (int) $et['total'] ?></span> épisodes</span><?php if ((int) $et['reste'] > 0): ?> · <span class="insecable"<?= $champ('reste') ?>><?= e(Suivi::reste((int) $et['reste'])) ?></span><?php endif ?></span>
          </span>
        </a>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'suivant' => true, 'classe' => 'reprise__coche',
    'champs' => ['media' => 'serie', 'id' => (int) $o['tmdb_id'], 'portee' => 'episode', 'saison' => $s['saison'], 'episode' => $s['episode']],
    // Un seul bouton plein « Vu » sur la page : celui du haut (« Reprendre ») ; ceux d'« À cocher » à contour.
    'bouton' => 'bouton-secondaire reprise__vu',
    'contenu' => $iconeCoche . 'Vu<span class="sr"' . $champ('nom') . '> : ' . e(Format::titrePrecis((string) $o['titre'], (string) $o['type'], isset($o['annee']) ? (int) $o['annee'] : null) . ' ' . $s['code']) . '</span>',
]) ?>
      </div>
    </li>
<?php endforeach ?>
  </ul>
</section>
<?php endif ?>
<?php if ($premiersPas !== null): ?>
<?php partial('membre/premiers-pas', ['faits' => $premiersPas, 'principal' => false, 'titre' => 'Tes premiers pas']) ?>
<?php endif ?>
<?php
// Sorties des 7 prochains jours (maquette, bloc 3) : une ligne par série, jour en ambre ; lien vers le calendrier.
$compte = \App\Membre\MembreAuth::current();
$sorties = $compte !== null ? Calendrier::apercu((int) $compte['id']) : [];
$bilan = $semaine['minutes'] > 0;
?>
<?php if ($bilan || $sorties !== []): ?>
<div class="semaine" data-zone="semaine" data-zone-json>
  <div class="conteneur semaine__grille<?= $bilan && $sorties !== [] ? '' : ' semaine__grille--seule' ?>">
<?php if ($bilan): ?>
    <section class="semaine__bilan" aria-labelledby="t-semaine">
      <div class="titre-ligne"><h2 id="t-semaine">Tes 7 derniers jours</h2><a class="lien-fleche" href="/stats/">Mes stats<?= $iconeChevron ?></a></div>
      <dl class="suivi-semaine">
        <div><dt>regardées</dt><dd class="chiffre" data-suivi-semaine="regardees"><?= e(Format::duree($semaine['minutes'])) ?></dd></div>
        <div><dt data-suivi-semaine="episodesLibelle"><?= $semaine['episodes'] > 1 ? 'épisodes cochés' : 'épisode coché' ?></dt><dd class="chiffre" data-suivi-semaine="episodes"><?= $semaine['episodes'] ?></dd></div>
        <div><dt data-suivi-semaine="filmsLibelle"><?= $semaine['films'] > 1 ? 'films vus' : 'film vu' ?></dt><dd class="chiffre" data-suivi-semaine="films"><?= $semaine['films'] ?></dd></div>
      </dl>
    </section>
<?php endif ?>
<?php if ($sorties !== []): ?>
    <section class="semaine__sorties" aria-labelledby="t-sorties">
      <div class="titre-ligne"><h2 id="t-sorties">Sorties de la semaine</h2><a class="lien-fleche" href="/calendrier/">Calendrier<span class="sr"> : toutes les sorties de tes séries</span><?= $iconeChevron ?></a></div>
      <ul class="agenda">
<?php foreach ($sorties as $s):
    $o = $s['oeuvre'];
    $type = (string) $o['type'];
    $image = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::AFFICHE_PETITE, is_string($o['affiche']) ? $o['affiche'] : null, '4rem');
    $jour = Calendrier::libelleJour((string) $s['date']);
?>
        <li data-apparition>
          <a class="agenda__lien" href="<?= e(Catalogue::lien($type, (int) $o['tmdb_id'])) ?>">
            <span class="affiche affiche--<?= e($type) ?> suivi-affiche agenda__affiche">
<?php if ($image !== null): ?>
              <?= Affiches::differee('<img ' . $image . ' alt="" width="92" height="138" decoding="async">') ?>
<?php endif ?>
            </span>
            <span class="agenda__texte">
              <span class="agenda__nom"<?= $langue($o) ?>><?= e((string) $o['titre']) ?><?= $type === 'anime' ? ' <span class="pastille pastille--anime">Anime</span>' : '' ?></span>
              <span class="p10-sous"><time class="encours__ep" datetime="<?= e((string) $s['date']) ?>"><?= e(mb_strtoupper(mb_substr($jour, 0, 1)) . mb_substr($jour, 1)) ?></time> · <span class="insecable"><?= e(Calendrier::code((int) $s['saison'], $s['debut'], $s['fin'])) ?></span></span>
            </span>
          </a>
        </li>
<?php endforeach ?>
      </ul>
    </section>
<?php endif ?>
  </div>
</div>
<?php endif ?>
<?php if ($avoir !== []):
    $nAvoir = count($avoir);
    // Tuile qui remplit la rangée : colonnes restantes sur 6 (grand écran) et sur 3 (téléphone, 0 : masquée).
    $tuile = $nAvoir < 6 ? ' avoir__tuile--g' . (6 - $nAvoir) . ' avoir__tuile--t' . ((3 - $nAvoir % 3) % 3) : null;
?>
<section class="conteneur avoir-bloc" aria-labelledby="t-avoir">
  <div class="titre-ligne"><h2 id="t-avoir">Dans ta liste À voir</h2><?php if (($statuts['a_voir'] ?? 0) > $nAvoir): ?><a class="lien-fleche" href="/liste/?statut=a_voir">Tout voir<span class="sr"> : titres à voir</span><?= $iconeChevron ?></a><?php endif ?></div>
  <ul class="avoir">
<?php foreach ($avoir as $o):
    $type = (string) $o['type'];
    $image = Affiches::attributs('oeuvre', (int) $o['id'], Affiches::AFFICHE, is_string($o['affiche']) ? $o['affiche'] : null, Affiches::sizesGrille([[0, 3, 0.75], [48, 3, 1.25], [64, 6, 1.25]]));
?>
    <li data-apparition>
      <a class="carte-affiche" href="<?= e(Catalogue::lien($type, (int) $o['tmdb_id'])) ?>">
        <span class="affiche affiche--<?= e($type) ?> suivi-affiche">
<?php if ($image !== null): ?>
          <?= Affiches::differee('<img ' . $image . ' alt="" width="342" height="513" decoding="async">') ?>
<?php else: ?>
          <span class="affiche__titre" aria-hidden="true"><?= e((string) $o['titre']) ?></span>
<?php if ($o['annee'] !== null): ?>
          <span class="affiche__annee" aria-hidden="true"><?= (int) $o['annee'] ?></span>
<?php endif ?>
<?php endif ?>
          <span class="pastille<?= $type !== 'film' ? ' pastille--' . e($type) : '' ?>"><?= e(Format::type($type)) ?></span>
        </span>
        <span class="carte-titre__texte">
          <span class="carte-affiche__nom"<?= $langue($o) ?>><?= e((string) $o['titre']) ?></span>
<?php if ($o['annee'] !== null): ?>
          <span class="p10-sous"><?= (int) $o['annee'] ?></span>
<?php endif ?>
        </span>
      </a>
    </li>
<?php endforeach ?>
<?php if ($tuile !== null): ?>
    <li class="avoir__tuile<?= e($tuile) ?>" data-apparition>
      <p class="avoir__tuile-titre">Ajoute ce qui te tente</p>
      <p class="p10-sous">Un titre ajouté arrive ici, prêt pour ce soir.</p>
      <p class="avoir__tuile-liens"><a class="lien-fleche" href="/recherche/">Chercher un titre<?= $iconeChevron ?></a><a class="lien-fleche" href="/incontournables/">Les incontournables<?= $iconeChevron ?></a></p>
    </li>
<?php endif ?>
  </ul>
</section>
<?php endif ?>
<section class="conteneur raccourcis" aria-labelledby="t-raccourcis">
  <h2 id="t-raccourcis">Et aussi</h2>
  <ul class="raccourcis__grille">
    <li><a class="raccourci" href="/ce-soir/"><span class="raccourci__titre">Ce soir</span><span class="raccourci__texte">Dis qui est là et combien de temps tu as : Kinzo croise les listes de chacun.</span><?= $iconeChevron ?></a></li>
    <li><a class="raccourci" href="/calendrier/"><span class="raccourci__titre">Calendrier</span><span class="raccourci__texte">Les prochains épisodes de tes séries, jour par jour.</span><?= $iconeChevron ?></a></li>
    <li><a class="raccourci" href="/incontournables/"><span class="raccourci__titre">Incontournables</span><span class="raccourci__texte">Les classiques par genre, et ce qu'il te reste à voir.</span><?= $iconeChevron ?></a></li>
<?php // Sans ami (et premiers pas finis ou passés) : Amis n'est lié depuis aucune autre carte de l'accueil. ?>
<?php if ($sansAmi && $premiersPas === null): ?>
    <li><a class="raccourci" href="/amis/"><span class="raccourci__titre">Amis</span><span class="raccourci__texte">Ajoute un ami pour comparer vos goûts.</span><?= $iconeChevron ?></a></li>
<?php endif ?>
  </ul>
</section>
<?php endif ?>
<script src="<?= e(asset('/assets/js/zones.js')) ?>" defer></script>
