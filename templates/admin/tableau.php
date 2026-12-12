<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Tableau de bord de l'administration (/admin/, maquette docs/maquettes/admin/maquette/index.html) : « À traiter » (une
 * ligne par alerte, la plus grave d'abord, un seul bouton principal), bandeau de six indicateurs avec leur évolution
 * écrite, deux graphiques sur 30 jours (SVG rendu par le serveur, tableau de données), état des services en tuiles,
 * activité récente. Ordre repris de sections/admin-accueil. Vraies données seulement (App\Admin\Indicateurs).
 * @var list<array{niveau: string, texte: string, lien: string, action: string}> $alertes
 * @var array<string, int> $compteurs @var array{attente: int, abandonnes: int} $nombres @var ?array<string, mixed> $cron
 * @var array<string, mixed> $sauvegarde @var array<string, ?int> $membres @var array<string, mixed> $semaine
 * @var array{jours: list<string>, inscriptions: list<int>, actifs: list<int>, coches: list<int>} $series
 * @var array<string, mixed> $tmdb @var array<string, mixed> $notifications @var list<array<string, mixed>> $journal
 */
use App\Admin\Format;
use App\Admin\Icones;
use App\Admin\MembresController;
use App\Admin\Tuiles;
use App\Core\View;

$ico = static fn (string $nom): string => Icones::svg($nom);
$nb = static fn (int $v): string => number_format($v, 0, ',', "\u{202F}");
$n = count($alertes);
$erreurs = count(array_filter($alertes, static fn (array $a): bool => $a['niveau'] === 'erreur'));
$jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$maintenant = ucfirst($jours[(int) date('w')]) . ' ' . date('j') . (date('j') === '1' ? 'er' : '') . ' ' . $mois[(int) date('n') - 1] . ', ' . Format::heure(date('Y-m-d H:i:s'));
$resume = $n === 0 ? 'Tout va bien.' : ($n > 1 ? $n . ' choses demandent ton attention' : 'Une chose demande ton attention') . ($erreurs > 0 ? ($erreurs > 1 ? ', dont ' . $erreurs . ' erreurs.' : ', dont 1 erreur.') : '.');
// Évolution écrite : [classe, icône, texte HTML].
$evolution = static function (int $maintenant, int $avant, string $unite = '') use ($nb): array {
    $d = $maintenant - $avant;
    return [$d > 0 ? 'hausse' : 'neutre', $d > 0 ? 'hausse' : ($d < 0 ? 'baisse' : 'stable'), '<strong>' . ($d > 0 ? '+' . $nb($d) : $nb($maintenant)) . '</strong> contre ' . $nb($avant) . ' la semaine d\'avant'];
};
$total = (int) $membres['confirmes'] + (int) $membres['attente'];
$s = $semaine;
$indicateurs = [
    ['Membres', $nb($total), (int) $membres['confirmes'] . ' confirmé' . ($membres['confirmes'] > 1 ? 's' : '') . ', ' . (int) $membres['attente'] . ' en attente',
        $s['inscriptions7'] > 0 ? ['hausse', 'hausse', '<strong>+' . (int) $s['inscriptions7'] . '</strong> cette semaine'] : ['neutre', 'stable', 'aucune inscription cette semaine']],
    ['Actifs sur 7 jours', $nb((int) $membres['actifs7']), ($membres['confirmes'] > 0 ? (int) round(100 * $membres['actifs7'] / $membres['confirmes']) : 0) . "\u{00A0}% des comptes confirmés", ['neutre', 'stable', 'connectés au moins une fois']],
    ['Inscriptions, 7 jours', $nb((int) $s['inscriptions7']), $s['derniereInscription'] !== null ? 'dernière le ' . Format::jour((string) $s['derniereInscription']) : 'aucune pour l\'instant', $evolution((int) $s['inscriptions7'], (int) $s['inscriptionsAvant'])],
    ['Coches, 7 jours', $nb((int) $s['coches7']), 'dont ' . (int) $s['cochesAujourdhui'] . ' aujourd\'hui', $evolution((int) $s['coches7'], (int) $s['cochesAvant'])],
    ['E-mails envoyés, 7 jours', $nb((int) $compteurs['semaine']), (int) $compteurs['aujourdhui'] . ' aujourd\'hui',
        $nombres['abandonnes'] > 0 ? ['attention', 'attention', '<strong>' . (int) $nombres['abandonnes'] . '</strong> abandonné' . ($nombres['abandonnes'] > 1 ? 's' : '')] : ['neutre', 'ok', 'aucun abandonné']],
    ['Signalements', $nb((int) $s['signalements']), 'à décider',
        $s['signalements'] > 0 && $s['signalementPremier'] !== null ? ['attention', 'horloge', 'le plus ancien depuis <strong>' . e(Format::duree(time() - (int) strtotime((string) $s['signalementPremier']))) . '</strong>'] : ['neutre', 'ok', 'rien à décider']],
];
$j0 = Format::jour($series['jours'][0]);
$j1 = Format::jour($series['jours'][count($series['jours']) - 1]);
$periode = '30 derniers jours, du ' . e(preg_replace('/ \d{4}$/', '', $j0)) . ' au ' . e(preg_replace('/ \d{4}$/', '', $j1));
$sommeIns = array_sum($series['inscriptions']);
$sommeCoches = array_sum($series['coches']);
$pic = $sommeCoches > 0 ? array_search(max($series['coches']), $series['coches'], true) : false;
$tuiles = [
    ['Tâche planifiée', '/admin/systeme/#tache', 'tache', Tuiles::tache($cron)],
    ['Sauvegardes', '/admin/systeme/#sauvegardes', 'base', Tuiles::sauvegardes($sauvegarde)],
    ['Données de TMDB', '/admin/systeme/#tmdb', 'film', Tuiles::tmdb($tmdb)],
    ['E-mails', '/admin/e-mails/', 'emails', Tuiles::emails()],
    ['Notifications', '/admin/systeme/#notifications', 'cloche', Tuiles::notifications($notifications)],
];
$icones = ['acces' => 'securite', 'securite' => 'securite', 'emails' => 'envoi', 'membres' => 'cle', 'systeme' => 'systeme', 'moderation' => 'masquer'];
$objets = ['message' => 'message', 'compte' => 'compte', 'reglage' => 'réglage', 'liste' => 'liste', 'defi' => 'défi', 'avis' => 'avis'];
?>
        <header class="adm-entete-page">
          <div class="adm-entete-page__textes">
            <h1 class="adm-entete-page__titre">Tableau de bord</h1>
            <p class="adm-entete-page__sous-titre"><time datetime="<?= e(date('Y-m-d\TH:i')) ?>"><?= e($maintenant) ?></time>. <?= e($resume) ?></p>
          </div>
          <div class="adm-entete-page__actions"><a class="btn btn--neutre btn--petit" href="/admin/journal/"><?= $ico('journal') ?>Tout le journal</a></div>
        </header>
        <section class="adm-carte" id="t-a-faire" aria-labelledby="a-traiter">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="a-traiter">À traiter <span class="adm-meta"><?= $n === 0 ? 'rien pour l\'instant' : $n . ($n > 1 ? ', la plus grave d\'abord' : '') ?></span></h2></div>
<?php if ($n === 0): ?>
          <ul class="kza-alertes"><li><?= Icones::pastille('succes', 'Tout va bien') ?><p class="kza-alertes__texte">Rien ne demande d'action pour l'instant.</p></li></ul>
<?php else: ?>
          <ul class="kza-alertes">
<?php foreach ($alertes as $i => $a): ?>
            <li><?= Icones::pastille($a['niveau'], $a['niveau'] === 'erreur' ? 'Erreur' : 'Attention') ?><p class="kza-alertes__texte"><?= e($a['texte']) ?></p><a class="btn<?= $i === 0 ? '' : ' btn--neutre' ?> btn--petit" href="<?= e($a['lien']) ?>"><?= e($a['action']) ?><span class="adm-masque"> : <?= e($a['texte']) ?></span></a></li>
<?php endforeach ?>
          </ul>
<?php endif ?>
        </section>
        <section class="adm-carte adm-bandeau kza-bandeau-6" aria-labelledby="indicateurs">
          <h2 class="adm-masque" id="indicateurs">Indicateurs</h2>
          <dl class="adm-indicateurs">
<?php foreach ($indicateurs as [$libelle, $valeur, $sous, $evo]): ?>
            <div class="adm-indicateur">
              <dt><?= e($libelle) ?></dt>
              <dd class="adm-indicateur__valeur"><?= e($valeur) ?></dd>
              <dd class="adm-indicateur__sous"><?= e($sous) ?></dd>
              <dd class="adm-indicateur__evolution adm-indicateur__evolution--<?= $evo[0] ?>"><?= $ico($evo[1]) ?><span><?= $evo[2] ?></span></dd>
            </div>
<?php endforeach ?>
          </dl>
        </section>
        <div class="kza-grille kza-grille--2" id="t-membres">
<?= View::capture('admin/graphique', [
    'id' => 'graph-membres', 'titre' => 'Inscriptions et membres actifs', 'desc' => $periode, 'jours' => $series['jours'],
    'series' => [['nom' => 'Membres actifs', 'valeurs' => $series['actifs']], ['nom' => 'Inscriptions', 'valeurs' => $series['inscriptions']]],
    'total' => '<strong>' . $nb($sommeIns) . '</strong> inscription' . ($sommeIns > 1 ? 's' : '') . ' sur 30 jours',
    'note' => 'Membre actif : au moins une coche datée ce jour-là.',
]) ?>
<?= View::capture('admin/graphique', [
    'id' => 'graph-coches', 'titre' => 'Visionnages cochés', 'desc' => $periode, 'jours' => $series['jours'],
    'series' => [['nom' => 'Coches', 'valeurs' => $series['coches']]],
    'total' => '<strong>' . $nb($sommeCoches) . '</strong> coche' . ($sommeCoches > 1 ? 's' : '') . ($pic !== false ? ', pic de <strong>' . $nb((int) $series['coches'][$pic]) . '</strong> le ' . e(preg_replace('/ \d{4}$/', '', Format::jour($series['jours'][$pic]))) : ''),
    'note' => 'Coches datées seulement : les visionnages importés sans date ne comptent pas.',
]) ?>
        </div>
        <section class="kza-section" aria-labelledby="services">
          <div class="kza-section__entete"><h2 class="kza-section__titre" id="services">État des services</h2><a class="adm-lien" href="/admin/systeme/">Tout le système</a></div>
          <ul class="kza-tuiles">
<?php foreach ($tuiles as [$nom, $href, $icone, $t]): ?>
            <li class="kza-tuile kza-tuile--<?= e($t['ton']) ?>">
              <div class="kza-tuile__tete"><span class="kza-tuile__icone"><?= $ico($icone) ?></span><h3 class="kza-tuile__nom"><a href="<?= e($href) ?>"><?= e($nom) ?></a></h3></div>
              <p class="kza-tuile__etat"><?= Icones::pastille($t['ton'], $t['etat']) ?></p>
              <p class="kza-tuile__valeur"><?= e($t['valeur']) ?></p>
              <p class="kza-tuile__phrase"><?= e($t['phrase']) ?></p>
            </li>
<?php endforeach ?>
          </ul>
        </section>
        <section class="adm-carte" aria-labelledby="activite">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="activite">Activité récente</h2><a class="adm-lien" href="/admin/journal/">Tout le journal</a></div>
<?php if ($journal === []): ?>
          <div class="adm-carte__corps"><p class="adm-meta">Aucune action notée pour l'instant.</p></div>
<?php else: ?>
          <ul class="adm-lignes adm-accueil__activite">
<?php foreach ($journal as $j): $quoi = $j['sorte'] !== null ? ($objets[$j['sorte']] ?? (string) $j['sorte']) . ($j['objet'] !== null ? ' ' . $j['objet'] : '') : ''; ?>
            <li>
              <span class="adm-accueil__puce" aria-hidden="true"><?= $ico($j['reussi'] ? ($icones[$j['categorie']] ?? 'journal') : 'erreur') ?></span>
              <div class="adm-lignes__principal"><p class="adm-accueil__fait"><?= e($j['libelle']) ?><?= $quoi !== '' ? ' : ' . e($quoi) : '' ?></p><time class="adm-meta" datetime="<?= e(str_replace(' ', 'T', substr((string) $j['date'], 0, 16))) ?>"><?= e(Format::moment((string) $j['date'])) ?></time></div>
              <?= $j['reussi'] ? '<span class="adm-masque">Réussi</span>' : Icones::pastille('erreur', 'Échec') ?>
            </li>
<?php endforeach ?>
          </ul>
<?php endif ?>
        </section>
