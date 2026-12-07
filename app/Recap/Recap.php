<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Recap;

use App\Core\Db;
use App\Membre\MembreAuth;
use App\Social\Amis;
use App\Social\Profils;
use App\Suivi\Durees;
use App\Suivi\Stats;

/**
 * Récap annuel (F19 ; maquette docs/maquettes/recap.md) : la suite d'écrans d'une année, chacun avec un sur-titre, un
 * grand chiffre ou une grande affiche et une phrase. Un écran sans donnée saute (rien d'inventé).
 * Ouverture (config recap.ouverture) : l'année en cours à partir du 1er décembre, heure de Paris ; une année passée dès
 * qu'un visionnage existe ; une année future n'existe pas.
 * Mêmes règles de calcul que Mes stats (App\Suivi\Stats, App\Suivi\Durees) et que les stats absurdes (Absurdes).
 */
final class Recap
{
    /**
     * Mise en scène de chaque écran : couleur (salle sombre, ambre, rouge fauteuil) et place du contenu (haut, centre,
     * bas), pour que deux écrans voisins ne se ressemblent pas.
     */
    private const MISE = [
        'ouverture' => ['salle', 'bas'], 'heures' => ['ambre', 'centre'], 'films' => ['salle', 'centre'], 'episodes' => ['rouge', 'centre'],
        'mois' => ['salle', 'centre'], 'binge' => ['ambre', 'centre'], 'terminee' => ['salle', 'centre'], 'genre' => ['rouge', 'centre'],
        'pays' => ['salle', 'centre'], 'annee' => ['ambre', 'centre'], 'acteur' => ['salle', 'centre'], 'note' => ['rouge', 'centre'],
        'eq-huelgoat' => ['ambre', 'centre'], 'eq-harry-potter' => ['salle', 'centre'], 'ami' => ['rouge', 'centre'],
        'cimetiere' => ['salle', 'centre'], 'pile' => ['ambre', 'centre'],
    ];

    /** etat : ouvert, bientot (année en cours avant l'ouverture), futur (n'existe pas). */
    public static function etat(int $annee, ?int $maintenant = null): string
    {
        $t = $maintenant ?? time();
        $courante = (int) date('Y', $t);
        if ($annee > $courante) {
            return 'futur';
        }
        if ($annee < $courante) {
            return 'ouvert';
        }
        [$mois, $jour] = (array) config('recap.ouverture', [12, 1]);
        return date('m-d', $t) >= sprintf('%02d-%02d', (int) $mois, (int) $jour) ? 'ouvert' : 'bientot';
    }

    /** Date d'ouverture lisible : « 1er décembre 2026 ». */
    public static function ouverture(int $annee): string
    {
        [$mois, $jour] = (array) config('recap.ouverture', [12, 1]);
        return Stats::dateLongue(sprintf('%04d-%02d-%02d', $annee, (int) $mois, (int) $jour));
    }

    /** Années aux visionnages du membre, de la plus récente à la plus ancienne, ouvertes seulement. @return list<int> */
    public static function annees(int $membre, ?int $maintenant = null): array
    {
        $annees = [];
        foreach (Db::run('SELECT DISTINCT substr(vu_le, 1, 4) AS a FROM visionnages WHERE membre_id = ? ORDER BY a DESC', [$membre])->fetchAll() as $l) {
            $a = (int) $l['a'];
            if ($a >= 1900 && self::etat($a, $maintenant) === 'ouvert') {
                $annees[] = $a;
            }
        }
        return $annees;
    }

    /**
     * Raccourci de l'accueil connecté en décembre (une ligne dans templates/suivi/accueil.php) : lien vers le récap de
     * l'année quand il est ouvert et a des données, sinon rien. $chevron : icône déjà rendue.
     */
    public static function raccourci(string $chevron): string
    {
        $m = MembreAuth::current();
        $annee = (int) date('Y');
        if ($m === null || date('n') !== '12' || self::etat($annee) !== 'ouvert' || !in_array($annee, self::annees((int) $m['id']), true)) {
            return '';
        }
        return '<p><a class="lien-fleche" href="/stats/recap/' . $annee . '/">Ton récap ' . $annee . ' est prêt' . $chevron . '</a></p>';
    }

    /**
     * Écrans de l'année. $moi : le lecteur regarde son propre récap (ami le plus compatible) ; $notes : le lecteur peut
     * lire les notes du membre (App\Avis\Avis::peutLire) ; $pseudo : pseudo du membre.
     * Chaque écran : id, ton, place, sur, phrase, et selon les données grand (chiffre ou nom), long (nom en toutes
     * lettres), affiche (un titre), affiches (rangée de titres), barres (mois), photo (personne), avatar (ami), fond.
     * @return array{ecrans: list<array<string, mixed>>, fin: ?array<string, mixed>, minutes: int}
     */
    public static function calculer(int $membre, int $annee, bool $moi, bool $notes, string $pseudo, ?int $maintenant = null): array
    {
        $t = $maintenant ?? time();
        $depuis = sprintf('%04d-01-01 00:00:00', $annee);
        $avant = sprintf('%04d-01-01 00:00:00', $annee + 1);
        $vis = Durees::visionnages($membre, $depuis, $avant);
        if ($vis === []) {
            return ['ecrans' => [], 'fin' => null, 'minutes' => 0];
        }
        $minutes = 0;
        $episodes = 0;
        $parMois = [];
        $parTitre = ['film' => [], 'serie' => []];
        $genres = [];
        $parGenre = [];
        foreach ($vis as $v) {
            $minutes += $v['duree'];
            $mois = (int) substr($v['vu_le'], 5, 2);
            $parMois[$mois] = ($parMois[$mois] ?? 0) + $v['duree'];
            $cle = $v['media'] . ':' . $v['tmdb_id'];
            $parTitre[$v['media']][$cle] = ($parTitre[$v['media']][$cle] ?? 0) + $v['duree'];
            $episodes += $v['media'] === 'film' ? 0 : 1;
            foreach (array_unique($v['genres']) as $g) {
                $genres[$g] = ($genres[$g] ?? 0) + $v['duree'];
                $parGenre[$g][$cle] = ($parGenre[$g][$cle] ?? 0) + $v['duree'];
            }
        }
        $tous = $parTitre['film'] + $parTitre['serie'];
        arsort($tous);
        arsort($parTitre['film']);
        arsort($parTitre['serie']);
        $tete = self::titre((string) array_key_first($tous));
        $ton = $moi ? 'ton' : 'son';
        $ecrans = [];
        $ecrans[] = ['id' => 'ouverture', 'sur' => $moi ? 'Ton récap' : 'Le récap de ' . $pseudo, 'grand' => (string) $annee,
            'phrase' => $moi ? 'Ton année devant l\'écran, ' . $pseudo . '. Prends ton pop-corn.' : 'L\'année de ' . $pseudo . ' devant l\'écran.', 'fond' => $tete];
        $ecrans[] = ['id' => 'heures', 'sur' => 'Le compteur', 'grand' => self::heures($minutes),
            'phrase' => 'devant l\'écran en ' . $annee . ', soit ' . self::jours($minutes) . ($minutes >= 1440 ? ' sans dormir.' : '.')];
        $nFilms = count($parTitre['film']);
        $nSeries = count($parTitre['serie']);
        if ($nFilms > 0) {
            $ecrans[] = ['id' => 'films', 'sur' => 'Les films', 'grand' => (string) $nFilms, 'affiches' => self::titres(array_keys($parTitre['film']), 3),
                'phrase' => $nFilms > 1 ? 'films vus cette année, les plus regardés devant.' : 'film vu cette année. Un bon, on espère.'];
        }
        if ($episodes > 0) {
            $ecrans[] = ['id' => 'episodes', 'sur' => 'Les épisodes', 'grand' => (string) $episodes, 'affiches' => self::titres(array_keys($parTitre['serie']), 3),
                'phrase' => ($episodes > 1 ? 'épisodes' : 'épisode') . ', dans ' . $nSeries . ' ' . ($nSeries > 1 ? 'séries et anime.' : 'série. Fidèle.')];
        }
        if (count($parMois) >= 2) {
            $max = max($parMois);
            $fort = (int) array_search($max, $parMois, true);
            $dernier = max($annee === (int) date('Y', $t) ? (int) date('n', $t) : 12, ...array_keys($parMois));
            $barres = [];
            for ($m = 1; $m <= $dernier; $m++) {
                $barres[] = ['court' => Stats::MOIS_COURTS[$m], 'part' => (int) round(100 * ($parMois[$m] ?? 0) / $max), 'haut' => $m === $fort];
            }
            $ecrans[] = ['id' => 'mois', 'sur' => 'Le mois le plus chargé', 'grand' => ucfirst(Stats::MOIS[$fort]), 'long' => true, 'barres' => $barres,
                'phrase' => self::heures($max) . ' en un mois. ' . ucfirst($ton) . ' record de l\'année.'];
        }
        if (($b = Absurdes::binge($vis)) !== null) {
            $quoi = array_filter([$b['episodes'] > 0 ? $b['episodes'] . ' ' . ($b['episodes'] > 1 ? 'épisodes' : 'épisode') : null, $b['films'] > 0 ? $b['films'] . ' ' . ($b['films'] > 1 ? 'films' : 'film') : null]);
            $ecrans[] = ['id' => 'binge', 'sur' => 'Le plus gros binge', 'grand' => Stats::heures($b['minutes']), 'journee' => (int) round(100 * $b['minutes'] / 1440),
                'phrase' => 'le ' . self::jour($b['jour']) . ' : ' . implode(' et ', $quoi) . ' cochés dans la journée.'];
        }
        if (($s = Absurdes::plusLongueTerminee($membre, $depuis, $avant)) !== null) {
            $ecrans[] = ['id' => 'terminee', 'sur' => 'La plus longue terminée', 'affiche' => $s,
                'phrase' => ($moi ? 'Tu as fini ' : $pseudo . ' a fini ') . $s['titre'] . ' : ' . $s['episodes'] . ' ' . ($s['episodes'] > 1 ? 'épisodes' : 'épisode') . ', ' . self::heures($s['minutes']) . '.'];
        }
        if ($genres !== []) {
            arsort($genres);
            $g = (string) array_key_first($genres);
            arsort($parGenre[$g]);
            $ecrans[] = ['id' => 'genre', 'sur' => 'Le genre n°' . "\u{00A0}" . '1', 'grand' => $g, 'long' => true, 'affiches' => self::titres(array_keys($parGenre[$g]), 3),
                'phrase' => 'présent dans ' . (int) round(100 * $genres[$g] / $minutes) . "\u{00A0}" . '% de ' . $ton . ' temps.'];
        }
        if (($p = Absurdes::pays($vis)) !== null) {
            $ecrans[] = ['id' => 'pays', 'sur' => 'Le pays le plus vu', 'grand' => $p['nom'], 'long' => true,
                'phrase' => 'présent dans ' . $p['part'] . "\u{00A0}" . '% de ' . $ton . ' temps, d\'après les pays de production.'];
        }
        if (($a = Absurdes::annee($vis)) !== null) {
            $ecrans[] = ['id' => 'annee', 'sur' => 'L\'année de sortie', 'grand' => (string) $a['annee'], 'affiches' => self::titres($a['cles'], 3),
                'phrase' => 'la plus regardée : ' . $a['titres'] . ' titres sortis cette année-là.'];
        }
        if (($c = Absurdes::acteur($vis)) !== null) {
            $ecrans[] = ['id' => 'acteur', 'sur' => 'La tête la plus croisée', 'grand' => $c['nom'], 'long' => true, 'photo' => self::photo($c['p']),
                'phrase' => 'en tête d\'affiche de ' . $c['titres'] . ' de ' . ($moi ? 'tes' : 'ses') . ' titres de l\'année.'];
        }
        if ($notes && ($n = self::mieuxNote($membre, $depuis, $avant)) !== null) {
            $ecrans[] = ['id' => 'note', 'sur' => 'Le mieux noté', 'affiche' => $n,
                'phrase' => $n['titre'] . ' : ' . str_replace('.', ',', (string) ($n['note'] / 2)) . ' sur 5, ' . ($moi ? 'ta' : 'sa') . ' meilleure note de l\'année.'];
        }
        foreach (Absurdes::equivalences($minutes) as $e) {
            $ecrans[] = ['id' => 'eq-' . str_replace('_', '-', $e['cle']), 'sur' => $e['sur'], 'grand' => $e['grand'], 'phrase' => $e['phrase']];
        }
        if ($moi && ($ami = self::amiCompatible($membre, $depuis, $avant)) !== null) {
            $ecrans[] = ['id' => 'ami', 'sur' => 'Ton binôme de l\'année', 'grand' => $ami['pourcent'] . "\u{00A0}%", 'avatar' => $ami,
                'phrase' => 'avec ' . $ami['pseudo'] . ' : ' . $ami['nombre'] . ' ' . ($ami['nombre'] > 1 ? 'titres vus' : 'titre vu') . ' tous les deux cette année.'];
        }
        if ($annee === (int) date('Y', $t)) {
            $cim = Absurdes::cimetiere($membre);
            if ($cim !== null && $cim['minutes'] > 0) {
                $ecrans[] = ['id' => 'cimetiere', 'sur' => 'Le cimetière', 'grand' => self::heures($cim['minutes']), 'gris' => true,
                    'affiches' => self::titres(array_column($cim['titres'], 'cle'), 3),
                    'phrase' => 'pour finir ' . self::cimetierePhrase($cim, $moi) . '. Repose en paix.'];
            }
            $pile = Absurdes::pile($membre);
            if ($pile !== null && $pile['minutes'] > 0) {
                $aVoir = array_map(static fn (array $l): string => $l['media'] . ':' . (int) $l['tmdb_id'],
                    Db::run("SELECT media, tmdb_id FROM suivis WHERE membre_id = ? AND statut = 'a_voir' ORDER BY COALESCE(ajoute_le, maj_le) DESC, id DESC LIMIT 20", [$membre])->fetchAll());
                $ecrans[] = ['id' => 'pile', 'sur' => 'La pile de la honte', 'grand' => self::heures($pile['minutes']), 'affiches' => self::titres($aVoir, 3),
                    'phrase' => ($pile['inconnus'] > 0 ? 'au moins, ' : '') . 'pour vider ' . ($moi ? 'ta' : 'sa') . ' liste À voir (' . self::titresTexte($pile['titres']) . '). Bon courage.'];
            }
        }
        foreach ($ecrans as &$e) {
            [$e['ton'], $e['place']] = self::MISE[$e['id']] ?? ['salle', 'centre'];
        }
        unset($e);
        $fin = ['annee' => $annee, 'pseudo' => $pseudo, 'heures' => self::heures($minutes), 'jours' => self::jours($minutes), 'films' => $nFilms, 'episodes' => $episodes,
            'genre' => $genres !== [] ? (string) array_key_first($genres) : null, 'tete' => $tete,
            'podium' => array_column(self::titres(array_keys($tous), 3), 'titre')];
        return ['ecrans' => $ecrans, 'fin' => $fin, 'minutes' => $minutes];
    }

    /** « tes 3 séries abandonnées », « ta série abandonnée ». @param array{series: int, inconnus: int} $cim */
    public static function cimetierePhrase(array $cim, bool $moi = true): string
    {
        $n = $cim['series'] - $cim['inconnus'];
        return $n > 1 ? ($moi ? 'tes ' : 'ses ') . $n . ' séries abandonnées' : ($moi ? 'ta' : 'sa') . ' série abandonnée';
    }

    /** « 79 titres », « 1 titre ». */
    public static function titresTexte(int $n): string
    {
        return $n . ' ' . ($n > 1 ? 'titres' : 'titre');
    }

    /** Jours, une décimale sous 10 : « 4,5 jours », « 36 jours ». */
    public static function jours(int $minutes): string
    {
        $j = $minutes / 1440;
        return ($j < 10 ? str_replace('.', ',', (string) round($j, 1)) : (string) (int) round($j)) . "\u{00A0}" . ($j < 2 ? 'jour' : 'jours');
    }

    /** « 312 h », « 7 h 30 », « 45 min ». */
    public static function heures(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes . "\u{00A0}min";
        }
        $h = intdiv($minutes, 60);
        $reste = $minutes % 60;
        return Absurdes::nombre($h) . "\u{00A0}h" . ($reste > 0 && $h < 100 ? "\u{00A0}" . sprintf('%02d', $reste) : '');
    }

    /** « 14 mars », « 1er mai ». */
    private static function jour(string $date): string
    {
        $j = (int) substr($date, 8, 2);
        return ($j === 1 ? '1er' : (string) $j) . ' ' . Stats::MOIS[(int) substr($date, 5, 2)];
    }

    /** Fiches en cache des clés « media:tmdb_id », dans leur ordre, $n au plus (titre sorti du cache : passé). @param list<string> $cles @return list<array<string, mixed>> */
    public static function titres(array $cles, int $n): array
    {
        $sortie = [];
        foreach ($cles as $cle) {
            if (count($sortie) >= $n) {
                break;
            }
            if (($o = self::titre((string) $cle)) !== null) {
                $sortie[] = $o;
            }
        }
        return $sortie;
    }

    /** @return ?array{titre: string, type: string, media: string, tmdb_id: int, oeuvre_id: ?int, affiche: ?string, fond: ?string} */
    public static function titre(string $cle): ?array
    {
        [$media, $id] = explode(':', $cle) + ['', '0'];
        $o = Db::run('SELECT id, type, titre, affiche, fond FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, (int) $id])->fetch();
        if (!is_array($o)) {
            return null;
        }
        return ['titre' => (string) $o['titre'], 'type' => (string) $o['type'], 'media' => $media, 'tmdb_id' => (int) $id, 'oeuvre_id' => (int) $o['id'],
            'affiche' => $o['affiche'] !== null ? (string) $o['affiche'] : null, 'fond' => $o['fond'] !== null ? (string) $o['fond'] : null];
    }

    /** Photo d'une personne dans le cache (identifiant de la ligne, chemin TMDB), sinon null. @return ?array{id: int, affiche: string} */
    private static function photo(int $tmdb): ?array
    {
        $l = Db::run('SELECT id, affiche FROM personnes WHERE tmdb_id = ? AND affiche IS NOT NULL', [$tmdb])->fetch();
        return is_array($l) ? ['id' => (int) $l['id'], 'affiche' => (string) $l['affiche']] : null;
    }

    /** Titre vu dans la période à la meilleure note (à égalité, vu le plus récemment). @return ?array<string, mixed> */
    private static function mieuxNote(int $membre, string $depuis, string $avant): ?array
    {
        $l = Db::run('SELECT s.media, s.tmdb_id, s.note, MAX(v.vu_le) AS dernier FROM suivis s JOIN visionnages v ON v.membre_id = s.membre_id AND v.media = s.media AND v.tmdb_id = s.tmdb_id'
            . ' WHERE s.membre_id = ? AND s.note IS NOT NULL AND v.vu_le >= ? AND v.vu_le < ? GROUP BY s.media, s.tmdb_id, s.note ORDER BY s.note DESC, dernier DESC LIMIT 1', [$membre, $depuis, $avant])->fetch();
        if (!is_array($l)) {
            return null;
        }
        $t = self::titre($l['media'] . ':' . (int) $l['tmdb_id']);
        return $t !== null ? $t + ['note' => (int) $l['note']] : null;
    }

    /**
     * Ami au plus fort pourcentage sur les titres vus dans la période par chacun (règle de Amis::chiffres), profil
     * visible seulement, au moins un titre en commun. @return ?array{id: int, pseudo: string, avatar: string, pourcent: int, nombre: int}
     */
    private static function amiCompatible(int $membre, string $depuis, string $avant): ?array
    {
        $vus = static function (int $id) use ($depuis, $avant): array {
            $t = [];
            foreach (Db::run('SELECT DISTINCT media, tmdb_id FROM visionnages WHERE membre_id = ? AND vu_le >= ? AND vu_le < ?', [$id, $depuis, $avant]) as $l) {
                $t[$l['media'] . ':' . (int) $l['tmdb_id']] = true;
            }
            return $t;
        };
        $miens = $vus($membre);
        $mieux = null;
        foreach (Amis::liste($membre) as $a) {
            if (!Profils::peutVoir($membre, (int) $a['id'], (string) $a['visibilite'])) {
                continue;
            }
            $c = Amis::chiffres($miens, $vus((int) $a['id']));
            if ($c['pourcent'] === null || $c['nombre'] < 1) {
                continue;
            }
            if ($mieux === null || [$c['pourcent'], $c['nombre']] > [$mieux['pourcent'], $mieux['nombre']]) {
                $mieux = ['id' => (int) $a['id'], 'pseudo' => (string) $a['pseudo'], 'avatar' => (string) $a['avatar'], 'pourcent' => $c['pourcent'], 'nombre' => $c['nombre']];
            }
        }
        return $mieux;
    }
}
