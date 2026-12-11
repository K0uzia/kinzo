<?php
declare(strict_types=1);

/*
 * Tâche planifiée de l'hébergeur (panneau d'administration), par exemple toutes les 15 minutes :
 *   php <chemin du site>/scripts/cron.php
 * Chaque tâche est indépendante : l'échec de l'une est journalisé et n'empêche pas les suivantes.
 * Un verrou (data/cron.lock) évite deux exécutions simultanées quand une tâche dure plus que l'intervalle.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

is_dir(ROOT . '/data') || mkdir(ROOT . '/data', 0775, true);
$lock = fopen(ROOT . '/data/cron.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDOUT, date('Y-m-d H:i') . ' : exécution précédente encore en cours, rien à faire.' . PHP_EOL);
    exit(0);
}

// Routes chargées pour ce qu'elles branchent hors des pages : nettoyage des modules avant la suppression d'un compte
// (MembreAuth::$avantSuppression), même chemin que la suppression demandée par le membre.
require ROOT . '/app/routes.php';

/** @var array<string, callable(): string> $tasks nom => tâche, qui renvoie un compte rendu court */
$tasks = [
    // Une sauvegarde chiffrée par jour (gardée 30 jours), au premier passage après l'heure réglée : la trace est la
    // sauvegarde elle-même (nom daté, type « quotidienne »), relue à chaque passage. Échec : code 1, réessai au suivant.
    'sauvegarde de la base' => static function (): string {
        $s = App\Sauvegarde\Sauvegarde::depuisConfig();
        $compte = [];
        $faite = array_filter($s->lister(), static fn (array $l): bool => $l['type'] === 'quotidienne' && str_starts_with($l['date'], date('Y-m-d')));
        if ($faite === [] && (int) date('G') >= (int) config('sauvegarde.heure_quotidienne', 3)) {
            $r = $s->creer('quotidienne');
            $compte[] = $r['nom'] . ($r['supprimes'] !== [] ? ', ' . count($r['supprimes']) . ' ancienne(s) supprimée(s)' : '');
        }
        // Vérification complète de la plus récente (déchiffrement, intégrité, tables) une fois par semaine.
        $plus = $s->plusRecente();
        $v = $s->derniereVerification();
        if ($plus !== null && ($v === null || strtotime($v['date']) < time() - (int) config('sauvegarde.verification_jours', 7) * 86400)) {
            $r = $s->verifier($plus['fichier']);
            $s->memoriserVerification($r);
            if (!$r['ok']) {
                throw new RuntimeException('vérification de ' . $plus['nom'] . ' en échec : ' . implode(' ; ', $r['problemes']));
            }
            $compte[] = $plus['nom'] . ' vérifiée';
        }
        return $compte === [] ? 'rien à faire' : implode(', ', $compte);
    },
    // Calendrier (F25) : dates des séries suivies, récap de la semaine mis en file avant l'envoi ci-dessous.
    'calendrier et récap' => static fn (): string => App\Calendrier\Calendrier::tache(),
    // Notifications de nouveaux épisodes : après le calendrier (dates fraîches), une par jour et par membre au plus.
    'notifications de nouveaux épisodes' => static fn (): string => App\Notifications\Episodes::tache(),
    // Comptes sans connexion (décision du 2026-12-03) : avertis 30 jours avant les 3 ans, supprimés à 3 ans. Avant
    // l'envoi ci-dessous, pour que leurs e-mails partent au même passage.
    'comptes sans connexion' => static fn (): string => App\Membre\Inactifs::tache(),
    // Administration (décision du 2026-12-11) : résumé des alertes à l'administrateur, une fois par jour au plus et
    // seulement s'il y a une alerte, mis en file avant l'envoi ci-dessous.
    'résumé des alertes' => static fn (): string => App\Admin\Resume::tache(),
    'e-mails différés' => static fn (): string => App\Core\Outbox::flush() . ' envoyé(s)',
    // E-mails abandonnés effacés 30 jours après l'abandon (adresse et corps compris), compteurs d'envoi après 90 jours ;
    // journal de l'administration gardé un an.
    'e-mails abandonnés et journal' => static fn (): string => App\Core\Outbox::purgerAbandonnes() . ' e-mail(s) ou compteur(s) effacé(s), '
        . App\Admin\Journal::purger() . ' ligne(s) du journal',
    'comptes et liens membres' => static fn (): string => App\Membre\MembreAuth::purger() . ' purgé(s)',
    'limites de débit' => static fn (): string => App\Core\FormGuard::purge() . ' trace(s) purgée(s)',
    // TMDB API Terms §1.C : contenu gardé 6 mois au plus. Rafraîchi par lots avant la limite, supprimé au-delà.
    'fiches TMDB rafraîchies' => static fn (): string => App\Oeuvres\Catalogue::rafraichir() . ' relue(s)',
    'fiches TMDB trop anciennes' => static fn (): string => App\Oeuvres\Catalogue::purger() . ' supprimée(s)',
    'actions du suivi' => static fn (): string => App\Suivi\Suivi::purger() . ' purgée(s)',
    // Table de correspondance des anime (AnimeAPI, import MyAnimeList, F17) : relue une fois par semaine, ancienne gardée en cas d'échec.
    'correspondances des anime' => static fn (): string => App\Import\AnimeApi::entretenir(),
    // Import de l'historique (F16, F17) : imports en cours avancés par lots, abandonnés arrêtés, anciens supprimés.
    'imports d\'historique' => static fn (): string => App\Import\Import::tache(),
    'listes par genre' => static fn (): string => App\Listes\Listes::entretenir(),
    // Modération (DSA) : signalements traités effacés 6 mois après la décision, journal des décisions après un an.
    'signalements traités' => static fn (): string => App\Communaute\Blocs::actif() ? App\Communaute\Moderation::purger() . ' ligne(s) purgée(s)' : 'migration 490 à appliquer',
    'tendances TMDB' => static fn (): string => (count(App\Oeuvres\Catalogue::tendances('film')) + count(App\Oeuvres\Catalogue::tendances('serie'))) . ' affiche(s) prête(s)',
    'journal PHP' => static function (): string {
        // Journal d'erreurs gardé sous 5 Mo (l'ancien est renommé, une seule génération conservée) et 6 mois au plus
        // (« Journaux techniques » de /confidentialite/) : entrées plus anciennes effacées, dans les deux fichiers.
        $log = ROOT . '/data/php-errors.log';
        $compte = [];
        if (is_file($log) && filesize($log) > 5 * 1024 * 1024) {
            rename($log, $log . '.1');
            $compte[] = 'archivé';
        }
        $effacees = App\Core\Journaux::purger($log) + App\Core\Journaux::purger($log . '.1');
        if ($effacees > 0) {
            $compte[] = $effacees . ' ligne(s) de plus de ' . App\Core\Journaux::MOIS . ' mois effacée(s)';
        }
        return $compte === [] ? 'rien à faire' : implode(', ', $compte);
    },
];

$report = [];
$resultats = [];
$code = 0;
$debut = microtime(true);
foreach ($tasks as $name => $task) {
    $t0 = microtime(true);
    try {
        $compte = $task();
        $report[] = "$name : " . $compte;
        $resultats[$name] = ['ok' => true, 'compte' => $compte, 'duree' => microtime(true) - $t0];
    } catch (Throwable $e) {
        error_log("Tâche planifiée « $name » : " . $e->getMessage());
        $report[] = "$name : échec (voir le journal)";
        $resultats[$name] = ['ok' => false, 'compte' => 'échec : ' . $e->getMessage(), 'duree' => microtime(true) - $t0];
        $code = 1;
    }
}

// Compte rendu gardé pour l'administration (/admin/systeme/) : dernier passage, durée et résultat de chaque tâche.
try {
    App\Admin\Taches::enregistrer($resultats, $debut, microtime(true));
} catch (Throwable $e) {
    error_log('Tâche planifiée : compte rendu non enregistré : ' . $e->getMessage());
    $code = 1;
}

fwrite(STDOUT, date('Y-m-d H:i') . ' ' . implode(' ; ', $report) . PHP_EOL);
flock($lock, LOCK_UN);
fclose($lock);
exit($code);
