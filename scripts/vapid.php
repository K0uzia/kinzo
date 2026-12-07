<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Crée la paire de clés VAPID des notifications (make vapid) et l'affiche UNE fois, sans rien écrire sur le disque :
 *   php scripts/vapid.php              nouvelle paire (refusée si des clés sont déjà réglées)
 *   php scripts/vapid.php --remplacer  nouvelle paire même si des clés existent (tous les appareils devront se réabonner)
 * Les deux lignes vont dans le .env du serveur (sur KouziaHub : variables du site), jamais dans le dépôt, un chat ou
 * un e-mail. La clé privée signe les envois : la garder aussi dans le gestionnaire de mots de passe.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// PHP sous Windows charge souvent openssl à la demande : relance une fois avec l'extension.
if (!extension_loaded('openssl') && getenv('KINZO_VAPID_RELANCE') === false && function_exists('passthru')) {
    putenv('KINZO_VAPID_RELANCE=1');
    passthru(escapeshellarg(PHP_BINARY) . ' -d extension=openssl ' . escapeshellarg(__FILE__) . (in_array('--remplacer', $argv, true) ? ' --remplacer' : ''), $code);
    exit($code);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Notifications\Vapid;

if (!extension_loaded('openssl')) {
    fwrite(STDERR, "Extension openssl de PHP absente : l'activer (paquet php-openssl), puis relancer." . PHP_EOL);
    exit(1);
}
$existantes = ($_ENV['VAPID_PUBLIC_KEY'] ?? '') !== '' || ($_ENV['VAPID_PRIVATE_KEY'] ?? '') !== '';
if ($existantes && !in_array('--remplacer', $argv, true)) {
    fwrite(STDERR, "Des clés VAPID sont déjà réglées dans ce .env. En créer d'autres coupe tous les appareils abonnés (ils devront réactiver les notifications)." . PHP_EOL
        . "Pour le faire quand même : php scripts/vapid.php --remplacer" . PHP_EOL);
    exit(1);
}

try {
    $cles = Vapid::generer();
} catch (RuntimeException $e) {
    fwrite(STDERR, 'Clés non créées : ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "Clés VAPID créées (affichées une seule fois, rien n'est enregistré) : copie ces deux lignes dans le .env du serveur." . PHP_EOL . PHP_EOL);
fwrite(STDOUT, 'VAPID_PUBLIC_KEY=' . $cles['public'] . PHP_EOL);
fwrite(STDOUT, 'VAPID_PRIVATE_KEY=' . $cles['prive'] . PHP_EOL . PHP_EOL);
fwrite(STDOUT, "Garde aussi la clé privée dans le gestionnaire de mots de passe. Ne la mets jamais dans le dépôt." . PHP_EOL);
