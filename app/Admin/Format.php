<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

/** Dates, durées et tailles écrites en français pour l'administration (« 11 décembre 2026 », « il y a 6 min »). */
final class Format
{
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** « 11 décembre 2026 » depuis une date AAAA-MM-JJ… ; valeur illisible : telle quelle. */
    public static function jour(string $date): string
    {
        $t = strtotime($date);
        if ($t === false) {
            return $date;
        }
        return (int) date('j', $t) . ($t !== false && date('j', $t) === '1' ? 'er' : '') . "\u{00A0}" . self::MOIS[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
    }

    /** « décembre 2026 » : une date au mois près (connexion, inscription d'un membre). */
    public static function mois(string $date): string
    {
        $t = strtotime($date);
        return $t === false ? $date : self::MOIS[(int) date('n', $t) - 1] . ' ' . date('Y', $t);
    }

    /** « 11 décembre 2026 à 14 h 05 ». */
    public static function moment(string $date): string
    {
        $t = strtotime($date);
        return $t === false ? $date : self::jour($date) . ' à ' . self::heure($date);
    }

    /** « 11 déc. 2026, 14 h 05 » : date et heure exactes dans une cellule de tableau. */
    public static function court(string $date): string
    {
        $t = strtotime($date);
        if ($t === false) {
            return $date;
        }
        $mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        return (int) date('j', $t) . "\u{00A0}" . $mois[(int) date('n', $t) - 1] . "\u{00A0}" . date('Y', $t) . ', ' . self::heure($date);
    }

    /** « 14 h 05 ». */
    public static function heure(string $date): string
    {
        $t = strtotime($date);
        return $t === false ? $date : date('G', $t) . "\u{00A0}h\u{00A0}" . date('i', $t);
    }

    /** « 45 s », « 6 min », « 2 h », « 3 jours ». */
    public static function duree(int $secondes): string
    {
        $s = max(0, $secondes);
        return match (true) {
            $s < 60 => $s . "\u{00A0}s",
            $s < 3600 => intdiv($s, 60) . "\u{00A0}min",
            $s < 2 * 86400 => intdiv($s, 3600) . "\u{00A0}h",
            default => intdiv($s, 86400) . "\u{00A0}jours",
        };
    }

    /** « il y a 6 min » (date passée), « à l'instant » sous une minute. */
    public static function ilYa(string $date): string
    {
        $t = strtotime($date);
        if ($t === false) {
            return $date;
        }
        $s = time() - $t;
        return $s < 60 ? 'à l\'instant' : 'il y a ' . self::duree($s);
    }

    /** « 1,2 Mo ». */
    public static function taille(int $octets): string
    {
        $unites = ['octets', 'Ko', 'Mo', 'Go'];
        $i = 0;
        $v = (float) $octets;
        while ($v >= 1024 && $i < count($unites) - 1) {
            $v /= 1024;
            $i++;
        }
        return ($i === 0 ? (string) (int) $v : str_replace('.', ',', (string) round($v, 1))) . "\u{00A0}" . $unites[$i];
    }
}
