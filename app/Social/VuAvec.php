<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Social;

use App\Core\Db;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Suivi\Durees;

/**
 * « Vu avec… » (F23) : avec quels amis le membre a regardé un titre de sa liste, et son « binôme de canapé » dans Mes
 * stats : l'ami avec qui il a passé le plus de temps devant l'écran (temps de ses visionnages des titres marqués avec lui,
 * revisionnages compris, sur la période choisie). Seuls les amis du moment comptent.
 */
final class VuAvec
{
    /** Amis montrés dans le bloc du binôme : le binôme, puis les suivants. */
    public const BINOMES = 3;

    /**
     * Amis marqués « vu avec » sur ce titre, parmi les amis du moment, par pseudo.
     * @return list<array{id: int, pseudo: string, avatar: string}>
     */
    public static function amisDuTitre(int $membre, string $media, int $tmdb): array
    {
        $amis = [];
        foreach (Amis::liste($membre) as $a) {
            $amis[$a['id']] = $a;
        }
        $sortie = [];
        foreach (Db::run('SELECT ami_id FROM vu_avec WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb]) as $l) {
            if (isset($amis[(int) $l['ami_id']])) {
                $a = $amis[(int) $l['ami_id']];
                $sortie[] = ['id' => $a['id'], 'pseudo' => $a['pseudo'], 'avatar' => $a['avatar']];
            }
        }
        usort($sortie, static fn (array $x, array $y): int => strcmp($x['pseudo'], $y['pseudo']));
        return $sortie;
    }

    /**
     * Remplace les amis marqués sur ce titre. Le titre doit être dans la liste du membre ; chaque pseudo doit être un ami.
     * @param list<string> $pseudos
     * @return array{etat: string, message: string} etat : ok, introuvable (titre hors de la liste), refuse (pas un ami)
     */
    public static function enregistrer(int $membre, string $media, int $tmdb, array $pseudos): array
    {
        if (Db::run('SELECT 1 FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb])->fetchColumn() === false) {
            return ['etat' => 'introuvable', 'message' => 'Ce titre n\'est pas dans ta liste.'];
        }
        $amis = [];
        foreach (Amis::liste($membre) as $a) {
            $amis[$a['pseudo']] = $a['id'];
        }
        $choisis = [];
        foreach (array_unique($pseudos) as $p) {
            if (!isset($amis[$p])) {
                return ['etat' => 'refuse', 'message' => 'Choisis seulement parmi tes amis.'];
            }
            $choisis[$p] = $amis[$p];
        }
        Db::transaction(static function () use ($membre, $media, $tmdb, $choisis): void {
            Db::run('DELETE FROM vu_avec WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb]);
            foreach ($choisis as $id) {
                Db::run('INSERT INTO vu_avec (membre_id, media, tmdb_id, ami_id, cree_le) VALUES (?, ?, ?, ?, ?)', [$membre, $media, $tmdb, $id, now()]);
            }
        });
        ksort($choisis);
        return ['etat' => 'ok', 'message' => $choisis === [] ? 'C\'est noté : vu sans ami.' : 'C\'est noté : vu avec ' . self::noms(array_keys($choisis)) . '.'];
    }

    /** Fin d'une amitié ou blocage : les « vu avec » entre les deux partent, dans les deux sens. */
    public static function effacerEntre(int $x, int $y): void
    {
        Db::run('DELETE FROM vu_avec WHERE (membre_id = ? AND ami_id = ?) OR (membre_id = ? AND ami_id = ?)', [$x, $y, $y, $x]);
    }

    /**
     * Binôme de canapé : amis classés par temps passé ensemble (minutes de mes visionnages des titres marqués avec eux),
     * puis par nombre de titres. $periode : tout, annee ou mois (comme Mes stats).
     * @return list<array{pseudo: string, avatar: string, minutes: int, titres: int, profil: bool}> profil : son profil m'est visible
     */
    public static function binomes(int $membre, string $periode = 'tout'): array
    {
        $amis = [];
        foreach (Amis::liste($membre) as $a) {
            $amis[$a['id']] = $a;
        }
        if ($amis === []) {
            return [];
        }
        $avec = [];
        foreach (Db::run('SELECT media, tmdb_id, ami_id FROM vu_avec WHERE membre_id = ?', [$membre]) as $l) {
            if (isset($amis[(int) $l['ami_id']])) {
                $avec[$l['media'] . ':' . (int) $l['tmdb_id']][] = (int) $l['ami_id'];
            }
        }
        if ($avec === []) {
            return [];
        }
        $depuis = match ($periode) {
            'annee' => date('Y-01-01 00:00:00'),
            'mois' => date('Y-m-01 00:00:00'),
            default => null,
        };
        $minutes = [];
        foreach (Durees::visionnages($membre, $depuis) as $v) {
            $cle = $v['media'] . ':' . $v['tmdb_id'];
            if (isset($avec[$cle])) {
                $minutes[$cle] = ($minutes[$cle] ?? 0) + $v['duree'];
            }
        }
        $parAmi = [];
        foreach ($minutes as $cle => $m) {
            foreach ($avec[$cle] as $id) {
                $parAmi[$id] ??= ['pseudo' => $amis[$id]['pseudo'], 'avatar' => $amis[$id]['avatar'], 'minutes' => 0, 'titres' => 0,
                    'profil' => Profils::peutVoir($membre, $id, $amis[$id]['visibilite'])];
                $parAmi[$id]['minutes'] += $m;
                $parAmi[$id]['titres']++;
            }
        }
        $liste = array_values($parAmi);
        usort($liste, static fn (array $x, array $y): int => [$y['minutes'], $y['titres'], $x['pseudo']] <=> [$x['minutes'], $x['titres'], $y['pseudo']]);
        return array_slice($liste, 0, self::BINOMES);
    }

    /** @return list<array{media: string, tmdb_id: int, avec: string}> */
    public static function exporter(int $membre): array
    {
        $lignes = Db::run('SELECT v.media, v.tmdb_id, m.pseudo FROM vu_avec v JOIN membres m ON m.id = v.ami_id WHERE v.membre_id = ? ORDER BY v.cree_le, v.id', [$membre])->fetchAll();
        return array_map(static fn (array $l): array => ['media' => (string) $l['media'], 'tmdb_id' => (int) $l['tmdb_id'], 'avec' => (string) $l['pseudo']], $lignes);
    }

    /** « Léa », « Léa et Tom », « Léa, Sam et Tom ». @param list<string> $noms */
    public static function noms(array $noms): string
    {
        if (count($noms) <= 1) {
            return implode('', $noms);
        }
        $dernier = array_pop($noms);
        return implode(', ', $noms) . ' et ' . $dernier;
    }

    // ---------------------------------------------------------------- morceaux de pages du suivi

    /**
     * Ligne « Vu avec… » du panneau « Ton suivi » d'une fiche (titre de la liste) : les amis marqués et le formulaire
     * dans un volet (fenêtre commune des formulaires avec JavaScript), avec la confirmation du dernier envoi. Rien si le
     * membre n'a pas d'ami. Appelée par templates/partials/oeuvres/une.php.
     */
    public static function ligne(string $media, int $tmdb, string $retour, string $titre): string
    {
        $m = MembreAuth::current();
        $amis = $m !== null ? Amis::liste((int) $m['id']) : [];
        if ($amis === []) {
            return '';
        }
        usort($amis, static fn (array $x, array $y): int => strcmp($x['pseudo'], $y['pseudo']));
        return View::capture('social/vu-avec-ligne', [
            'avec' => array_column(self::amisDuTitre((int) $m['id'], $media, $tmdb), 'pseudo'),
            'amis' => array_column($amis, 'pseudo'),
            'media' => $media,
            'tmdb' => $tmdb,
            'retour' => $retour,
            'titre' => $titre,
            'message' => \App\Communaute\Blocs::message(self::cible($media, $tmdb)),
        ]);
    }

    /** Repère de la confirmation d'un envoi, posée sous la ligne « Vu avec… » de la fiche (App\Communaute\Blocs::poser). */
    public static function cible(string $media, int $tmdb): string
    {
        return 'vu-avec-' . $media . '-' . $tmdb;
    }

    /** Bloc « Ton binôme de canapé » de Mes stats. Rien sans ami. Appelée par templates/suivi/stats.php. */
    public static function bloc(string $periode): string
    {
        $m = MembreAuth::current();
        if ($m === null || Amis::liste((int) $m['id']) === []) {
            return '';
        }
        return View::capture('social/binome', ['binomes' => self::binomes((int) $m['id'], $periode), 'periode' => $periode]);
    }

    public static function adresse(string $media, int $tmdb, string $retour): string
    {
        return '/suivi/vu-avec/?' . http_build_query(['media' => $media, 'id' => $tmdb, 'retour' => $retour]);
    }
}
