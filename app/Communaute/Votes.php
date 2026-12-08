<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Core\Db;

/**
 * Votes pour ou contre (+1, -1) sur le contenu public des membres (listes publiques, plus tard défis publics) : un vote
 * par compte et par objet, annulable (valeur 0), jamais sur son propre contenu ni sur un contenu masqué ou qu'on ne
 * voit pas. Score : somme des votes.
 */
final class Votes
{
    /** @return array{etat: string, message: string} */
    public static function voter(int $membre, string $sorte, int $id, int $valeur): array
    {
        if (!in_array($valeur, [-1, 0, 1], true)) {
            return ['etat' => 'erreur', 'message' => 'Vote invalide. Recharge la page et recommence.'];
        }
        $objet = Objets::decrire($sorte, $id, $membre);
        if ($objet === null) {
            return ['etat' => 'introuvable', 'message' => 'Ce contenu n\'existe pas, ou il ne t\'est pas ouvert.'];
        }
        if ($objet['auteur'] === $membre) {
            return ['etat' => 'refuse', 'message' => 'On ne vote pas pour son propre contenu.'];
        }
        if (!$objet['public'] || $objet['masque']) {
            return ['etat' => 'refuse', 'message' => 'Seul un contenu public se vote.'];
        }
        if ($valeur === 0) {
            Db::run('DELETE FROM votes WHERE membre_id = ? AND sorte = ? AND objet_id = ?', [$membre, $sorte, $id]);
            return ['etat' => 'ok', 'message' => 'Ton vote est retiré.'];
        }
        Db::transaction(static function () use ($membre, $sorte, $id, $valeur): void {
            Db::run('DELETE FROM votes WHERE membre_id = ? AND sorte = ? AND objet_id = ?', [$membre, $sorte, $id]);
            Db::run('INSERT INTO votes (membre_id, sorte, objet_id, valeur, cree_le) VALUES (?, ?, ?, ?, ?)', [$membre, $sorte, $id, $valeur, now()]);
        });
        return ['etat' => 'ok', 'message' => $valeur > 0 ? 'Ton vote pour est compté.' : 'Ton vote contre est compté.'];
    }

    /** -1, 0 (aucun vote) ou 1. */
    public static function mien(int $membre, string $sorte, int $id): int
    {
        $v = Db::run('SELECT valeur FROM votes WHERE membre_id = ? AND sorte = ? AND objet_id = ?', [$membre, $sorte, $id])->fetchColumn();
        return $v === false ? 0 : (int) $v;
    }

    public static function score(string $sorte, int $id): int
    {
        return (int) Db::run('SELECT COALESCE(SUM(valeur), 0) FROM votes WHERE sorte = ? AND objet_id = ?', [$sorte, $id])->fetchColumn();
    }

    /** @param list<int> $ids @return array<int, int> */
    public static function scores(string $sorte, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (mixed $i): bool => is_int($i) && $i > 0)));
        if ($ids === []) {
            return [];
        }
        $sortie = array_fill_keys($ids, 0);
        $lignes = Db::run('SELECT objet_id, SUM(valeur) AS score FROM votes WHERE sorte = ? AND objet_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ') GROUP BY objet_id', [$sorte, ...$ids])->fetchAll();
        foreach ($lignes as $l) {
            $sortie[(int) $l['objet_id']] = (int) $l['score'];
        }
        return $sortie;
    }

    /** Score écrit avec son signe : « +3 », « 0 », « -2 » (signe moins typographique). */
    public static function texte(int $score): string
    {
        return $score > 0 ? '+' . $score : ($score < 0 ? "\u{2212}" . abs($score) : '0');
    }

    /** @return list<array{sorte: string, objet_id: int, valeur: int, cree_le: string}> export du compte */
    public static function exporter(int $membre): array
    {
        return array_map(static fn (array $l): array => ['sorte' => (string) $l['sorte'], 'objet_id' => (int) $l['objet_id'], 'valeur' => (int) $l['valeur'], 'cree_le' => (string) $l['cree_le']],
            Db::run('SELECT sorte, objet_id, valeur, cree_le FROM votes WHERE membre_id = ? ORDER BY cree_le', [$membre])->fetchAll());
    }
}
