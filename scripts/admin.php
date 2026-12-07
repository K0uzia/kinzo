<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Rôle administrateur (modération du contenu public, /admin/signalements/) posé ou retiré sur un compte, en ligne de
 * commande seulement (jamais par une page, jamais codé en dur) :
 *   php scripts/admin.php <pseudo>            pose le rôle (make admin PSEUDO=<pseudo>)
 *   php scripts/admin.php <pseudo> --retirer  le retire
 * Base : celle du .env (DB_DSN), comme scripts/migrate.php. Code de sortie 1 si le pseudo n'a pas de compte confirmé.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pseudo = App\Social\Amis::pseudo($argv[1] ?? null);
$retirer = in_array('--retirer', array_slice($argv, 2), true);
if ($pseudo === null) {
    fwrite(STDERR, "Usage : php scripts/admin.php <pseudo> [--retirer]\n");
    exit(2);
}
if (!App\Communaute\Blocs::actif()) {
    fwrite(STDERR, "La migration 490_communaute.sql n'est pas appliquée : make migrate d'abord.\n");
    exit(1);
}
if (!App\Communaute\Moderation::poserAdmin($pseudo, !$retirer)) {
    fwrite(STDERR, "Aucun compte confirmé pour le pseudo « $pseudo ».\n");
    exit(1);
}
fwrite(STDOUT, $retirer ? "« $pseudo » n'est plus administrateur.\n" : "« $pseudo » est administrateur : /admin/signalements/ lui est ouvert.\n");
exit(0);
