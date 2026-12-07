<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

/**
 * Lecture d'un CSV d'export en mémoire, plafonnée (lignes, colonnes, longueur d'une cellule).
 * Encodage : UTF-8 avec ou sans BOM, UTF-16 à BOM, sinon Windows-1252 (repris de modules/import-tableur de la boîte à
 * outils Kouzia, LecteurCsv::versUtf8). Séparateur : celui de la ligne d'en-tête parmi « , », « ; » et tabulation.
 * Guillemets et retours à la ligne dans une cellule gérés ; « \ » n'a aucun rôle.
 * Le format est vérifié par le contenu : texte sans octet nul ni code, en-tête attendu (vérifié par l'appelant).
 */
final class Csv
{
    /**
     * @param array{lignes: int, colonnes: int, cellule: int} $limites
     * @return array{entetes: list<string>, lignes: list<array<string, string>>} lignes indexées par en-tête
     */
    public static function lire(string $brut, array $limites): array
    {
        [$texte] = self::versUtf8($brut);
        if (str_contains($texte, "\0") || preg_match('/<\?php|<script\b|<html\b|^#!/i', substr($texte, 0, 4096)) === 1) {
            throw new ErreurImport('Ce fichier n\'est pas un tableau CSV.');
        }
        $premiere = strtok($texte, "\r\n");
        $sep = ',';
        $meilleur = 0;
        foreach ([',', ';', "\t"] as $s) {
            $n = substr_count((string) $premiere, $s);
            if ($n > $meilleur) {
                [$sep, $meilleur] = [$s, $n];
            }
        }
        $h = fopen('php://temp', 'w+b');
        if ($h === false) {
            throw new ErreurImport('Lecture impossible pour le moment : réessaie plus tard.');
        }
        try {
            fwrite($h, $texte);
            rewind($h);
            $entetes = null;
            $lignes = [];
            while (($l = fgetcsv($h, null, $sep, '"', '')) !== false) {
                if ($l === [null]) {
                    continue; // ligne vide
                }
                if (count($l) > $limites['colonnes']) {
                    throw new ErreurImport('Ce fichier a trop de colonnes pour un export d\'historique.');
                }
                $l = array_map(static fn (?string $v): string => trim(mb_substr((string) $v, 0, $limites['cellule'])), $l);
                if ($entetes === null) {
                    $entetes = $l;
                    continue;
                }
                if (count($lignes) >= $limites['lignes']) {
                    throw new ErreurImport('Ce fichier dépasse ' . number_format($limites['lignes'], 0, ',', "\u{202F}") . ' lignes : il a été refusé.');
                }
                $ligne = [];
                foreach ($entetes as $i => $nom) {
                    $ligne[$nom] = $l[$i] ?? '';
                }
                $lignes[] = $ligne;
            }
        } finally {
            fclose($h);
        }
        if ($entetes === null) {
            throw new ErreurImport('Ce fichier est vide.');
        }
        return ['entetes' => $entetes, 'lignes' => $lignes];
    }

    /** @return array{0: string, 1: string} texte UTF-8 et encodage détecté */
    public static function versUtf8(string $brut): array
    {
        if (str_starts_with($brut, "\xEF\xBB\xBF")) {
            return [substr($brut, 3), 'UTF-8'];
        }
        if (str_starts_with($brut, "\xFF\xFE")) {
            return [(string) mb_convert_encoding(substr($brut, 2), 'UTF-8', 'UTF-16LE'), 'UTF-16'];
        }
        if (str_starts_with($brut, "\xFE\xFF")) {
            return [(string) mb_convert_encoding(substr($brut, 2), 'UTF-8', 'UTF-16BE'), 'UTF-16'];
        }
        if (mb_check_encoding($brut, 'UTF-8')) {
            return [$brut, 'UTF-8'];
        }
        return [(string) mb_convert_encoding($brut, 'UTF-8', 'Windows-1252'), 'Windows-1252'];
    }
}
