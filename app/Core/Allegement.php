<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Core;

/**
 * Copies servies des feuilles de style et des scripts, sans commentaires (décision du 2026-12-06) : les sources
 * commentées restent dans public/assets/css et public/assets/js ; les copies, générées, vont dans public/assets/min
 * (jamais versionnées, jamais modifiées à la main). asset() sert la copie quand elle est à jour, sinon la source.
 * Script : seuls les commentaires, les retraits en début de ligne et les lignes vides sont retirés ; le code reste
 * identique, chaîne par chaîne et ligne par ligne (fin de ligne gardée pour l'insertion automatique des points-virgules).
 * Feuille de style : en plus, les blancs sans effet (autour de { } ; , et après :) et le dernier point-virgule d'un
 * bloc ; chaînes et url() intactes (vérifié : mêmes règles lues par Chromium et Firefox, toutes les feuilles du site).
 * La ligne SPDX (licence) est gardée.
 */
final class Allegement
{
    public const DOSSIER = '/assets/min';
    private const FIN = "\n";
    /** Script : ponctuation autour de laquelle une espace ne change rien. */
    private const COLLANTS = '{}(),;:=';

    /** Adresse de la copie d'une source de public/assets/css ou js, null pour tout autre fichier. */
    public static function adresse(string $source): ?string
    {
        if (preg_match('#^/assets/(css|js)/([a-z0-9-]+\.(?:css|js))$#', $source, $m) !== 1) {
            return null;
        }
        return self::DOSSIER . '/' . $m[1] . '/' . $m[2];
    }

    /**
     * Copie à servir pour une source, null s'il faut servir la source. En ligne : la copie construite avec le paquet,
     * si elle existe. Sur le poste ($local) : une copie absente ou périmée (date différente de celle de la source,
     * reportée sur la copie à l'écriture) est refaite à la volée : la mesure en local est celle du site en ligne.
     */
    public static function servie(string $public, string $source, bool $local): ?string
    {
        $copie = self::adresse($source);
        if ($copie === null || !is_file($public . $source)) {
            return null;
        }
        $fichier = $public . $copie;
        clearstatcache(true, $fichier);
        if (!$local) {
            return is_file($fichier) ? $copie : null;
        }
        $fraiche = static fn (): bool => is_file($fichier) && filemtime($fichier) === filemtime($public . $source);
        if (!$fraiche()) {
            self::ecrire($public . $source, $fichier);
            clearstatcache(true, $fichier);
        }
        return $fraiche() ? $copie : null;
    }

    /** Refait toutes les copies (scripts/alleger.php) et retire celles dont la source a disparu. @return list<string> */
    public static function tout(string $public): array
    {
        $faites = [];
        foreach (['css', 'js'] as $type) {
            $sources = glob($public . "/assets/$type/*.$type") ?: [];
            $gardees = [];
            foreach ($sources as $source) {
                $nom = basename($source);
                if (preg_match('#^[a-z0-9-]+\.(css|js)$#', $nom) !== 1) {
                    continue;
                }
                $gardees[$nom] = true;
                self::ecrire($source, $public . self::DOSSIER . "/$type/$nom");
                $faites[] = self::DOSSIER . "/$type/$nom";
            }
            foreach (glob($public . self::DOSSIER . "/$type/*") ?: [] as $copie) {
                if (!isset($gardees[basename($copie)])) {
                    unlink($copie);
                }
            }
        }
        return $faites;
    }

    private static function ecrire(string $source, string $cible): void
    {
        $texte = (string) file_get_contents($source);
        $leger = str_ends_with($source, '.css') ? self::css($texte) : self::js($texte);
        $dossier = dirname($cible);
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            return;
        }
        // Écriture puis renommage : une requête simultanée lit l'ancienne copie ou la nouvelle, jamais une moitié.
        $temporaire = $cible . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temporaire, $leger) === false) {
            return;
        }
        $date = filemtime($source);
        if ($date !== false) {
            touch($temporaire, $date);
        }
        // Copie ouverte par une autre requête (Windows) : renommage refusé sans bruit, l'essai suivant la refera.
        set_error_handler(static fn (): bool => true);
        try {
            if (!rename($temporaire, $cible) && is_file($temporaire)) {
                unlink($temporaire);
            }
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Feuille de style sans commentaires ni retraits ; chaînes et url() recopiées telles quelles. Hors chaîne, les blancs
     * se réduisent à une espace, retirée autour de { } ; , et après : (jamais avant : « a :hover » garde sa signification).
     */
    public static function css(string $texte): string
    {
        $sortie = '';
        $blanc = false;
        // Ajoute du code ou une chaîne ; un blanc en attente devient une espace seulement là où elle compte.
        $poser = static function (string $morceau) use (&$sortie, &$blanc): void {
            if ($blanc && $sortie !== '' && !str_contains("{};,:\n", substr($sortie, -1)) && !str_contains('{};,', $morceau[0])) {
                $sortie .= ' ';
            }
            $blanc = false;
            // Dernier point-virgule d'un bloc : sans effet.
            if ($morceau === '}' && str_ends_with($sortie, ';')) {
                $sortie = substr($sortie, 0, -1);
            }
            $sortie .= $morceau;
        };
        $code = static function (string $morceau) use (&$blanc, $poser): void {
            foreach (str_split($morceau) as $c) {
                if (ctype_space($c)) {
                    $blanc = true;
                } else {
                    $poser($c);
                }
            }
        };
        $n = strlen($texte);
        $i = 0;
        while ($i < $n) {
            $c = $texte[$i];
            if ($c === '"' || $c === "'") {
                $fin = self::finChaine($texte, $i, $c);
                $poser(substr($texte, $i, $fin - $i));
                $i = $fin;
            } elseif ($c === '/' && ($texte[$i + 1] ?? '') === '*') {
                $fin = strpos($texte, '*/', $i + 2);
                $fin = $fin === false ? $n : $fin + 2;
                $commentaire = substr($texte, $i, $fin - $i);
                if (str_contains($commentaire, 'SPDX-License-Identifier')) {
                    $poser($commentaire);
                    $sortie .= self::FIN;
                } else {
                    $code(self::remplacant($commentaire, $sortie, $texte[$fin] ?? '', true));
                }
                $i = $fin;
            } elseif (strncasecmp(substr($texte, $i, 4), 'url(', 4) === 0 && preg_match('/\G\s*[^"\'\s]/A', $texte, $m, 0, $i + 4) === 1) {
                // url() sans guillemets : « // » ou « /* » y sont du texte.
                $fin = strpos($texte, ')', $i);
                $fin = $fin === false ? $n : $fin + 1;
                $poser(substr($texte, $i, $fin - $i));
                $i = $fin;
            } else {
                $code($c);
                $i++;
            }
        }
        return trim($sortie) === '' ? '' : trim($sortie) . self::FIN;
    }

    /** Script sans commentaires ni retraits ; chaînes, gabarits `…${}…` et expressions régulières recopiés tels quels. */
    public static function js(string $texte): string
    {
        $sortie = '';
        $n = strlen($texte);
        $i = 0;
        $pile = []; // profondeur d'accolades de chaque ${ ouvert dans un gabarit
        $accolades = 0;
        $dernier = ''; // dernier caractère significatif du code (hors blancs et commentaires)
        $mot = '';     // dernier mot du code, s'il est le dernier élément
        while ($i < $n) {
            $c = $texte[$i];
            $suivant = $texte[$i + 1] ?? '';
            if ($c === '"' || $c === "'") {
                $fin = self::finChaine($texte, $i, $c);
                $sortie .= substr($texte, $i, $fin - $i);
                $i = $fin;
                $dernier = $c;
                $mot = '';
            } elseif ($c === '`' || ($c === '}' && $pile !== [] && $accolades === end($pile))) {
                // Début d'un gabarit, ou retour dans le gabarit après la fin d'un ${…}.
                if ($c === '}') {
                    array_pop($pile);
                    $accolades--;
                }
                $j = $i + 1;
                while ($j < $n) {
                    if ($texte[$j] === '\\') {
                        $j += 2;
                    } elseif ($texte[$j] === '`') {
                        $j++;
                        break;
                    } elseif ($texte[$j] === '$' && ($texte[$j + 1] ?? '') === '{') {
                        $j += 2;
                        $accolades++;
                        $pile[] = $accolades;
                        break;
                    } else {
                        $j++;
                    }
                }
                $sortie .= substr($texte, $i, $j - $i);
                $i = $j;
                $dernier = '`';
                $mot = '';
            } elseif ($c === '/' && $suivant === '/') {
                $fin = strpos($texte, "\n", $i);
                $fin = $fin === false ? $n : $fin;
                if (str_contains(substr($texte, $i, $fin - $i), 'SPDX-License-Identifier')) {
                    $sortie .= substr($texte, $i, $fin - $i);
                }
                $i = $fin;
            } elseif ($c === '/' && $suivant === '*') {
                $fin = strpos($texte, '*/', $i + 2);
                $fin = $fin === false ? $n : $fin + 2;
                $commentaire = substr($texte, $i, $fin - $i);
                if (str_contains($commentaire, 'SPDX-License-Identifier')) {
                    $sortie .= $commentaire;
                } else {
                    self::code($sortie, self::remplacant($commentaire, $sortie, $texte[$fin] ?? '', false));
                }
                $i = $fin;
            } elseif ($c === '/' && self::debutRegex($dernier, $mot)) {
                $j = $i + 1;
                $classe = false;
                while ($j < $n && $texte[$j] !== "\n") {
                    $d = $texte[$j];
                    if ($d === '\\') {
                        $j += 2;
                        continue;
                    }
                    if ($d === '[') {
                        $classe = true;
                    } elseif ($d === ']') {
                        $classe = false;
                    } elseif ($d === '/' && !$classe) {
                        $j++;
                        break;
                    }
                    $j++;
                }
                while ($j < $n && ctype_alpha($texte[$j])) {
                    $j++;
                }
                $sortie .= substr($texte, $i, $j - $i);
                $i = $j;
                $dernier = '/';
                $mot = '';
            } else {
                if ($c === '{') {
                    $accolades++;
                } elseif ($c === '}') {
                    $accolades--;
                }
                if (!ctype_space($c)) {
                    $mot = ctype_alnum($c) || $c === '_' || $c === '$' ? ($dernier !== '' && (ctype_alnum($dernier) || $dernier === '_' || $dernier === '$') ? $mot . $c : $c) : '';
                    $dernier = $c;
                } elseif ($mot !== '') {
                    $dernier = ' ';
                    $mot = $mot . ' ';
                }
                self::code($sortie, $c);
                $i++;
            }
        }
        return ltrim($sortie) === '' ? '' : rtrim($sortie) . self::FIN;
    }

    /** Une « / » ouvre une expression régulière après un opérateur, une ponctuation ouvrante ou certains mots-clés. */
    private static function debutRegex(string $dernier, string $mot): bool
    {
        $mot = rtrim($mot);
        if ($mot !== '') {
            return in_array($mot, ['return', 'typeof', 'instanceof', 'in', 'of', 'new', 'delete', 'void', 'throw', 'case', 'do', 'else', 'yield', 'await'], true);
        }
        return $dernier === '' || $dernier === ' ' || str_contains('(,=:[!&|?{};+-*%<>~^', $dernier);
    }

    /** Fin (exclue) d'une chaîne entre guillemets commencée en $debut. */
    private static function finChaine(string $texte, int $debut, string $guillemet): int
    {
        $n = strlen($texte);
        $j = $debut + 1;
        while ($j < $n) {
            if ($texte[$j] === '\\') {
                $j += 2;
                continue;
            }
            if ($texte[$j] === $guillemet || $texte[$j] === "\n") {
                return $j + 1;
            }
            $j++;
        }
        return $n;
    }

    /**
     * Ce qui remplace un commentaire : la ligne SPDX est gardée ; un commentaire sur plusieurs lignes devient une fin
     * de ligne (même effet sur l'insertion des points-virgules) ; sinon une espace, seulement si deux mots se colleraient.
     */
    private static function remplacant(string $commentaire, string $avant, string $apres, bool $css): string
    {
        if (str_contains($commentaire, 'SPDX-License-Identifier')) {
            return $commentaire;
        }
        if (str_contains($commentaire, "\n")) {
            return "\n";
        }
        $gauche = substr($avant, -1);
        // Caractères qui formeraient un seul jeton une fois collés : nom ou nombre (CSS : tiret compris ; JS : $, ou deux
        // signes + ou - qui deviendraient ++ ou --). « .b/**/.c » reste « .b.c », jamais « .b .c ».
        $mot = static fn (string $c): bool => $c !== '' && (ctype_alnum($c) || $c === '_' || ord($c) > 127 || ($css ? $c === '-' : $c === '$'));
        $signes = !$css && in_array($gauche, ['+', '-'], true) && $gauche === $apres;
        return ($mot($gauche) && $mot($apres)) || $signes ? ' ' : '';
    }

    /**
     * Ajoute du code de script hors chaîne : retrait en début de ligne, blancs en fin de ligne et lignes vides retirés ;
     * espaces retirées autour de { } ( ) , ; : = (aucun jeton ne s'y forme en collant ses voisins ; les fins de ligne,
     * qui décident des points-virgules automatiques, restent). Le texte des chaînes, gabarits et expressions régulières,
     * ajouté à part, n'y passe jamais : une espace en fin de sortie vient toujours du code.
     */
    private static function code(string &$sortie, string $texte): void
    {
        foreach (str_split($texte) as $c) {
            $debutDeLigne = $sortie === '' || str_ends_with($sortie, "\n");
            if ($c === "\n") {
                $sortie = rtrim($sortie, " \t\r");
                if (!($sortie === '' || str_ends_with($sortie, "\n"))) {
                    $sortie .= "\n";
                }
            } elseif ($c === ' ' || $c === "\t" || $c === "\r") {
                if (!$debutDeLigne && !str_contains(self::COLLANTS . ' ', substr($sortie, -1))) {
                    $sortie .= ' ';
                }
            } else {
                if (str_contains(self::COLLANTS, $c)) {
                    $sortie = rtrim($sortie, ' ');
                }
                $sortie .= $c;
            }
        }
    }
}
