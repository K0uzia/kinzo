<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

use App\Core\Db;
use App\Oeuvres\SourceIndisponible;

/**
 * Table de correspondance des anime (F17) : identifiant MyAnimeList vers TMDB (type, série ou film, identifiant interne
 * de la saison) et TheTVDB, tirée d'AnimeAPI (https://github.com/nattadasu/animeApi, nattadasu, compilée notamment
 * depuis Anime Offline Database ; données sous Open Database License 1.0 et Database Contents License 1.0, code sous
 * licence MIT). Citée sur /credits/ et dans NOTICE.
 *
 * ODbL, article 4.6 : cette classe est la description complète de la base dérivée que Kinzo en tire. Seul le fichier
 * database/animeapi.tsv est lu ; seules les colonnes myanimelist, themoviedb, themoviedb_type, themoviedb_season_id et
 * thetvdb sont gardées, et seulement les lignes qui ont un identifiant MyAnimeList et un identifiant TMDB ou TheTVDB ;
 * une valeur mal formée est laissée vide ; un identifiant MyAnimeList présent deux fois garde sa première ligne. Rien
 * n'est ajouté ni corrigé à la main. La table est réécrite en entier à chaque téléchargement réussi.
 *
 * Téléchargée par le serveur seul (tâche planifiée une fois par semaine, ou à la demande quand un import MyAnimeList
 * la trouve vide) : aucune donnée d'un membre ni de son navigateur ne part chez GitHub. Mêmes garde-fous que
 * App\Oeuvres\Tmdb : flux HTTPS de PHP (ni curl, ni proc_open, ni shell), délai, taille lue plafonnée (compressée et
 * décompressée), redirection refusée, adresse jamais journalisée. Fichier inattendu (colonnes absentes, trop peu de
 * lignes) ou téléchargement en échec : l'ancienne table reste en place, l'échec est noté (anime_correspondances_maj)
 * et journalisé.
 */
final class AnimeApi
{
    private const COLONNES = ['myanimelist', 'themoviedb', 'themoviedb_type', 'themoviedb_season_id', 'thetvdb'];

    /** Lecture du fichier remplacée par les tests (aucun appel réseau) : renvoie le texte TSV ou lève SourceIndisponible. */
    public static ?\Closure $lire = null;

    /** @return array<string, mixed> */
    private static function reglages(): array
    {
        return (array) Import::reglage('animeapi');
    }

    /** Correspondance d'un identifiant MyAnimeList, ou null. @return ?array{tmdb_type: ?string, tmdb_id: ?int, tmdb_saison: ?int, tvdb_id: ?int} */
    public static function trouver(int $mal): ?array
    {
        $l = Db::run('SELECT tmdb_type, tmdb_id, tmdb_saison, tvdb_id FROM anime_correspondances WHERE mal_id = ?', [$mal])->fetch();
        if (!$l) {
            return null;
        }
        $entier = static fn (mixed $v): ?int => $v !== null ? (int) $v : null;
        return ['tmdb_type' => $l['tmdb_type'] !== null ? (string) $l['tmdb_type'] : null, 'tmdb_id' => $entier($l['tmdb_id']), 'tmdb_saison' => $entier($l['tmdb_saison']), 'tvdb_id' => $entier($l['tvdb_id'])];
    }

    /** État de la table : dernier téléchargement réussi, lignes, dernier essai et son échec. @return array{maj_le: ?string, lignes: int, essai_le: ?string, erreur: ?string} */
    public static function etat(): array
    {
        $l = Db::run('SELECT maj_le, lignes, essai_le, erreur FROM anime_correspondances_maj WHERE id = 1')->fetch();
        return $l ? ['maj_le' => $l['maj_le'], 'lignes' => (int) $l['lignes'], 'essai_le' => $l['essai_le'], 'erreur' => $l['erreur']]
            : ['maj_le' => null, 'lignes' => 0, 'essai_le' => null, 'erreur' => null];
    }

    /**
     * Table prête pour un import : téléchargée tout de suite si elle n'a jamais été remplie (sauf échec récent, pour ne
     * pas retenter à chaque lot). Sinon SourceIndisponible : l'import reprend au lot suivant.
     */
    public static function pret(): void
    {
        $etat = self::etat();
        if ($etat['maj_le'] !== null) {
            return;
        }
        if (self::essaiRecent($etat)) {
            throw new SourceIndisponible('Table de correspondance des anime indisponible (dernier essai en échec : ' . ($etat['erreur'] ?? 'inconnu') . ').');
        }
        self::telecharger();
    }

    /** Tâche planifiée : relue après animeapi.jours, échec retenté après animeapi.reessai_minutes. */
    public static function entretenir(): string
    {
        $etat = self::etat();
        $jours = (int) self::reglages()['jours'];
        if ($etat['maj_le'] !== null && strtotime((string) $etat['maj_le']) > time() - $jours * 86400) {
            return 'à jour (' . $etat['lignes'] . ' anime)';
        }
        if (self::essaiRecent($etat)) {
            return 'dernier essai en échec, nouvel essai plus tard';
        }
        return self::telecharger() . ' anime';
    }

    /**
     * Télécharge, vérifie et range la table ; renvoie le nombre de lignes gardées. En cas d'échec, l'ancienne table reste.
     * @throws SourceIndisponible
     */
    public static function telecharger(): int
    {
        $r = self::reglages();
        try {
            $texte = self::$lire !== null ? (self::$lire)() : self::lireHttp((string) $r['url'], (int) $r['octets'], (float) $r['delai']);
            $lignes = self::analyser((string) $texte, (int) $r['lignes_min']);
            Db::transaction(static function () use ($lignes): void {
                Db::run('DELETE FROM anime_correspondances');
                $st = Db::pdo()->prepare('INSERT INTO anime_correspondances (mal_id, tmdb_type, tmdb_id, tmdb_saison, tvdb_id) VALUES (?, ?, ?, ?, ?)');
                foreach ($lignes as $l) {
                    $st->execute($l);
                }
                self::noter(['maj_le' => now(), 'lignes' => count($lignes), 'essai_le' => now(), 'erreur' => null]);
            });
            return count($lignes);
        } catch (\Throwable $e) {
            $message = mb_substr((string) preg_replace('/https?:\/\/\S+/', '[adresse]', $e->getMessage()), 0, 200);
            error_log('Table AnimeAPI : ' . $message);
            $etat = self::etat();
            self::noter(['maj_le' => $etat['maj_le'], 'lignes' => $etat['lignes'], 'essai_le' => now(), 'erreur' => $message]);
            throw $e instanceof SourceIndisponible ? $e : new SourceIndisponible('Table de correspondance des anime : ' . $message, 0, $e);
        }
    }

    /**
     * Lignes utiles du fichier TSV : [mal, type, tmdb, saison, tvdb]. Fichier inattendu : SourceIndisponible.
     * @return list<array{0: int, 1: ?string, 2: ?int, 3: ?int, 4: ?int}>
     */
    public static function analyser(string $texte, int $minimum): array
    {
        if (str_starts_with($texte, "\xEF\xBB\xBF")) {
            $texte = substr($texte, 3);
        }
        if (!mb_check_encoding($texte, 'UTF-8') || str_contains($texte, "\0")) {
            throw new SourceIndisponible('fichier illisible (encodage).');
        }
        $h = fopen('php://temp', 'w+b');
        if ($h === false) {
            throw new SourceIndisponible('lecture impossible.');
        }
        try {
            fwrite($h, $texte);
            unset($texte);
            rewind($h);
            $entetes = fgetcsv($h, null, "\t", '"', '');
            if (!is_array($entetes)) {
                throw new SourceIndisponible('fichier vide.');
            }
            $index = [];
            foreach (self::COLONNES as $c) {
                $i = array_search($c, $entetes, true);
                if ($i === false) {
                    throw new SourceIndisponible('colonne « ' . $c . ' » absente : format du fichier changé.');
                }
                $index[$c] = (int) $i;
            }
            $id = static fn (?string $v): ?int => is_string($v) && preg_match('/^[1-9][0-9]{0,9}$/', $v) === 1 && (int) $v <= 2147483647 ? (int) $v : null;
            $sortie = [];
            $vus = [];
            while (($l = fgetcsv($h, null, "\t", '"', '')) !== false) {
                $mal = $id($l[$index['myanimelist']] ?? null);
                if ($mal === null || isset($vus[$mal])) {
                    continue;
                }
                $type = $l[$index['themoviedb_type']] ?? null;
                $type = in_array($type, ['tv', 'movie'], true) ? $type : null;
                $tmdb = $id($l[$index['themoviedb']] ?? null);
                $tvdb = $id($l[$index['thetvdb']] ?? null);
                if (($tmdb === null || $type === null) && $tvdb === null) {
                    continue;
                }
                $vus[$mal] = true;
                $saison = $type === 'tv' && $tmdb !== null ? $id($l[$index['themoviedb_season_id']] ?? null) : null;
                $sortie[] = [$mal, $tmdb !== null ? $type : null, $type !== null ? $tmdb : null, $saison, $tvdb];
            }
        } finally {
            fclose($h);
        }
        if (count($sortie) < $minimum) {
            throw new SourceIndisponible('seulement ' . count($sortie) . ' anime utiles dans le fichier (' . $minimum . ' attendus au moins).');
        }
        return $sortie;
    }

    /** @param array{maj_le: ?string, lignes: int, essai_le: ?string, erreur: ?string} $etat */
    private static function essaiRecent(array $etat): bool
    {
        $minutes = (int) self::reglages()['reessai_minutes'];
        return $etat['erreur'] !== null && $etat['essai_le'] !== null && strtotime((string) $etat['essai_le']) > time() - $minutes * 60;
    }

    /** @param array{maj_le: ?string, lignes: int, essai_le: ?string, erreur: ?string} $v */
    private static function noter(array $v): void
    {
        if (Db::run('SELECT 1 FROM anime_correspondances_maj WHERE id = 1')->fetchColumn() === false) {
            Db::run('INSERT INTO anime_correspondances_maj (id, maj_le, lignes, essai_le, erreur) VALUES (1, ?, ?, ?, ?)', [$v['maj_le'], $v['lignes'], $v['essai_le'], $v['erreur']]);
            return;
        }
        Db::run('UPDATE anime_correspondances_maj SET maj_le = ?, lignes = ?, essai_le = ?, erreur = ? WHERE id = 1', [$v['maj_le'], $v['lignes'], $v['essai_le'], $v['erreur']]);
    }

    /** GET en HTTPS, sans redirection, réponse gzip acceptée et décompressée par morceaux ; $max : octets décompressés au plus. */
    private static function lireHttp(string $url, int $max, float $delai): string
    {
        if (!str_starts_with($url, 'https://')) {
            throw new SourceIndisponible('adresse de la table non sûre (HTTPS attendu).');
        }
        if (!in_array('https', stream_get_wrappers(), true)) {
            throw new SourceIndisponible('HTTPS indisponible : activer l\'extension openssl de PHP.');
        }
        $contexte = stream_context_create([
            'http' => ['method' => 'GET', 'header' => "Accept: text/tab-separated-values, text/plain\r\nAccept-Encoding: gzip", 'user_agent' => 'Kinzo (+https://kinzo.kouzia.com)',
                'timeout' => $delai, 'follow_location' => 0, 'ignore_errors' => true, 'protocol_version' => 1.1],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        set_error_handler(static function (int $niveau, string $message): never {
            throw new SourceIndisponible('connexion impossible : ' . preg_replace('/https?:\/\/\S+/', '[adresse]', $message));
        });
        try {
            $flux = fopen($url, 'rb', false, $contexte);
        } finally {
            restore_error_handler();
        }
        if ($flux === false) {
            throw new SourceIndisponible('connexion impossible.');
        }
        try {
            $statut = 0;
            $gzip = false;
            foreach ((array) (stream_get_meta_data($flux)['wrapper_data'] ?? []) as $ligne) {
                if (!is_string($ligne)) {
                    continue;
                }
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $ligne, $m) === 1) {
                    $statut = (int) $m[1];
                }
                if (preg_match('/^Content-Encoding:\s*(x-)?gzip\s*$/i', $ligne) === 1) {
                    $gzip = true;
                }
            }
            if ($statut !== 200) {
                throw new SourceIndisponible("statut $statut.");
            }
            $inflate = $gzip ? inflate_init(ZLIB_ENCODING_GZIP) : null;
            if ($inflate === false) {
                throw new SourceIndisponible('décompression impossible.');
            }
            $texte = '';
            $lus = 0;
            while (!feof($flux)) {
                $morceau = fread($flux, 8192);
                if ($morceau === false || !empty(stream_get_meta_data($flux)['timed_out'])) {
                    throw new SourceIndisponible('pas de réponse à temps.');
                }
                $lus += strlen($morceau);
                $texte .= $inflate !== null ? self::gonfler($inflate, $morceau, ZLIB_SYNC_FLUSH) : $morceau;
                if (strlen($texte) > $max || $lus > $max) {
                    throw new SourceIndisponible('fichier trop volumineux.');
                }
            }
            if ($inflate !== null) {
                $texte .= self::gonfler($inflate, '', ZLIB_FINISH);
                if (strlen($texte) > $max) {
                    throw new SourceIndisponible('fichier trop volumineux.');
                }
            }
            return $texte;
        } finally {
            fclose($flux);
        }
    }

    private static function gonfler(\InflateContext $flux, string $donnees, int $mode): string
    {
        set_error_handler(static function (): never {
            throw new SourceIndisponible('réponse compressée abîmée.');
        });
        try {
            $r = inflate_add($flux, $donnees, $mode);
        } finally {
            restore_error_handler();
        }
        return $r !== false ? $r : throw new SourceIndisponible('réponse compressée abîmée.');
    }
}
