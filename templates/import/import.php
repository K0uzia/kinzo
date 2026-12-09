<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Importer mon historique (F16, F17, P5) : sous Réglages. Sources : Letterboxd, TV Time, MyAnimeList. Trois états : aucun import (formulaire d'envoi et marche à suivre),
 * import en cours (avancement, Continuer, titres à vérifier, Arrêter), import fini (compte rendu et titres non importés,
 * puis formulaire d'envoi). Sans JavaScript ; un seul bouton principal par écran.
 * @var ?array<string, mixed> $import dernier import du membre @var ?array<string, mixed> $bilan Import::bilan()
 * @var int $octets taille permise @var string $page adresse de la page
 */
use App\Core\Csrf;
use App\Import\Formats;
use App\Import\ImportController;
use App\Membre\MembreMails as M;
use App\Oeuvres\Catalogue;

$enCours = $import !== null && $import['etat'] === 'en_cours';
$nombre = static fn (int $n): string => number_format($n, 0, ',', "\u{202F}");
$pluriel = static fn (int $n, string $un, string $plusieurs): string => $nombre($n) . ' ' . ($n > 1 ? $plusieurs : $un);
$ico = static fn (string $d): string => '<svg class="mbr-ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $d . '"/></svg>';
$source = $import !== null ? (Formats::SOURCES[$import['source']] ?? '') : '';
$aVerifier = $bilan['a_verifier'] ?? [];
// Bouton principal : Continuer tant qu'il reste du travail automatique ; sinon Enregistrer mes choix.
$continuer = $enCours && ($bilan['reste'] ?? 0) > 0;
// Titres non importés regroupés par raison : la raison en tête, puis les titres qu'elle touche et le nombre de lignes.
$nonImportes = [];
foreach ($bilan['non_importes'] ?? [] as $n) {
    $r = (string) $n['raison'];
    $nonImportes[$r] ??= ['raison' => $r, 'titres' => [], 'lignes' => 0];
    $nonImportes[$r]['titres'][] = (string) $n['titre'] . ($n['annee'] !== null ? ' (' . (int) $n['annee'] . ')' : '');
    $nonImportes[$r]['lignes'] += (int) $n['n'];
}
uasort($nonImportes, static fn (array $a, array $b): int => $b['lignes'] <=> $a['lignes']);
ob_start();
partial('icone', ['nom' => 'chevron']);
$chevron = (string) ob_get_clean();
?>
<div class="mbr mbr--compte imp">
<?php partial('ariane', ['etapes' => [['/', 'Accueil'], [M::page(), 'Réglages'], [$page, 'Importer']]]) ?>
  <header class="profil-entete mbr-bandeau">
<?php if (isset($membre['avatar'])): ?>
    <span class="avatar profil-entete__avatar"><?php partial('avatar', ['avatar' => (string) $membre['avatar']]) ?></span>
<?php endif ?>
    <div class="profil-entete__texte">
      <h1>Importer mon historique</h1>
      <p class="profil-entete__meta"><span>Letterboxd, TV Time, MyAnimeList.</span></p>
    </div>
  </header>
  <p class="mbr-section__intro imp-intro">Tu viens de TV Time, de Letterboxd ou de MyAnimeList&nbsp;? Envoie ton export, Kinzo remplit ta liste.</p>
  <div class="imp-sections">

<?php if ($enCours): ?>
    <section class="mbr-section imp-avance" aria-labelledby="t-avance">
      <h2 class="mbr-section__titre" id="t-avance"><?= $continuer || $aVerifier === [] ? 'Import ' . ($source !== '' ? 'depuis ' . e($source) . ' ' : '') . 'en cours' : 'Il ne reste que tes choix' ?></h2>
      <p class="imp-avance__chiffre"><span class="chiffre"><?= (int) $bilan['part'] ?>&nbsp;%</span> <span class="imp-avance__detail"><?= $nombre((int) $bilan['faites']) ?> lignes traitées sur <?= $nombre((int) $import['nb_lignes']) ?></span></p>
      <?php partial('suivi/barre', ['part' => (int) $bilan['part'], 'oeuvre' => 'import']) ?>
      <ul class="imp-compte">
        <li><strong><?= $nombre($bilan['lignes']['importe']) ?></strong> importées</li>
        <li><strong><?= $nombre($bilan['lignes']['deja']) ?></strong> déjà dans ton suivi</li>
        <li><strong><?= $nombre($bilan['lignes']['non_importe']) ?></strong> non importées</li>
<?php if ($bilan['a_chercher'] > 0): ?>
        <li><strong><?= $nombre($bilan['a_chercher']) ?></strong> titres encore à chercher chez TMDB</li>
<?php endif ?>
      </ul>
<?php if ($continuer): ?>
      <p class="mbr-section__intro">L'import avance tout seul, par petits lots, toutes les quelques minutes&nbsp;: tu peux fermer cette page et revenir plus tard. Pour aller plus vite, continue à la main.</p>
<?php elseif ($aVerifier !== []): ?>
      <p class="mbr-section__intro">Tout le reste est fait. Il ne manque que tes choix pour les titres à vérifier, juste en dessous.</p>
<?php endif ?>
      <div class="mbr-actions">
<?php if ($continuer): ?>
        <form method="post" action="<?= e($page . 'continuer/') ?>">
          <?= Csrf::field() ?>
          <button class="bouton" type="submit">Continuer l'import</button>
        </form>
<?php endif ?>
        <form method="post" action="<?= e($page . 'arreter/') ?>">
          <?= Csrf::field() ?>
          <button class="bouton-secondaire bouton--danger" type="submit">Arrêter l'import</button>
        </form>
      </div>
      <p class="champ-aide">Arrêter garde tout ce qui est déjà importé&nbsp;; le reste n'est pas importé.</p>
    </section>

<?php if ($aVerifier !== []): ?>
    <section class="mbr-section" id="a-verifier" aria-labelledby="t-verifier">
      <h2 class="mbr-section__titre" id="t-verifier">À vérifier <span class="imp-nombre">(<?= $nombre((int) $bilan['nb_a_verifier']) ?>)</span></h2>
      <p class="mbr-section__intro">Plusieurs titres de TMDB correspondent. Choisis le bon, ou «&nbsp;Aucun de ceux-là&nbsp;»&nbsp;: Kinzo ne devine jamais à ta place.<?= $bilan['nb_a_verifier'] > count($aVerifier) ? ' Les suivants s\'afficheront ensuite.' : '' ?></p>
      <form class="mbr-form" method="post" action="<?= e($page . 'verifier/') ?>">
        <?= Csrf::field() ?>
<?php foreach ($aVerifier as $t):
        $tid = (int) $t['id'];
        $type = $t['media'] === 'film' ? 'film' : 'serie';
?>
        <fieldset class="mbr-choix imp-choix">
          <legend class="mbr-choix__titre"><?= e((string) $t['titre']) ?><?php if ($t['annee'] !== null): ?> <span class="imp-annee">(<?= (int) $t['annee'] ?>)</span><?php endif ?> <span class="imp-type"><?= $type === 'film' ? 'film' : 'série' ?></span></legend>
<?php foreach ($t['choix'] as $c): $rid = 'c-' . $tid . '-' . (int) $c['id']; ?>
          <div class="mbr-case mbr-case--radio imp-candidat">
            <input type="radio" id="<?= e($rid) ?>" name="choix[<?= $tid ?>]" value="<?= (int) $c['id'] ?>">
            <label for="<?= e($rid) ?>"><?= e((string) $c['titre']) ?><?php if ($c['annee'] !== null): ?> (<?= (int) $c['annee'] ?>)<?php endif ?><?php if (is_string($c['titre_original'] ?? null) && $c['titre_original'] !== '' && $c['titre_original'] !== $c['titre']): ?>, titre original <?= e($c['titre_original']) ?><?php endif ?></label>
            <a class="imp-candidat__fiche" href="<?= e(Catalogue::lien($type, (int) $c['id'])) ?>" target="_blank" rel="noopener">Voir la fiche<span class="sr"> de <?= e((string) $c['titre']) ?> (nouvel onglet)</span></a>
          </div>
<?php endforeach ?>
          <div class="mbr-case mbr-case--radio imp-candidat">
            <input type="radio" id="c-<?= $tid ?>-aucun" name="choix[<?= $tid ?>]" value="aucun">
            <label for="c-<?= $tid ?>-aucun">Aucun de ceux-là</label>
          </div>
        </fieldset>
<?php endforeach ?>
        <div class="mbr-actions"><button class="<?= $continuer ? 'bouton-secondaire' : 'bouton' ?>" type="submit">Enregistrer mes choix</button></div>
      </form>
    </section>
<?php endif ?>

<?php else: ?>
<?php if ($import !== null && $bilan !== null): ?>
    <section class="mbr-section imp-bilan" aria-labelledby="t-bilan">
      <h2 class="mbr-section__titre" id="t-bilan"><?= $import['etat'] === 'arrete' ? 'Import arrêté' : 'Import terminé' ?><?= $source !== '' ? ' (' . e($source) . ')' : '' ?></h2>
      <p class="imp-avance__chiffre"><span class="chiffre"><?= $nombre($bilan['lignes']['importe']) ?></span> <span class="imp-avance__detail"><?= $bilan['lignes']['importe'] > 1 ? 'lignes importées' : 'ligne importée' ?></span></p>
      <ul class="imp-compte">
        <li><strong><?= $nombre($bilan['lignes']['deja']) ?></strong> déjà dans ton suivi</li>
        <li><strong><?= $nombre($bilan['lignes']['non_importe']) ?></strong> non importées</li>
      </ul>
      <p class="imp-bilan__liste"><a class="lien" href="/liste/">Voir ma liste</a></p>
      <p class="mbr-section__intro">Une ligne, c'est un visionnage, une note, un statut ou un titre à voir. Un nouvel envoi du même fichier ne double rien.</p>
<?php if (($bilan['sans_date'] ?? 0) > 0 || ($bilan['ecarts'] ?? []) !== []): ?>
      <h3 class="imp-sous-titre">À savoir</h3>
      <ul class="imp-savoir">
<?php if (($bilan['sans_date'] ?? 0) > 0): ?>
        <li>Sans date dans ton export&nbsp;: <?= e($pluriel((int) $bilan['sans_date'], 'visionnage, compté', 'visionnages, comptés')) ?> dans tes totaux mais pas dans les périodes (7 derniers jours, mois, année, défis, récap).</li>
<?php endif ?>
<?php foreach ($bilan['ecarts'] ?? [] as $x): ?>
        <li><strong><?= e((string) $x['titre']) ?><?php if ($x['annee'] !== null): ?> (<?= (int) $x['annee'] ?>)<?php endif ?></strong>, saison cochée en entier&nbsp;: <?= e(rtrim(str_replace(', cochée en entier', '', (string) $x['raison']), '.')) ?>.</li>
<?php endforeach ?>
      </ul>
<?php endif ?>
<?php if ($bilan['non_importes'] !== []): ?>
      <h3 class="imp-sous-titre">Titres non importés</h3>
      <p class="champ-aide">Ajoute-les à la main depuis la recherche si tu les retrouves.<?= $bilan['nb_non_importes'] > count($bilan['non_importes']) ? ' Voici les ' . count($bilan['non_importes']) . ' premiers sur ' . $nombre((int) $bilan['nb_non_importes']) . '.' : '' ?></p>
      <ul class="imp-liste">
<?php foreach ($nonImportes as $g): ?>
        <li><span class="imp-liste__tete"><span class="imp-liste__titre"><?= e(implode(', ', array_unique($g['titres']))) ?></span> <span class="imp-liste__compte"><?= e($pluriel($g['lignes'], 'ligne', 'lignes')) ?></span></span>
          <span class="imp-liste__raison"><?= e($g['raison']) ?></span></li>
<?php endforeach ?>
      </ul>
<?php endif ?>
    </section>
<?php endif ?>

    <section class="mbr-section" id="envoyer" aria-labelledby="t-envoyer">
      <h2 class="mbr-section__titre" id="t-envoyer"><?= $import !== null ? 'Envoyer un autre export' : 'Envoyer mon export' ?></h2>
      <p class="mbr-section__intro">Où trouver ton export&nbsp;? Ouvre ton service&nbsp;:</p>
      <div class="imp-sources">
        <details class="imp-source">
          <summary><span>Letterboxd <span class="imp-source__resume">archive ZIP, films</span></span><?= $chevron ?></summary>
          <div class="imp-source__contenu">
          <ol class="mbr-etapes">
            <li>Sur letterboxd.com, ouvre Settings, puis Data, puis Export your data.</li>
            <li>Envoie ici l'archive ZIP reçue, telle quelle.</li>
          </ol>
          <p class="champ-aide">Repris&nbsp;: films vus (avec leurs dates et tes revisionnages), notes, liste à voir.</p>
          </div>
        </details>
        <details class="imp-source">
          <summary><span>TV Time <span class="imp-source__resume">fichiers CSV, séries et films</span></span><?= $chevron ?></summary>
          <div class="imp-source__contenu">
          <ol class="mbr-etapes">
            <li>Ouvre l'archive de tes données reçue de TV Time, avec son mot de passe.</li>
            <li>Envoie ici <span class="imp-fichier">tracking-prod-records-v2.csv</span> (tes épisodes) et <span class="imp-fichier">tracking-prod-records.csv</span> (tes films), ou <span class="imp-fichier">seen_episode.csv</span> pour un export ancien.</li>
          </ol>
          <p class="champ-aide">Repris&nbsp;: épisodes vus, films vus et films à voir. Les autres fichiers de l'archive ne sont jamais lus.</p>
          </div>
        </details>
        <details class="imp-source">
          <summary><span>MyAnimeList <span class="imp-source__resume">fichier .xml.gz, anime</span></span><?= $chevron ?></summary>
          <div class="imp-source__contenu">
          <ol class="mbr-etapes">
            <li>Connecté à MyAnimeList, ouvre la <a href="https://myanimelist.net/panel.php?go=export">page d'export</a>, choisis Anime List, puis Export My List.</li>
            <li>Envoie ici le fichier <span class="imp-fichier">.xml.gz</span> reçu, tel quel, sans l'ouvrir.</li>
          </ol>
          <p class="champ-aide">Repris&nbsp;: épisodes vus, statut, notes et anime à voir. Un épisode sans date dans ton export est daté du jour de l'import.</p>
          </div>
        </details>
      </div>
      <form class="mbr-form" method="post" action="<?= e($page) ?>" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <div class="champ">
          <label for="i-fichiers">Fichiers d'export</label>
          <input type="file" id="i-fichiers" name="fichiers[]" accept=".zip,.csv,.xml,.gz,application/zip,text/csv,application/gzip,application/xml,text/xml" multiple required aria-describedby="i-fichiers-aide">
          <p class="champ-aide" id="i-fichiers-aide">Archive ZIP, fichiers CSV ou fichier .xml.gz d'un seul service, <?= e(ImportController::mo($octets)) ?> au plus en tout.</p>
        </div>
        <div class="mbr-actions"><button class="bouton" type="submit">Envoyer</button></div>
      </form>
      <p class="champ-aide">Les fichiers sont lus une seule fois puis oubliés&nbsp;; seuls tes visionnages, notes et titres à voir restent dans ton suivi. Les titres sont retrouvés chez TMDB sans y envoyer aucune donnée sur toi.</p>
    </section>
<?php endif ?>

    <p class="imp-retour"><a class="lien" href="<?= e(M::page()) ?>">Retour aux réglages</a></p>
  </div>
</div>
