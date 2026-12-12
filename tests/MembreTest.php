<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Tests de l'espace membre sur une base SQLite temporaire, dans le projet assemblé (socle-php, securite-formulaires,
 * envoi-email, champ-mot-de-passe et ce module) :
 *   php tests/MembreTest.php        (code de sortie 1 si un cas échoue)
 * Couvre : inscription (pseudo, case des 15 ans), confirmation (lien et mot de passe), connexion, messages identiques, blocage, mot de passe
 * oublié, sessions fermées par un nouveau mot de passe, changement d'adresse, export, suppression.
 */

ob_start(); // la session et ses en-têtes en ligne de commande
$base = sys_get_temp_dir() . '/membre-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = str_repeat('ab', 32); // clé de test, jamais une vraie clé
$_ENV['APP_URL'] = 'https://site.exemple';
$_ENV['DB_DSN'] = 'sqlite:' . $base;
$_ENV['IMAGES_DIR'] = $base . '-images'; // images du test (marque de panne de TMDB comprise), jamais data/images
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Db;
use App\Core\Migrator;
use App\Membre\Jetons;
use App\Membre\MembreAuth as A;
use App\Membre\Profil as P;

Migrator::run();

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};
$dernierMail = static fn (): array => Db::run('SELECT to_email, subject, body_text FROM outbox ORDER BY id DESC LIMIT 1')->fetch() ?: ['to_email' => '', 'subject' => '', 'body_text' => ''];
$jeton = static fn (array $mail): string => preg_match('/jeton=([a-f0-9]{64})/', (string) $mail['body_text'], $m) === 1 ? $m[1] : '';
$nbMails = static fn (): int => (int) Db::run('SELECT COUNT(*) FROM outbox')->fetchColumn();
$libre = static function (): void { Db::run('DELETE FROM rate_limits'); };
$session = static function (): void { $_SESSION = []; };

$mdp = 'pluie douce sur le toit';
$saisie = ['email' => ' Camille.Durand@Exemple.org ', 'password' => $mdp, 'pseudo' => ' Camille_75 ', 'age' => '1'];

// ---------------------------------------------------------------- inscription
$r = A::inscrire(['email' => 'pas-une-adresse', 'password' => 'court', 'pseudo' => '', 'age' => '1']);
$ok(!$r['ok'] && isset($r['erreurs']['email'], $r['erreurs']['password'], $r['erreurs']['pseudo']), 'inscription : adresse, mot de passe trop court et pseudo vide refusés');
$r = A::inscrire(['age' => ''] + $saisie);
$ok(!$r['ok'] && ($r['erreurs']['age'] ?? '') === A::AGE_REQUIS && (int) Db::run('SELECT COUNT(*) FROM membres')->fetchColumn() === 0, 'inscription : case des 15 ans non cochée, refusée');
$r = A::inscrire(['age' => 'on'] + $saisie);
$ok(!$r['ok'] && isset($r['erreurs']['age']), 'inscription : case des 15 ans, seule la valeur 1 vaut accord');
foreach (['ab', 'camille durand', 'élodie', 'Camille-75', str_repeat('a', 21), 'cam<b>'] as $mauvais) {
    $r = A::inscrire(['pseudo' => $mauvais] + $saisie);
    $ok(!$r['ok'] && isset($r['erreurs']['pseudo']), 'inscription : pseudo invalide refusé (' . $mauvais . ')');
}
foreach (['admin', 'Kinzo', 'compte', 'moderation'] as $reserve) {
    $r = A::inscrire(['pseudo' => $reserve] + $saisie);
    $ok(!$r['ok'] && str_contains($r['erreurs']['pseudo'] ?? '', 'réservé'), 'inscription : pseudo réservé refusé (' . $reserve . ')');
}
$r = A::inscrire(['password' => 'Motdepasse2026!'] + $saisie);
$ok(!$r['ok'] && isset($r['erreurs']['password']), 'inscription : mot de passe courant refusé (PasswordPolicy)');
$r = A::inscrire(['password' => 'camille.durand 2026'] + $saisie);
$ok(!$r['ok'] && isset($r['erreurs']['password']), 'inscription : mot de passe qui contient l\'identifiant refusé');

$r = A::inscrire($saisie);
$m = Db::run('SELECT * FROM membres WHERE email = ?', ['camille.durand@exemple.org'])->fetch();
$mail = $dernierMail();
$t1 = $jeton($mail);
$ok($r['ok'] && $m && $m['confirme_le'] === null && $m['pseudo'] === 'camille_75', 'inscription : compte créé non confirmé, adresse et pseudo normalisés');
$ok(is_string($m['age_confirme_le']) && $m['age_confirme_le'] !== '', 'inscription : date de l\'accord « 15 ans ou plus » gardée');
$ok(str_starts_with((string) $dernierMail()['body_text'], 'Salut camille_75,'), 'inscription : e-mail qui commence par « Salut <pseudo>, »');
$ok(str_starts_with((string) $m['password_hash'], '$argon2id$'), 'inscription : mot de passe haché en Argon2id');
$ok($mail['to_email'] === 'camille.durand@exemple.org' && $t1 !== '' && str_contains((string) $mail['body_text'], 'https://site.exemple/compte/confirmer?jeton='), 'inscription : lien de confirmation envoyé, construit sur APP_URL');
$ok((int) Db::run('SELECT COUNT(*) FROM membre_jetons WHERE jeton_hash = ?', [$t1])->fetchColumn() === 0
    && (int) Db::run('SELECT COUNT(*) FROM membre_jetons WHERE jeton_hash = ?', [hash('sha256', $t1)])->fetchColumn() === 1, 'jeton : seule l\'empreinte SHA-256 est gardée');

$avant = $nbMails();
$r2 = A::inscrire(['password' => 'un autre mot de passe long', 'pseudo' => 'autre_pseudo'] + $saisie);
$ok($r2 === $r, 'inscription en double (compte en attente) : même réponse');
$ok((string) Db::run('SELECT password_hash FROM membres WHERE id = ?', [$m['id']])->fetchColumn() === $m['password_hash']
    && (string) Db::run('SELECT pseudo FROM membres WHERE id = ?', [$m['id']])->fetchColumn() === 'camille_75', 'inscription en double : ni mot de passe ni pseudo remplacés');
$t1b = $jeton($dernierMail());
$ok($nbMails() === $avant + 1 && $t1b !== $t1 && !A::confirmationValide($t1) && A::confirmationValide($t1b), 'inscription en double : nouveau lien, l\'ancien est annulé');

// ---------------------------------------------------------------- connexion avant confirmation
$libre();
$ok(A::connexion('camille.durand@exemple.org', 'mauvais mot de passe') === A::ECHEC_CONNEXION, 'connexion : mot de passe faux, message générique');
$ok(A::connexion('inconnu@exemple.org', $mdp) === A::ECHEC_CONNEXION, 'connexion : compte inconnu, même message');
$ok(A::connexion('camille.durand@exemple.org', $mdp) === 'non-confirme' && A::current() === null, 'connexion : bon mot de passe mais adresse non confirmée, pas de session');
$t1c = $jeton($dernierMail());

// ---------------------------------------------------------------- confirmation
$libre();
$session();
$ok(isset(A::confirmer($t1c, 'pas le bon mot de passe')['password']) && A::confirmationValide($t1c), 'confirmation : mot de passe faux refusé, lien encore valable');
$ok(isset(A::confirmer(str_repeat('0', 64), $mdp)['jeton']), 'confirmation : jeton inconnu refusé');
$ok(A::confirmer($t1c, $mdp) === [], 'confirmation : lien et mot de passe, compte confirmé');
$moi = A::current();
$ok($moi !== null && $moi['email'] === 'camille.durand@exemple.org' && !isset($moi['password_hash']), 'confirmation : session ouverte, aucun secret renvoyé');
$ok(isset(A::confirmer($t1c, $mdp)['jeton']), 'confirmation : lien à usage unique');

// Pseudo déjà pris par un autre compte : le pseudo est public, le dire ne révèle aucune adresse.
$libre();
$r4 = A::inscrire(['email' => 'nouveau@exemple.org', 'pseudo' => 'CAMILLE_75'] + $saisie);
$ok(!$r4['ok'] && ($r4['erreurs']['pseudo'] ?? '') === A::PSEUDO_PRIS, 'inscription : pseudo déjà pris, « Ce pseudo est déjà pris. »');

// Double inscription d'un compte confirmé : message « tu as déjà un compte », aucun compte de plus.
$libre();
$r3 = A::inscrire(['pseudo' => 'encore_moi'] + $saisie);
$ok($r3['ok'] && str_contains((string) $dernierMail()['subject'], 'déjà un compte') && (int) Db::run('SELECT COUNT(*) FROM membres')->fetchColumn() === 1, 'inscription d\'une adresse déjà confirmée : même réponse, e-mail « déjà un compte »');

// Lien expiré.
A::inscrire(['email' => 'dominique@exemple.org', 'pseudo' => 'dominique', 'age' => '1', 'password' => 'trois chats sur un mur']);
$t2 = $jeton($dernierMail());
Db::run("UPDATE membre_jetons SET expire_le = '2000-01-01 00:00:00' WHERE jeton_hash = ?", [hash('sha256', $t2)]);
$ok(!A::confirmationValide($t2) && isset(A::confirmer($t2, 'trois chats sur un mur')['jeton']), 'confirmation : lien expiré refusé');

// ---------------------------------------------------------------- connexion
$libre();
$session();
$ok(A::connexion('CAMILLE.durand@exemple.org', $mdp) === 'ok' && A::current()['pseudo'] === 'camille_75', 'connexion : adresse sans souci de casse, session ouverte');
$idAvant = session_id();
A::deconnexion();
$ok(A::current() === null, 'déconnexion');

// Blocage court après 10 échecs, même message ensuite, même avec le bon mot de passe.
$libre();
for ($i = 0; $i < 10; $i++) {
    A::connexion('camille.durand@exemple.org', 'essai ' . $i);
    $libre();
}
$bloque = (string) Db::run('SELECT bloque_jusqua FROM membres WHERE id = ?', [$m['id']])->fetchColumn();
$ok($bloque > now() && A::connexion('camille.durand@exemple.org', $mdp) === A::ECHEC_CONNEXION, 'blocage du compte au seuil : bon mot de passe refusé avec le même message');
Db::run('UPDATE membres SET bloque_jusqua = NULL WHERE id = ?', [$m['id']]);

// Limite par IP.
$libre();
for ($i = 0; $i < 10; $i++) {
    A::connexion('quelquun' . $i . '@exemple.org', 'essai');
}
$ok(A::connexion('camille.durand@exemple.org', $mdp) === A::TROP_ESSAIS, 'limite par IP : 11e essai refusé');
$libre();

// ---------------------------------------------------------------- mot de passe oublié
$session();
$avant = $nbMails();
A::demanderReinitialisation('personne@exemple.org');
$ok($nbMails() === $avant, 'mot de passe oublié : adresse inconnue, aucun e-mail (réponse identique côté page)');
A::demanderReinitialisation('camille.durand@exemple.org');
$t3 = $jeton($dernierMail());
$ok($nbMails() === $avant + 1 && str_contains((string) $dernierMail()['body_text'], '/compte/nouveau-mot-de-passe?jeton='), 'mot de passe oublié : lien envoyé');

// Une session ouverte avant la réinitialisation doit être fermée après.
A::connexion('camille.durand@exemple.org', $mdp);
$ancienneSession = $_SESSION;
$nouveau = 'le vent souffle sur la colline';
$ok(isset(A::reinitialiser($t3, 'azerty')['password']) && A::reinitialisationValide($t3), 'réinitialisation : mot de passe faible refusé, lien gardé');
$ok(A::reinitialiser($t3, $nouveau) === [], 'réinitialisation : nouveau mot de passe enregistré');
$ok(isset(A::reinitialiser($t3, $nouveau)['jeton']), 'réinitialisation : lien à usage unique');
$_SESSION = $ancienneSession;
$ok(A::current() === null, 'réinitialisation : la session ouverte avec l\'ancien mot de passe est fermée');
$libre();
$ok(A::connexion('camille.durand@exemple.org', $mdp) === A::ECHEC_CONNEXION && A::connexion('camille.durand@exemple.org', $nouveau) === 'ok', 'réinitialisation : ancien mot de passe refusé, nouveau accepté');
for ($i = 0; $i < 4; $i++) {
    A::demanderReinitialisation('camille.durand@exemple.org');
}
$ok(Jetons::recents((int) $m['id'], 'reinitialisation', 900) === 3, 'mot de passe oublié : 3 liens par compte et par quart d\'heure au plus');
$libre();

// Réinitialisation d'un compte jamais confirmé (adresse inscrite par un tiers) : le lien prouve la boîte, le compte est confirmé.
Db::run("UPDATE membre_jetons SET cree_le = '2000-01-01 00:00:00'");
A::demanderReinitialisation('dominique@exemple.org');
$t4 = $jeton($dernierMail());
$ok(A::reinitialiser($t4, 'une phrase choisie par moi') === [] && Db::run('SELECT confirme_le FROM membres WHERE email = ?', ['dominique@exemple.org'])->fetchColumn() !== null, 'réinitialisation d\'un compte non confirmé : mot de passe du tiers remplacé, compte confirmé');

// ---------------------------------------------------------------- Réglages : adresse de l'arborescence
$routes = require dirname(__DIR__) . '/app/routes.php';
$ok(App\Membre\MembreMails::page() === '/reglages/' && $routes->has('/reglages/') && $routes->has('/compte/') && $routes->has('/compte/connexion/'), 'réglages : page du compte à /reglages/, /compte/ gardé pour la redirection, connexion inchangée');
$ok(in_array('/reglages', (array) config('security.private_prefixes'), true) && in_array('/compte', (array) config('security.private_prefixes'), true), 'réglages : /reglages et /compte en préfixes privés (noindex, no-store)');

// ---------------------------------------------------------------- Mon compte
$session();
$libre();
A::connexion('camille.durand@exemple.org', $nouveau);
$id = A::current()['id'];
$ok(isset(A::majProfil($id, ['pseudo' => 'x'])['pseudo']), 'profil : pseudo trop court refusé');
$ok(A::majProfil($id, ['pseudo' => 'dominique']) === ['pseudo' => A::PSEUDO_PRIS], 'profil : pseudo d\'un autre compte refusé');
$ok(isset(A::majProfil($id, ['pseudo' => 'admin'])['pseudo']), 'profil : pseudo réservé refusé');
$ok(A::majProfil($id, ['pseudo' => 'camille_75']) === [], 'profil : garder son propre pseudo accepté');
$ok(A::majProfil($id, ['pseudo' => 'Cam_2026']) === [] && A::current()['pseudo'] === 'cam_2026', 'profil : nouveau pseudo enregistré');

// Avatar et visibilité (F2) : valeurs de départ, liste blanche, rien d'enregistré si un champ est refusé.
$ok(A::current()['avatar'] === P::avatarParDefaut($id) && Db::run('SELECT avatar FROM membres WHERE id = ?', [$id])->fetchColumn() === P::avatarParDefaut($id), 'profil : avatar de départ tiré de l\'identifiant, enregistré à l\'inscription');
$ok(A::current()['visibilite'] === 'amis', 'profil : visibilité « amis » par défaut');
$ok(P::avatarParDefaut(1) === 'pop-corn' && P::avatarParDefaut(13) === 'pop-corn' && P::avatarParDefaut(2) === 'ticket' && count(P::avatars()) === 12, 'profil : 12 avatars, attribués tour à tour selon l\'identifiant');
foreach (['../etc/passwd', 'photo.jpg', '', 'POP-CORN', ['pop-corn']] as $mauvais) {
    $ok(A::majProfil($id, ['pseudo' => 'cam_2026', 'avatar' => $mauvais]) === ['avatar' => P::AVATAR_INCONNU], 'profil : avatar hors liste refusé (' . json_encode($mauvais) . ')');
}
foreach (['tous', 'Public', '', 'privé', ['amis']] as $mauvais) {
    $ok(A::majProfil($id, ['pseudo' => 'cam_2026', 'visibilite' => $mauvais]) === ['visibilite' => P::VISIBILITE_INCONNUE], 'profil : visibilité hors liste refusée (' . json_encode($mauvais, JSON_UNESCAPED_UNICODE) . ')');
}
$ok(A::majProfil($id, ['pseudo' => 'nouveau_nom', 'avatar' => 'clap', 'visibilite' => 'nulle']) !== [] && A::current()['pseudo'] === 'cam_2026' && A::current()['avatar'] === P::avatarParDefaut($id), 'profil : un champ refusé, rien d\'enregistré');
$ok(A::majProfil($id, ['pseudo' => 'cam_2026', 'avatar' => 'clap', 'visibilite' => 'prive']) === [] && A::current()['avatar'] === 'clap' && A::current()['visibilite'] === 'prive', 'profil : avatar et visibilité enregistrés');
$ok(A::majProfil($id, ['pseudo' => 'cam_2026']) === [] && A::current()['avatar'] === 'clap' && A::current()['visibilite'] === 'prive', 'profil : avatar et visibilité absents de la saisie, inchangés');
$pdo = Db::pdo();
foreach (["UPDATE membres SET avatar = 'photo' WHERE id = $id", "UPDATE membres SET visibilite = 'tous' WHERE id = $id"] as $sql) {
    try {
        $pdo->exec($sql);
        $refuse = false;
    } catch (\PDOException) {
        $refuse = true;
    }
    $ok($refuse, 'profil : la base refuse une valeur hors liste (' . $sql . ')');
}
foreach (array_keys(P::avatars()) as $nom) {
    $taille = filesize(dirname(__DIR__) . "/public/assets/avatars/$nom.svg");
    $ok($taille !== false && $taille < 1536, "avatar : fichier $nom.svg présent, moins de 1,5 Ko");
}
A::majProfil($id, ['pseudo' => 'cam_2026', 'avatar' => 'bobine', 'visibilite' => 'public']);

// Messages du compte : une phrase dans la page (sous le titre, ou en tête de la section de l'ancre), jamais une bulle.
App\Core\Session::flash('Ton profil est enregistré.', 'success', 'profil');
App\Core\Session::flash('Adresse confirmée : ton compte est actif et tu es connecté.');
$_SERVER['REQUEST_URI'] = '/reglages/';
$html = App\Core\View::capture('membre/compte', ['membre' => A::current(), 'profil' => [], 'adresse' => [], 'motDePasse' => ['_errors' => ['actuel' => 'Mot de passe actuel incorrect.']], 'liens' => [], 'flashes' => App\Core\Session::takeFlashes()]);
$ok(preg_match('#<h2 class="mbr-section__titre" id="t-profil">Profil</h2>\s*<p class="message mbr-message" role="status">Ton profil est enregistré\.</p>#', $html) === 1, 'message du profil : phrase en tête de la section Profil, role="status"');
$ok(preg_match('#</header>\s*<p class="message mbr-message" role="status">Adresse confirmée#', $html) === 1 && substr_count($html, 'Ton profil est enregistré.') === 1, 'message sans section : sous le titre de la page, une seule fois');
$ok(!str_contains($html, 'alerte') && !str_contains($html, 'class="notes"') && preg_match('#<p class="message[^"]*"[^>]*><svg#', $html) === 0, 'messages sans carte ni icône de statut ni bulle');
$ok(preg_match('#<input id="m-actuel"[^>]*aria-invalid="true" autofocus#', $html) === 1 && substr_count($html, ' autofocus') === 1, 'réglages : focus sur le premier champ en erreur, un seul autofocus');
// Refonte (maquette refonte-parcours/reglages.md) : bandeau de la section Moi, sommaire, formulaires du compte en volets.
$ok(str_contains($html, '<header class="profil-entete mbr-bandeau">') && str_contains($html, '<h1>Réglages</h1>') && str_contains($html, 'href="/@cam_2026/">Voir mon profil</a>')
    && preg_match_all('#<a class="mbr-sommaire__lien" href="\#(profil|compte|preferences|donnees)">#', $html) === 4, 'réglages : bandeau de la section Moi, quatre rubriques au sommaire');
$ok(str_contains($html, '<details class="mbr-volet" data-fenetre-titre="Changer de mot de passe" open>') && str_contains($html, '<details class="mbr-volet" data-fenetre-titre="Changer d\'adresse e-mail">')
    && str_contains($html, '<details class="mbr-volet" data-fenetre-titre="Supprimer mon compte">') && str_contains($html, '<li class="mbr-ligne" id="adresse" data-zone="adresse">'),
    'réglages : adresse, mot de passe et suppression en volets (fenêtre avec JavaScript), volet refusé ouvert d\'office');
$html = App\Core\View::capture('membre/compte', ['membre' => A::current(), 'profil' => [], 'adresse' => [], 'motDePasse' => [], 'suppression' => ['password' => 'Mot de passe incorrect.'], 'liens' => [], 'flashes' => []]);
$ok(str_contains($html, '<details class="mbr-volet" data-fenetre-titre="Supprimer mon compte" open>') && preg_match('#<input id="s-mdp"[^>]*aria-invalid="true"#', $html) === 1
    && str_contains($html, 'name="depuis" value="reglages"') && str_contains($html, 'data-envoi="normal"'), 'réglages : suppression refusée, volet ouvert, champ en erreur, envoi classique');
$html = App\Core\View::capture('membre/suppression', ['membre' => A::current(), 'erreurs' => [], 'flashes' => []]);
$ok(preg_match('#<nav class="[^"]*ariane[^"]*"[^>]*>.*?href="' . preg_quote(App\Membre\MembreMails::page(), '#') . '">Réglages</a>.*?<span aria-current="page">Supprimer mon compte</span>#s', $html) === 1,
    'suppression du compte : fil d\'Ariane par les réglages, comme l\'import');

// Changement de mot de passe : cette session reste, une autre est fermée.
$autre = $_SESSION;
$ok(isset(A::changerMotDePasse($id, 'faux', 'encore une phrase solide')['actuel']), 'changement de mot de passe : actuel faux refusé');
$ok(A::changerMotDePasse($id, $nouveau, 'encore une phrase solide') === [] && A::current() !== null, 'changement de mot de passe : enregistré, cette session reste ouverte');
$garde = $_SESSION;
$_SESSION = $autre;
$ok(A::current() === null, 'changement de mot de passe : les autres sessions sont fermées');
$_SESSION = $garde;
$ok(str_contains((string) $dernierMail()['subject'], 'mot de passe a changé'), 'changement de mot de passe : e-mail d\'avertissement');
$libre();

// Changement d'adresse.
$ok(isset(A::demanderChangementAdresse($id, 'nouvelle@exemple.org', 'faux')['password']), 'nouvelle adresse : mot de passe exigé');
$ok(isset(A::demanderChangementAdresse($id, 'camille.durand@exemple.org', 'encore une phrase solide')['email']), 'nouvelle adresse : identique refusée');
$avant = $nbMails();
$ok(A::demanderChangementAdresse($id, 'dominique@exemple.org', 'encore une phrase solide') === [] && $nbMails() === $avant + 1
    && str_contains((string) $dernierMail()['subject'], 'déjà un compte'), 'nouvelle adresse déjà prise : même réponse, e-mail à cette adresse seulement');
$ok(A::demanderChangementAdresse($id, 'c.durand@exemple.org', 'encore une phrase solide') === [], 'nouvelle adresse : demande acceptée');
$mails = Db::run('SELECT to_email, body_text FROM outbox ORDER BY id DESC LIMIT 2')->fetchAll();
$t5 = $jeton(['body_text' => $mails[1]['body_text']]);
$ok($mails[1]['to_email'] === 'c.durand@exemple.org' && $t5 !== '' && $mails[0]['to_email'] === 'camille.durand@exemple.org' && !str_contains((string) $mails[0]['body_text'], 'c.durand@'), 'nouvelle adresse : lien à la nouvelle, avertissement masqué à l\'ancienne');
$ok(A::current()['email'] === 'camille.durand@exemple.org', 'nouvelle adresse : rien ne change avant le clic');
$ok(A::adresseValide($t5) === 'c.durand@exemple.org' && A::confirmerAdresse($t5) === null && A::current()['email'] === 'c.durand@exemple.org', 'nouvelle adresse : confirmée par le lien');
$ok(A::confirmerAdresse($t5) !== null, 'nouvelle adresse : lien à usage unique');

// ---------------------------------------------------------------- export et suppression
A::$exports['demandes'] = static fn (int $membre): array => [['objet' => 'Exemple', 'membre' => $membre]];
$export = A::exporter($id);
$texte = json_encode($export, JSON_THROW_ON_ERROR);
$ok($export['compte']['email'] === 'c.durand@exemple.org' && $export['compte']['pseudo'] === 'cam_2026' && !empty($export['compte']['age_confirme_le']) && $export['demandes'][0]['membre'] === $id && !str_contains($texte, 'argon2') && !str_contains($texte, 'password'), 'export : pseudo, accord des 15 ans et données des modules, aucun secret');
$ok(($export['compte']['avatar'] ?? null) === 'bobine' && ($export['compte']['visibilite'] ?? null) === 'public', 'export : avatar et visibilité du profil');

A::$blocages[] = static fn (int $membre): ?string => $membre === $id ? 'Un défi est en cours : termine-le avant de supprimer ton compte.' : null;
$ok(isset(A::supprimer($id, 'faux')['password']), 'suppression : mot de passe exigé');
$ok(isset(A::supprimer($id, 'encore une phrase solide')['_']) && A::current() !== null, 'suppression : bloquée par un autre module');
A::$blocages = [];
$nettoye = false;
A::$avantSuppression[] = static function (int $membre) use (&$nettoye, $id): void { $nettoye = $membre === $id; };
$libre();
$ok(A::supprimer($id, 'encore une phrase solide') === [] && $nettoye, 'suppression : nettoyage des autres modules appelé');
$ok(A::current() === null && !Db::run('SELECT 1 FROM membres WHERE id = ?', [$id])->fetchColumn()
    && (int) Db::run('SELECT COUNT(*) FROM membre_jetons WHERE membre_id = ?', [$id])->fetchColumn() === 0, 'suppression : compte et liens effacés, session fermée');

// ---------------------------------------------------------------- purge
A::inscrire(['email' => 'oubli@exemple.org', 'pseudo' => 'sam', 'age' => '1', 'password' => 'une longue phrase de test']);
Db::run("UPDATE membres SET cree_le = '2000-01-01 00:00:00' WHERE email = 'oubli@exemple.org'");
A::purger();
$ok(!Db::run("SELECT 1 FROM membres WHERE email = 'oubli@exemple.org'")->fetchColumn(), 'purge : compte jamais confirmé supprimé après le délai');

// ---------------------------------------------------------------- page préchargée par le navigateur
App\Core\Session::flash('Message gardé.');
App\Core\Session::old('essai', ['pseudo' => 'sam']);
$_SERVER['HTTP_SEC_PURPOSE'] = 'prefetch;prerender';
$avance = App\Core\Session::takeFlashes();
$saisie = App\Core\Session::old('essai');
unset($_SERVER['HTTP_SEC_PURPOSE']);
$ok($avance === [] && $saisie === ['pseudo' => 'sam'] && (App\Core\Session::takeFlashes()[0]['message'] ?? '') === 'Message gardé.'
    && App\Core\Session::old('essai') === ['pseudo' => 'sam'] && App\Core\Session::old('essai') === [],
    'préchargement : message et saisie gardés pour la page vraiment ouverte');

Db::run('DELETE FROM outbox'); // rien à envoyer à la fin du script
@unlink($base);
@unlink($base . '-wal');
@unlink($base . '-shm');
fwrite(STDOUT, $echecs === 0 ? "Tout est bon.\n" : "$echecs échec(s).\n");
ob_end_clean();
exit($echecs === 0 ? 0 : 1);
