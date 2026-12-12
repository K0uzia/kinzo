<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

/**
 * Compte rendu de la tâche planifiée (App\Admin\Planifiee), gardé dans config admin.cron_etat (data/cron-etat.json) à
 * la fin de chaque passage : début, durée, et pour chaque tâche son résultat, son compte rendu court (masqué : ni adresse,
 * ni IP, ni jeton), sa durée et sa dernière réussite (reprise du passage précédent). Un passage lancé à la main depuis
 * l'administration garde à part la fin du dernier passage planifié (« planifiee ») : un clic ne fait jamais croire que la
 * tâche de l'hébergeur tourne ; les tâches qu'il a laissées gardent leur dernier résultat. Lu par Système et les alertes.
 */
final class Taches
{
    /** Fichier du compte rendu, remplaçable dans les tests (sinon config admin.cron_etat). */
    public static ?string $fichier = null;

    /**
     * @param array<string, array{ok: bool, compte: string, duree: float}> $resultats nom de la tâche => résultat
     */
    public static function enregistrer(array $resultats, float $debut, float $fin, bool $aLaMain = false): void
    {
        $avant = self::lire();
        $taches = $aLaMain && $avant !== null ? $avant['taches'] : [];
        foreach ($resultats as $nom => $r) {
            $precedente = $avant['taches'][$nom]['derniere_reussite'] ?? null;
            $taches[$nom] = [
                'ok' => $r['ok'],
                'compte' => Masque::texte($r['compte'], 200),
                'duree' => round($r['duree'], 3),
                'derniere_reussite' => $r['ok'] ? date('Y-m-d H:i:s', (int) $fin) : (is_string($precedente) ? $precedente : null),
            ];
        }
        $finTexte = date('Y-m-d H:i:s', (int) $fin);
        $etat = [
            'debut' => date('Y-m-d H:i:s', (int) $debut), 'fin' => $finTexte, 'duree' => round($fin - $debut, 2), 'taches' => $taches,
            'planifiee' => $aLaMain ? ($avant['planifiee'] ?? null) : $finTexte,
            'a_la_main' => $aLaMain,
        ];
        $f = self::fichier();
        is_dir(dirname($f)) || mkdir(dirname($f), 0775, true);
        file_put_contents($f . '.tmp', json_encode($etat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT), LOCK_EX);
        rename($f . '.tmp', $f);
    }

    /**
     * planifiee : fin du dernier passage de la tâche de l'hébergeur (null : jamais) ; a_la_main : dernier passage lancé
     * depuis l'administration. Un ancien compte rendu sans ces champs vient de la tâche planifiée.
     * @return ?array{debut: string, fin: string, duree: float, taches: array<string, array{ok: bool, compte: string, duree: float, derniere_reussite: ?string}>, planifiee: ?string, a_la_main: bool}
     */
    public static function lire(): ?array
    {
        $f = self::fichier();
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        if (!is_array($d) || !is_string($d['fin'] ?? null) || !is_array($d['taches'] ?? null)) {
            return null;
        }
        $d['planifiee'] = array_key_exists('planifiee', $d) ? (is_string($d['planifiee']) ? $d['planifiee'] : null) : $d['fin'];
        $d['a_la_main'] = !empty($d['a_la_main']);
        return $d;
    }

    private static function fichier(): string
    {
        return self::$fichier ?? (string) config('admin.cron_etat', ROOT . '/data/cron-etat.json');
    }
}
