<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Core\Db;

/**
 * Favoris (cœur, décision du 2026-12-07) : films, séries et anime (fiches), listes perso, plus tard défis. Un favori par
 * membre et par objet. Seul un objet que le membre peut voir se met en favori (Objets::decrire) ; un favori qui ne lui
 * est plus visible (liste rendue privée, masquée, auteur bloqué) n'est plus montré, sans être effacé ; un objet supprimé
 * emporte ses favoris (Objets::oublier). Page /favoris/ (les siens) et bloc du profil (selon sa visibilité).
 */
final class Favoris
{
    public const MAX = 1000;
    /** Ordre des sections : œuvres par type, puis listes, puis défis. */
    public const GROUPES = ['film' => 'Films', 'serie' => 'Séries', 'anime' => 'Anime', 'liste' => 'Listes', 'defi' => 'Défis'];

    public static function est(int $membre, string $sorte, int $id): bool
    {
        return Db::run('SELECT 1 FROM favoris WHERE membre_id = ? AND sorte = ? AND objet_id = ?', [$membre, $sorte, $id])->fetchColumn() !== false;
    }

    /**
     * Pose ($voulu) ou retire le cœur. Retirer marche toujours (même pour un objet qui n'est plus visible) ; poser
     * demande un objet visible.
     * @return array{etat: string, message: string}
     */
    public static function basculer(int $membre, string $sorte, int $id, bool $voulu): array
    {
        if (!$voulu) {
            Db::run('DELETE FROM favoris WHERE membre_id = ? AND sorte = ? AND objet_id = ?', [$membre, $sorte, $id]);
            return ['etat' => 'ok', 'message' => 'Retiré de tes favoris.'];
        }
        $objet = Objets::decrire($sorte, $id, $membre);
        if ($objet === null) {
            return ['etat' => 'introuvable', 'message' => 'Ce contenu n\'existe pas, ou il ne t\'est pas ouvert.'];
        }
        if (self::est($membre, $sorte, $id)) {
            return ['etat' => 'ok', 'message' => 'Dans tes favoris.'];
        }
        if ((int) Db::run('SELECT COUNT(*) FROM favoris WHERE membre_id = ?', [$membre])->fetchColumn() >= self::MAX) {
            return ['etat' => 'erreur', 'message' => self::MAX . ' favoris au plus : retires-en un avant d\'en ajouter.'];
        }
        Db::run('INSERT INTO favoris (membre_id, sorte, objet_id, cree_le) VALUES (?, ?, ?, ?)', [$membre, $sorte, $id, now()]);
        return ['etat' => 'ok', 'message' => 'Ajouté à tes favoris.'];
    }

    /**
     * Favoris de $proprietaire que $lecteur peut voir, les plus récents d'abord, rangés par groupe (GROUPES) ; un groupe
     * vide est absent. L'appelant vérifie d'abord que $lecteur voit le profil (Profils::peutVoir).
     * @return array<string, list<array<string, mixed>>>
     */
    public static function groupes(int $proprietaire, int $lecteur): array
    {
        $sortie = [];
        foreach (self::tous($proprietaire, $lecteur) as $o) {
            $sortie[$o['groupe']][] = $o;
        }
        return array_filter(array_replace(array_fill_keys(array_keys(self::GROUPES), []), $sortie));
    }

    /**
     * Mêmes favoris, du plus récent au plus ancien, toutes sortes mêlées ; chacun porte son groupe (GROUPES).
     * @return list<array<string, mixed>>
     */
    public static function tous(int $proprietaire, int $lecteur): array
    {
        $lignes = Db::run('SELECT sorte, objet_id FROM favoris WHERE membre_id = ? ORDER BY cree_le DESC, objet_id DESC', [$proprietaire])->fetchAll();
        $sortie = [];
        foreach ($lignes as $l) {
            $o = Objets::decrire((string) $l['sorte'], (int) $l['objet_id'], $lecteur);
            if ($o !== null) {
                // Œuvre : groupe de son rangement (un film d'animation japonaise dans Anime) ; liste, défi : leur sorte.
                $sortie[] = $o + ['groupe' => in_array($o['rangement'] ?? null, ['film', 'serie', 'anime'], true) ? $o['rangement'] : (string) $l['sorte']];
            }
        }
        return $sortie;
    }

    /** @return list<array{sorte: string, objet_id: int, cree_le: string}> export du compte */
    public static function exporter(int $membre): array
    {
        return array_map(static fn (array $l): array => ['sorte' => (string) $l['sorte'], 'objet_id' => (int) $l['objet_id'], 'cree_le' => (string) $l['cree_le']],
            Db::run('SELECT sorte, objet_id, cree_le FROM favoris WHERE membre_id = ? ORDER BY cree_le', [$membre])->fetchAll());
    }
}
