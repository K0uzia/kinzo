<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests des comptes sans connexion (décision du 2026-12-03) et de la durée des journaux techniques, sur une base SQLite
 * temporaire, horloge injectée (aucune attente réelle) :
 *   php tests/InactifsTest.php        (code de sortie 1 si un cas échoue)
 * Couvre : avertissement à 3 ans moins 30 jours (pas avant, une seule fois, lien sur APP_URL, rappel de l'export),
 * suppression à 3 ans seulement après 30 jours de préavis, connexion qui annule, compte jamais connecté, compte non
 * confirmé ignoré, suppression complète par le chemin de la suppression volontaire (cascade V1 à V3 et nettoyage des
 * modules), administrateur noté au journal, blocage d'un module, APP_URL absente ; purge des journaux à 6 mois.
 */

ob_start(); // session et en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/inactifs-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$journal = sys_get_temp_dir() . '/inactifs-test-' . bin2hex(random_bytes(4)) . '.log';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('a1', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
$_ENV['TMDB_API_READ'] = '';
$_ENV['TMDB_API_KEY'] = '';
require dirname(__DIR__) . '/app/bootstrap.php';
ini_set('error_log', $journal); // journal de ce test seulement : la note sur l'administrateur s'y lit

use App\Core\Db;
use App\Core\Journaux;
use App\Core\Migrator;
use App\Membre\Inactifs;
use App\Membre\MembreAuth;

Migrator::run();
// Routes chargées comme dans scripts/cron.php : elles branchent le nettoyage des modules avant la suppression.
require dirname(__DIR__) . '/app/routes.php';

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};

$fuseau = new DateTimeZone(date_default_timezone_get());
$t0 = time();
$ici = (new DateTimeImmutable('@' . $t0))->setTimezone($fuseau);
/** Date du site (comme now()) décalée de $t0 : $date('-36 months +29 days'). */
$date = static fn (string $decalage): string => $ici->modify($decalage)->format('Y-m-d H:i:s');
$jour = static fn (string $decalage): string => $ici->modify($decalage)->format('Y-m-d');
/** Horodatage décalé de $t0, pour Inactifs::tache. */
$a = static fn (string $decalage): int => $ici->modify($decalage)->getTimestamp();

$mdp = 'une longue phrase de test';
$hachage = password_hash($mdp, PASSWORD_DEFAULT);
$ins = static fn (string $table, array $ligne): int => Db::insert(
    'INSERT INTO ' . $table . ' (' . implode(', ', array_keys($ligne)) . ') VALUES (' . implode(', ', array_fill(0, count($ligne), '?')) . ')',
    array_values($ligne)
);
$compte = static function (string $pseudo, ?string $connexion, string $cree, bool $confirme = true, int $admin = 0) use ($ins, $hachage): int {
    return $ins('membres', ['email' => $pseudo . '@exemple.org', 'pseudo' => $pseudo, 'password_hash' => $hachage, 'age_confirme_le' => $cree,
        'cree_le' => $cree, 'confirme_le' => $confirme ? $cree : null, 'derniere_connexion' => $connexion, 'admin' => $admin]);
};
$existe = static fn (int $id): bool => Db::run('SELECT 1 FROM membres WHERE id = ?', [$id])->fetchColumn() !== false;
$averti = static fn (int $id): ?string => ($v = Db::run('SELECT inactif_averti_le FROM membres WHERE id = ?', [$id])->fetchColumn()) === false ? null : $v;
$mails = static fn (string $pseudo): array => Db::run('SELECT subject, body_text FROM outbox WHERE to_email = ? ORDER BY id', [$pseudo . '@exemple.org'])->fetchAll();

$ok(Inactifs::actif() && (int) config('membres.inactifs_mois') === 36 && (int) config('membres.inactifs_preavis_jours') === 30, 'migration 520 appliquée, seuils lus dans config/membres.php (36 mois, 30 jours)');

// ---------------------------------------------------------------- comptes
$ancien = $date('-40 months');
$idA = $compte('pas_encore', $date('-36 months +32 days'), $ancien);
$idB = $compte('bientot', $date('-36 months +29 days'), $ancien);
$idC = $compte('trop_vieux', $date('-37 months'), $ancien);
$idD = $compte('revient', $date('-36 months +10 days'), $ancien);
$idE = $compte('averti_avant', $date('-37 months'), $ancien);
Db::run('UPDATE membres SET inactif_averti_le = ? WHERE id = ?', [$date('-38 months'), $idE]); // avertissement plus ancien que la dernière connexion
$idF = $compte('jamais_venu', null, $date('-36 months +20 days'));
$idG = $compte('non_confirme', null, $date('-37 months'), false);
$idH = $compte('tout_partir', $date('-37 months'), $ancien);
$idI = $compte('le_patron', $date('-37 months'), $ancien, true, 1);
$idJ = $compte('retenu', $date('-37 months'), $ancien);
$idO = $compte('fidele', $date('-1 day'), $ancien);

// Données de tout_partir dans chaque module (V0 à V3), et ce que fidele a posé sur ses listes et ses défis.
$ins('suivis', ['membre_id' => $idH, 'media' => 'film', 'tmdb_id' => 500, 'statut' => 'vu', 'maj_le' => $ancien]);
$ins('suivi_actions', ['membre_id' => $idH, 'cle' => 'cle-1', 'media' => 'film', 'tmdb_id' => 500, 'jeton_hash' => str_repeat('1', 64), 'cree_le' => $ancien]);
$ins('visionnages', ['membre_id' => $idH, 'media' => 'film', 'tmdb_id' => 500, 'passage' => 1, 'vu_le' => $ancien]);
$ins('amities', ['membre_a' => min($idH, $idO), 'membre_b' => max($idH, $idO), 'demandeur_id' => $idH, 'etat' => 'acceptee', 'cree_le' => $ancien, 'maj_le' => $ancien]);
$ins('vu_avec', ['membre_id' => $idH, 'media' => 'film', 'tmdb_id' => 500, 'ami_id' => $idO, 'cree_le' => $ancien]);
$ins('blocages', ['membre_id' => $idH, 'bloque_id' => $idJ, 'cree_le' => $ancien]);
$avisH = $ins('avis', ['membre_id' => $idH, 'media' => 'film', 'tmdb_id' => 500, 'texte' => 'Très bien.', 'ecrit_le' => $ancien, 'cree_le' => $ancien]);
$avisO = $ins('avis', ['membre_id' => $idO, 'media' => 'film', 'tmdb_id' => 500, 'texte' => 'Pas mal.', 'ecrit_le' => $ancien, 'cree_le' => $ancien]);
$ins('avis_jaime', ['avis_id' => $avisH, 'membre_id' => $idO, 'cree_le' => $ancien]);
$ins('avis_jaime', ['avis_id' => $avisO, 'membre_id' => $idH, 'cree_le' => $ancien]);
$ins('avis_reponses', ['avis_id' => $avisO, 'membre_id' => $idH, 'texte' => 'Oui.', 'cree_le' => $ancien]);
$ins('tops', ['membre_id' => $idH, 'liste' => 'film', 'rang' => 1, 'media' => 'film', 'tmdb_id' => 500, 'cree_le' => $ancien]);
$ins('membre_jetons', ['membre_id' => $idH, 'type' => 'reinitialisation', 'jeton_hash' => str_repeat('2', 64), 'expire_le' => $ancien, 'cree_le' => $ancien]);
$ins('calendrier_recaps', ['membre_id' => $idH, 'actif' => 1, 'choisi_le' => $ancien]);
$ins('calendrier_jetons', ['membre_id' => $idH, 'jeton_hash' => str_repeat('3', 64), 'expire_le' => $ancien, 'cree_le' => $ancien]);
$ins('imports', ['membre_id' => $idH, 'source' => 'mal', 'fichiers' => 'export.xml', 'etat' => 'termine', 'nb_lignes' => 1, 'nb_titres' => 1, 'cree_le' => $ancien, 'maj_le' => $ancien]);
$ins('import_faits', ['membre_id' => $idH, 'empreinte' => str_repeat('4', 64), 'fait_le' => $ancien]);
$ins('notifications_abonnements', ['membre_id' => $idH, 'endpoint' => 'https://push.exemple/1', 'endpoint_hash' => str_repeat('5', 64), 'cle_p256dh' => 'cle', 'cle_auth' => 'auth', 'appareil' => 'Firefox', 'cree_le' => $ancien]);
$ins('notifications_envois', ['membre_id' => $idH, 'jour' => $jour('-37 months'), 'cree_le' => $ancien]);
$listeH = $ins('listes_perso', ['membre_id' => $idH, 'slug' => 'frissons', 'nom' => 'Frissons', 'visibilite' => 'public', 'cree_le' => $ancien, 'maj_le' => $ancien]);
$ins('listes_perso_titres', ['liste_id' => $listeH, 'rang' => 1, 'media' => 'film', 'tmdb_id' => 500, 'ajoute_le' => $ancien]);
$listeO = $ins('listes_perso', ['membre_id' => $idO, 'slug' => 'a-moi', 'nom' => 'À moi', 'visibilite' => 'public', 'cree_le' => $ancien, 'maj_le' => $ancien]);
$defiH = $ins('defis', ['membre_id' => $idH, 'slug' => 'defi-h', 'nom' => 'Défi', 'debut' => '2023-01-01', 'fin' => '2023-12-31', 'objectif' => 5, 'visibilite' => 'public', 'cree_le' => $ancien, 'maj_le' => $ancien]);
$ins('defis_participations', ['membre_id' => $idO, 'defi_id' => $defiH, 'rejoint_le' => $ancien]);
$ins('defis_participations', ['membre_id' => $idH, 'kinzo' => 'octobre-horreur-2023', 'rejoint_le' => $ancien]);
$ins('badges', ['membre_id' => $idH, 'sorte' => 'liste', 'cle' => (string) $listeH, 'palier' => 100, 'nom' => 'Frissons', 'obtenu_le' => $ancien]);
$ins('favoris', ['membre_id' => $idH, 'sorte' => 'film', 'objet_id' => 500, 'cree_le' => $ancien]);
$ins('favoris', ['membre_id' => $idO, 'sorte' => 'film', 'objet_id' => 500, 'cree_le' => $ancien]);
$ins('favoris', ['membre_id' => $idO, 'sorte' => 'liste', 'objet_id' => $listeH, 'cree_le' => $ancien]);
$ins('favoris', ['membre_id' => $idO, 'sorte' => 'defi', 'objet_id' => $defiH, 'cree_le' => $ancien]);
$ins('votes', ['membre_id' => $idO, 'sorte' => 'liste', 'objet_id' => $listeH, 'valeur' => 1, 'cree_le' => $ancien]);
$ins('votes', ['membre_id' => $idO, 'sorte' => 'defi', 'objet_id' => $defiH, 'valeur' => 1, 'cree_le' => $ancien]);
$ins('votes', ['membre_id' => $idH, 'sorte' => 'liste', 'objet_id' => $listeO, 'valeur' => -1, 'cree_le' => $ancien]);
$ins('signalements', ['membre_id' => $idO, 'sorte' => 'liste', 'objet_id' => $listeH, 'auteur_id' => $idH, 'motif' => 'spam', 'cree_le' => $ancien]);
$ins('signalements', ['membre_id' => $idH, 'sorte' => 'liste', 'objet_id' => $listeO, 'auteur_id' => $idO, 'motif' => 'autre', 'cree_le' => $ancien]);

// Un module qui empêche la suppression de retenu ; un témoin du nettoyage des modules (même chemin que la suppression volontaire).
$nettoyes = [];
MembreAuth::$blocages[] = static fn (int $id): ?string => $id === $idJ ? 'Un prêt est en cours.' : null;
$modulesBranches = count(MembreAuth::$avantSuppression);
MembreAuth::$avantSuppression[] = static function (int $id) use (&$nettoyes): void { $nettoyes[] = $id; };
$ok($modulesBranches >= 2, 'routes chargées : nettoyage des listes perso et des défis branché avant la suppression');

// ---------------------------------------------------------------- avertissement (t0)
$_SERVER['HTTP_HOST'] = 'autre.exemple'; // l'en-tête Host n'entre jamais dans un lien envoyé
$r = Inactifs::tache($t0);
$ok(str_starts_with($r, '8 averti(s), 0 supprimé(s)'), 'avertissement : 8 comptes avertis, aucun supprimé (' . $r . ')');
$ok($averti($idA) === null && $mails('pas_encore') === [], 'pas avant : 3 ans moins 32 jours sans connexion, aucun e-mail');
$mailB = $mails('bientot')[0] ?? ['subject' => '', 'body_text' => ''];
$ok($averti($idB) === $date('+0 days') && count($mails('bientot')) === 1, 'à 3 ans moins 30 jours : averti, date notée');
$ok(str_starts_with((string) $mailB['body_text'], 'Salut bientot,') && str_contains((string) $mailB['subject'], 'supprimé le'), 'e-mail : « Salut <pseudo>, », date dans l\'objet');
$ok(str_contains((string) $mailB['body_text'], 'https://site.exemple/compte/connexion/') && str_contains((string) $mailB['body_text'], 'https://site.exemple/reglages/#donnees')
    && !str_contains((string) $mailB['body_text'], 'autre.exemple'), 'e-mail : lien de connexion et de l\'export construits sur APP_URL, jamais sur Host');
// 3 ans atteints dans 29 jours, mais le préavis en compte 30 : c'est sa fin qui est annoncée.
$jourB = $ici->modify('+30 days');
$moisFr = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$texteB = ((int) $jourB->format('j') === 1 ? '1er' : $jourB->format('j')) . ' ' . $moisFr[(int) $jourB->format('n') - 1] . ' ' . $jourB->format('Y');
$ok(str_contains((string) $mailB['body_text'], 'supprimés le ' . $texteB . '.') && str_contains((string) $mailB['subject'], $texteB), 'e-mail : jour de la suppression annoncé, jamais avant la fin du préavis');
$ok(!preg_match('/[\x{2013}\x{2014}]/u', (string) $mailB['body_text'] . $mailB['subject']), 'e-mail : aucun tiret cadratin ni demi-cadratin');
$ok($existe($idC) && $averti($idC) !== null, 'plus de 3 ans mais jamais averti : averti d\'abord, pas supprimé');
$ok($existe($idE) && $averti($idE) === $date('+0 days'), 'avertissement plus ancien que la dernière connexion : ne compte pas, nouvel avertissement');
$ok($averti($idF) !== null && count($mails('jamais_venu')) === 1, 'jamais connecté : la date de création sert de référence, averti');
$ok($averti($idG) === null && $mails('non_confirme') === [], 'compte non confirmé : ignoré (purgé par ailleurs au bout de 7 jours)');
$ok($averti($idO) === null, 'compte actif : rien');
$ok(str_contains((string) file_get_contents($journal), "compte administrateur n° $idI averti"), 'administrateur averti : noté au journal');

$avant = (int) Db::run('SELECT COUNT(*) FROM outbox')->fetchColumn();
$r2 = Inactifs::tache($t0);
$r3 = Inactifs::tache($a('+1 day'));
$ok(str_starts_with($r2, '0 averti(s)') && str_starts_with($r3, '0 averti(s)') && (int) Db::run('SELECT COUNT(*) FROM outbox')->fetchColumn() === $avant, 'une seule fois : aucun nouvel e-mail aux passages suivants');

// ---------------------------------------------------------------- connexion qui annule
Db::run('DELETE FROM rate_limits');
$ok(MembreAuth::connexion('revient@exemple.org', $mdp) === 'ok' && $averti($idD) === null, 'connexion : avertissement annulé (colonne remise à zéro)');
$_SESSION = [];

// ---------------------------------------------------------------- préavis (t0 + 29 jours)
$r = Inactifs::tache($a('+29 days'));
$ok(str_contains($r, '0 supprimé(s)') && $existe($idB) && $existe($idC) && $existe($idH), '3 ans passés, averti depuis 29 jours : rien n\'est supprimé');
$ok($averti($idA) !== null && count($mails('pas_encore')) === 1, 'pas_encore : averti à son tour, à 3 ans moins 30 jours');

// ---------------------------------------------------------------- suppression (t0 + 30 jours)
$nettoyes = [];
$r = Inactifs::tache($a('+30 days +1 hour'));
$ok(!$existe($idB) && !$existe($idC) && !$existe($idE) && !$existe($idF) && !$existe($idH) && !$existe($idI), 'à 3 ans et averti depuis 30 jours : supprimés (' . $r . ')');
$ok(str_contains($r, '6 supprimé(s) dont 1 administrateur(s)') && str_contains($r, '1 gardé(s)'), 'compte rendu : supprimés, administrateur, blocage');
$ok($existe($idD) && $existe($idO) && $existe($idA) && $existe($idG), 'connexion entre-temps, compte actif, préavis en cours, non confirmé : gardés');
$ok($existe($idJ) && $averti($idJ) !== null, 'suppression bloquée par un module : compte gardé');
$ok(in_array($idH, $nettoyes, true) && in_array($idB, $nettoyes, true) && !in_array($idJ, $nettoyes, true), 'même chemin que la suppression volontaire : nettoyage des modules appelé');
$sujetH = $mails('tout_partir');
$ok(count($sujetH) === 2 && $sujetH[1]['subject'] === 'Ton compte est supprimé' && str_contains((string) $sujetH[1]['body_text'], 'https://site.exemple/compte/inscription/'), 'suppression : e-mail de confirmation, comme la suppression volontaire');
$ok(str_contains((string) file_get_contents($journal), "compte administrateur n° $idI supprimé"), 'administrateur supprimé : noté au journal, identifiant seul');

// Cascade : plus aucune ligne d'aucune table ne cite tout_partir, ni ce que les autres avaient posé sur ses listes et défis.
$restes = [];
foreach (Db::run("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
    foreach (Db::run('PRAGMA foreign_key_list(' . $table . ')')->fetchAll() as $cle) {
        if ($cle['table'] === 'membres' && (int) Db::run('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $cle['from'] . ' = ?', [$idH])->fetchColumn() > 0) {
            $restes[] = $table . '.' . $cle['from'];
        }
    }
}
$ok($restes === [], 'cascade : aucune table ne garde de ligne du compte supprimé' . ($restes !== [] ? ' (' . implode(', ', $restes) . ')' : ''));
$surSesObjets = (int) Db::run('SELECT (SELECT COUNT(*) FROM favoris WHERE (sorte = ? AND objet_id = ?) OR (sorte = ? AND objet_id = ?))'
    . ' + (SELECT COUNT(*) FROM votes WHERE (sorte = ? AND objet_id = ?) OR (sorte = ? AND objet_id = ?))'
    . ' + (SELECT COUNT(*) FROM listes_perso_titres WHERE liste_id = ?) + (SELECT COUNT(*) FROM defis_participations WHERE defi_id = ?)'
    . ' + (SELECT COUNT(*) FROM avis_jaime WHERE avis_id = ?)', ['liste', $listeH, 'defi', $defiH, 'liste', $listeH, 'defi', $defiH, $listeH, $defiH, $avisH])->fetchColumn();
$ok($surSesObjets === 0, 'cascade : favoris, votes, titres, participations et « j\'aime » des autres sur ses listes, défis et avis partis');
$ok((int) Db::run('SELECT COUNT(*) FROM favoris WHERE membre_id = ?', [$idO])->fetchColumn() === 1 && (int) Db::run('SELECT COUNT(*) FROM listes_perso WHERE membre_id = ?', [$idO])->fetchColumn() === 1
    && (int) Db::run('SELECT COUNT(*) FROM avis WHERE membre_id = ?', [$idO])->fetchColumn() === 1, 'cascade : les données de l\'autre membre restent (son favori, sa liste, son avis)');

// ---------------------------------------------------------------- après la connexion, et préavis de pas_encore
$r = Inactifs::tache($a('+59 days +1 hour'));
$ok(!$existe($idA) && $existe($idD) && $averti($idD) === null, 'pas_encore supprimé 30 jours après son avertissement ; revient ni averti ni supprimé');

// ---------------------------------------------------------------- APP_URL absente
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_URL'] = '';
$leve = false;
try {
    Inactifs::tache($a('+10 years'));
} catch (RuntimeException) {
    $leve = true;
}
$ok($leve && $existe($idO) && $averti($idO) === null, 'APP_URL vide : échec visible, aucun compte averti ni supprimé');
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_URL'] = 'https://site.exemple';

// ---------------------------------------------------------------- journaux techniques : 6 mois
$log = sys_get_temp_dir() . '/journal-test-' . bin2hex(random_bytes(4)) . '.log';
$entree = static fn (string $decalage, string $texte, string $zone = 'Europe/Paris'): string => '[' . $ici->setTimezone(new DateTimeZone($zone))->modify($decalage)->format('d-M-Y H:i:s') . ' ' . $zone . '] ' . $texte . "\n";
$recent = $entree('-6 months +2 days', 'Récent.') . $entree('-5 months', 'Récent aussi.', 'UTC') . "Stack trace:\n#0 suite\n" . $entree('+0 days', 'Aujourd\'hui.');
file_put_contents($log, $entree('-7 months', 'Ancien.') . "Stack trace:\n#0 ancien\n" . $entree('-6 months -2 days', 'Ancien aussi.', 'UTC') . $recent);
$n = Journaux::purger($log, 6, $t0);
$ok($n === 4 && file_get_contents($log) === $recent, 'journal : entrées de plus de 6 mois (et leurs lignes de suite) effacées, récentes gardées telles quelles');
$ok(Journaux::purger($log, 6, $t0) === 0 && file_get_contents($log) === $recent, 'journal : rien de plus à effacer, fichier inchangé');
file_put_contents($log . '.1', $entree('-8 months', 'Très ancien.') . $entree('-7 months', 'Ancien.'));
$ok(Journaux::purger($log . '.1', 6, $t0) === 2 && !is_file($log . '.1'), 'journal archivé sans entrée récente : supprimé');
$ok(Journaux::purger($log . '.absent', 6, $t0) === 0, 'journal absent : rien à faire');
$ok(Journaux::MOIS === 6, 'journal : durée de 6 mois, celle promise sur /confidentialite/');

Db::run('DELETE FROM outbox'); // rien à envoyer à la fin du script
@unlink($log);
@unlink($journal);
@unlink($base);
@unlink($base . '-wal');
@unlink($base . '-shm');
fwrite(STDOUT, $echecs === 0 ? "Tout est bon.\n" : "$echecs échec(s).\n");
ob_end_clean();
exit($echecs === 0 ? 0 : 1);
