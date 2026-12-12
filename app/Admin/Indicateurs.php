<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Communaute\Blocs;
use App\Core\Db;

/**
 * Chiffres du tableau de bord (bandeau d'indicateurs et graphiques, requêtes de docs/maquettes/admin/README.md,
 * « Refonte en back-office ») : totaux seulement, jamais un membre. Les dates de la base sont à l'heure de Paris
 * (now(), fuseau de config/app.php) : un jour se lit sur les dix premiers caractères. Jours sans ligne : 0.
 */
final class Indicateurs
{
    /** Nombre de jours des graphiques, jusqu'à aujourd'hui compris. */
    public const JOURS = 30;

    /**
     * @return array{inscriptions7: int, inscriptionsAvant: int, derniereInscription: ?string, coches7: int, cochesAvant: int,
     *   cochesAujourdhui: int, signalements: int, signalementPremier: ?string}
     */
    public static function semaine(): array
    {
        $j = static fn (int $n): string => date('Y-m-d', time() - $n * 86400) . ' 00:00:00';
        $maintenant = date('Y-m-d H:i:s', time() - 7 * 86400);
        $avant = date('Y-m-d H:i:s', time() - 14 * 86400);
        $n = static fn (string $sql, array $p = []): int => (int) Db::run($sql, $p)->fetchColumn();
        $signalements = 0;
        $premier = null;
        if (Blocs::actif()) {
            $signalements = $n('SELECT COUNT(*) FROM (SELECT DISTINCT sorte, objet_id FROM signalements WHERE etat = ?) o', ['ouvert']);
            $p = Db::run('SELECT MIN(cree_le) FROM signalements WHERE etat = ?', ['ouvert'])->fetchColumn();
            $premier = is_string($p) && $p !== '' ? $p : null;
        }
        $derniere = Db::run('SELECT MAX(cree_le) FROM membres')->fetchColumn();
        return [
            'inscriptions7' => $n('SELECT COUNT(*) FROM membres WHERE cree_le >= ?', [$maintenant]),
            'inscriptionsAvant' => $n('SELECT COUNT(*) FROM membres WHERE cree_le >= ? AND cree_le < ?', [$avant, $maintenant]),
            'derniereInscription' => is_string($derniere) && $derniere !== '' ? $derniere : null,
            'coches7' => $n('SELECT COUNT(*) FROM visionnages WHERE date_inconnue = 0 AND vu_le >= ?', [$maintenant]),
            'cochesAvant' => $n('SELECT COUNT(*) FROM visionnages WHERE date_inconnue = 0 AND vu_le >= ? AND vu_le < ?', [$avant, $maintenant]),
            'cochesAujourdhui' => $n('SELECT COUNT(*) FROM visionnages WHERE date_inconnue = 0 AND vu_le >= ?', [$j(0)]),
            'signalements' => $signalements,
            'signalementPremier' => $premier,
        ];
    }

    /**
     * Séries par jour sur les 30 derniers jours (aujourd'hui compris) : inscriptions, membres actifs (au moins une coche
     * datée ce jour-là), coches datées.
     * @return array{jours: list<string>, inscriptions: list<int>, actifs: list<int>, coches: list<int>}
     */
    public static function series(): array
    {
        $jours = [];
        for ($i = self::JOURS - 1; $i >= 0; $i--) {
            $jours[] = date('Y-m-d', strtotime('-' . $i . ' days', strtotime(date('Y-m-d 12:00:00'))));
        }
        $depuis = $jours[0] . ' 00:00:00';
        $lire = static function (string $sql) use ($depuis, $jours): array {
            $par = [];
            foreach (Db::run($sql, [$depuis])->fetchAll() as $r) {
                $par[(string) $r['j']] = (int) $r['n'];
            }
            return array_map(static fn (string $j): int => $par[$j] ?? 0, $jours);
        };
        return [
            'jours' => $jours,
            'inscriptions' => $lire('SELECT SUBSTR(cree_le, 1, 10) AS j, COUNT(*) AS n FROM membres WHERE cree_le >= ? GROUP BY SUBSTR(cree_le, 1, 10)'),
            'actifs' => $lire('SELECT SUBSTR(vu_le, 1, 10) AS j, COUNT(DISTINCT membre_id) AS n FROM visionnages WHERE date_inconnue = 0 AND vu_le >= ? GROUP BY SUBSTR(vu_le, 1, 10)'),
            'coches' => $lire('SELECT SUBSTR(vu_le, 1, 10) AS j, COUNT(*) AS n FROM visionnages WHERE date_inconnue = 0 AND vu_le >= ? GROUP BY SUBSTR(vu_le, 1, 10)'),
        ];
    }

    /** Haut de l'axe : la plus petite valeur ronde (3, 6, 9 ou 15 fois une puissance de 10) qui contient $max, divisible par 3. */
    public static function echelle(int $max): int
    {
        $p = 1;
        while (true) {
            foreach ([3, 6, 9, 15] as $f) {
                if ($f * $p >= $max) {
                    return $f * $p;
                }
            }
            $p *= 10;
        }
    }
}
