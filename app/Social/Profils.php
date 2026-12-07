<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Social;

use App\Core\Db;

/**
 * Profils /@pseudo/ (F2) : qui voit quoi, et ce que le profil montre.
 * Visibilité (Profil::VISIBILITES) : public, tout membre connecté ; amis, ses amis ; privé, lui seul. Un blocage, dans
 * un sens ou dans l'autre, rend le profil invisible. Un profil invisible répond exactement comme un pseudo qui
 * n'existe pas (même statut, même page) : rien ne révèle l'existence d'un compte.
 */
final class Profils
{
    /** Phrase unique des 404 de profil, inexistant ou non visible. */
    public const INTROUVABLE = 'Ce profil n\'existe pas, ou il est réservé à ses amis.';
    public const GALERIE = 6;

    /**
     * Profil visible par $lecteur, sinon null (inexistant, non confirmé, privé, réservé aux amis, blocage).
     * @return ?array{id: int, pseudo: string, avatar: string, visibilite: string}
     */
    public static function visible(int $lecteur, string $pseudo): ?array
    {
        $m = Amis::membre($pseudo);
        if ($m === null) {
            return null;
        }
        return self::peutVoir($lecteur, $m['id'], $m['visibilite']) ? $m : null;
    }

    public static function peutVoir(int $lecteur, int $proprietaire, string $visibilite): bool
    {
        if ($lecteur === $proprietaire) {
            return true;
        }
        if (Amis::bloque($lecteur, $proprietaire)) {
            return false;
        }
        return match ($visibilite) {
            'public' => true,
            'amis' => Amis::sontAmis($lecteur, $proprietaire),
            default => false,
        };
    }

    /**
     * Derniers titres vus (un titre une fois, à sa date la plus récente), avec ce que le cache des fiches en dit.
     * Un titre sorti du cache (TMDB injoignable depuis 6 mois) est passé.
     * @return list<array{id: int, media: string, tmdb_id: int, type: string, titre: string, affiche: ?string, annee: ?int, vu_le: string}>
     */
    public static function derniersVus(int $membre, int $nombre = self::GALERIE): array
    {
        $lignes = Db::run('SELECT v.media, v.tmdb_id, MAX(v.vu_le) AS dernier FROM visionnages v WHERE v.membre_id = ?'
            . ' GROUP BY v.media, v.tmdb_id ORDER BY dernier DESC LIMIT ' . (int) ($nombre * 3), [$membre])->fetchAll();
        $sortie = [];
        foreach ($lignes as $l) {
            $o = Db::run('SELECT id, type, titre, affiche, annee FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$l['media'], (int) $l['tmdb_id']])->fetch();
            if (!$o) {
                continue;
            }
            $sortie[] = [
                'id' => (int) $o['id'],
                'media' => (string) $l['media'],
                'tmdb_id' => (int) $l['tmdb_id'],
                'type' => (string) $o['type'],
                'titre' => (string) $o['titre'],
                'affiche' => is_string($o['affiche']) ? $o['affiche'] : null,
                'annee' => $o['annee'] !== null ? (int) $o['annee'] : null,
                'vu_le' => (string) $l['dernier'],
            ];
            if (count($sortie) === $nombre) {
                break;
            }
        }
        return $sortie;
    }

    /**
     * Notes (1 à 10, demi-points) du membre sur ces titres. À n'appeler que si le lecteur peut lire ses notes
     * (App\Avis\Avis::peutLire : lui-même, ou un ami et profil non privé).
     * @param list<array{media: string, tmdb_id: int}> $titres @return array<string, int> « media:tmdb_id » => note
     */
    public static function notes(int $membre, array $titres): array
    {
        $sortie = [];
        foreach ($titres as $t) {
            $n = Db::run('SELECT note FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND note IS NOT NULL', [$membre, $t['media'], $t['tmdb_id']])->fetchColumn();
            if ($n !== false && $n !== null) {
                $sortie[$t['media'] . ':' . $t['tmdb_id']] = (int) $n;
            }
        }
        return $sortie;
    }

    /**
     * Lien entre le lecteur et le profil, pour le bouton du haut de page.
     * @return string moi, amis, envoyee (ma demande attend), recue (sa demande attend), aucun
     */
    public static function relation(int $lecteur, int $proprietaire): string
    {
        if ($lecteur === $proprietaire) {
            return 'moi';
        }
        $lien = Amis::lien($lecteur, $proprietaire);
        if ($lien === null) {
            return 'aucun';
        }
        if ($lien['etat'] === 'acceptee') {
            return 'amis';
        }
        // Une demande refusée reste « envoyée » pour son auteur (il ne l'apprend pas) ; pour l'autre, plus rien n'attend.
        return $lien['demandeur_id'] === $lecteur ? 'envoyee' : ($lien['etat'] === 'attente' ? 'recue' : 'aucun');
    }
}
