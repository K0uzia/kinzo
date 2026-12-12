<?php
declare(strict_types=1);

/*
 * Tâche planifiée de l'hébergeur (panneau d'administration), par exemple toutes les 15 minutes :
 *   php <chemin du site>/scripts/cron.php
 * Tâches et passage : App\Admin\Planifiee (aussi lancée à la main depuis l'administration, Système). Un verrou
 * (data/cron.lock) évite deux exécutions simultanées quand une tâche dure plus que l'intervalle.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

// Routes chargées pour ce qu'elles branchent hors des pages : nettoyage des modules avant la suppression d'un compte
// (MembreAuth::$avantSuppression), même chemin que la suppression demandée par le membre.
require ROOT . '/app/routes.php';

$r = App\Admin\Planifiee::lancer();
if ($r['statut'] === 'occupe') {
    fwrite(STDOUT, date('Y-m-d H:i') . ' : exécution précédente encore en cours, rien à faire.' . PHP_EOL);
    exit(0);
}
fwrite(STDOUT, date('Y-m-d H:i') . ' ' . implode(' ; ', $r['rapport']) . PHP_EOL);
exit($r['code']);
