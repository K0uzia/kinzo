<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Coquille de back-office de l'administration (décision du 2026-12-12 ; brique gabarits/admin-coquille, maquette
 * docs/maquettes/admin/maquette/) : barre latérale par rubriques (compteurs d'alertes doublés d'un texte), barre du haut
 * compacte (fil d'Ariane, recherche d'un membre, minuteur de la zone, Retour au site, Sortir), contenu, onglets du bas et
 * tiroir au téléphone (admin-coquille.js ; sans JavaScript, la navigation suit le contenu). Ni menu ni pied de page du
 * site public. Feuilles : charte.css (tokens, polices) et admin.css seule ; scripts : theme.js (thème du compte ou du
 * navigateur avant le premier affichage), admin-coquille.js, admin.js (confirmations, code, minuteur).
 * Variante isolée ($isolee : code d'accès, Sécurité avant l'enrôlement) : sans barre latérale ni onglets du bas.
 * Messages (Session::flash) : dans la page, sous l'en-tête de la page, gardés jusqu'à l'action suivante (data-adm-garder).
 * Recherche d'un membre : envoi POST (une adresse e-mail n'entre jamais dans l'adresse d'une page).
 * @var string $content @var string $title @var array<string, mixed> $membre @var array<string, mixed> $zone
 * @var ?string $courant @var list<array{0: string, 1?: string}> $fil @var bool $fiche @var bool $isolee
 * @var array<string, array{0: int, 1: string}> $rubriques
 */
use App\Admin\Garde;
use App\Admin\Icones;
use App\Admin\Vue;
use App\Core\Csrf;
use App\Core\Session;
use App\Core\View;

$ico = static fn (string $nom, string $classe = 'adm-ico'): string => Icones::svg($nom, $classe);
$aria = !empty($fiche) ? 'true' : 'page';
$compteur = static function (?array $c): string {
    return $c === null ? '' : '<span class="adm-compteur" aria-hidden="true">' . (int) $c[0] . '</span><span class="adm-masque">, ' . e($c[1]) . '</span>';
};
$groupes = [];
foreach (Vue::RUBRIQUES as $cle => $r) {
    $groupes[$r[3] ?? ''][$cle] = $r;
}
$zoneOuverte = ($zone['statut'] ?? '') === 'valide' && !Garde::codeCoupe();
$reste = $zoneOuverte ? max(0, (int) ceil(min((int) $zone['avant_inactivite'], (int) $zone['avant_absolue']) / 60)) : 0;
// Messages : sous l'en-tête de la page (ou de la fiche), sinon en tête du contenu.
$flashes = Session::takeFlashes();
if ($flashes !== []) {
    $tons = ['succes' => ['succes', 'ok', 'status'], 'erreur' => ['erreur', 'erreur', 'alert'], 'error' => ['erreur', 'erreur', 'alert'], 'attention' => ['attention', 'attention', 'status']];
    $html = '';
    foreach ($flashes as $f) {
        [$classe, $icone, $role] = $tons[$f['type'] ?? ''] ?? ['info', 'neutre', 'status'];
        $html .= '<div class="adm-alerte adm-alerte--' . $classe . '" role="' . $role . '" data-adm-garder>' . $ico($icone) . '<p class="adm-alerte__texte">' . e((string) $f['message']) . '</p></div>' . PHP_EOL;
    }
    $place = preg_replace('#(<header class="adm-(?:entete-page|fiche__entete)[^"]*".*?</header>)#s', '$1' . PHP_EOL . str_replace(['\\', '$'], ['\\\\', '\\$'], $html), (string) $content, 1, $n);
    $content = $n === 1 ? (string) $place : $html . $content;
}
// Thème et réglages d'affichage du compte, posés avant le premier affichage (comme le gabarit du site).
$racine = ['data-theme' => 'dark'];
try {
    $reglages = App\Membre\Preferences::lire((int) $membre['id']);
    $racine = ($reglages !== null ? App\Membre\Preferences::attributs($reglages) : $racine) + ['data-preferences' => $reglages !== null ? 'compte' : 'membre'];
} catch (\Throwable) {
}
$polices = [];
if (is_file(ROOT . '/public/assets/css/charte.css')) {
    preg_match_all('#url\("(/assets/polices/[a-z0-9/._-]+\.woff2)"\)#', (string) file_get_contents(ROOT . '/public/assets/css/charte.css'), $m);
    $polices = array_values(array_unique($m[1]));
}
$marque = '<span class="adm-marque__logo"><img src="/assets/kinzo-mark.svg" width="32" height="32" alt=""></span><span class="adm-marque__texte"><span class="adm-marque__nom">Kinzo</span><span class="adm-marque__sous">Administration</span></span>';
$titre = str_contains((string) $title, 'Kinzo') ? (string) $title : $title . ' · Kinzo';
?>
<!doctype html>
<html lang="fr"<?php foreach ($racine as $nom => $valeur): ?> <?= $nom ?>="<?= e($valeur) ?>"<?php endforeach ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<script src="<?= e(asset('/assets/js/theme.js')) ?>"></script>
<title><?= e($titre) ?></title>
<meta name="theme-color" content="#0e0d0c">
<link rel="icon" href="/assets/kinzo-mark.svg" type="image/svg+xml">
<?php foreach ($polices as $police): ?>
<link rel="preload" href="<?= e($police) ?>" as="font" type="font/woff2" crossorigin>
<?php endforeach ?>
<link rel="stylesheet" href="<?= e(asset('/assets/css/charte.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('/assets/css/admin.css')) ?>">
<script src="<?= e(asset('/assets/js/admin-coquille.js')) ?>" defer></script>
<script src="<?= e(asset('/assets/js/admin.js')) ?>" defer></script>
</head>
<body class="adm-corps">
<div class="adm adm-coquille<?= $isolee ? ' adm-coquille--isolee' : '' ?>" data-adm-coquille>
  <a class="adm-evitement" href="#contenu">Aller au contenu</a>
<?php if (!$isolee): ?>
  <aside class="adm-barre" id="barre" data-adm-barre aria-label="Navigation de l'administration">
    <div class="adm-barre__tete">
      <a class="adm-marque" href="/admin/"><?= $marque ?></a>
      <button class="adm-icone-btn adm-barre__fermer" type="button" data-adm-fermer-tiroir><?= $ico('fermer') ?><span class="adm-masque">Fermer le menu</span></button>
    </div>
    <nav class="adm-nav" aria-label="Rubriques">
<?php $i = 0; foreach ($groupes as $groupe => $entrees): $i++; ?>
      <div class="adm-nav__groupe">
<?php if ($groupe !== ''): ?>
        <p class="adm-nav__titre" id="nav-g<?= $i ?>"><?= e($groupe) ?></p>
<?php endif ?>
        <ul<?= $groupe !== '' ? ' aria-labelledby="nav-g' . $i . '"' : '' ?>>
<?php foreach ($entrees as $cle => [$libelle, $href, $icone]): ?>
          <li><a class="adm-nav__lien" href="<?= e($href) ?>"<?= $cle === $courant ? ' aria-current="' . $aria . '"' : '' ?>><?= $ico($icone) ?><span class="adm-nav__texte"><?= e($libelle) ?></span><?= $compteur($rubriques[$cle] ?? null) ?></a></li>
<?php endforeach ?>
        </ul>
      </div>
<?php endforeach ?>
    </nav>
    <div class="adm-barre__pied">
      <a class="adm-nav__lien" href="/"><?= $ico('site') ?><span class="adm-nav__texte">Retour au site</span></a>
      <button class="adm-nav__lien adm-replier" type="button" aria-pressed="false" data-adm-replier><?= $ico('replier') ?><span class="adm-nav__texte">Réduire le menu</span></button>
    </div>
  </aside>
  <div class="adm-voile" data-adm-voile></div>
<?php endif ?>
  <div class="adm-colonne" data-adm-colonne>
    <header class="adm-haut">
      <a class="adm-marque adm-haut__marque" href="/admin/"><?= $marque ?></a>
      <nav class="adm-fil" aria-label="Fil d'Ariane">
        <ol>
<?php foreach ($fil as $n => $etape): $derniere = $n === array_key_last($fil); ?>
          <li><?php if (!$derniere && isset($etape[1])): ?><a href="<?= e($etape[1]) ?>"><?= e($etape[0]) ?></a><?= $ico('chevron', 'adm-ico adm-fil__sep') ?><?php else: ?><span aria-current="page"><?= e($etape[0]) ?></span><?php endif ?></li>
<?php endforeach ?>
        </ol>
      </nav>
      <div class="adm-haut__outils">
<?php if (!$isolee): ?>
        <form class="adm-recherche" role="search" action="/admin/membres/" method="post">
          <?= Csrf::field() ?>
          <label class="adm-masque" for="recherche-haut">Chercher un membre (début du pseudo ou adresse entière)</label>
          <?= $ico('loupe') ?>
          <input class="adm-saisie" id="recherche-haut" type="search" name="q" placeholder="Un membre" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="190" required data-adm-recherche aria-keyshortcuts="/">
          <kbd class="adm-touche" aria-hidden="true">/</kbd>
        </form>
        <a class="adm-icone-btn adm-recherche-lien" href="/admin/membres/"><?= $ico('loupe') ?><span class="adm-masque">Chercher un membre</span></a>
<?php endif ?>
        <a class="btn btn--neutre btn--petit kza-retour-site<?= $isolee ? ' kza-retour-site--toujours' : '' ?>" href="/"><?= $ico('site') ?>Retour au site</a>
<?php if ($zoneOuverte): ?>
        <p class="kza-minuteur"><?= $ico('horloge') ?><span><span class="kza-minuteur__long">Zone ouverte encore </span><span class="adm-masque">Administration ouverte encore </span><strong><time datetime="PT<?= $reste ?>M" data-zone-reste><?= $reste ?> min</time></strong></span></p>
<?php endif ?>
<?php if (!$isolee || $zoneOuverte): ?>
        <form class="kza-sortir" method="post" action="/admin/sortir/"><?= Csrf::field() ?><button class="btn btn--neutre btn--petit" type="submit"><?= $ico('sortir') ?><span class="kza-sortir__texte">Sortir</span></button></form>
<?php endif ?>
      </div>
    </header>
    <main class="adm-contenu" id="contenu" tabindex="-1">
      <div class="adm-page">
<?= $content ?>
      </div>
    </main>
<?php if (!$isolee): ?>
    <nav class="adm-onglets-bas" aria-label="Raccourcis">
      <ul>
<?php foreach (Vue::RUBRIQUES as $cle => [$libelle, $href, $icone, , $court]): if ($court === null) { continue; } ?>
        <li><a class="adm-onglet-bas" href="<?= e($href) ?>"<?= $cle === $courant ? ' aria-current="' . $aria . '"' : '' ?>><span class="adm-onglet-bas__icone"><?= $ico($icone) ?></span><span class="adm-onglet-bas__texte"><?= e($court) ?></span><?= $compteur($rubriques[$cle] ?? null) ?></a></li>
<?php endforeach ?>
        <li><button class="adm-onglet-bas" type="button" aria-expanded="false" aria-controls="barre" data-adm-ouvrir-tiroir hidden><span class="adm-onglet-bas__icone"><?= $ico('menu') ?></span><span class="adm-onglet-bas__texte">Menu</span></button></li>
      </ul>
    </nav>
<?php endif ?>
  </div>
</div>
<?= View::capture('admin/minuteur', ['zone' => $zone]) ?>
</body>
</html>
