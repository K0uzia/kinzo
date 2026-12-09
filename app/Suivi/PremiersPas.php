<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Core\Db;

/**
 * Premiers pas d'un nouveau membre (refonte des parcours, docs/maquettes/refonte-parcours/accueil.md et @pseudo.md) :
 * remplir son historique (Bienvenue), ajouter un ami, importer son historique. Chacun est coché dès qu'il est fait,
 * relu dans la base à chaque page (aucun état gardé à part) :
 * - remplir : au moins TITRES titres dans Ma liste (le titre gardé du visiteur qui crée son compte ne suffit pas : Remplir
 *   ma liste reste proposé) ;
 * - ami : un ami, ou une demande envoyée qui attend sa réponse ;
 * - importer : un import terminé.
 * Accueil : montrés tant que le compte ne suit rien, puis pendant ses 30 premiers jours, jusqu'à ce que les trois soient
 * faits ; un membre installé de longue date n'y revient pas pour un import qu'il n'a jamais voulu faire.
 */
final class PremiersPas
{
    public const JOURS = 30;
    public const TITRES = 5;

    /** @return array{remplir: bool, ami: bool, importer: bool} */
    public static function faits(int $membre): array
    {
        return [
            'remplir' => (int) Db::run('SELECT COUNT(*) FROM (SELECT 1 FROM suivis WHERE membre_id = ? LIMIT ' . self::TITRES . ') AS t', [$membre])->fetchColumn() >= self::TITRES,
            'ami' => Db::run('SELECT 1 FROM amities WHERE (membre_a = ? OR membre_b = ?) AND (etat = ? OR (etat = ? AND demandeur_id = ?)) LIMIT 1',
                [$membre, $membre, 'acceptee', 'attente', $membre])->fetchColumn() !== false,
            'importer' => Db::run('SELECT 1 FROM imports WHERE membre_id = ? AND etat = ? LIMIT 1', [$membre, 'termine'])->fetchColumn() !== false,
        ];
    }

    /** Pas à montrer sur l'accueil, ou null (trois faits, ou compte de plus de 30 jours qui suit déjà des titres). @return ?array{remplir: bool, ami: bool, importer: bool} */
    public static function accueil(int $membre): ?array
    {
        $faits = self::faits($membre);
        if (!in_array(false, $faits, true)) {
            return null;
        }
        $cree = Db::run('SELECT cree_le FROM membres WHERE id = ?', [$membre])->fetchColumn();
        $recent = is_string($cree) && strtotime($cree) >= time() - self::JOURS * 86400;
        $rien = Db::run('SELECT 1 FROM suivis WHERE membre_id = ? LIMIT 1', [$membre])->fetchColumn() === false;
        return $rien || $recent ? $faits : null;
    }
}
