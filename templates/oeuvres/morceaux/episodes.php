<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Épisodes d'une saison avec leur coche (F7, F26, F29), refonte du 2026-12-06 (docs/maquettes/fiches.md, point 3).
 * Une carte par épisode : coche (premier élément, ordre du clavier), miniature 16:9 avec le numéro (« EP.01 », décor : le
 * titre porte « Épisode 1 » pour les lecteurs d'écran ; en grand sans image), puis une ligne d'étiquettes « À suivre »
 * (épisode suivant, déplacée par suivi.js avec la classe episode--suivant) et « À venir » (pas encore diffusé), durée et
 * date, et dessous le titre. Disposition (oeuvres.css, demande du 2026-12-09) : miniature en grand en haut de la carte,
 * grille de deux ou trois cartes par rangée sur un écran large ; miniature à gauche sur téléphone ; un résumé ouvert
 * agrandit sa rangée vers le bas seulement.
 * Titres toujours visibles (choix de l'humain du 2026-12-09). Anti-spoiler : image et résumé d'un épisode jamais vu cachés
 * par défaut ; pastille « Afficher » (œil) au centre de la miniature floutée (ou du cadre vide), « Résumé caché » sous le
 * titre ; un clic révèle les deux, puis « Masquer » n'est plus qu'un petit bouton (œil barré) dans un coin de la miniature.
 * Volet (details) sans contenu propre, à côté de la miniature (décor caché aux lecteurs d'écran) : état ouvert ou fermé
 * lu par les lecteurs d'écran, marche sans JavaScript ; le résumé, posé sous le titre, se montre quand le volet est ouvert
 * (oeuvres.css, :has). Réglage « Cacher les spoilers des épisodes pas vus » décoché (App\Membre\Preferences) : tout montré
 * directement, sans pastille. Épisodes déjà vus : résumé derrière « Résumé ».
 * Miniature (image de l'épisode chez TMDB, copiée par Affiches, chargée à l'approche) : nette pour un épisode déjà vu,
 * floutée sinon (décision du 2026-12-08) ; un clic sur elle la révèle aussi (fiche.js), sans rien cocher. Décor (alt vide,
 * aria-hidden) : le titre dit tout.
 * Une coche = un formulaire POST ; recocher un épisode déjà vu demande « Tu l'as revu ? », avec « Pas vu, le décocher »
 * (Suivi::retirer, retour de l'humain du 2026-12-09 ; sans JavaScript, sur la page de la question). data-duree : minutes comptées
 * par suivi.js pour le temps restant de la saison après une coche sans rechargement.
 * @var list<array<string, mixed>> $episodes @var array<string, mixed> $suivi état de Suivi::etatSerie()
 * @var int $tmdb @var int $saison numéro de la saison @var string $retour @var int $dureeDefaut durée d'un épisode sans durée
 * Facultatif : ?string $inscription (visiteur sans compte) : chaque case est un lien vers la création de compte, sans
 * formulaire, qui garde l'épisode (App\Suivi\GesteAttente : coché une fois le compte confirmé, sur cette page) ;
 * string $titreOeuvre (titre et phrase de la fenêtre du compte).
 */
use App\Oeuvres\Affiches;
use App\Oeuvres\Format;
use App\Suivi\GesteAttente;

$cleOeuvre = 'serie:' . $tmdb;
$inscription = isset($inscription) && is_string($inscription) ? $inscription : null;
$titreOeuvre = isset($titreOeuvre) && is_string($titreOeuvre) ? $titreOeuvre : '';
$pageVisiteur = $inscription !== null ? App\Membre\MembreController::retour(current_path()) : null;
$suivant = $inscription === null ? ($suivi['suivant'] ?? null) : null; // visiteur : aucun « À suivre »
// Largeur affichée des miniatures, recopiée de oeuvres.css : liste (largeur du conteneur principal) en trois colonnes dès
// 76,75 rem d'écran, deux dès 36 rem, carte de 0,75 rem de marge intérieure, 1,5 rem entre les colonnes ; sur téléphone,
// 42 % de la carte, sauf l'épisode suivant (toute la carte). Formats jusqu'à 600 px : nets en densité 2.
$sizesGrille = '(min-width: 116.28rem) 30.83rem, (min-width: 76.75rem) calc((86vw - 3rem) / 3 - 1.5rem), (min-width: 69.77rem) calc((86vw - 1.5rem) / 2 - 1.5rem), (min-width: 62rem) 27.75rem, (min-width: 36rem) calc((100vw - 3.5rem) / 2 - 1.5rem), ';
$sizesCarte = $sizesGrille . 'calc(42vw - 1.5rem)';
$sizesSuivant = $sizesGrille . 'calc(100vw - 3.5rem)';
$aujourdhui = date('Y-m-d');
ob_start();
partial('icone', ['nom' => 'coche']);
$iconeCoche = (string) ob_get_clean();
ob_start();
partial('icone', ['nom' => 'oeil']);
$iconeOeil = trim((string) ob_get_clean());
ob_start();
partial('icone', ['nom' => 'oeil-barre']);
$iconeOeilBarre = trim((string) ob_get_clean());
// Réglage du compte « Cacher les spoilers des épisodes pas vus » décoché : tout montré dès le serveur. Visiteur (réglage du
// navigateur, data-pref-spoilers posé par theme.js) : même rendu caché, montré par oeuvres.css et fiche.js.
$spoilers = App\Membre\Preferences::spoilersVisibles();
?>
<ol class="episodes episodes--suivi episodes--fiche" data-suivi-episodes="<?= e($cleOeuvre) ?>">
<?php foreach ($episodes as $ep):
    $n = (int) $ep['numero'];
    $k = $saison . ':' . $n;
    $titre = is_string($ep['titre']) ? $ep['titre'] : '';
    $resume = is_string($ep['resume']) ? $ep['resume'] : '';
    // Résumé repris de l'anglais faute de français (Catalogue::resumesDeSecours) : lang sur le texte, mention en français.
    $resumeHtml = ($ep['resume_langue'] ?? null) === 'en' ? '<span lang="en">' . e($resume) . '</span> (en anglais)' : e($resume);
    $vuPassage = $suivi['vusPassage'][$k] ?? null;
    $dejaVu = isset($suivi['dejaVus'][$k]);
    $estSuivant = $suivant !== null && $suivant['saison'] === $saison && $suivant['episode'] === $n;
    $date = is_string($ep['date_diffusion']) ? $ep['date_diffusion'] : null;
    $avenir = $vuPassage === null && $date !== null && $date > $aujourdhui;
    $duree = is_numeric($ep['duree']) ? (int) $ep['duree'] : null;
    $meta = array_values(array_filter([
        Format::duree($duree),
        $vuPassage !== null ? 'vu le ' . Format::date(substr((string) $vuPassage, 0, 10)) : Format::date($date),
    ]));
    $classes = 'episode' . ($vuPassage !== null ? ' episode--vu' : '') . ($estSuivant ? ' episode--suivant' : '') . ($avenir ? ' episode--avenir' : '');
    // Miniature floutée (épisode pas vu) : copie de 185 px (sizes de 92 px, densité 2 comprise), le flou n'en montre pas
    // plus ; sa vraie taille dans data-sizes, posée par fiche.js quand le volet s'ouvre (« Afficher », clic, coche).
    // Sans JavaScript, une miniature révélée reste celle de 185 px, agrandie.
    $sizes = $estSuivant ? $sizesSuivant : $sizesCarte;
    $montre = $dejaVu || $spoilers;
    $cachee = !$montre && isset($ep['id']) && is_string($ep['image'] ?? null);
    $image = isset($ep['id']) ? Affiches::attributs('episode', (int) $ep['id'], Affiches::EPISODE, is_string($ep['image'] ?? null) ? $ep['image'] : null, $cachee ? '92px' : $sizes) : null;
    $cachee = $image !== null && !$montre;
    if ($cachee && str_contains($image, ' srcset="')) {
        $image .= ' data-sizes="' . e($sizes) . '"';
    }
    // Ce que « Afficher » révèle d'un épisode jamais vu (fin du nom accessible du bouton) ; rien à révéler : pas de bouton.
    $revele = $montre ? '' : match (true) {
        $resume !== '' && $cachee => 'l\'image et le résumé',
        $resume !== '' => 'le résumé',
        $cachee => 'l\'image',
        default => '',
    };
?>
  <li class="<?= $classes ?>" data-duree="<?= $duree ?? (int) $dureeDefaut ?>" data-episode="<?= e($k) ?>">
<?php if ($inscription !== null): ?>
    <div class="episode__coche"><a class="case"<?= GesteAttente::invite('episode-' . $saison . '-' . $n, $pageVisiteur, $titreOeuvre) ?> aria-label="Marquer l'épisode <?= $n ?> comme vu : crée ton compte"><?= $iconeCoche ?></a></div>
<?php else: ?>
<?php partial('suivi/formulaire', [
    'action' => '/suivi/vu/', 'retour' => $retour, 'classe' => 'episode__coche',
    'champs' => ['media' => 'serie', 'id' => $tmdb, 'portee' => 'episode', 'saison' => $saison, 'episode' => $n],
    'bouton' => 'case' . ($vuPassage !== null ? ' case--faite' : ''),
    'etiquette' => $vuPassage !== null ? 'Épisode ' . $n . ' vu. Le revoir ou le décocher' : 'Marquer l\'épisode ' . $n . ' comme vu',
    'contenu' => $iconeCoche,
]) ?>
<?php endif ?>
    <div class="episode__media">
      <div class="episode__vignette<?= $image !== null ? ' episode__vignette--image' : '' ?><?= $cachee ? ' episode__vignette--cachee' : '' ?>" aria-hidden="true"><?php if ($image !== null): ?><img <?= $image ?> alt="" width="300" height="169" loading="lazy"><?php endif ?><span class="episode__num">EP.<?= str_pad((string) $n, 2, '0', STR_PAD_LEFT) ?></span></div>
<?php if ($revele !== ''): ?>
      <details class="episode__cache"><summary><span class="episode__afficher"><?= $iconeOeil ?><span class="episode__mot">Afficher</span><span class="sr"> <?= $revele /* texte fixe ci-dessus */ ?> de l'épisode <?= $n ?></span></span><span class="episode__masquer"><?= $iconeOeilBarre ?><span class="sr">Masquer <?= $revele ?> de l'épisode <?= $n ?></span></span></summary></details>
<?php endif ?>
    </div>
    <div class="episode__corps">
      <p class="episode__ligne"><span class="episode__suivre">À suivre</span><?php if ($avenir): ?><span class="episode__avenir">À venir</span><?php endif ?><?php if ($meta !== []): ?><span class="episode__meta"><?= e(implode(' · ', $meta)) ?></span><?php endif ?></p>
      <p class="episode__titre"><?php if ($titre !== ''): ?><span class="sr">Épisode <?= $n ?> : </span><?= e($titre) ?><?php else: ?>Épisode <?= $n ?><?php endif ?></p>
<?php if ($resume !== '' && $dejaVu): ?>
      <details class="episode__plus"><summary>Résumé<span class="sr"> de l'épisode <?= $n ?></span></summary><p class="episode__resume"><?= $resumeHtml ?></p></details>
<?php elseif ($resume !== '' && $revele !== ''): ?>
      <p class="episode__resume-cache">Résumé caché</p>
      <p class="episode__resume episode__resume--cache"><?= $resumeHtml ?></p>
<?php elseif ($resume !== ''): ?>
      <p class="episode__resume"><?= $resumeHtml ?></p>
<?php endif ?>
    </div>
  </li>
<?php endforeach ?>
</ol>
