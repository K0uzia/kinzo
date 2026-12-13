<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Haut de fiche plein cadre (film, série, anime), même scène que le carrousel des accueils : grande image de l'œuvre
 * sur toute la largeur, sous l'en-tête collant, fil d'Ariane, titre, méta, notes et résumé posés sur un voile sombre
 * (dégradé, décision du 2026-12-04) ; la scène reste sombre dans les deux thèmes. Panneau « Ton suivi » posé sur la
 * scène à droite sur grand écran, sous elle sur téléphone. Résumé long replié à 3 lignes sur téléphone, « Lire tout le
 * résumé » l'ouvre sans JavaScript (cible #resume), pour que le panneau remonte vers la première vue.
 * Image : fond de l'œuvre en paysage, affiche en portrait (téléphone) ; élément principal de la page, fetchpriority="high",
 * jamais en chargement différé.
 * Panneau « Ton suivi » (F6 à F8, F29, F35) : état écrit en toutes lettres, bouton principal Vu (film) ou épisode suivant
 * (série), statut, puis l'accès rapide (retour de l'humain du 2026-12-08) : ta note écrite et un lien vers la carte
 * « Ta note » (#note-<id>, juste sous le haut de fiche, templates/avis/fiche.php), « Vu avec » ; enfin « Tout cocher » ou
 * « Revoir la série ». Titre de l'épisode suivant toujours écrit (décision du 2026-12-09).
 * Retirer à tout moment (retour de l'humain du 2026-12-09) : film vu, « Retirer ce visionnage » (le dernier, s'il y en a
 * plusieurs) ; série, « Tout décocher la série » (volet de confirmation, partials/suivi/retirer).
 * Membre (V3) : cœur (favori) et « Ajouter à une liste » en pied de panneau (App\Communaute\Blocs::fiche).
 * data-phrase-bloc et data-phrase-apres (zones.js) : phrase d'un geste dont le formulaire disparaît (dernier épisode)
 * posée sous l'état, près du geste, avec JavaScript ; « Tout cocher la série » : après ce qui prend sa place, à sa hauteur
 * (data-phrase-apres="serie" : « Écrire ton avis » et la phrase du revoir).
 * Visiteur sans compte : le panneau devient une invitation courte ; « Vu », « Ajouter » et « Noter » sont des liens vers
 * la création de compte (fenêtre du compte avec JavaScript), avec retour sur la fiche et le geste demandé, fait une fois
 * le compte confirmé (App\Suivi\GesteAttente). Aucun formulaire, aucune session.
 * @var array<string, mixed> $oeuvre @var list<string> $meta @var list<array{0: string, 1: string}> $etapes fil d'Ariane
 * @var array<string, mixed> $suivi état de Suivi::etatFilm() ou Suivi::etatSerie() @var string $retour
 * @var bool $visiteur @var array{inscription: string, connexion: string} $entrees
 */
use App\Avis\Avis;
use App\Oeuvres\Affiches;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Suivi\Suivi;

$type = (string) $oeuvre['type'];
$titre = (string) $oeuvre['titre'];
$tmdb = (int) $oeuvre['tmdb_id'];
$media = $type === 'film' ? 'film' : 'serie';
$cleOeuvre = $media . ':' . $tmdb;
$fond = is_string($oeuvre['fond']) ? $oeuvre['fond'] : null;
$affiche = is_string($oeuvre['affiche']) ? $oeuvre['affiche'] : null;
$paysage = Affiches::attributs('oeuvre', (int) $oeuvre['id'], Affiches::FOND, $fond, '100vw');
// Saison choisie sur la fiche (?saison=n, facultatif : $saisonAffiche, ligne de la saison) : son affiche remplace celle
// de l'œuvre en portrait ; en paysage, le fond de l'œuvre reste (TMDB n'a pas d'image de saison en paysage).
$portrait = isset($saisonAffiche) && is_array($saisonAffiche)
    ? Affiches::sources('saison', (int) $saisonAffiche['id'], Affiches::AFFICHE_GRANDE, (string) $saisonAffiche['affiche'], '100vw')
    : Affiches::sources('oeuvre', (int) $oeuvre['id'], Affiches::AFFICHE_GRANDE, $affiche, '100vw');
$resume = is_string($oeuvre['resume']) ? $oeuvre['resume'] : '';
$libelle = (string) $suivi['libelle'];
$video = is_array($oeuvre['details']['video'] ?? null) ? $oeuvre['details']['video'] : null;
ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
$suivant = $suivi['suivant'] ?? null;
$visiteur = !empty($visiteur);
// Visiteur : chaque geste mène à la création de compte qui le garde (App\Suivi\GesteAttente, fait à la confirmation) ;
// la fenêtre du compte reprend le titre et la phrase posés ici (data-geste-titre, data-geste-annonce).
$entrees = $visiteur && isset($entrees) && is_array($entrees) ? $entrees : ['inscription' => '', 'gestes' => []];
$invite = static function (string $geste) use ($entrees, $retour, $titre): string {
    $g = App\Suivi\GesteAttente::depuis($geste, App\Membre\MembreController::retour($retour));
    if ($g === null || !isset($entrees['gestes'][$geste])) {
        return ' href="' . e((string) $entrees['inscription']) . '"';
    }
    return ' href="' . e($entrees['gestes'][$geste]) . '" data-geste-titre="' . e('Crée ton compte ' . App\Suivi\GesteAttente::pour($g['geste']) . ' ' . $titre)
        . '" data-geste-annonce="' . e(App\Suivi\GesteAttente::annonce($g)) . '"';
};
?>
<section class="fiche-heros<?= $paysage === null ? ' fiche-heros--sans-image' : '' ?>" aria-labelledby="t-oeuvre">
  <div class="fiche-heros__scene">
<?php if ($paysage !== null): ?>
    <picture class="fiche-heros__image">
<?php if ($portrait !== null): ?>
      <source media="<?= e(Affiches::PORTRAIT) ?>" <?= $portrait ?>>
<?php endif ?>
      <img <?= $paysage ?> alt="" width="1280" height="720" fetchpriority="high" decoding="async">
    </picture>
<?php endif ?>
<?php partial('ariane', ['etapes' => $etapes]) ?>
    <div class="conteneur fiche-heros__texte">
      <p class="fiche-heros__types"><?= Format::pastilles($type, Catalogue::estFilmAnime($oeuvre)) ?></p>
<?php // Titre en capitales par la feuille de style : nom lu depuis une copie en casse normale (une capitale se lit lettre à lettre). ?>
      <h1 id="t-oeuvre"><span aria-hidden="true"><?= Format::mots($titre) ?></span><span class="sr"><?= e($titre) ?></span></h1>
<?php if ($meta !== []): ?>
      <p class="meta"><?= e(implode(' · ', $meta)) ?></p>
<?php endif ?>
<?php partial('oeuvres/notes', ['oeuvre' => $oeuvre]) ?>
<?php // Membre : compteur posé même avant le premier geste (0 épisode vu) ; apparu au premier « Vu » ou « Ajouter », il
      // poussait le panneau de sa hauteur et la page défilait pour garder le bouton, puis revenait après « Annuler ». ?>
<?php if ($media === 'serie' && $suivi['total'] > 0 && ($suivi['ligne'] !== null || !$visiteur)): ?>
      <div class="p10-une__suivi">
        <p class="compteur"><span class="chiffre"><span data-suivi-champ="vus" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= (int) $suivi['vus'] ?></span><small> / <span data-suivi-champ="total" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= (int) $suivi['total'] ?></span></small></span><span class="compteur__libelle">épisodes vus<?php if ($suivi['reste'] > 0): ?>, <span data-suivi-champ="reste" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e(Suivi::reste((int) $suivi['reste'])) ?></span><?php endif ?></span></p>
<?php partial('suivi/barre', ['part' => (int) round(100 * $suivi['vus'] / $suivi['total']), 'oeuvre' => $cleOeuvre]) ?>
      </div>
<?php endif ?>
<?php if ($resume !== ''): ?>
      <p class="fiche-heros__resume<?= mb_strlen($resume) > 180 ? ' fiche-heros__resume--long' : '' ?>" id="resume"><?= e($resume) ?></p>
<?php if (mb_strlen($resume) > 180): ?>
      <p class="fiche-heros__suite"><a href="#resume">Lire tout le résumé</a></p>
<?php endif ?>
<?php endif ?>
<?php if ($video !== null): ?>
      <p class="fiche-heros__actions"><a class="lien-fleche" href="#bande-annonce"><?php partial('icone', ['nom' => 'lecture']) ?>Bande-annonce</a></p>
<?php endif ?>
    </div>
  </div>
  <div class="conteneur fiche-heros__panneau">
<?php if ($visiteur): ?>
  <section class="p10-panneau invitation" aria-labelledby="t-suivi">
    <h2 id="t-suivi"><?= e(match ($type) { 'film' => 'Tu l\'as vu ?', 'anime' => 'Tu le regardes ?', default => 'Tu la regardes ?' }) ?></h2>
    <p class="invitation__texte">Kinzo ne diffuse rien : tu regardes où tu veux, puis tu coches ici. Crée ton compte gratuit pour <?= $media === 'film' ? 'cocher ce film' : 'cocher tes épisodes' ?>, le noter et garder tes heures.</p>
    <a class="bouton-vu bouton-vu--grand"<?= $invite('vu') ?>><?= $iconeCoche ?>Vu<span class="sr"> : <?= e($titre) ?>, crée ton compte pour le cocher</span></a>
    <ul class="invitation__actions">
      <li><a class="bouton-secondaire"<?= $invite('ajout') ?>>Ajouter à Ma liste<span class="sr"> : <?= e($titre) ?>, crée ton compte</span></a></li>
      <li><a class="bouton-secondaire"<?= $invite('note') ?>>Noter<span class="sr"> <?= e($titre) ?>, crée ton compte</span></a></li>
    </ul>
    <p class="invitation__bas">Gratuit, sans pub, sans pistage. Déjà un compte&nbsp;? <a class="lien" href="<?= e($entrees['connexion']) ?>">Se connecter</a></p>
  </section>
<?php else: ?>
  <section class="p10-panneau suivi-panneau" aria-labelledby="t-suivi" data-phrase-bloc>
    <h2 id="t-suivi">Ton suivi</h2>
    <p class="suivi-etat" data-phrase-apres><span class="suivi-etat__valeur" data-suivi-libelle="<?= e($cleOeuvre) ?>"><?= e($libelle !== '' ? $libelle : 'Pas encore dans ta liste') ?></span><?php if ($media === 'film' && $suivi['dates'] !== []): ?> <span class="p10-sous">dernière fois le <?= e(Format::date(substr((string) $suivi['dates'][0], 0, 10))) ?></span><?php endif ?></p>
<?php if ($media === 'film'): ?>
    <div class="p10-panneau__suivant">
      <p class="p10-panneau__libelle"><?= $suivi['fois'] > 0 ? 'À cocher à chaque visionnage' : 'À cocher une fois vu' ?></p>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'champs' => ['media' => 'film', 'id' => $tmdb, 'portee' => 'film'],
    'bouton' => 'bouton-vu bouton-vu--grand', 'date' => 'le-film',
    'contenu' => $iconeCoche . e($suivi['fois'] > 0 ? 'Revu' : 'Vu') . '<span class="sr"> : ' . e($titre) . '</span>',
]) ?>
<?php if ($suivi['fois'] > 0): ?>
      <p class="p10-sous">Tu l'as revu ? Chaque visionnage s'ajoute à tes heures.</p>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/retirer/', 'retour' => $retour, 'classe' => 'suivi-retirer-film', 'champs' => ['media' => 'film', 'id' => $tmdb, 'portee' => 'film'],
    'bouton' => 'lien suivi-retirer__ouvrir',
    'contenu' => e($suivi['fois'] > 1 ? 'Retirer le dernier visionnage' : 'Pas vu ? Retirer ce visionnage') . '<span class="sr"> : ' . e($titre) . ', vu le ' . e(Format::date(substr((string) $suivi['dates'][0], 0, 10))) . '</span>',
]) ?>
<?php endif ?>
    </div>
<?php elseif ($suivant !== null): ?>
    <div class="p10-panneau__suivant">
      <p class="p10-panneau__libelle"><?= $suivi['vus'] > 0 ? 'Prochain épisode à cocher' : 'Premier épisode à cocher' ?></p>
      <p class="vedette__ep"><strong data-suivi-champ="code" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e($suivant['code']) ?></strong> <span data-suivi-champ="titre" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e($suivant['titre'] ?? '') ?></span> <span class="vedette__duree" data-suivi-champ="duree" data-suivi-oeuvre="<?= e($cleOeuvre) ?>"><?= e(Format::duree((int) $suivant['duree'])) ?></span></p>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'suivant' => true,
    'champs' => ['media' => 'serie', 'id' => $tmdb, 'portee' => 'episode', 'saison' => $suivant['saison'], 'episode' => $suivant['episode']],
    'bouton' => 'bouton-vu bouton-vu--grand',
    'contenu' => $iconeCoche . 'Vu<span class="sr" data-suivi-champ="nom" data-suivi-oeuvre="' . e($cleOeuvre) . '"> : ' . e(Format::titrePrecis($titre, $type, isset($oeuvre['annee']) ? (int) $oeuvre['annee'] : null) . ' ' . $suivant['code']) . '</span>',
]) ?>
    </div>
<?php elseif ($suivi['complet']): $pronom = $type === 'anime' ? 'le' : 'la'; ?>
<?php // Mêmes lignes que l'épisode à cocher (étiquette, ligne, grand bouton) : le panneau garde sa hauteur quand la
      // dernière coche finit la série, et la retrouve après « Annuler ». ?>
    <div class="p10-panneau__suivant">
      <p class="p10-panneau__libelle">Tout est coché</p>
      <p class="vedette__ep"><strong><?= (int) $suivi['vus'] ?> sur <?= (int) $suivi['total'] ?></strong> <?= $suivi['total'] > 1 ? 'épisodes vus' : 'épisode vu' ?></p>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/revoir/', 'retour' => $retour, 'champs' => ['id' => $tmdb],
    'bouton' => 'bouton-secondaire suivi-revoir', 'contenu' => 'Je ' . $pronom . ' revois<span class="sr"> : ' . e($titre) . '</span>',
]) ?>
    </div>
<?php endif ?>
<?php partial('suivi/statut', ['media' => $media, 'tmdb' => $tmdb, 'statut' => $suivi['statut'], 'retour' => $retour, 'id' => 'statut-' . $tmdb]) ?>
<?php $vuAvec = App\Social\VuAvec::ligne($media, $tmdb, $retour, $titre); ?>
<?php if ($suivi['ligne'] !== null): $maNote = $suivi['ligne']['note']; ?>
    <p class="p10-sous"><?php if ($maNote !== null): ?>Ta note : <?= e(Avis::chiffre($maNote)) ?> sur 5. <a class="lien" href="#note-<?= $tmdb ?>">Changer<span class="sr"> ta note</span></a><?php else: ?><a class="lien" href="#note-<?= $tmdb ?>">Noter<span class="sr"> <?= e($titre) ?></span></a><?php endif ?></p>
<?= $vuAvec ?>
<?php elseif ($media === 'serie' && $suivi['total'] > 0): ?>
<?php // Série pas encore dans Ma liste : « Noter » et « Vu avec un ami ? » n'arrivent qu'avec le premier geste ; leur place
      // est tenue par ce qu'ils permettront, à leur hauteur (suivi.css) : le panneau ne grandit pas, la liste dessous ne
      // bouge pas. ?>
    <p class="p10-sous suivi-panneau__place<?= $vuAvec !== '' ? ' suivi-panneau__place--amis' : '' ?>"><?= e($vuAvec !== ''
        ? ($type === 'anime' ? 'Une fois dans ta liste, tu pourras le noter et dire avec qui tu l\'as vu.' : 'Une fois dans ta liste, tu pourras la noter et dire avec qui tu l\'as vue.')
        : ($type === 'anime' ? 'Note-le une fois dans ta liste.' : 'Note-la une fois dans ta liste.')) ?></p>
<?php endif ?>
<?php if ($media === 'serie' && $suivant !== null): ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'suivi-tout',
    'champs' => ['media' => 'serie', 'id' => $tmdb, 'portee' => 'serie'],
    'confirmer' => 'Tout cocher ' . $titre . ' ?', 'date' => 'le-serie',
    'bouton' => 'lien suivi-tout__bouton', 'contenu' => 'Tout cocher la série',
]) ?>
<?php elseif ($media === 'serie' && $suivi['complet']): // À la place de « Tout cocher la série », à sa hauteur (suivi.css) : ce qui sert une fois la série finie. ?>
<?php $monAvis = ($m = App\Membre\MembreAuth::current()) !== null ? Avis::mien((int) $m['id'], 'serie', $tmdb, 0) : null; ?>
    <div class="suivi-panneau__fin" data-phrase-apres="serie">
      <a class="lien suivi-tout__bouton" href="#avis-moi"><?= ($monAvis['texte'] ?? null) !== null ? 'Relire ton avis' : 'Écrire ton avis' ?><span class="sr"> sur <?= e($titre) ?></span></a>
      <p class="p10-sous">Je <?= $pronom ?> revois : les cases repartent de zéro, tes passages restent comptés.</p>
    </div>
<?php endif ?>
<?php if ($media === 'serie' && $suivi['vusPassage'] !== []): ?>
<?php partial('suivi/retirer', ['tmdb' => $tmdb, 'portee' => 'serie', 'saison' => null, 'nombre' => count($suivi['vusPassage']), 'retour' => $retour, 'titre' => $titre]) ?>
<?php elseif ($media === 'serie' && $suivi['total'] > 0): // Place vide de « Tout décocher la série », qui arrive avec la première coche. ?>
    <div class="suivi-panneau__place suivi-panneau__place--retirer" aria-hidden="true"></div>
<?php endif ?>
<?= App\Communaute\Blocs::fiche($oeuvre, $retour) ?>
<?= App\Suivi\Geste::zone($cleOeuvre) ?>
  </section>
<?php endif ?>
  </div>
</section>
