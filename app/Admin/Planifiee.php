<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

/**
 * Tâche planifiée (scripts/cron.php, Tâches Cron de l'hébergeur toutes les 15 minutes) : la liste des tâches et leur
 * passage, sous le verrou data/cron.lock (jamais deux passages à la fois). Aussi lancée à la main depuis Système
 * (« Lancer maintenant ») : dans une requête, les tâches longues (appels réseau, lots) restent à la tâche planifiée et
 * aucune tâche ne démarre après le budget de secondes ; le compte rendu garde la date du dernier passage planifié à part.
 * Chaque tâche est indépendante : l'échec de l'une est journalisé et n'empêche pas les suivantes.
 */
final class Planifiee
{
    /** Verrou, remplaçable dans les tests (sinon data/cron.lock). */
    public static ?string $verrou = null;

    /** @return array<string, array{0: callable(): string, 1: bool}> nom => [tâche qui renvoie un compte rendu court, longue] */
    public static function taches(): array
    {
        return [
            // Une sauvegarde chiffrée par jour (gardée 30 jours), au premier passage après l'heure réglée : la trace est la
            // sauvegarde elle-même (nom daté, type « quotidienne »), relue à chaque passage. Échec : réessai au suivant.
            'sauvegarde de la base' => [static function (): string {
                $s = \App\Sauvegarde\Sauvegarde::depuisConfig();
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
                        throw new \RuntimeException('vérification de ' . $plus['nom'] . ' en échec : ' . implode(' ; ', $r['problemes']));
                    }
                    $compte[] = $plus['nom'] . ' vérifiée';
                }
                return $compte === [] ? 'rien à faire' : implode(', ', $compte);
            }, false],
            // Calendrier (F25) : dates des séries suivies, récap de la semaine mis en file avant l'envoi ci-dessous.
            'calendrier et récap' => [static fn (): string => \App\Calendrier\Calendrier::tache(), true],
            // Notifications de nouveaux épisodes : après le calendrier (dates fraîches), une par jour et par membre au plus.
            'notifications de nouveaux épisodes' => [static fn (): string => \App\Notifications\Episodes::tache(), true],
            // Comptes sans connexion (décision du 2026-12-03) : avertis 30 jours avant les 3 ans, supprimés à 3 ans. Avant
            // l'envoi ci-dessous, pour que leurs e-mails partent au même passage.
            'comptes sans connexion' => [static fn (): string => \App\Membre\Inactifs::tache(), false],
            // Résumé des alertes à l'administrateur, une fois par jour au plus et seulement s'il y a une alerte.
            'résumé des alertes' => [static fn (): string => Resume::tache(), false],
            'e-mails différés' => [static fn (): string => \App\Core\Outbox::flush() . ' envoyé(s)', false],
            // E-mails abandonnés effacés 30 jours après l'abandon, compteurs d'envoi après 90 jours ; journal gardé un an.
            'e-mails abandonnés et journal' => [static fn (): string => \App\Core\Outbox::purgerAbandonnes() . ' e-mail(s) ou compteur(s) effacé(s), '
                . Journal::purger() . ' ligne(s) du journal', false],
            'comptes et liens membres' => [static fn (): string => \App\Membre\MembreAuth::purger() . ' purgé(s)', false],
            'limites de débit' => [static fn (): string => \App\Core\FormGuard::purge() . ' trace(s) purgée(s)', false],
            // TMDB API Terms §1.C : contenu gardé 6 mois au plus. Rafraîchi par lots avant la limite, supprimé au-delà.
            'fiches TMDB rafraîchies' => [static fn (): string => \App\Oeuvres\Catalogue::rafraichir() . ' relue(s)', true],
            'fiches TMDB trop anciennes' => [static fn (): string => \App\Oeuvres\Catalogue::purger() . ' supprimée(s)', false],
            'actions du suivi' => [static fn (): string => \App\Suivi\Suivi::purger() . ' purgée(s)', false],
            // Table de correspondance des anime (AnimeAPI, import MyAnimeList, F17) : relue une fois par semaine.
            'correspondances des anime' => [static fn (): string => \App\Import\AnimeApi::entretenir(), true],
            // Import de l'historique (F16, F17) : imports en cours avancés par lots, abandonnés arrêtés, anciens supprimés.
            'imports d\'historique' => [static fn (): string => \App\Import\Import::tache(), true],
            'listes par genre' => [static fn (): string => \App\Listes\Listes::entretenir(), true],
            // Modération (DSA) : signalements traités effacés 6 mois après la décision, journal des décisions après un an.
            'signalements traités' => [static fn (): string => \App\Communaute\Blocs::actif() ? \App\Communaute\Moderation::purger() . ' ligne(s) purgée(s)' : 'migration 490 à appliquer', false],
            'tendances TMDB' => [static fn (): string => (count(\App\Oeuvres\Catalogue::tendances('film')) + count(\App\Oeuvres\Catalogue::tendances('serie'))) . ' affiche(s) prête(s)', true],
            'journal PHP' => [static function (): string {
                // Journal d'erreurs gardé sous 5 Mo (une génération conservée) et 6 mois au plus (« Journaux techniques ») :
                // celui que règle app/bootstrap.php (data/php-errors.log).
                $log = (string) ini_get('error_log') !== '' ? (string) ini_get('error_log') : ROOT . '/data/php-errors.log';
                $compte = [];
                if (is_file($log) && filesize($log) > 5 * 1024 * 1024) {
                    rename($log, $log . '.1');
                    $compte[] = 'archivé';
                }
                $effacees = \App\Core\Journaux::purger($log) + \App\Core\Journaux::purger($log . '.1');
                if ($effacees > 0) {
                    $compte[] = $effacees . ' ligne(s) de plus de ' . \App\Core\Journaux::MOIS . ' mois effacée(s)';
                }
                return $compte === [] ? 'rien à faire' : implode(', ', $compte);
            }, false],
        ];
    }

    /**
     * Un passage, sous le verrou. $aLaMain : lancé depuis l'administration (tâches longues laissées, budget en secondes).
     * $taches remplace la liste (tests).
     * @param ?array<string, array{0: callable(): string, 1: bool}> $taches
     * @return array{statut: 'ok'|'occupe', code: int, rapport: list<string>, faites: int, reussies: int, laissees: int}
     */
    public static function lancer(bool $aLaMain = false, float $budget = 20.0, ?array $taches = null): array
    {
        $fichier = self::$verrou ?? ROOT . '/data/cron.lock';
        is_dir(dirname($fichier)) || mkdir(dirname($fichier), 0775, true);
        $verrou = fopen($fichier, 'c');
        if ($verrou === false || !flock($verrou, LOCK_EX | LOCK_NB)) {
            if ($verrou !== false) {
                fclose($verrou);
            }
            return ['statut' => 'occupe', 'code' => 0, 'rapport' => [], 'faites' => 0, 'reussies' => 0, 'laissees' => 0];
        }
        $rapport = [];
        $resultats = [];
        $laissees = 0;
        $code = 0;
        $debut = microtime(true);
        try {
            foreach ($taches ?? self::taches() as $nom => [$tache, $longue]) {
                if ($aLaMain && ($longue || ($resultats !== [] && microtime(true) - $debut > $budget))) {
                    $laissees++;
                    continue;
                }
                $t0 = microtime(true);
                try {
                    $compte = $tache();
                    $rapport[] = "$nom : " . $compte;
                    $resultats[$nom] = ['ok' => true, 'compte' => $compte, 'duree' => microtime(true) - $t0];
                } catch (\Throwable $e) {
                    error_log("Tâche planifiée « $nom » : " . $e->getMessage());
                    $rapport[] = "$nom : échec (voir le journal)";
                    $resultats[$nom] = ['ok' => false, 'compte' => 'échec : ' . $e->getMessage(), 'duree' => microtime(true) - $t0];
                    $code = 1;
                }
            }
            // Compte rendu gardé pour l'administration (/admin/systeme/) : dernier passage, durée et résultat de chaque tâche.
            try {
                Taches::enregistrer($resultats, $debut, microtime(true), $aLaMain);
            } catch (\Throwable $e) {
                error_log('Tâche planifiée : compte rendu non enregistré : ' . $e->getMessage());
                $code = 1;
            }
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }
        $reussies = count(array_filter($resultats, static fn (array $r): bool => $r['ok']));
        return ['statut' => 'ok', 'code' => $code, 'rapport' => $rapport, 'faites' => count($resultats), 'reussies' => $reussies, 'laissees' => $laissees];
    }
}
