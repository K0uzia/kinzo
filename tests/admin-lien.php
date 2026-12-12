<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Processus enfant de tests/AdminMembresTest.php (pas un test) : attend le signal de départ (fichier LIEN_DEPART), puis
 * envoie depuis l'administration un lien de nouveau mot de passe au compte LIEN_COMPTE de la base DB_DSN ; écrit le
 * résultat (ok, recent…). Lancé en deux exemplaires à la fois : un double clic ne doit envoyer qu'un e-mail.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = (string) getenv('APP_KEY');
$_ENV['APP_URL'] = (string) getenv('APP_URL');
$_ENV['DB_DSN'] = (string) getenv('DB_DSN');
require dirname(__DIR__) . '/app/bootstrap.php';
// Le message reste dans la file, que le test compte : un exit dans la première fonction d'arrêt empêche l'envoi différé
// (Outbox::flushAfterResponse) d'écrire dans data/mail.log du dépôt.
register_shutdown_function(static function (): void {
    exit(0);
});
$depart = (string) getenv('LIEN_DEPART');
for ($i = 0; $i < 400 && !is_file($depart); $i++) {
    usleep(10000);
}
try {
    fwrite(STDOUT, App\Admin\Membres::envoyerLien((int) getenv('LIEN_ADMIN'), (int) getenv('LIEN_COMPTE'), 'reinitialisation'));
} catch (Throwable $e) {
    fwrite(STDOUT, 'E:' . $e->getMessage());
}
