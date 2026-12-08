<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Core\Db;

/**
 * Notes d'une œuvre montrées sur sa fiche, à tous : moyenne des notes des membres de Kinzo (suivis.note, demi-points)
 * et note de TMDB (en cache dans la fiche). Jamais qui a noté : ni pseudo ni lien vers un profil, seulement la moyenne et
 * le nombre de notes. Décision du 2026-12-08 (« dès 1 note ») : la moyenne s'affiche dès la première note (SEUIL = 1),
 * même si elle est la seule ; la politique de confidentialité le dit (config/legal.php, « Tes notes, avis et tops »).
 * La note d'un membre, nommée, ne se lit toujours que de ses amis (F38, app/Avis/).
 */
final class Notes
{
    public const SEUIL = 1;

    /** @return array{nombre: int, moyenne: ?float} moyenne sur 5, à une décimale, null sous le seuil */
    public static function kinzo(string $media, int $tmdb): array
    {
        $r = Db::run('SELECT COUNT(note) AS n, AVG(note) AS m FROM suivis WHERE media = ? AND tmdb_id = ? AND note IS NOT NULL', [$media, $tmdb])->fetch();
        $n = (int) ($r['n'] ?? 0);
        return ['nombre' => $n, 'moyenne' => $n >= self::SEUIL ? round((float) $r['m'] / 2, 1) : null];
    }

    /** @param array<string, mixed> $oeuvre @return ?array{note: float, votes: int} note de TMDB sur 10, null sans vote */
    public static function tmdb(array $oeuvre): ?array
    {
        $note = $oeuvre['note_tmdb'] ?? null;
        $votes = $oeuvre['votes_tmdb'] ?? null;
        return is_numeric($note) && is_numeric($votes) && (int) $votes > 0 ? ['note' => (int) $note / 10, 'votes' => (int) $votes] : null;
    }

    /** 4,3 ; 7,8 ; 10 */
    public static function chiffre(float $note): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($note, 1, '.', ''), '0'), '.'));
    }

    /** 24 312 (espace fine insécable entre les milliers) */
    public static function nombre(int $n): string
    {
        return number_format($n, 0, ',', "\u{202F}");
    }
}
