<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Processus enfant de tests/AdminTest.php (pas un test) : attend le signal de départ (fichier ESSAI_DEPART), puis réserve
 * un essai de code pour le compte ESSAI_COMPTE dans la base DB_DSN ; écrit 1 si l'essai est réservé, 0 sinon.
 * Lancé en douze exemplaires à la fois : le plafond (5) doit tenir malgré la concurrence.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$_ENV['APP_ENV'] = 'local';
$_ENV['APP_KEY'] = (string) getenv('APP_KEY');
$_ENV['DB_DSN'] = (string) getenv('DB_DSN');
require dirname(__DIR__) . '/app/bootstrap.php';
$depart = (string) getenv('ESSAI_DEPART');
for ($i = 0; $i < 400 && !is_file($depart); $i++) {
    usleep(10000);
}
try {
    fwrite(STDOUT, App\Admin\DeuxFacteurs::reserverEssai((int) getenv('ESSAI_COMPTE')) ? '1' : '0');
} catch (Throwable $e) {
    fwrite(STDOUT, 'E');
}
