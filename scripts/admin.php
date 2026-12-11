<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Rôle administrateur (tableau de bord /admin/ et modération des signalements) posé ou retiré sur un compte, en ligne de
 * commande seulement (jamais par une page, jamais codé en dur) :
 *   php scripts/admin.php <pseudo>                 pose le rôle (make admin PSEUDO=<pseudo>)
 *   php scripts/admin.php <pseudo> --retirer       le retire
 *   php scripts/admin.php <pseudo> --nouveau-code  téléphone perdu sans code de secours : second facteur et codes de
 *                                                  secours effacés, nouvel enrôlement à la prochaine visite de /admin/
 * Base : celle du .env (DB_DSN), comme scripts/migrate.php. Code de sortie 1 si le pseudo n'a pas de compte confirmé.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pseudo = App\Social\Amis::pseudo($argv[1] ?? null);
$options = array_slice($argv, 2);
$retirer = in_array('--retirer', $options, true);
$nouveauCode = in_array('--nouveau-code', $options, true);
if ($pseudo === null || ($retirer && $nouveauCode)) {
    fwrite(STDERR, "Usage : php scripts/admin.php <pseudo> [--retirer | --nouveau-code]\n");
    exit(2);
}
if (!App\Communaute\Blocs::actif()) {
    fwrite(STDERR, "La migration 490_communaute.sql n'est pas appliquée : make migrate d'abord.\n");
    exit(1);
}
if ($nouveauCode) {
    $id = App\Core\Db::run('SELECT id FROM membres WHERE pseudo = ? AND confirme_le IS NOT NULL AND admin = 1', [$pseudo])->fetchColumn();
    if ($id === false) {
        fwrite(STDERR, "Aucun compte administrateur confirmé pour le pseudo « $pseudo ».\n");
        exit(1);
    }
    App\Admin\DeuxFacteurs::remiseAZero((int) $id);
    fwrite(STDOUT, "Second facteur de « $pseudo » remis à zéro : ouvre /admin/ et enrôle ton application d'authentification (mot de passe du compte demandé).\n");
    exit(0);
}
if (!App\Communaute\Moderation::poserAdmin($pseudo, !$retirer)) {
    fwrite(STDERR, "Aucun compte confirmé pour le pseudo « $pseudo ».\n");
    exit(1);
}
fwrite(STDOUT, $retirer ? "« $pseudo » n'est plus administrateur.\n" : "« $pseudo » est administrateur : /admin/ lui est ouvert (second facteur à activer à la première visite).\n");
exit(0);
