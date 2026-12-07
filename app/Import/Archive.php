<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

/**
 * Lecture d'une archive ZIP en mémoire, sans extension zip ni écriture sur disque (zlib seule) :
 * - format vérifié par le contenu (signatures), archive en plusieurs volumes, chiffrée ou ZIP64 refusée ;
 * - nombre d'entrées plafonné avant toute lecture ;
 * - seuls les noms attendus sont décompressés (comparés à l'identique, jamais utilisés comme chemin) ;
 * - octets réellement décompressés comptés par petits blocs (une taille annoncée se falsifie), par fichier et en tout ;
 * - CRC32 et taille annoncée contrôlés à la fin de chaque fichier.
 * Une archive qui range tout dans un seul dossier (dossier recompressé par le membre) est lue comme si ce dossier
 * était la racine.
 */
final class Archive
{
    private const BLOC = 1024; // octets compressés par appel : au plus ~1 Mo produit d'un coup (rapport max. de deflate)

    /**
     * @param list<string> $attendus noms à lire (ex. diary.csv)
     * @param array{fichiers: int, octets_fichier: int, octets_total: int} $limites
     * @return array<string, string> nom attendu => contenu, pour ceux présents
     * @throws ErreurImport archive refusée (message pour le membre)
     */
    public static function lire(string $octets, array $attendus, array $limites): array
    {
        if (!str_starts_with($octets, "PK\x03\x04")) {
            throw new ErreurImport('Ce fichier n\'est pas une archive ZIP.');
        }
        if (!function_exists('inflate_init')) {
            throw new ErreurImport('Le serveur ne sait pas ouvrir les archives pour le moment. Envoie les fichiers CSV un par un.');
        }
        $entrees = self::repertoire($octets, $limites['fichiers']);
        $prefixe = self::prefixeCommun(array_keys($entrees));
        $sortie = [];
        $total = 0;
        foreach ($entrees as $nom => $e) {
            $court = $prefixe !== '' && str_starts_with($nom, $prefixe) ? substr($nom, strlen($prefixe)) : $nom;
            if (!in_array($court, $attendus, true) || isset($sortie[$court])) {
                continue;
            }
            $contenu = self::extraire($octets, $e, $limites['octets_fichier'], $limites['octets_total'] - $total);
            $total += strlen($contenu);
            $sortie[$court] = $contenu;
        }
        return $sortie;
    }

    /**
     * Répertoire central : nom => méthode, drapeaux, CRC, tailles, position de l'en-tête local.
     * @return array<string, array{methode: int, drapeaux: int, crc: int, taille_c: int, taille: int, position: int}>
     */
    private static function repertoire(string $o, int $maxFichiers): array
    {
        $longueur = strlen($o);
        $fin = strrpos(substr($o, max(0, $longueur - 65557)), "PK\x05\x06");
        if ($fin === false) {
            throw new ErreurImport('Archive ZIP incomplète ou abîmée : télécharge-la de nouveau.');
        }
        $fin += max(0, $longueur - 65557);
        if ($fin + 22 > $longueur) {
            throw new ErreurImport('Archive ZIP incomplète ou abîmée : télécharge-la de nouveau.');
        }
        $f = unpack('vdisque/vdisqueRep/vnbDisque/vnb/Vtaille/Vposition', $o, $fin + 4);
        if ($f === false) {
            throw new ErreurImport('Archive ZIP illisible.');
        }
        if ($f['disque'] !== 0 || $f['disqueRep'] !== 0 || $f['nbDisque'] !== $f['nb']) {
            throw new ErreurImport('Archive en plusieurs morceaux : non prise en charge.');
        }
        if ($f['nb'] === 0xFFFF || $f['position'] === 0xFFFFFFFF || $f['taille'] === 0xFFFFFFFF) {
            throw new ErreurImport('Archive trop volumineuse pour être lue.');
        }
        if ($f['nb'] > $maxFichiers) {
            throw new ErreurImport('Cette archive contient trop de fichiers (' . $f['nb'] . ', ' . $maxFichiers . ' au plus).');
        }
        if ($f['position'] + $f['taille'] > $fin) {
            throw new ErreurImport('Archive ZIP abîmée.');
        }
        $entrees = [];
        $p = $f['position'];
        for ($i = 0; $i < $f['nb']; $i++) {
            if ($p + 46 > $fin || substr($o, $p, 4) !== "PK\x01\x02") {
                throw new ErreurImport('Archive ZIP abîmée.');
            }
            $c = unpack('vdrapeaux/vmethode/vheure/vdate/Vcrc/Vtaille_c/Vtaille/vlnom/vlextra/vlcomm/vdisque/vinterne/Vexterne/Vposition', $o, $p + 8);
            if ($c === false) {
                throw new ErreurImport('Archive ZIP abîmée.');
            }
            $nom = substr($o, $p + 46, $c['lnom']);
            $p += 46 + $c['lnom'] + $c['lextra'] + $c['lcomm'];
            if ($p > $fin) {
                throw new ErreurImport('Archive ZIP abîmée.');
            }
            if ($nom === '' || str_ends_with($nom, '/')) {
                continue; // dossier
            }
            $entrees[$nom] = ['methode' => $c['methode'], 'drapeaux' => $c['drapeaux'], 'crc' => $c['crc'], 'taille_c' => $c['taille_c'], 'taille' => $c['taille'], 'position' => $c['position']];
        }
        return $entrees;
    }

    /** « dossier/ » si tous les fichiers sont dans ce même dossier, sinon chaîne vide. @param list<string> $noms */
    private static function prefixeCommun(array $noms): string
    {
        $prefixe = null;
        foreach ($noms as $nom) {
            $i = strpos($nom, '/');
            if ($i === false) {
                return '';
            }
            $p = substr($nom, 0, $i + 1);
            if ($prefixe !== null && $p !== $prefixe) {
                return '';
            }
            $prefixe = $p;
        }
        return $prefixe ?? '';
    }

    /** @param array{methode: int, drapeaux: int, crc: int, taille_c: int, taille: int, position: int} $e */
    private static function extraire(string $o, array $e, int $max, int $reste): string
    {
        if (($e['drapeaux'] & 0x1) !== 0) {
            throw new ErreurImport('Archive protégée par un mot de passe : ouvre-la d\'abord (avec le mot de passe reçu) et envoie les fichiers CSV qu\'elle contient.');
        }
        if (!in_array($e['methode'], [0, 8], true)) {
            throw new ErreurImport('Archive compressée d\'une façon non prise en charge : recompresse-la en ZIP standard.');
        }
        $p = $e['position'];
        if ($p + 30 > strlen($o) || substr($o, $p, 4) !== "PK\x03\x04") {
            throw new ErreurImport('Archive ZIP abîmée.');
        }
        $l = unpack('vlnom/vlextra', $o, $p + 26);
        if ($l === false) {
            throw new ErreurImport('Archive ZIP abîmée.');
        }
        $debut = $p + 30 + $l['lnom'] + $l['lextra'];
        if ($debut + $e['taille_c'] > strlen($o)) {
            throw new ErreurImport('Archive ZIP abîmée.');
        }
        $plafond = min($max, $reste);
        if ($e['methode'] === 0) {
            if ($e['taille_c'] > $plafond) {
                throw new ErreurImport(self::trop());
            }
            $contenu = substr($o, $debut, $e['taille_c']);
        } else {
            $contenu = self::decompresser($o, $debut, $e['taille_c'], $plafond);
        }
        if (strlen($contenu) !== $e['taille'] || (int) hexdec(hash('crc32b', $contenu)) !== $e['crc']) {
            throw new ErreurImport('Archive ZIP abîmée (contrôle d\'intégrité en échec) : télécharge-la de nouveau.');
        }
        return $contenu;
    }

    private static function decompresser(string $o, int $debut, int $taille, int $plafond): string
    {
        $flux = inflate_init(ZLIB_ENCODING_RAW);
        if ($flux === false) {
            throw new ErreurImport('Archive illisible.');
        }
        $sortie = '';
        $fin = $debut + $taille;
        for ($p = $debut; $p < $fin; $p += self::BLOC) {
            $morceau = self::gonfler($flux, substr($o, $p, min(self::BLOC, $fin - $p)), ZLIB_SYNC_FLUSH);
            $sortie .= $morceau;
            if (strlen($sortie) > $plafond) {
                throw new ErreurImport(self::trop());
            }
        }
        $sortie .= self::gonfler($flux, '', ZLIB_FINISH);
        if (strlen($sortie) > $plafond) {
            throw new ErreurImport(self::trop());
        }
        return $sortie;
    }

    /** Un appel à inflate_add, son avertissement (données corrompues) changé en refus : jamais affiché, jamais masqué par @. */
    private static function gonfler(\InflateContext $flux, string $donnees, int $mode): string
    {
        set_error_handler(static function (): never {
            throw new ErreurImport('Archive ZIP abîmée : télécharge-la de nouveau.');
        });
        try {
            $r = inflate_add($flux, $donnees, $mode);
        } finally {
            restore_error_handler();
        }
        if ($r === false) {
            throw new ErreurImport('Archive ZIP abîmée : télécharge-la de nouveau.');
        }
        return $r;
    }

    private static function trop(): string
    {
        return 'Une fois décompressée, cette archive est bien trop grosse pour un export d\'historique : elle a été refusée.';
    }
}
