<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Core\Db;
use App\Oeuvres\Catalogue;

/**
 * « Pour toi » (haut de l'accueil connecté) : titres choisis d'après ce que le membre regarde, par des règles écrites,
 * sans boîte noire. Sources : ses 3 titres en cours les plus récents et ses 2 derniers titres vus (5 au plus, complétés
 * par l'autre groupe s'il en manque). Pour chaque source, les recommandations de TMDB (Catalogue::recommandations) ;
 * un titre gagne des points par source qui le recommande (plus il est haut dans la liste, plus il en gagne) et un bonus
 * si l'un de ses genres est parmi les 3 genres les plus regardés du membre (Stats). Titres déjà dans sa liste écartés
 * (tous statuts), titres sans image de fond écartés (le haut de page est une image). Repli : tendances de la semaine.
 * Chaque titre porte sa raison écrite. Rien n'est rangé : la liste se calcule à la lecture.
 */
final class PourToi
{
    public const NOMBRE = 5;
    private const SOURCES_EN_COURS = 3;
    private const SOURCES_VUS = 2;
    private const BONUS_GENRE = 1.0;

    /** @return list<array{oeuvre: array<string, mixed>, raison: string}> */
    public static function titres(int $membre, int $nombre = self::NOMBRE): array
    {
        $dansLaListe = [];
        foreach (Db::run('SELECT media, tmdb_id FROM suivis WHERE membre_id = ?', [$membre])->fetchAll() as $s) {
            $dansLaListe[$s['media'] . ':' . $s['tmdb_id']] = true;
        }
        $lire = static fn (string $statut): array => Db::run('SELECT o.* FROM suivis s JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id'
            . ' WHERE s.membre_id = ? AND s.statut = ? ORDER BY s.maj_le DESC, s.id DESC LIMIT ' . (self::SOURCES_EN_COURS + self::SOURCES_VUS), [$membre, $statut])->fetchAll();
        $enCours = $lire('en_cours');
        $vus = $lire('vu');
        $nbEnCours = min(count($enCours), max(self::SOURCES_EN_COURS, self::SOURCES_EN_COURS + self::SOURCES_VUS - count($vus)));
        $sources = [];
        foreach (array_slice($enCours, 0, $nbEnCours) as $o) {
            $sources[] = ['oeuvre' => $o, 'raison' => 'Parce que tu regardes ' . $o['titre']];
        }
        foreach (array_slice($vus, 0, self::SOURCES_EN_COURS + self::SOURCES_VUS - count($sources)) as $o) {
            $sources[] = ['oeuvre' => $o, 'raison' => 'Parce que tu as vu ' . $o['titre']];
        }

        $favoris = array_slice(array_values(array_diff(array_keys(Stats::calculer($membre, 'tout')['genres']), ['Autres genres'])), 0, 3);
        $appels = 0;
        $candidats = [];
        foreach ($sources as $s) {
            $relire = $appels < (int) config('tmdb.recommandations_appels', 2) && Catalogue::recommandationsARelire((int) $s['oeuvre']['id']);
            $appels += $relire ? 1 : 0;
            foreach (Catalogue::recommandations($s['oeuvre'], $relire) as $rang => $o) {
                $cle = $o['media'] . ':' . $o['tmdb_id'];
                if (isset($dansLaListe[$cle]) || !is_string($o['fond'])) {
                    continue;
                }
                $points = 1 + (20 - min($rang, 19)) / 20;
                if (!isset($candidats[$cle])) {
                    $bonus = array_intersect($o['genres'], $favoris) !== [] ? self::BONUS_GENRE : 0.0;
                    $candidats[$cle] = ['oeuvre' => $o, 'raison' => $s['raison'], 'points' => $bonus, 'ordre' => count($candidats)];
                }
                $candidats[$cle]['points'] += $points;
            }
        }
        uasort($candidats, static fn (array $a, array $b): int => [$b['points'], $a['ordre']] <=> [$a['points'], $b['ordre']]);
        $titres = array_map(static fn (array $c): array => ['oeuvre' => $c['oeuvre'], 'raison' => $c['raison']], array_slice(array_values($candidats), 0, $nombre));

        // Repli (ou complément) : tendances de la semaine, toujours sans les titres déjà dans la liste ni déjà choisis.
        if (count($titres) < $nombre) {
            foreach ($titres as $t) {
                $dansLaListe[$t['oeuvre']['media'] . ':' . $t['oeuvre']['tmdb_id']] = true;
            }
            foreach (Catalogue::tendancesMelees($nombre - count($titres), $dansLaListe) as $o) {
                $titres[] = ['oeuvre' => $o, 'raison' => 'En tendance cette semaine'];
            }
        }
        return $titres;
    }
}
