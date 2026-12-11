<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Core;

/**
 * QR code (ISO/IEC 18004) en PHP pur, rendu en SVG. Aucune extension requise.
 *
 * Mode octet (tout texte UTF-8, une adresse, un otpauth://), correction L, M, Q ou H, versions 1 à 40 :
 * la plus petite version qui contient le texte est choisie. Le niveau peut être relevé sans changer de version
 * (relever: true), comme le font les générateurs courants : plus de correction pour la même taille.
 *
 *   $qr = new QrCode('https://exemple.org/rdv/', 'M');
 *   echo $qr->svg('Prendre rendez-vous en ligne');   // SVG sans taille fixe, couleur currentColor
 *
 * Étapes de la norme : bits (mode, longueur, octets, terminateur, bourrage 0xEC 0x11) ; blocs et correcteurs
 * Reed-Solomon sur GF(256), polynôme 0x11D, entrelacés ; motifs fixes ; placement en zigzag ; meilleur des 8 masques
 * (pénalités 7.8.3) ; format (niveau et masque, BCH 15,5) et version (BCH 18,6, dès la version 7).
 * D'après la description de la norme et l'implémentation de référence de Nayuki (MIT), réécrites.
 */
final class QrCode
{
    public const NIVEAUX = ['L', 'M', 'Q', 'H'];

    /** Bits de format du niveau (table 12 de la norme). */
    private const BITS_NIVEAU = ['L' => 1, 'M' => 0, 'Q' => 3, 'H' => 2];

    /** Mots correcteurs par bloc, par niveau, index = version (table 9). */
    private const CORRECTEURS = [
        'L' => [0, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'M' => [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        'Q' => [0, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        'H' => [0, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];

    /** Nombre de blocs, par niveau, index = version (table 9). */
    private const BLOCS = [
        'L' => [0, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        'M' => [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        'Q' => [0, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        'H' => [0, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];

    /** Zone de silence exigée par la norme, en modules, de chaque côté. */
    public const MARGE = 4;

    public readonly int $version;
    public readonly int $taille;
    public readonly int $masque;
    public readonly string $niveau;

    /** @var list<list<bool>> [ligne][colonne], vrai = module foncé */
    private array $modules = [];
    /** @var list<list<bool>> modules des motifs fixes, jamais masqués */
    private array $fixe = [];

    /**
     * @param string $niveau L (7 %), M (15 %), Q (25 %) ou H (30 % du code peut être abîmé)
     * @param bool $relever monter au niveau le plus haut qui tient dans la même version
     * @param int|null $masqueImpose 0 à 7 pour les tests, sinon le meilleur masque
     * @param int $versionMax plafond (40 par défaut) : un texte plus long lève InvalidArgumentException
     */
    public function __construct(string $texte, string $niveau = 'M', bool $relever = false, ?int $masqueImpose = null, int $versionMax = 40)
    {
        $niveau = strtoupper($niveau);
        if (!isset(self::BITS_NIVEAU[$niveau])) {
            throw new \InvalidArgumentException('Niveau de correction inconnu : L, M, Q ou H.');
        }
        if ($masqueImpose !== null && ($masqueImpose < 0 || $masqueImpose > 7)) {
            throw new \InvalidArgumentException('Masque entre 0 et 7.');
        }
        $octets = array_values(unpack('C*', $texte) ?: []);
        $this->version = self::versionPour(count($octets), $niveau, max(1, min(40, $versionMax)));
        if ($relever) {
            foreach (['M', 'Q', 'H'] as $plus) {
                if (array_search($plus, self::NIVEAUX, true) > array_search($niveau, self::NIVEAUX, true)
                    && self::bitsNecessaires(count($octets), $this->version) <= self::motsDeDonnees($this->version, $plus) * 8) {
                    $niveau = $plus;
                }
            }
        }
        $this->niveau = $niveau;
        $this->taille = $this->version * 4 + 17;

        $mots = $this->motsDeCode($octets);
        $this->dessinerMotifsFixes();
        $this->placer($mots);

        $meilleur = $masqueImpose ?? 0;
        if ($masqueImpose === null) {
            $min = PHP_INT_MAX;
            for ($m = 0; $m < 8; $m++) {
                $this->appliquerMasque($m);
                $this->dessinerFormat($m);
                $p = $this->penalite();
                if ($p < $min) {
                    [$min, $meilleur] = [$p, $m];
                }
                $this->appliquerMasque($m); // OU exclusif : appliqué deux fois, le masque s'annule
            }
        }
        $this->masque = $meilleur;
        $this->appliquerMasque($meilleur);
        $this->dessinerFormat($meilleur);
    }

    /** Plus petite version qui contient $n octets au niveau donné. */
    public static function versionPour(int $n, string $niveau = 'M', int $versionMax = 40): int
    {
        for ($v = 1; $v <= $versionMax; $v++) {
            if (self::bitsNecessaires($n, $v) <= self::motsDeDonnees($v, $niveau) * 8) {
                return $v;
            }
        }
        throw new \InvalidArgumentException(sprintf(
            'Texte trop long pour un QR code de version %d au niveau %s (%d octets, %d au plus).',
            $versionMax, $niveau, $n, self::capacite($versionMax, $niveau)
        ));
    }

    /** Octets que contient une version à un niveau (mode octet). */
    public static function capacite(int $version, string $niveau = 'M'): int
    {
        return intdiv(self::motsDeDonnees($version, $niveau) * 8 - 4 - ($version < 10 ? 8 : 16), 8);
    }

    public function estFonce(int $ligne, int $colonne): bool
    {
        return $this->modules[$ligne][$colonne];
    }

    /**
     * SVG à insérer dans une page : sans largeur ni hauteur (la feuille de style décide), modules en currentColor,
     * zone de silence de 4 modules dans le viewBox, un seul chemin, crispEdges, titre accessible.
     * Foncé sur clair obligatoire : beaucoup de lecteurs refusent un QR inversé. La page pose donc une couleur
     * foncée sur un fond clair (style.css de la brique), ou $fond donne un fond propre au SVG (« #fff »).
     *
     * @param string $titre ce que fait le code (« Ouvrir la page d'inscription »), lu par les lecteurs d'écran
     * @param string|null $fond couleur du fond dans le SVG, null = transparent (fond du parent)
     * @param string|null $id identifiant du titre (aria-labelledby), à rendre unique si plusieurs QR par page
     */
    public function svg(string $titre, ?string $fond = null, ?string $id = null, string $classe = 'qr'): string
    {
        $cote = $this->taille + 2 * self::MARGE;
        $chemin = '';
        for ($y = 0; $y < $this->taille; $y++) {
            $x = 0;
            while ($x < $this->taille) {
                if (!$this->modules[$y][$x]) {
                    $x++;
                    continue;
                }
                // Suite de modules foncés d'une ligne en un seul rectangle : chemin plus court
                $debut = $x;
                while ($x < $this->taille && $this->modules[$y][$x]) {
                    $x++;
                }
                $chemin .= 'M' . ($debut + self::MARGE) . ' ' . ($y + self::MARGE) . 'h' . ($x - $debut) . 'v1h-' . ($x - $debut) . 'z';
            }
        }
        $id ??= 'qr-' . substr(hash('sha256', $titre . "\0" . $chemin), 0, 10);
        $attr = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_XML1, 'UTF-8');
        return '<svg xmlns="http://www.w3.org/2000/svg" class="' . $attr($classe) . '" viewBox="0 0 ' . $cote . ' ' . $cote . '"'
            . ' role="img" aria-labelledby="' . $attr($id) . '" shape-rendering="crispEdges">'
            . '<title id="' . $attr($id) . '">' . $attr($titre) . '</title>'
            . ($fond !== null ? '<rect width="' . $cote . '" height="' . $cote . '" fill="' . $attr($fond) . '"/>' : '')
            . '<path fill="currentColor" d="' . $chemin . '"/></svg>';
    }

    /** SVG autonome (fichier .svg à télécharger, pièce jointe) : noir sur blanc, taille en pixels. */
    public function fichierSvg(string $titre, int $pixels = 512): string
    {
        $svg = $this->svg($titre, '#ffffff', 'qr-titre', 'qr');
        $svg = str_replace('<svg ', '<svg width="' . $pixels . '" height="' . $pixels . '" color="#000000" ', $svg);
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $svg . "\n";
    }

    // Capacité ----------------------------------------------------------------

    private static function bitsNecessaires(int $octets, int $version): int
    {
        return 4 + ($version < 10 ? 8 : 16) + 8 * $octets;
    }

    /** Modules disponibles pour les données et la correction (hors motifs fixes, format et version). */
    private static function modulesBruts(int $v): int
    {
        $n = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $a = intdiv($v, 7) + 2;
            $n -= (25 * $a - 10) * $a - 55;
            if ($v >= 7) {
                $n -= 36;
            }
        }
        return $n;
    }

    private static function motsDeDonnees(int $v, string $niveau): int
    {
        return intdiv(self::modulesBruts($v), 8) - self::CORRECTEURS[$niveau][$v] * self::BLOCS[$niveau][$v];
    }

    /** Centres des motifs d'alignement (annexe E). @return list<int> */
    private static function alignements(int $v): array
    {
        if ($v === 1) {
            return [];
        }
        $n = intdiv($v, 7) + 2;
        $pas = intdiv($v * 8 + $n * 3 + 5, $n * 4 - 4) * 2;
        $pos = [];
        for ($i = 0, $p = $v * 4 + 10; $i < $n - 1; $i++, $p -= $pas) {
            array_unshift($pos, $p);
        }
        array_unshift($pos, 6);
        return $pos;
    }

    // Mots de code ------------------------------------------------------------

    /** @param list<int> $octets @return list<int> */
    private function motsDeCode(array $octets): array
    {
        $v = $this->version;
        $capacite = self::motsDeDonnees($v, $this->niveau);
        $bits = '0100' . str_pad(decbin(count($octets)), $v < 10 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach ($octets as $o) {
            $bits .= str_pad(decbin($o), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $capacite * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $donnees = array_map('bindec', str_split($bits, 8));
        for ($b = 0xEC; count($donnees) < $capacite; $b ^= 0xEC ^ 0x11) {
            $donnees[] = $b;
        }

        $nbBlocs = self::BLOCS[$this->niveau][$v];
        $ec = self::CORRECTEURS[$this->niveau][$v];
        $court = intdiv($capacite, $nbBlocs);
        $nbLongs = $capacite % $nbBlocs;
        $diviseur = self::diviseur($ec);
        $blocs = [];
        $correcteurs = [];
        $pos = 0;
        for ($i = 0; $i < $nbBlocs; $i++) {
            // Les blocs courts d'abord, les blocs longs (un mot de plus) ensuite
            $n = $court + ($i >= $nbBlocs - $nbLongs ? 1 : 0);
            $bloc = array_slice($donnees, $pos, $n);
            $pos += $n;
            $blocs[] = $bloc;
            $correcteurs[] = self::reste($bloc, $diviseur);
        }
        $sortie = [];
        for ($i = 0; $i <= $court; $i++) {
            foreach ($blocs as $b) {
                if (isset($b[$i])) {
                    $sortie[] = $b[$i];
                }
            }
        }
        for ($i = 0; $i < $ec; $i++) {
            foreach ($correcteurs as $c) {
                $sortie[] = $c[$i];
            }
        }
        return $sortie;
    }

    /** Produit dans GF(2^8) modulo x^8 + x^4 + x^3 + x^2 + 1. */
    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    /** Polynôme générateur de degré $degre (coefficients, sans le terme de tête). @return list<int> */
    private static function diviseur(int $degre): array
    {
        $r = array_fill(0, $degre, 0);
        $r[$degre - 1] = 1;
        $racine = 1;
        for ($i = 0; $i < $degre; $i++) {
            for ($j = 0; $j < $degre; $j++) {
                $r[$j] = self::gfMul($r[$j], $racine);
                if ($j + 1 < $degre) {
                    $r[$j] ^= $r[$j + 1];
                }
            }
            $racine = self::gfMul($racine, 0x02);
        }
        return $r;
    }

    /** @param list<int> $donnees @param list<int> $diviseur @return list<int> */
    private static function reste(array $donnees, array $diviseur): array
    {
        $r = array_fill(0, count($diviseur), 0);
        foreach ($donnees as $octet) {
            $f = $octet ^ array_shift($r);
            $r[] = 0;
            foreach ($diviseur as $i => $c) {
                $r[$i] ^= self::gfMul($c, $f);
            }
        }
        return $r;
    }

    // Motifs fixes ------------------------------------------------------------

    private function poser(int $x, int $y, bool $fonce): void
    {
        $this->modules[$y][$x] = $fonce;
        $this->fixe[$y][$x] = true;
    }

    private function dessinerMotifsFixes(): void
    {
        $t = $this->taille;
        $this->modules = array_fill(0, $t, array_fill(0, $t, false));
        $this->fixe = array_fill(0, $t, array_fill(0, $t, false));

        for ($i = 0; $i < $t; $i++) {
            $this->poser(6, $i, $i % 2 === 0);
            $this->poser($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$t - 4, 3], [3, $t - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    [$x, $y] = [$cx + $dx, $cy + $dy];
                    if ($x >= 0 && $x < $t && $y >= 0 && $y < $t) {
                        $d = max(abs($dx), abs($dy));
                        $this->poser($x, $y, $d !== 2 && $d !== 4);
                    }
                }
            }
        }
        $pos = self::alignements($this->version);
        $n = count($pos);
        foreach ($pos as $i => $px) {
            foreach ($pos as $j => $py) {
                // Pas sur les trois motifs de repérage
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->poser($px + $dx, $py + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->dessinerFormat(0); // réserve les zones, réécrites avec le vrai masque
        if ($this->version >= 7) {
            $r = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $r = ($r << 1) ^ (($r >> 11) * 0x1F25);
            }
            $bits = ($this->version << 12) | $r;
            for ($i = 0; $i < 18; $i++) {
                $fonce = (($bits >> $i) & 1) === 1;
                [$a, $b] = [$t - 11 + $i % 3, intdiv($i, 3)];
                $this->poser($a, $b, $fonce);
                $this->poser($b, $a, $fonce);
            }
        }
    }

    private function dessinerFormat(int $masque): void
    {
        $t = $this->taille;
        $donnees = (self::BITS_NIVEAU[$this->niveau] << 3) | $masque;
        $r = $donnees;
        for ($i = 0; $i < 10; $i++) {
            $r = ($r << 1) ^ (($r >> 9) * 0x537);
        }
        $bits = (($donnees << 10) | $r) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->poser(8, $i, $bit($i));
        }
        $this->poser(8, 7, $bit(6));
        $this->poser(8, 8, $bit(7));
        $this->poser(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->poser(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->poser($t - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->poser(8, $t - 15 + $i, $bit($i));
        }
        $this->poser(8, $t - 8, true); // module toujours foncé
    }

    // Placement et masques ----------------------------------------------------

    /** Colonnes de deux, de droite à gauche, en montant puis en descendant ; la colonne 6 est sautée. @param list<int> $mots */
    private function placer(array $mots): void
    {
        $t = $this->taille;
        $i = 0;
        $total = count($mots) * 8;
        for ($droite = $t - 1; $droite >= 1; $droite -= 2) {
            if ($droite === 6) {
                $droite = 5;
            }
            $monte = (($droite + 1) & 2) === 0;
            for ($v = 0; $v < $t; $v++) {
                $y = $monte ? $t - 1 - $v : $v;
                for ($j = 0; $j < 2; $j++) {
                    $x = $droite - $j;
                    if (!$this->fixe[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($mots[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function appliquerMasque(int $m): void
    {
        for ($y = 0; $y < $this->taille; $y++) {
            for ($x = 0; $x < $this->taille; $x++) {
                if ($this->fixe[$y][$x]) {
                    continue;
                }
                $inverser = match ($m) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($inverser) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /** Pénalités 7.8.3 : suites de 5 et plus, carrés 2x2, faux motifs de repérage, équilibre foncé et clair. */
    private function penalite(): int
    {
        $t = $this->taille;
        $p = 0;
        $fonces = 0;
        $suites = [];
        for ($y = 0; $y < $t; $y++) {
            $ligne = '';
            $colonne = '';
            for ($x = 0; $x < $t; $x++) {
                $ligne .= $this->modules[$y][$x] ? '1' : '0';
                $colonne .= $this->modules[$x][$y] ? '1' : '0';
                $fonces += $this->modules[$y][$x] ? 1 : 0;
                if ($x < $t - 1 && $y < $t - 1) {
                    $c = $this->modules[$y][$x];
                    if ($c === $this->modules[$y][$x + 1] && $c === $this->modules[$y + 1][$x] && $c === $this->modules[$y + 1][$x + 1]) {
                        $p += 3;
                    }
                }
            }
            $suites[] = $ligne;
            $suites[] = $colonne;
        }
        foreach ($suites as $s) {
            preg_match_all('/0{5,}|1{5,}/', $s, $m);
            foreach ($m[0] as $suite) {
                $p += strlen($suite) - 2;
            }
            // La zone de silence compte comme claire : on borde de 4 modules clairs
            $b = '0000' . $s . '0000';
            $p += 40 * (substr_count($b, '10111010000') + substr_count($b, '00001011101'));
        }
        $p += 10 * intdiv((int) abs($fonces * 20 - $t * $t * 10), $t * $t);
        return $p;
    }
}
