<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

/**
 * Compte rendu de la tâche planifiée (scripts/cron.php), gardé dans config admin.cron_etat (data/cron-etat.json) à la fin
 * de chaque passage : début, durée, et pour chaque tâche son résultat, son compte rendu court (masqué : ni adresse, ni
 * IP, ni jeton), sa durée et sa dernière réussite (reprise du passage précédent). Lu par Système et par les alertes.
 */
final class Taches
{
    /** Fichier du compte rendu, remplaçable dans les tests (sinon config admin.cron_etat). */
    public static ?string $fichier = null;

    /**
     * @param array<string, array{ok: bool, compte: string, duree: float}> $resultats nom de la tâche => résultat
     */
    public static function enregistrer(array $resultats, float $debut, float $fin): void
    {
        $avant = self::lire();
        $taches = [];
        foreach ($resultats as $nom => $r) {
            $precedente = $avant['taches'][$nom]['derniere_reussite'] ?? null;
            $taches[$nom] = [
                'ok' => $r['ok'],
                'compte' => Masque::texte($r['compte'], 200),
                'duree' => round($r['duree'], 3),
                'derniere_reussite' => $r['ok'] ? date('Y-m-d H:i:s', (int) $fin) : (is_string($precedente) ? $precedente : null),
            ];
        }
        $etat = ['debut' => date('Y-m-d H:i:s', (int) $debut), 'fin' => date('Y-m-d H:i:s', (int) $fin), 'duree' => round($fin - $debut, 2), 'taches' => $taches];
        $f = self::fichier();
        is_dir(dirname($f)) || mkdir(dirname($f), 0775, true);
        file_put_contents($f . '.tmp', json_encode($etat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT), LOCK_EX);
        rename($f . '.tmp', $f);
    }

    /** @return ?array{debut: string, fin: string, duree: float, taches: array<string, array{ok: bool, compte: string, duree: float, derniere_reussite: ?string}>} */
    public static function lire(): ?array
    {
        $f = self::fichier();
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return is_array($d) && is_string($d['fin'] ?? null) && is_array($d['taches'] ?? null) ? $d : null;
    }

    private static function fichier(): string
    {
        return self::$fichier ?? (string) config('admin.cron_etat', ROOT . '/data/cron-etat.json');
    }
}
