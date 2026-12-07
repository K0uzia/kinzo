<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

/**
 * Lecture de l'export de MyAnimeList (F17), relevé le 2026-12-07 (https://myanimelist.net/panel.php?go=export) :
 * fichier .xml.gz (gzip) ou .xml déjà décompressé ; racine <myanimelist>, <myinfo> (user_export_type 1 = anime,
 * 2 = mangas), puis un <anime> par titre de la liste : series_animedb_id, series_title (CDATA), series_type (TV, Movie,
 * OVA, ONA, Special, Music…), series_episodes (0 si inconnu), my_watched_episodes, my_start_date et my_finish_date
 * (AAAA-MM-JJ, 0000-00-00 sans date, parties à 00 possibles), my_score (0 à 10, 0 sans note), my_status (Watching,
 * Completed, On-Hold, Dropped, Plan to Watch, ou leurs codes 1, 2, 3, 4, 6), my_times_watched. Les autres champs
 * (commentaires, étiquettes, priorité…) ne sont pas lus.
 *
 * Garde-fous (rule lecons-securite) : format reconnu par le contenu (octets 1f 8b du gzip, ou <?xml puis
 * <myanimelist>), jamais par l'extension ; gzip décompressé par petits blocs, octets réellement produits comptés
 * (bombe) ; DTD et entités refusées avant toute lecture (<!DOCTYPE, <!ENTITY) ; lecture en flux par l'analyseur SAX de
 * l'extension xml de PHP (XMLReader n'est pas installé sur le serveur), sans aucun chargement externe ; nombre
 * d'entrées et longueur des champs plafonnés. Le fichier n'est jamais écrit sur disque.
 */
final class MyAnimeList
{
    private const BLOC = 1024;
    private const CHAMPS = ['series_animedb_id', 'series_title', 'series_type', 'series_episodes', 'my_watched_episodes', 'my_start_date',
        'my_finish_date', 'my_score', 'my_status', 'my_times_watched'];
    private const STATUTS = ['watching' => 'watching', '1' => 'watching', 'completed' => 'completed', '2' => 'completed', 'onhold' => 'onhold', '3' => 'onhold',
        'dropped' => 'dropped', '4' => 'dropped', 'plantowatch' => 'plantowatch', '6' => 'plantowatch'];

    /** Le contenu ressemble-t-il à un export de MyAnimeList (gzip, ou XML dont la racine est <myanimelist>) ? */
    public static function reconnu(string $octets): bool
    {
        if (str_starts_with($octets, "\x1f\x8b")) {
            return true;
        }
        $debut = ltrim(str_starts_with($octets, "\xEF\xBB\xBF") ? substr($octets, 3, 4096) : substr($octets, 0, 4096));
        return (str_starts_with($debut, '<?xml') || str_starts_with($debut, '<myanimelist')) && str_contains($debut, '<myanimelist');
    }

    /**
     * Entrées <anime> de l'export, champs utiles en texte (statut normalisé : watching, completed, onhold, dropped,
     * plantowatch, ou chaîne vide s'il est inconnu).
     * @param array{octets_xml: int, entrees: int, champ: int} $limites
     * @return list<array<string, string>>
     * @throws ErreurImport fichier refusé (message pour le membre)
     */
    public static function lire(string $octets, array $limites): array
    {
        $xml = str_starts_with($octets, "\x1f\x8b") ? self::gunzip($octets, $limites['octets_xml']) : $octets;
        if (strlen($xml) > $limites['octets_xml']) {
            throw new ErreurImport(self::trop());
        }
        if (str_starts_with($xml, "\xEF\xBB\xBF")) {
            $xml = substr($xml, 3);
        }
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new ErreurImport('Ce fichier contient des déclarations interdites dans un export de MyAnimeList : il a été refusé.');
        }
        if (!self::reconnu($xml)) {
            throw new ErreurImport('Ce fichier n\'est pas un export de MyAnimeList.');
        }
        if (!function_exists('xml_parser_create')) {
            throw new ErreurImport('Le serveur ne sait pas lire ce fichier pour le moment : réessaie plus tard.');
        }
        return self::analyser($xml, $limites);
    }

    /** Statut normalisé comme pour Kitsu : minuscules, sans espaces ni tirets ; codes numériques acceptés. */
    public static function statut(string $v): string
    {
        return self::STATUTS[(string) preg_replace('/[\s_-]+/', '', mb_strtolower(trim($v)))] ?? '';
    }

    /**
     * @param array{octets_xml: int, entrees: int, champ: int} $limites
     * @return list<array<string, string>>
     */
    private static function analyser(string $xml, array $limites): array
    {
        $entrees = [];
        $pile = [];
        $courante = null;
        $champ = null;
        $type = null;
        $racine = null;
        $refus = null;
        $parser = xml_parser_create('UTF-8');
        xml_parser_set_option($parser, XML_OPTION_CASE_FOLDING, 0);
        xml_parser_set_option($parser, XML_OPTION_TARGET_ENCODING, 'UTF-8');
        xml_set_element_handler($parser,
            static function ($p, string $nom) use (&$pile, &$courante, &$champ, &$racine, &$refus): void {
                if ($refus !== null) {
                    return;
                }
                $racine ??= $nom;
                if ($racine !== 'myanimelist') {
                    $refus = 'Ce fichier n\'est pas un export de MyAnimeList.';
                    return;
                }
                $pile[] = $nom;
                $profondeur = count($pile);
                if ($profondeur === 2 && $nom === 'anime') {
                    $courante = [];
                } elseif ($profondeur === 3 && (($pile[1] === 'anime' && in_array($nom, self::CHAMPS, true)) || ($pile[1] === 'myinfo' && $nom === 'user_export_type'))) {
                    $champ = $nom;
                    if ($courante !== null) {
                        $courante[$nom] = '';
                    }
                }
            },
            static function ($p, string $nom) use (&$pile, &$courante, &$champ, &$entrees, &$refus, $limites): void {
                if ($refus !== null) {
                    return;
                }
                if (count($pile) === 2 && $nom === 'anime' && $courante !== null) {
                    if (count($entrees) >= $limites['entrees']) {
                        $refus = 'Cet export compte plus de ' . number_format($limites['entrees'], 0, ',', "\u{202F}") . ' anime : il a été refusé.';
                        return;
                    }
                    $e = array_map(static fn (string $v): string => mb_substr(trim($v), 0, $limites['champ']), $courante + array_fill_keys(self::CHAMPS, ''));
                    $e['my_status'] = self::statut($e['my_status']);
                    $entrees[] = $e;
                    $courante = null;
                }
                $champ = null;
                array_pop($pile);
            }
        );
        xml_set_character_data_handler($parser, static function ($p, string $texte) use (&$pile, &$courante, &$champ, &$type, $limites): void {
            if ($champ === null) {
                return;
            }
            if ($courante !== null && isset($courante[$champ])) {
                if (strlen($courante[$champ]) < $limites['champ'] * 4) {
                    $courante[$champ] .= $texte;
                }
            } elseif ($champ === 'user_export_type') {
                $type = ($type ?? '') . $texte;
            }
        });
        $longueur = strlen($xml);
        for ($i = 0; $i < $longueur || $i === 0; $i += 65536) {
            $final = $i + 65536 >= $longueur;
            if (xml_parse($parser, substr($xml, $i, 65536), $final) !== 1) {
                throw new ErreurImport('Ce fichier XML est abîmé ou incomplet : télécharge de nouveau ton export de MyAnimeList.');
            }
            if ($refus !== null) {
                throw new ErreurImport($refus);
            }
            if ($final) {
                break;
            }
        }
        if ($racine !== 'myanimelist') {
            throw new ErreurImport('Ce fichier n\'est pas un export de MyAnimeList.');
        }
        if (trim((string) $type) === '2') {
            throw new ErreurImport('C\'est l\'export de tes mangas : envoie celui de tes anime.');
        }
        return $entrees;
    }

    /** gzip décompressé par blocs, octets produits comptés (une taille annoncée se falsifie). */
    private static function gunzip(string $octets, int $plafond): string
    {
        if (!function_exists('inflate_init')) {
            throw new ErreurImport('Le serveur ne sait pas ouvrir les fichiers compressés pour le moment. Décompresse-le et envoie le fichier .xml.');
        }
        $flux = inflate_init(ZLIB_ENCODING_GZIP);
        if ($flux === false) {
            throw new ErreurImport('Fichier compressé illisible.');
        }
        $sortie = '';
        $longueur = strlen($octets);
        for ($p = 0; $p < $longueur; $p += self::BLOC) {
            $sortie .= self::gonfler($flux, substr($octets, $p, self::BLOC), ZLIB_SYNC_FLUSH);
            if (strlen($sortie) > $plafond) {
                throw new ErreurImport(self::trop());
            }
            if (inflate_get_status($flux) === ZLIB_STREAM_END) {
                break;
            }
        }
        if (inflate_get_status($flux) !== ZLIB_STREAM_END) {
            $sortie .= self::gonfler($flux, '', ZLIB_FINISH);
        }
        if (strlen($sortie) > $plafond) {
            throw new ErreurImport(self::trop());
        }
        return $sortie;
    }

    private static function gonfler(\InflateContext $flux, string $donnees, int $mode): string
    {
        set_error_handler(static function (): never {
            throw new ErreurImport('Fichier compressé abîmé : télécharge de nouveau ton export de MyAnimeList.');
        });
        try {
            $r = inflate_add($flux, $donnees, $mode);
        } finally {
            restore_error_handler();
        }
        if ($r === false) {
            throw new ErreurImport('Fichier compressé abîmé : télécharge de nouveau ton export de MyAnimeList.');
        }
        return $r;
    }

    private static function trop(): string
    {
        return 'Une fois décompressé, ce fichier est bien trop gros pour un export de MyAnimeList : il a été refusé.';
    }
}
