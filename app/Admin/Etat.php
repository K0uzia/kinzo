<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;
use App\Notifications\Vapid;

/**
 * Partie « utile » de la page Système (docs/maquettes/admin/README.md, Système 4 à 7 et 9), en lecture seule, sans rien
 * qui dépende de l'hébergeur : données de TMDB (fiches en cache, âge, rafraîchissement, limite des 180 jours), tendances
 * et correspondances anime, imports (nombres seulement), notifications (présence des clés, jamais leur valeur),
 * application (PHP, migrations, taille de la base et des images) et dernières lignes du journal d'erreurs de PHP écrit
 * par l'application (data/php-errors.log), adresses, IP et jetons masqués. Une source illisible le dit, jamais un bloc vide.
 * La place libre du disque n'est pas montrée : sur un hébergement mutualisé, PHP lit le disque du serveur, pas le quota
 * du compte (chiffre faux).
 */
final class Etat
{
    /** Taille lue au plus sur ce nombre de fichiers d'images (au-delà : « au moins »). */
    private const IMAGES_MAX = 50000;

    /**
     * @return array{lisible: bool, fiches?: int, ancienne?: ?int, aRafraichir?: int, auDela?: int, rafraichirJours?: int, conservationJours?: int,
     *   tendances?: list<array{media: string, age: ?int, echec: ?string}>, correspondances?: ?array{age: ?int, lignes: int, essai: ?string, erreur: ?string}}
     */
    public static function tmdb(): array
    {
        try {
            $jours = static fn (int $n): string => date('Y-m-d H:i:s', time() - $n * 86400);
            $rafraichir = (int) config('tmdb.cron_rafraichir_jours', 150);
            $conservation = (int) config('tmdb.conservation_jours', 180);
            $plusVieille = Db::run('SELECT MIN(recupere_le) FROM oeuvres')->fetchColumn();
            $tendances = [];
            foreach (Db::run('SELECT media, essaye_le, reussi_le FROM tendances_lectures ORDER BY media')->fetchAll() as $t) {
                $echec = $t['reussi_le'] === null || (string) $t['essaye_le'] > (string) $t['reussi_le'] ? (string) $t['essaye_le'] : null;
                $tendances[] = ['media' => (string) $t['media'], 'age' => $t['reussi_le'] !== null ? self::jours((string) $t['reussi_le']) : null, 'echec' => $echec];
            }
            $c = Db::run('SELECT maj_le, lignes, essai_le, erreur FROM anime_correspondances_maj WHERE id = 1')->fetch();
            return [
                'lisible' => true,
                'fiches' => (int) Db::run('SELECT COUNT(*) FROM oeuvres')->fetchColumn(),
                'ancienne' => is_string($plusVieille) ? self::jours($plusVieille) : null,
                'aRafraichir' => (int) Db::run('SELECT COUNT(*) FROM oeuvres WHERE recupere_le < ?', [$jours($rafraichir)])->fetchColumn(),
                'auDela' => (int) Db::run('SELECT COUNT(*) FROM oeuvres WHERE recupere_le < ?', [$jours($conservation)])->fetchColumn(),
                'rafraichirJours' => $rafraichir,
                'conservationJours' => $conservation,
                'tendances' => $tendances,
                'correspondances' => $c === false ? null : [
                    'age' => $c['maj_le'] !== null ? self::jours((string) $c['maj_le']) : null,
                    'lignes' => (int) $c['lignes'],
                    'essai' => $c['essai_le'] !== null ? (string) $c['essai_le'] : null,
                    'erreur' => $c['erreur'] !== null && (string) $c['erreur'] !== '' ? Masque::texte((string) $c['erreur'], 160) : null,
                ],
            ];
        } catch (\Throwable) {
            return ['lisible' => false];
        }
    }

    /** @return array{lisible: bool, enCours?: int, bloques?: int, arretes?: int} nombres seulement, jamais un membre */
    public static function imports(): array
    {
        try {
            $verrou = date('Y-m-d H:i:s', time() - 2 * max(60, (int) (\App\Import\Import::reglage('verrou_secondes') ?? 300)));
            return [
                'lisible' => true,
                'enCours' => (int) Db::run('SELECT COUNT(*) FROM imports WHERE etat = ?', ['en_cours'])->fetchColumn(),
                'bloques' => (int) Db::run('SELECT COUNT(*) FROM imports WHERE etat = ? AND verrou_le IS NOT NULL AND verrou_le < ?', ['en_cours', $verrou])->fetchColumn(),
                'arretes' => (int) Db::run('SELECT COUNT(*) FROM imports WHERE etat = ? AND fini_le >= ?', ['arrete', date('Y-m-d H:i:s', time() - 7 * 86400)])->fetchColumn(),
            ];
        } catch (\Throwable) {
            return ['lisible' => false];
        }
    }

    /** @return array{lisible: bool, cles?: bool, appareils?: int, echecs?: int} présence des clés seulement, jamais leur valeur */
    public static function notifications(): array
    {
        try {
            return [
                'lisible' => true,
                'cles' => Vapid::disponible(),
                'appareils' => (int) Db::run('SELECT COUNT(*) FROM notifications_abonnements')->fetchColumn(),
                'echecs' => (int) Db::run('SELECT COUNT(*) FROM notifications_abonnements WHERE echecs > 0')->fetchColumn(),
            ];
        } catch (\Throwable) {
            return ['lisible' => false];
        }
    }

    /**
     * @return array{php: string, migrations: int, attente: list<string>, base: ?int, images: ?int, imagesPlus: bool, fichiers: int}
     */
    public static function application(): array
    {
        $appliquees = [];
        try {
            $appliquees = array_map('strval', Db::run('SELECT name FROM schema_migrations')->fetchAll(\PDO::FETCH_COLUMN));
        } catch (\Throwable) {
        }
        $fichiers = array_map('basename', glob(ROOT . '/migrations/*.sql') ?: []);
        $base = null;
        $dsn = (string) (config('database.dsn') ?? '');
        if ($dsn === '') {
            $dsn = (string) ($_ENV['DB_DSN'] ?? '');
        }
        if (str_starts_with($dsn, 'sqlite:')) {
            $chemin = substr($dsn, 7);
            if (is_file($chemin)) {
                $base = (int) filesize($chemin) + (is_file($chemin . '-wal') ? (int) filesize($chemin . '-wal') : 0);
            }
        }
        [$images, $n, $plus] = self::tailleDossier((string) config('tmdb.dossier_images', ROOT . '/data/images'));
        return [
            'php' => PHP_VERSION,
            'migrations' => count(array_intersect($fichiers, $appliquees)),
            'attente' => array_values(array_diff($fichiers, $appliquees)),
            'base' => $base,
            'images' => $images,
            'imagesPlus' => $plus,
            'fichiers' => $n,
        ];
    }

    /**
     * Dernières entrées du journal d'erreurs de PHP (fichier réglé par app/bootstrap.php), les plus récentes d'abord :
     * date et message, adresses, IP et jetons masqués. null si le fichier n'est pas lisible.
     * @return ?list<array{date: string, message: string}>
     */
    public static function journalPhp(int $n = 20): ?array
    {
        $fichier = (string) ini_get('error_log');
        if ($fichier === '' || !is_file($fichier) || !is_readable($fichier)) {
            return null;
        }
        $taille = (int) filesize($fichier);
        $f = fopen($fichier, 'rb');
        if ($f === false) {
            return null;
        }
        $lire = min($taille, 131072);
        fseek($f, $taille - $lire);
        $fin = (string) fread($f, max(1, $lire));
        fclose($f);
        $entrees = [];
        $racine = (string) realpath(ROOT);
        foreach (array_reverse(preg_split('/\R/', $fin) ?: []) as $ligne) {
            if (preg_match('/^\[([^\]]{6,40})\]\s+(.+)$/', $ligne, $m) !== 1) {
                continue;
            }
            $t = strtotime(preg_replace('/\s+[A-Za-z_]+\/[A-Za-z_]+$/', '', $m[1]) ?? $m[1]);
            // Chemins relatifs au dossier du site : le chemin complet du serveur ne s'affiche pas.
            $message = $racine !== '' ? str_ireplace([$racine . '\\', $racine . '/', str_replace('\\', '/', $racine) . '/'], '', $m[2]) : $m[2];
            $entrees[] = ['date' => $t !== false ? date('Y-m-d H:i:s', $t) : $m[1], 'message' => Masque::texte($message, 300)];
            if (count($entrees) >= $n) {
                break;
            }
        }
        return $entrees;
    }

    /** Jours écoulés depuis une date. */
    private static function jours(string $date): ?int
    {
        $t = strtotime($date);
        return $t === false ? null : max(0, intdiv(time() - $t, 86400));
    }

    /** @return array{0: ?int, 1: int, 2: bool} octets, fichiers comptés, vrai si le plafond de lecture est atteint */
    private static function tailleDossier(string $dossier): array
    {
        if (!is_dir($dossier)) {
            return [null, 0, false];
        }
        $total = 0;
        $n = 0;
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && !$f->isLink()) {
                    $total += $f->getSize();
                    if (++$n >= self::IMAGES_MAX) {
                        return [$total, $n, true];
                    }
                }
            }
        } catch (\Throwable) {
            return [null, $n, false];
        }
        return [$total, $n, false];
    }
}
