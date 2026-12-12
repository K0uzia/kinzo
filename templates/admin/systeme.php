<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Système (/admin/systeme/, maquette docs/maquettes/admin/maquette/systeme.html) : grille de tuiles d'état sur toute la
 * largeur (tâche planifiée, sauvegardes, données de TMDB, imports, e-mails, notifications, serveur, connexion derrière
 * Cloudflare, messagerie), détails dépliables (ouverts sur une tuile en erreur, qui prend deux colonnes), tableau des
 * tâches du dernier passage (échec en tête), journal PHP en tableau filtrable (niveau, source, texte ; données masquées).
 * Chaque tuile en attention ou en erreur porte son remède (App\Admin\Remedes : un bouton principal, POST, résultat rendu
 * dans la tuile) ou, quand rien ne se fait depuis le site, une ligne qui dit quoi faire.
 * @var ?array<string, mixed> $cron @var array<string, mixed> $sauvegarde @var ?array<string, mixed> $dns @var ?string $domaine
 * @var array<string, mixed> $tmdb @var array<string, mixed> $imports @var array<string, mixed> $notifications
 * @var array<string, mixed> $application @var ?list<array{date: string, message: string}> $journalPhp
 * @var array<string, mixed> $connexion @var int $alerteMinutes @var ?string $mandataires @var int $relancables
 * @var ?array{plages: string, cloudflare: bool, erreur: string} $saisieMandataires @var ?array{carte: string, ton: string, texte: string} $remede
 */
use App\Admin\Format;
use App\Admin\Icones;
use App\Admin\Masque;
use App\Admin\Tuiles;
use App\Core\Csrf;
use App\Core\Outbox;
use App\Core\Request;

$ico = static fn (string $nom): string => Icones::svg($nom);
$taches = $cron !== null ? $cron['taches'] : [];
uasort($taches, static fn (array $a, array $b): int => (int) !empty($a['ok']) <=> (int) !empty($b['ok']));
$echecs = count(array_filter($taches, static fn (array $t): bool => empty($t['ok'])));
$ilYa = static fn (int $jours): string => match ($jours) { 0 => 'aujourd\'hui', 1 => 'hier', default => 'il y a ' . $jours . ' jours' };
$dnsLibelles = ['present' => ['succes', 'Présent'], 'absent' => ['erreur', 'Absent'], 'a-verifier' => ['attention', 'À vérifier']];
$oui = static fn (bool $v, string $siOui = 'Oui', string $siNon = 'Non'): string => Icones::pastille($v ? 'succes' : 'attention', $v ? $siOui : $siNon);
$secondes = static fn (float $s): string => str_replace('.', ',', (string) round($s, 1)) . "\u{00A0}s";
// Remède : bouton POST (un seul principal par tuile) ou ligne qui dit quoi faire.
$bouton = static fn (string $action, string $libelle, string $icone, bool $principal = true, array $champs = []): string =>
    '<form class="kza-remede__form" method="post" action="/admin/systeme/' . $action . '/">' . Csrf::field()
    . implode('', array_map(static fn (string $n, string $v): string => '<input type="hidden" name="' . e($n) . '" value="' . e($v) . '">', array_keys($champs), $champs))
    . '<button class="btn btn--petit' . ($principal ? '' : ' btn--neutre') . '" type="submit">' . $ico($icone) . e($libelle) . '</button></form>';
$ligne = static fn (string $html): string => '<p class="kza-remede__ligne">' . $html . '</p>';

// Tuiles : [id, nom, icône, tuile, détails [libellé => HTML], remède HTML].
$tuiles = [];
$t = Tuiles::tache($cron);
$planifiee = $cron['planifiee'] ?? null;
$tuiles[] = ['tache', 'Tâche planifiée', 'tache', $t, $cron === null ? [] : array_filter([
    'Dernier passage planifié' => $planifiee !== null ? e(Format::moment((string) $planifiee)) : 'jamais',
    'Lancée à la main' => !empty($cron['a_la_main']) ? e(Format::moment((string) $cron['fin'])) : null,
    'Durée' => e($secondes((float) $cron['duree'])),
    'Tâches réussies' => (count($taches) - $echecs) . ' sur ' . count($taches),
], static fn (?string $v): bool => $v !== null), $t['ton'] === 'succes' ? '' : $bouton('lancer', 'Lancer maintenant', 'relancer')
    . ($planifiee === null ? $ligne('À régler dans hPanel, Tâches Cron : <code class="adm-mono">php scripts/cron.php</code> toutes les 15 minutes.')
        : (time() - (int) strtotime((string) $planifiee) > $alerteMinutes * 60 ? $ligne('La tâche Cron de hPanel ne tourne plus : à vérifier.') : ''))];

$s = $sauvegarde;
$detailsSauvegarde = [];
$t = Tuiles::sauvegardes($s);
$remedeSauvegarde = '';
if ($s['lisible']) {
    $d = $s['derniere'];
    $v = $s['verification'];
    $detailsSauvegarde = [
        'Dernière' => $d !== null ? e(Format::moment((string) $d['date'])) . ', ' . e(Format::taille((int) $d['taille'])) : 'aucune',
        'Vérifiée' => $v === null ? 'jamais' : e(Format::moment((string) $v['date'])) . ', ' . ($v['ok'] ? 'réussie' : 'en échec'),
        'Gardées' => (int) $s['nombre'] . ' (' . (int) $s['retention'] . ' jours)',
        'Chiffrement' => $s['chiffree'] ? 'actif' : 'inactif',
        'Restauration' => 'en SSH : <code class="adm-mono">php scripts/sauvegarde.php restaurer</code>',
    ];
    if ($t['ton'] === 'erreur') {
        $remedeSauvegarde = $bouton('sauvegarder', 'Sauvegarder maintenant', 'base') . ($d !== null && ($v === null || !$v['ok']) ? $bouton('verifier', 'Vérifier', 'coche', false) : '');
    } elseif ($t['ton'] === 'attention') {
        $remedeSauvegarde = $bouton('verifier', 'Vérifier', 'coche');
    }
} else {
    $remedeSauvegarde = $ligne('À vérifier dans le <code class="adm-mono">.env</code> du serveur : <code class="adm-mono">BACKUP_KEY</code> et la base.');
}
$tuiles[] = ['sauvegardes', 'Sauvegardes', 'base', $t, $detailsSauvegarde, $remedeSauvegarde];

$detailsTmdb = [];
$t = Tuiles::tmdb($tmdb);
if ($tmdb['lisible']) {
    $c = $tmdb['correspondances'];
    $detailsTmdb['À rafraîchir'] = (int) $tmdb['aRafraichir'] . ' (plus de ' . (int) $tmdb['rafraichirJours'] . ' jours)';
    $detailsTmdb['Au-delà de ' . (int) $tmdb['conservationJours'] . ' jours'] = (string) (int) $tmdb['auDela'];
    foreach ($tmdb['tendances'] as $tt) {
        $detailsTmdb['Tendances (' . ($tt['media'] === 'film' ? 'films' : 'séries') . ')'] = ($tt['age'] !== null ? 'lues ' . e($ilYa((int) $tt['age'])) : 'jamais lues')
            . ($tt['echec'] !== null ? ' ' . Icones::pastille('attention', 'Échec') . ' le ' . e(Format::moment((string) $tt['echec'])) : '');
    }
    if ($tmdb['tendances'] === []) {
        $detailsTmdb['Tendances'] = 'jamais lues';
    }
    $detailsTmdb['Correspondances anime'] = ($c === null || $c['age'] === null ? 'jamais téléchargées' : 'téléchargées ' . e($ilYa((int) $c['age'])) . ', ' . (int) $c['lignes'] . ' lignes')
        . ($c !== null && $c['erreur'] !== null ? ' ' . Icones::pastille('attention', 'Échec') . ($c['essai'] !== null ? ' le ' . e(Format::moment((string) $c['essai'])) : '') . ' : ' . e((string) $c['erreur']) : '');
}
$tuiles[] = ['tmdb', 'Données de TMDB', 'film', $t, $detailsTmdb, $t['ton'] === 'erreur' && $tmdb['lisible'] ? $bouton('tmdb', 'Rafraîchir maintenant', 'relancer') : ''];

$t = Tuiles::imports($imports);
$tuiles[] = ['imports', 'Imports', 'import', $t, $imports['lisible'] ? [
    'En cours' => (string) (int) $imports['enCours'],
    'Bloqués' => (string) (int) $imports['bloques'],
    'Arrêtés, 7 jours' => (string) (int) $imports['arretes'],
] : [], $t['ton'] === 'attention' ? $bouton('imports', 'Reprendre', 'relancer') : ''];

$t = Tuiles::emails();
$nb = Outbox::nombres();
$remedeEmails = match (true) {
    $t['ton'] === 'erreur' => '<a class="btn btn--petit" href="/admin/e-mails/#reglage">' . $ico('emails') . 'Régler l\'envoi</a>',
    $t['ton'] === 'attention' && $relancables > 0 => $bouton('relancer', 'Relancer', 'relancer'),
    $t['ton'] === 'attention' => $ligne('Liens périmés : à retirer dans <a class="adm-lien" href="/admin/e-mails/#abandonnes">E-mails</a>.'),
    default => '',
};
$tuiles[] = ['emails', 'E-mails', 'emails', $t, [
    'En attente' => (string) (int) $nb['attente'],
    'Abandonnés' => (string) (int) $nb['abandonnes'],
    'Relançables' => (string) $relancables,
], $remedeEmails];

$t = Tuiles::notifications($notifications);
$tuiles[] = ['notifications', 'Notifications', 'cloche', $t, $notifications['lisible'] ? [
    'Clés d\'envoi' => $oui((bool) $notifications['cles'], 'Présentes', 'Absentes'),
    'Appareils abonnés' => (string) (int) $notifications['appareils'],
    'En échec' => (string) (int) $notifications['echecs'],
] : [], $notifications['lisible'] && !$notifications['cles'] ? $bouton('cles', 'Créer les clés', 'cle')
    : ($t['ton'] === 'attention' ? $ligne('Rien à faire : un appareil est retiré seul après ' . (int) config('notifications.max_echecs', 5) . ' échecs.') : '')];

$a = $application;
$t = Tuiles::serveur($a);
$tuiles[] = ['serveur', 'Serveur', 'serveur', $t, [
    'Version de PHP' => e((string) $a['php']),
    'Migrations' => (int) $a['migrations'] . ' appliquées' . ($a['attente'] !== [] ? ', en attente : ' . e(implode(', ', $a['attente'])) : ', aucune en attente'),
    'Base de données' => $a['base'] !== null ? e(Format::taille((int) $a['base'])) : 'taille inconnue',
    'Images servies' => $a['images'] !== null ? ($a['imagesPlus'] ? 'au moins ' : '') . e(Format::taille((int) $a['images'])) . ' (' . (int) $a['fichiers'] . ' fichiers)' : 'dossier absent',
], $a['attente'] !== [] ? $bouton('migrations', 'Appliquer les migrations', 'base') : ''];

$k = $connexion;
$t = Tuiles::connexion($k);
$source = match ($k['source']) { 'cf-connecting-ip' => 'en-tête de Cloudflare', 'x-forwarded-for' => 'chaîne des mandataires', default => 'adresse de la connexion' };
$declarees = Request::declarees();
$saisie = $saisieMandataires;
$cfCoche = $saisie !== null ? (bool) $saisie['cloudflare'] : ($declarees['cloudflare'] !== [] || ($k['cloudflare'] && !$k['cloudflareDeclare']));
$plagesTexte = $saisie !== null ? (string) $saisie['plages'] : implode(', ', $declarees['autres']);
$erreurPlages = $saisie['erreur'] ?? null;
$formMandataires = '<form class="kza-mandataires" method="post" action="/admin/systeme/mandataires/">' . Csrf::field()
    . '<label class="adm-case"><input type="checkbox" name="cloudflare" value="1"' . ($cfCoche ? ' checked' : '') . '>Cloudflare</label>'
    . '<div class="adm-champ"><label class="adm-champ__libelle" for="m-plages">Autres mandataires, IP ou plages CIDR</label>'
    . ($erreurPlages !== null ? '<span class="adm-champ__erreur" id="m-plages-erreur">' . $ico('erreur') . e($erreurPlages) . '</span>' : '')
    . '<textarea class="adm-saisie" id="m-plages" name="plages" rows="2" spellcheck="false" autocomplete="off"' . ($erreurPlages !== null ? ' aria-invalid="true" aria-describedby="m-plages-erreur"' : '') . '>' . e($plagesTexte) . '</textarea></div>'
    . '<div class="adm-rangee"><button class="btn btn--neutre btn--petit" type="submit">Enregistrer</button>'
    . ($mandataires !== null ? '<button class="btn btn--discret btn--petit" type="submit" name="effacer" value="1">Revenir au .env</button>' : '') . '</div></form>';
$tuiles[] = ['connexion', 'Connexion', 'globe', $t, [
    'Vient de Cloudflare' => $oui((bool) $k['cloudflare']),
    'Mandataires déclarés' => e(implode(', ', array_filter([$k['cloudflareDeclare'] ? 'Cloudflare' : null, $k['autres'] > 0 ? $k['autres'] . ' adresse' . ($k['autres'] > 1 ? 's' : '') . ' ou plage' . ($k['autres'] > 1 ? 's' : '') : null])) ?: 'aucun'),
    'Réglés dans' => match ($k['origine'] ?? 'aucun') { 'administration' => 'l\'administration', 'env' => 'le .env du serveur', default => 'rien' },
    'IP retenue' => e(Masque::ip((string) $k['ip'])) . ' (' . e($source) . ')',
    'HTTPS vu par Kinzo' => $oui((bool) $k['https']),
], $k['cloudflare'] && !$k['cloudflareDeclare'] ? $bouton('mandataires', 'Déclarer Cloudflare', 'globe', true, ['cloudflare' => '1', 'plages' => implode(',', $declarees['autres'])]) : ''];

$detailsDns = [];
if ($dns !== null) {
    foreach (['spf' => 'SPF', 'dkim' => 'DKIM', 'dmarc' => 'DMARC'] as $cle => $nom) {
        [$tonDns, $texteDns] = $dnsLibelles[$dns[$cle]] ?? $dnsLibelles['a-verifier'];
        $detailsDns[$nom] = Icones::pastille($tonDns, $texteDns) . ($cle === 'dkim' && !empty($dns['selecteur']) ? ' sélecteur ' . e((string) $dns['selecteur']) : '');
    }
    $detailsDns['Vérifié'] = e(Format::moment((string) $dns['date']));
} else {
    $detailsDns = ['SPF' => 'non vérifié', 'DKIM' => 'non vérifié', 'DMARC' => 'non vérifié'];
}
$t = Tuiles::messagerie($dns);
$tuiles[] = ['messagerie', 'Messagerie' . ($domaine !== null ? ' de ' . $domaine : ''), 'globe', $t, $detailsDns, $t['ton'] === 'succes' || $domaine === null ? ''
    : $bouton('dns', 'Vérifier le DNS', 'globe') . (in_array($t['ton'], ['erreur', 'attention'], true) ? $ligne('À corriger dans la zone DNS de Cloudflare' . ($dns !== null && $dns['dkim'] === 'a-verifier' ? ' ; DKIM : sélecteur à lire dans hPanel' : '') . '.') : '')];

$nbErreurs = count(array_filter($tuiles, static fn (array $x): bool => $x[3]['ton'] === 'erreur'));
$nbAttention = count(array_filter($tuiles, static fn (array $x): bool => $x[3]['ton'] === 'attention'));
$resume = $nbErreurs + $nbAttention === 0 ? 'Tout va bien.' : ucfirst(implode(', ', array_filter([$nbErreurs > 0 ? $nbErreurs . ($nbErreurs > 1 ? ' erreurs' : ' erreur') : null, $nbAttention > 0 ? $nbAttention . ($nbAttention > 1 ? ' points' : ' point') . ' d\'attention' : null]))) . '.';
// Une tuile en erreur (détails ouverts) prend deux colonnes ; les autres remplissent les trous (grid-auto-flow: dense).
$larges = array_map(static fn (array $x): bool => $x[3]['ton'] === 'erreur', $tuiles);

// Journal PHP : niveau et source lus dans le message (déjà masqué par App\Admin\Etat), filtres dans l'adresse.
$niveaux = ['erreur' => ['erreur', 'Erreur', 'Erreurs'], 'avertissement' => ['attention', 'Avertissement', 'Avertissements'], 'message' => ['neutre', 'Message', 'Messages']];
$entrees = array_map(static function (array $l): array {
    $m = (string) $l['message'];
    $niveau = preg_match('/Fatal error|Parse error|Uncaught|PHP Error/i', $m) === 1 ? 'erreur' : (preg_match('/Warning|Deprecated|Notice|indisponible|impossible|refus/i', $m) === 1 ? 'avertissement' : 'message');
    $source = match (true) {
        str_starts_with($m, 'PHP ') => 'PHP',
        stripos($m, 'TMDB') !== false => 'TMDB',
        stripos($m, 'SMTP') !== false || stripos($m, 'E-mail') !== false => 'E-mails',
        stripos($m, 'Notification') !== false || stripos($m, 'VAPID') !== false => 'Notifications',
        stripos($m, 'AnimeAPI') !== false || stripos($m, 'anime') !== false => 'Correspondances anime',
        stripos($m, 'Sauvegarde') !== false => 'Sauvegarde',
        stripos($m, 'Listes') !== false => 'Listes par genre',
        stripos($m, 'Import') !== false => 'Imports',
        default => 'Autre',
    };
    return $l + ['niveau' => $niveau, 'source' => $source];
}, $journalPhp ?? []);
$sources = array_values(array_unique(array_column($entrees, 'source')));
sort($sources);
$fNiveau = is_string($_GET['niveau'] ?? null) && isset($niveaux[$_GET['niveau']]) ? $_GET['niveau'] : '';
$fSource = is_string($_GET['source'] ?? null) && in_array($_GET['source'], $sources, true) ? $_GET['source'] : '';
$fTexte = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '';
$filtrees = array_values(array_filter($entrees, static fn (array $l): bool => ($fNiveau === '' || $l['niveau'] === $fNiveau) && ($fSource === '' || $l['source'] === $fSource)
    && ($fTexte === '' || mb_stripos((string) $l['message'], $fTexte) !== false)));
$parJour = [];
foreach ($filtrees as $l) {
    $parJour[substr((string) $l['date'], 0, 10)][] = $l;
}
$nomJour = static fn (string $jour): string => match ($jour) { date('Y-m-d') => 'Aujourd\'hui', date('Y-m-d', time() - 86400) => 'Hier', default => Format::jour($jour) };
?>
        <header class="adm-entete-page">
          <div class="adm-entete-page__textes">
            <h1 class="adm-entete-page__titre">Système</h1>
            <p class="adm-entete-page__sous-titre"><?= e($resume) ?></p>
          </div>
        </header>
        <ul class="kza-tuiles kza-tuiles--systeme" aria-label="État de chaque domaine">
<?php foreach ($tuiles as $i => [$id, $nom, $icone, $t, $details, $soin]): $large = $larges[$i]; $resultat = ($remede['carte'] ?? null) === $id ? $remede : null; ?>
          <li class="kza-tuile kza-tuile--<?= e($t['ton']) ?><?= $large ? ' kza-tuile--large' : '' ?>" id="<?= e($id) ?>">
            <div class="kza-tuile__tete"><span class="kza-tuile__icone"><?= $ico($icone) ?></span><h2 class="kza-tuile__nom" id="t-<?= e($id === 'tache' ? 'taches' : $id) ?>"><?= e($nom) ?></h2></div>
            <p class="kza-tuile__etat"><?= Icones::pastille($t['ton'], $t['etat']) ?></p>
            <p class="kza-tuile__valeur"><?= e($t['valeur']) ?></p>
            <p class="kza-tuile__phrase"><?= e($t['phrase']) ?></p>
<?php if ($resultat !== null): ?>
            <div class="adm-alerte adm-alerte--<?= $resultat['ton'] === 'succes' ? 'succes' : 'erreur' ?> kza-remede__resultat" role="<?= $resultat['ton'] === 'succes' ? 'status' : 'alert' ?>"><?= $ico($resultat['ton'] === 'succes' ? 'ok' : 'erreur') ?><p class="adm-alerte__texte"><?= e((string) $resultat['texte']) ?></p></div>
<?php endif ?>
<?php if ($soin !== ''): ?>
            <div class="kza-remede"><?= $soin ?></div>
<?php endif ?>
<?php if ($details !== []): ?>
            <details class="adm-depliant"<?= $t['ton'] === 'erreur' || ($id === 'connexion' && $saisieMandataires !== null) ? ' open' : '' ?>>
              <summary><?= $ico('chevron') ?>Détails<span class="adm-masque"> : <?= e($nom) ?></span></summary>
              <dl class="adm-definitions"><?php foreach ($details as $dt => $dd): ?><dt><?= e($dt) ?></dt><dd><?= $dd ?></dd><?php endforeach ?></dl>
<?php if ($id === 'connexion'): ?>
              <?= $formMandataires ?>
<?php endif ?>
            </details>
<?php endif ?>
          </li>
<?php endforeach ?>
        </ul>
        <section class="adm-carte" id="taches" aria-labelledby="taches-titre">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="taches-titre">Tâches du dernier passage<?php if ($cron !== null): ?> <span class="adm-meta"><?= count($taches) ?>, <?= $echecs > 0 ? 'échecs en tête' : 'dans l\'ordre' ?></span><?php endif ?></h2><?php if ($cron !== null): ?><span class="adm-meta"><time datetime="<?= e(str_replace(' ', 'T', substr((string) $cron['fin'], 0, 16))) ?>"><?= e(Format::moment((string) $cron['fin'])) ?></time>, <?= e($secondes((float) $cron['duree'])) ?></span><?php endif ?></div>
<?php if ($cron === null): ?>
          <div class="adm-carte__corps"><p class="adm-meta">Aucun compte rendu : la tâche planifiée n'est jamais passée sur ce serveur.</p></div>
<?php else: ?>
          <div class="adm-tableau-cadre">
            <table class="adm-tableau adm-tableau--empile kza-tableau">
              <caption class="adm-masque">Tâches du dernier passage de la tâche planifiée, avec leur résultat</caption>
              <thead><tr><th scope="col">Tâche</th><th scope="col">Résultat</th><th scope="col">Compte rendu</th><th scope="col" class="adm-num">Durée</th><th scope="col">Dernière réussite</th></tr></thead>
              <tbody>
<?php foreach ($taches as $nom => $tt): ?>
                <tr<?= empty($tt['ok']) ? ' class="kza-echec"' : '' ?>><th scope="row"><?= e(mb_strtoupper(mb_substr((string) $nom, 0, 1)) . mb_substr((string) $nom, 1)) ?><span class="adm-masque"> (<?= e((string) $nom) ?>)</span></th><td data-label="Résultat"><?= Icones::pastille(empty($tt['ok']) ? 'erreur' : 'succes', empty($tt['ok']) ? 'Échec' : 'Réussi') ?></td><td data-label="Compte rendu"><?= e((string) $tt['compte']) ?></td><td data-label="Durée" class="adm-num"><?= e($secondes((float) $tt['duree'])) ?></td><td data-label="Dernière réussite"><?= $tt['derniere_reussite'] !== null ? e(Format::moment((string) $tt['derniere_reussite'])) : 'jamais' ?></td></tr>
<?php endforeach ?>
              </tbody>
            </table>
          </div>
<?php if ($echecs > 0): ?>
          <div class="adm-carte__pied"><p class="adm-meta">Le détail d'un échec est dans le <a class="adm-lien" href="#journal-php">journal PHP</a>, plus bas.</p></div>
<?php endif ?>
<?php endif ?>
        </section>
        <section class="adm-carte" id="journal-php" aria-labelledby="t-journal-php">
          <div class="adm-carte__entete"><h2 class="adm-carte__titre" id="t-journal-php">Journal PHP</h2></div>
<?php if ($journalPhp === null): ?>
          <div class="adm-carte__corps"><p class="adm-meta">Aucun journal d'erreurs lisible sur ce serveur.</p></div>
<?php elseif ($journalPhp === []): ?>
          <div class="adm-carte__corps"><p class="adm-meta">Aucune erreur notée.</p></div>
<?php else: ?>
          <form class="adm-filtres" method="get" action="/admin/systeme/#journal-php">
            <div class="adm-champ"><label class="adm-champ__libelle" for="php-niveau">Niveau</label>
              <select class="adm-saisie" id="php-niveau" name="niveau"><option value="">Tous les niveaux</option><?php foreach ($niveaux as $cle => [, , $pluriel]): ?><option value="<?= $cle ?>"<?= $fNiveau === $cle ? ' selected' : '' ?>><?= e($pluriel) ?></option><?php endforeach ?></select></div>
            <div class="adm-champ"><label class="adm-champ__libelle" for="php-source">Source</label>
              <select class="adm-saisie" id="php-source" name="source"><option value="">Toutes les sources</option><?php foreach ($sources as $src): ?><option<?= $fSource === $src ? ' selected' : '' ?>><?= e($src) ?></option><?php endforeach ?></select></div>
            <div class="adm-champ adm-champ--recherche"><label class="adm-champ__libelle" for="php-q">Texte</label><input class="adm-saisie" id="php-q" name="q" type="search" value="<?= e($fTexte) ?>" placeholder="Mot du message"></div>
            <button class="btn btn--neutre" type="submit"><?= $ico('loupe') ?>Filtrer</button>
            <p class="adm-filtres__compte" role="status"><?= count($filtrees) ?> entrée<?= count($filtrees) > 1 ? 's' : '' ?> sur les <?= count($entrees) ?> dernières</p>
          </form>
<?php if ($filtrees === []): ?>
          <div class="adm-carte__corps"><p class="adm-meta">Aucune entrée pour ces filtres.</p></div>
<?php else: ?>
          <div class="adm-tableau-cadre">
            <table class="adm-tableau adm-tableau--empile kza-tableau">
              <caption class="adm-masque">Dernières entrées du journal PHP, les plus récentes d'abord</caption>
              <thead><tr><th scope="col">Heure</th><th scope="col">Niveau</th><th scope="col">Source</th><th scope="col">Message</th></tr></thead>
<?php foreach ($parJour as $jour => $lignes): ?>
              <tbody>
                <tr><th scope="colgroup" colspan="4"><time datetime="<?= e($jour) ?>"><?= e($nomJour($jour)) ?></time></th></tr>
<?php foreach ($lignes as $l): ?>
                <tr><td class="kza-date"><time datetime="<?= e(str_replace(' ', 'T', substr((string) $l['date'], 0, 16))) ?>"><?= e(Format::heure((string) $l['date'])) ?></time></td><td data-label="Niveau"><?= Icones::pastille($niveaux[$l['niveau']][0], $niveaux[$l['niveau']][1]) ?></td><td data-label="Source"><?= e($l['source']) ?></td><td data-label="Message" class="kza-message"><?= e((string) $l['message']) ?></td></tr>
<?php endforeach ?>
              </tbody>
<?php endforeach ?>
            </table>
          </div>
<?php endif ?>
<?php endif ?>
        </section>
