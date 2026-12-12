<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Core;

/**
 * Durée de conservation des journaux techniques du site (« 6 mois, puis effacés automatiquement », config/legal.php,
 * traitement « Journaux techniques ») : journal d'erreurs de PHP (data/php-errors.log et sa génération archivée).
 * Les journaux du serveur web (journal d'accès de l'hébergeur) ne sont pas ceux de Kinzo : l'hébergement les tient.
 * Entrée du journal : « [08-Dec-2026 06:00:00 Europe/Paris] message » ; une ligne sans date (message sur plusieurs
 * lignes) suit l'entrée qui la précède. Le journal s'écrit dans l'ordre du temps : tout ce qui précède la première entrée
 * récente part, le reste est gardé tel quel.
 */
final class Journaux
{
    /** Durée de conservation, en mois. */
    public const MOIS = 6;

    /**
     * Efface les entrées plus vieilles que $mois mois, par jours entiers (le fichier n'est réécrit qu'une fois par jour
     * au plus). Fichier sans entrée récente : supprimé.
     * @param int|null $maintenant horodatage (tests), sinon l'heure courante
     * @return int lignes effacées
     */
    public static function purger(string $fichier, int $mois = self::MOIS, ?int $maintenant = null): int
    {
        if (!is_file($fichier)) {
            return 0;
        }
        $fuseau = new \DateTimeZone(date_default_timezone_get());
        $limite = (new \DateTimeImmutable('@' . ($maintenant ?? time())))->setTimezone($fuseau)->setTime(0, 0)->modify('-' . max(1, $mois) . ' months')->getTimestamp();
        $lecture = fopen($fichier, 'rb');
        if ($lecture === false) {
            throw new \RuntimeException('journal illisible : ' . basename($fichier));
        }
        $effacees = 0;
        $debut = null;
        while (($ligne = fgets($lecture)) !== false) {
            $date = self::date($ligne, $fuseau);
            if ($date !== null && $date >= $limite) {
                $debut = ftell($lecture) - strlen($ligne);
                break;
            }
            $effacees++;
        }
        if ($effacees === 0) {
            fclose($lecture);
            return 0;
        }
        if ($debut === null) {
            fclose($lecture);
            unlink($fichier);
            return $effacees;
        }
        // Copie de la partie gardée puis remplacement : PHP ouvre le journal à chaque message, les suivants vont au
        // nouveau fichier.
        $copie = $fichier . '.purge';
        $ecriture = fopen($copie, 'wb');
        if ($ecriture === false) {
            fclose($lecture);
            throw new \RuntimeException('copie du journal impossible : ' . basename($copie));
        }
        fseek($lecture, $debut);
        stream_copy_to_stream($lecture, $ecriture);
        fclose($lecture);
        fclose($ecriture);
        if (!rename($copie, $fichier)) {
            unlink($copie);
            throw new \RuntimeException('remplacement du journal impossible : ' . basename($fichier));
        }
        return $effacees;
    }

    /** Horodatage de l'entrée qui commence cette ligne, null pour une ligne sans date. */
    private static function date(string $ligne, \DateTimeZone $defaut): ?int
    {
        if (preg_match('/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2})(?: ([A-Za-z0-9_\/+\-]+))?\]/', $ligne, $m) !== 1) {
            return null;
        }
        $fuseau = $defaut;
        if (isset($m[2]) && $m[2] !== '') {
            try {
                $fuseau = new \DateTimeZone($m[2]);
            } catch (\Exception) {
                $fuseau = $defaut;
            }
        }
        $date = \DateTimeImmutable::createFromFormat('!d-M-Y H:i:s', $m[1], $fuseau);
        return $date !== false ? $date->getTimestamp() : null;
    }
}
