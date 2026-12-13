<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Page d'une saison, refonte du 2026-12-06 (docs/maquettes/fiches.md, points 3 et 10) : haut de page plein cadre (fond
 * de la série, comme la fiche), affiche de la saison (au-dessus du titre sur téléphone), invitation courte pour le
 * visiteur, résumé (replié sur téléphone, « Lire tout le résumé »), progression de la saison (mise à jour par suivi.js),
 * puis les épisodes à cocher (anti-spoiler) avec les pastilles des saisons, « Tout cocher la saison », notes et avis,
 * saisons voisines (épisodes spéciaux en dernier).
 * Zones (data-zone, zones.js) : progression du haut, épisodes, notes et avis ; relues après une action sans
 * rechargement (docs/maquettes/fiches.md, « Mise à jour après une action ») ; suivi.js et zones.js demandés au premier geste par
 * site.js (data-suivi-script, data-zones-script), jamais avec la page.
 * Épisodes par pages de OeuvresController::EPISODES_PAR_PAGE (?page=n, retour des épisodes de 2026-12-09 : 61 épisodes
 * et plus d'un coup), précédente, bloc de 5 numéros et suivante comme la recherche, en vrais liens (#episodes : la liste
 * s'ouvre en haut de l'écran, sans JavaScript aussi). Avec JavaScript ([data-page-saison], fiche.js puis saisons.js),
 * une autre page d'épisodes ou une autre saison se relit sans recharger : le contenu de la page est remplacé, l'adresse
 * suit (historique), la pastille utilisée garde sa place à l'écran (aucun saut) ; une autre page d'épisodes amène le haut
 * de la liste sous l'en-tête.
 * @var array<string, mixed> $oeuvre @var array<string, mixed> $saison @var ?int $precedente @var ?int $suivante @var int $page
 * @var array<string, mixed> $suivi état de Suivi::etatSerie() @var string $retour
 * @var bool $visiteur visiteur sans compte (aucune progression, cases en liens vers la création de compte) @var array{inscription: string, connexion: string} $entrees
 */
use App\Core\View;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\OeuvresController;
use App\Suivi\SuiviController;

$id = (int) $oeuvre['tmdb_id'];
$numero = (int) $saison['numero'];
$nom = OeuvresController::nomSaison($numero);
$lienOeuvre = Catalogue::lien((string) $oeuvre['type'], $id);
// Haut de page plein cadre (même scène que la fiche) : fond de la série, son affiche en portrait ; élément principal.
$fond = Affiches::attributs('oeuvre', (int) $oeuvre['id'], Affiches::FOND, is_string($oeuvre['fond']) ? $oeuvre['fond'] : null, '100vw');
$portrait = Affiches::sources('oeuvre', (int) $oeuvre['id'], Affiches::AFFICHE_GRANDE, is_string($oeuvre['affiche']) ? $oeuvre['affiche'] : null, '100vw');
// Affiche de la saison, sinon celle de l'œuvre, en petit à côté du titre.
$affiche = is_string($saison['affiche']) && $saison['affiche'] !== ''
    ? Affiches::attributs('saison', (int) $saison['id'], Affiches::AFFICHE, $saison['affiche'], '(min-width: 48rem) 10rem, 5rem')
    : Affiches::attributs('oeuvre', (int) $oeuvre['id'], Affiches::AFFICHE, is_string($oeuvre['affiche']) ? $oeuvre['affiche'] : null, '(min-width: 48rem) 10rem, 5rem');
$nbEpisodes = count($saison['episodes']);
$meta = array_values(array_filter([
    is_string($saison['date_diffusion']) ? substr($saison['date_diffusion'], 0, 4) : '',
    $nbEpisodes > 0 ? $nbEpisodes . ($nbEpisodes > 1 ? ' épisodes' : ' épisode') : '',
]));
$resume = is_string($saison['resume']) ? $saison['resume'] : '';
$dureeDefaut = (int) ($oeuvre['duree'] ?? 45);
$voisine = static fn (?int $n): ?array => $n === null ? null : ['url' => '/serie/' . $id . '/saison/' . $n . '/', 'titre' => OeuvresController::nomSaison($n)];
// Pages des épisodes : la page demandée (déjà bornée par le contrôleur), bloc de 5 numéros qui la contient.
$parPage = OeuvresController::EPISODES_PAR_PAGE;
$pages = max(1, (int) ceil($nbEpisodes / $parPage));
$page = isset($page) && is_int($page) ? max(1, min($page, $pages)) : 1;
$episodesPage = array_slice($saison['episodes'], ($page - 1) * $parPage, $parPage);
$debutBloc = intdiv($page - 1, 5) * 5 + 1;
$finBloc = min($debutBloc + 4, $pages);
$adressePage = static fn (int $k): string => '/serie/' . $id . '/saison/' . $numero . '/' . ($k > 1 ? '?page=' . $k : '') . '#episodes';
?>
<section class="fiche-heros fiche-heros--saison<?= $fond === null ? ' fiche-heros--sans-image' : '' ?>" aria-labelledby="t-saison">
  <div class="fiche-heros__scene">
<?php if ($fond !== null): ?>
    <picture class="fiche-heros__image">
<?php if ($portrait !== null): ?>
      <source media="<?= e(Affiches::PORTRAIT) ?>" <?= $portrait ?>>
<?php endif ?>
      <img <?= $fond ?> alt="" width="1280" height="720" fetchpriority="high" decoding="async">
    </picture>
<?php endif ?>
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], ...($visiteur ? [] : [['/liste/', 'Ma liste']]), [$lienOeuvre, (string) $oeuvre['titre']], [current_path(), $nom]]]) ?>
    <div class="conteneur fiche-heros__texte oeuvre-saison">
      <div class="affiche affiche--<?= e((string) $oeuvre['type']) ?> oeuvre-saison__affiche">
<?php if ($affiche !== null): ?>
        <img <?= $affiche ?> alt="" width="342" height="513" decoding="async">
<?php endif ?>
      </div>
      <div class="oeuvre-saison__texte">
        <p class="oeuvre-saison__serie"><a href="<?= e($lienOeuvre) ?>"><?= e((string) $oeuvre['titre']) ?></a></p>
        <h1 id="t-saison"><span aria-hidden="true"><?= e($nom) ?></span><span class="sr"><?= e($nom) ?></span></h1>
<?php if ($meta !== []): ?>
        <p class="meta"><?= e(implode(' · ', $meta)) ?></p>
<?php endif ?>
<?= View::capture('oeuvres/morceaux/progression', ['oeuvre' => $oeuvre, 'saison' => $saison, 'suivi' => $suivi, 'visiteur' => $visiteur, 'dureeDefaut' => $dureeDefaut, 'sansMeta' => true]) ?>
<?php if ($visiteur): ?>
        <p class="fiche-heros__invite">Kinzo ne diffuse rien : tu regardes où tu veux, puis tu coches ici. <a href="<?= e($entrees['inscription']) ?>">Crée ton compte gratuit</a> pour cocher tes épisodes et garder tes heures. Déjà un compte&nbsp;? <a href="<?= e($entrees['connexion']) ?>">Se connecter</a></p>
<?php endif ?>
<?php if ($resume !== ''): ?>
        <p class="fiche-heros__resume<?= mb_strlen($resume) > 180 ? ' fiche-heros__resume--long' : '' ?>" id="resume"><?= e($resume) ?></p>
<?php if (mb_strlen($resume) > 180): ?>
        <p class="fiche-heros__suite"><a href="#resume">Lire tout le résumé</a></p>
<?php endif ?>
<?php endif ?>
      </div>
    </div>
  </div>
</section>
<section class="fiche-section fiche-episodes" id="episodes" aria-labelledby="t-episodes" data-zone="episodes" data-page-saison="<?= e($nom . ($pages > 1 ? ', épisodes ' . (int) $episodesPage[0]['numero'] . ' à ' . (int) $episodesPage[count($episodesPage) - 1]['numero'] . ' sur ' . $nbEpisodes : '')) ?>" data-saisons-module="<?= e(asset('/assets/js/saisons.js')) ?>"<?= $visiteur ? '' : ' data-suivi-script="' . e(asset('/assets/js/suivi.js')) . '" data-zones-script="' . e(asset('/assets/js/zones.js')) . '"' ?>>
  <div class="conteneur">
    <div class="fiche-tete" data-apparition>
      <h2 class="oeuvre-saison__titre-episodes" id="t-episodes">Épisodes</h2>
<?php if ($pages > 1): ?>
      <p class="fiche-tete__compte">Épisodes <?= (int) $episodesPage[0]['numero'] ?> à <?= (int) $episodesPage[count($episodesPage) - 1]['numero'] ?> sur <?= $nbEpisodes ?></p>
<?php endif ?>
    </div>
<?= View::capture('oeuvres/morceaux/saisons', ['oeuvre' => $oeuvre, 'ouverte' => $numero, 'suivi' => $suivi, 'visiteur' => $visiteur]) ?>
<?php if ($saison['episodes'] !== []): ?>
<?= View::capture('oeuvres/morceaux/episodes', ['episodes' => $episodesPage, 'suivi' => $suivi, 'tmdb' => $id, 'saison' => $numero, 'retour' => $retour, 'dureeDefaut' => $dureeDefaut, 'inscription' => $visiteur ? $entrees['inscription'] : null, 'titreOeuvre' => (string) $oeuvre['titre']]) ?>
<?php if ($pages > 1): ?>
    <nav class="episodes-pages" aria-label="Pages d'épisodes">
<?php if ($page > 1): ?>
      <a class="bouton-secondaire episodes-pages__pas" href="<?= e($adressePage($page - 1)) ?>" rel="prev" data-page="<?= $page - 1 ?>"><span class="episodes-pages__retour"><?php partial('icone', ['nom' => 'chevron']) ?></span>Précédente</a>
<?php endif ?>
      <ul class="episodes-pages__numeros">
<?php for ($k = $debutBloc; $k <= $finBloc; $k++): ?>
        <li><a href="<?= e($adressePage($k)) ?>" data-page="<?= $k ?>"<?= $k === $page ? ' aria-current="page"' : '' ?>><span class="sr">Page </span><?= $k ?></a></li>
<?php endfor ?>
      </ul>
<?php if ($page < $pages): ?>
      <a class="bouton-secondaire episodes-pages__pas" href="<?= e($adressePage($page + 1)) ?>" rel="next" data-page="<?= $page + 1 ?>">Suivante<?php partial('icone', ['nom' => 'chevron']) ?></a>
<?php endif ?>
    </nav>
<?php endif ?>
<?php if (!$visiteur): ?>
    <div class="fiche-episodes__pied">
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'suivi-tout',
    'champs' => ['media' => 'serie', 'id' => $id, 'portee' => 'saison', 'saison' => $numero],
    'confirmer' => SuiviController::toutCocher($numero) . ' ?', 'date' => 'le-saison-' . $numero,
    'bouton' => 'bouton-secondaire', 'contenu' => e(SuiviController::toutCocher($numero)),
]) ?>
<?php $vusSaison = count(array_filter(array_keys($suivi['vusPassage']), static fn (string $k): bool => str_starts_with($k, $numero . ':'))); ?>
<?php if ($vusSaison > 0): ?>
<?php partial('suivi/retirer', ['tmdb' => $id, 'portee' => 'saison', 'saison' => $numero, 'nombre' => $vusSaison, 'retour' => $retour, 'titre' => (string) $oeuvre['titre']]) ?>
<?php endif ?>
    </div>
<?php endif ?>
<?php else: ?>
    <p class="etat-oeuvres">Pas encore d'épisode annoncé pour cette saison.</p>
<?php endif ?>
  </div>
</section>
<?= $numero > 0 ? App\Avis\Blocs::fiche($oeuvre, $numero, $retour) : '' ?>
<div class="fiche-voisines">
<?php partial('oeuvres/voisines', ['precedent' => $voisine($precedente), 'suivant' => $voisine($suivante), 'nom' => 'Autres saisons']) ?>
</div>
