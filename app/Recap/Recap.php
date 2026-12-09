<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Recap;

use App\Core\Db;
use App\Membre\MembreAuth;
use App\Membre\Profil;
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
 * Un visionnage importé sans date n'appartient à aucune année : absent de tout le récap (décision du 2026-12-09).
 */
final class Recap
{
    /**
     * Mise en scène de chaque écran : composition (disposition propre à l'écran) et couleur préférée (salle sombre,
     * ambre, rouge fauteuil). Deux écrans voisins n'ont jamais la même couleur (tons()).
     * Compositions : plein (image plein cadre assombrie), geant (chiffre géant et cases des jours), grille (mur
     * d'affiches), liste (classement en barres), barres (mois), anneau (part de la journée), mot (nom géant et bande
     * d'affiches), remplissage (l'écran se remplit à la part), eventail, portrait (photo), affiche (grande affiche et
     * note), livres, trajet, duo (deux avatars), tombes, pile.
     */
    private const MISE = [
        'ouverture' => ['plein', 'salle'], 'heures' => ['geant', 'ambre'], 'films' => ['grille', 'salle'], 'episodes' => ['liste', 'rouge'],
        'mois' => ['barres', 'salle'], 'binge' => ['anneau', 'ambre'], 'terminee' => ['plein', 'salle'], 'genre' => ['mot', 'rouge'],
        'pays' => ['remplissage', 'salle'], 'annee' => ['eventail', 'ambre'], 'acteur' => ['portrait', 'salle'], 'note' => ['affiche', 'rouge'],
        'eq-harry-potter' => ['livres', 'salle'], 'eq-huelgoat' => ['trajet', 'ambre'], 'ami' => ['duo', 'rouge'],
        'cimetiere' => ['tombes', 'salle'], 'pile' => ['pile', 'ambre'],
    ];

    /** Compositions posées sur une image sombre : leur couleur reste celle de la salle. */
    private const SUR_IMAGE = ['plein', 'portrait'];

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

    /**
     * Qui voit le récap d'un membre (décision du 2026-12-09 : le récap est personnel), indépendant de la visibilité du
     * profil ; valeur enregistrée => libellé et phrase des Réglages. Même liste que la contrainte de migrations/570.
     */
    public const VISIBILITES = [
        'moi' => ['Moi seul', 'Ton récap reste pour toi. C\'est le réglage de départ.'],
        'amis' => ['Mes amis', 'Tes amis voient ton récap et son talon sur ton profil.'],
        'membres' => ['Tous les membres', 'Tout membre connecté de Kinzo peut ouvrir ton récap. Il reste invisible des moteurs de recherche.'],
    ];
    public const VISIBILITE_DEFAUT = 'moi';
    /** Libellés courts du raccourci « Qui le voit » du talon (étroit : 320 px, texte à 200 %). */
    public const VISIBILITES_COURTES = ['moi' => 'Moi seul', 'amis' => 'Mes amis', 'membres' => 'Les membres'];

    /** Réglage « Qui voit mon récap » du membre (valeur inconnue ou absente : moi seul). */
    public static function visibilite(int $membre): string
    {
        $v = Db::run('SELECT recap_visibilite FROM membres WHERE id = ?', [$membre])->fetchColumn();
        return is_string($v) && isset(self::VISIBILITES[$v]) ? $v : self::VISIBILITE_DEFAUT;
    }

    /** $lecteur peut ouvrir le récap de $proprietaire : lui-même toujours ; un autre selon son réglage, jamais après un blocage. */
    public static function peutVoir(int $lecteur, int $proprietaire): bool
    {
        if ($lecteur === $proprietaire) {
            return true;
        }
        if (Amis::bloque($lecteur, $proprietaire)) {
            return false;
        }
        return match (self::visibilite($proprietaire)) {
            'membres' => true,
            'amis' => Amis::sontAmis($lecteur, $proprietaire),
            default => false,
        };
    }

    /** Enregistre le réglage ; valeur hors liste refusée (false). */
    public static function choisirVisibilite(int $membre, mixed $valeur): bool
    {
        if (!is_string($valeur) || !isset(self::VISIBILITES[$valeur])) {
            return false;
        }
        Db::run('UPDATE membres SET recap_visibilite = ? WHERE id = ?', [$valeur, $membre]);
        return true;
    }

    /**
     * Année dont le récap est mis en avant (talon du profil, lien de l'accueil, carte de Mes stats) : celle en cours à
     * partir de son ouverture (1er décembre), puis encore jusqu'au 15 janvier suivant (config recap.mise_en_avant_fin) ;
     * null le reste de l'année. Hors de cette fenêtre, les récaps restent ouverts depuis Mes stats.
     */
    public static function enAvant(?int $maintenant = null): ?int
    {
        $t = $maintenant ?? time();
        $annee = (int) date('Y', $t);
        if (self::etat($annee, $t) === 'ouvert') {
            return $annee;
        }
        [$mois, $jour] = (array) config('recap.mise_en_avant_fin', [1, 15]);
        return date('m-d', $t) <= sprintf('%02d-%02d', (int) $mois, (int) $jour) ? $annee - 1 : null;
    }

    /** Date d'ouverture lisible : « 1er décembre 2026 ». */
    public static function ouverture(int $annee): string
    {
        [$mois, $jour] = (array) config('recap.ouverture', [12, 1]);
        return Stats::dateLongue(sprintf('%04d-%02d-%02d', $annee, (int) $mois, (int) $jour));
    }

    /** Années aux visionnages datés du membre, de la plus récente à la plus ancienne, ouvertes seulement. @return list<int> */
    public static function annees(int $membre, ?int $maintenant = null): array
    {
        $annees = [];
        foreach (Db::run('SELECT DISTINCT substr(vu_le, 1, 4) AS a FROM visionnages WHERE membre_id = ?' . Durees::dates('') . ' ORDER BY a DESC', [$membre])->fetchAll() as $l) {
            $a = (int) $l['a'];
            if ($a >= 1900 && self::etat($a, $maintenant) === 'ouvert') {
                $annees[] = $a;
            }
        }
        return $annees;
    }

    /**
     * Raccourci de l'accueil connecté du 1er décembre au 15 janvier (enAvant ; une ligne dans templates/suivi/accueil.php) : lien vers le récap de
     * l'année quand il est ouvert et a des données, sinon rien. $chevron : icône déjà rendue.
     */
    public static function raccourci(string $chevron): string
    {
        $m = MembreAuth::current();
        $annee = self::enAvant();
        if ($m === null || $annee === null || !in_array($annee, self::annees((int) $m['id']), true)) {
            return '';
        }
        return '<p><a class="lien-fleche" href="/stats/recap/' . $annee . '/">Ton récap ' . $annee . ' est prêt' . $chevron . '</a></p>';
    }

    /**
     * Écrans de l'année. $moi : le lecteur regarde son propre récap (ami le plus compatible) ; $notes : le lecteur peut
     * lire les notes du membre (App\Avis\Avis::peutLire) ; $pseudo : pseudo du membre.
     * Chaque écran : id, compo, ton, sur, phrase, et selon les données grand (chiffre ou nom), unite, long (nom en toutes
     * lettres), affiche (le titre de l'écran), affiches (titres montrés), classement (épisodes par série), barres
     * (mois), journee (part de la journée), cases (jours), part (pays), ratio (équivalence), photo, avatar et moi
     * (duo), tombes (cimetière), fond (ouverture), decor (titre dont l'image de fond habille l'écran, voir plus bas).
     * Une affiche ne revient jamais d'un écran à l'autre : le titre le plus regardé est réservé à l'ouverture (son image
     * de fond) et à l'écran de fin (son affiche) ; les écrans à un titre (série terminée, mieux noté) passent ensuite ;
     * les rangées prennent les titres suivants qui ont une affiche. Un écran à un titre dont l'image est déjà prise passe
     * en composition « geant » (son chiffre en grand).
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
        $parMoisTitre = [];
        $parTitre = ['film' => [], 'serie' => []];
        $episodesParSerie = [];
        $genres = [];
        $parGenre = [];
        foreach ($vis as $v) {
            $minutes += $v['duree'];
            $mois = (int) substr($v['vu_le'], 5, 2);
            $parMois[$mois] = ($parMois[$mois] ?? 0) + $v['duree'];
            $cle = $v['media'] . ':' . $v['tmdb_id'];
            $parMoisTitre[$mois][$cle] = ($parMoisTitre[$mois][$cle] ?? 0) + $v['duree'];
            $parTitre[$v['media']][$cle] = ($parTitre[$v['media']][$cle] ?? 0) + $v['duree'];
            if ($v['media'] !== 'film') {
                $episodes++;
                $episodesParSerie[$cle] = ($episodesParSerie[$cle] ?? 0) + 1;
            }
            foreach (array_unique($v['genres']) as $g) {
                $genres[$g] = ($genres[$g] ?? 0) + $v['duree'];
                $parGenre[$g][$cle] = ($parGenre[$g][$cle] ?? 0) + $v['duree'];
            }
        }
        $tous = $parTitre['film'] + $parTitre['serie'];
        arsort($tous);
        arsort($parTitre['film']);
        arsort($parTitre['serie']);
        arsort($episodesParSerie);
        $tete = self::titre((string) array_key_first($tous));
        $ton = $moi ? 'ton' : 'son';
        // Images déjà montrées (identifiants des fiches) : le titre le plus regardé d'abord.
        $pris = [];
        if (($tete['oeuvre_id'] ?? null) !== null) {
            $pris[$tete['oeuvre_id']] = true;
        }
        $libre = static function (?array $o) use (&$pris): bool {
            return $o !== null && $o['oeuvre_id'] !== null && $o['affiche'] !== null && !isset($pris[$o['oeuvre_id']]);
        };
        $prendre = static function (?array $o) use (&$pris): void {
            if ($o !== null && $o['oeuvre_id'] !== null) {
                $pris[$o['oeuvre_id']] = true;
            }
        };
        // Écrans à un titre, réservés avant les rangées.
        $terminee = Absurdes::plusLongueTerminee($membre, $depuis, $avant);
        $termineeImage = $terminee !== null && $libre($terminee);
        if ($termineeImage) {
            $prendre($terminee);
        }
        $note = $notes ? self::mieuxNote($membre, $depuis, $avant) : null;
        $noteImage = $note !== null && $libre($note);
        if ($noteImage) {
            $prendre($note);
        }
        // Cimetière (année en cours) : ses tombes portent l'affiche de leur série, réservée avant les rangées.
        $cim = $annee === (int) date('Y', $t) ? Absurdes::cimetiere($membre) : null;
        $tombes = [];
        foreach (array_slice($cim['titres'] ?? [], 0, 3) as $l) {
            $o = self::titre($l['cle']);
            $image = $libre($o);
            if ($image) {
                $prendre($o);
            }
            $tombes[] = ['titre' => $l['titre'], 'heures' => self::heures((int) $l['minutes']), 'affiche' => $image ? $o : null];
        }
        /** Les $n premiers titres de $cles qui ont une affiche encore libre, aussitôt réservés. */
        $rangee = static function (array $cles, int $n) use (&$pris): array {
            $sortie = [];
            foreach ($cles as $cle) {
                if (count($sortie) >= $n) {
                    break;
                }
                $o = self::titre((string) $cle);
                if ($o !== null && $o['oeuvre_id'] !== null && $o['affiche'] !== null && !isset($pris[$o['oeuvre_id']])) {
                    $pris[$o['oeuvre_id']] = true;
                    $sortie[] = $o;
                }
            }
            return $sortie;
        };

        $ecrans = [];
        $ecrans[] = ['id' => 'ouverture', 'sur' => $moi ? 'Ton récap' : 'Le récap de ' . $pseudo, 'grand' => (string) $annee,
            'phrase' => $moi ? 'Ton année devant l\'écran, ' . $pseudo . '. Prends ton pop-corn.' : 'L\'année de ' . $pseudo . ' devant l\'écran.', 'fond' => $tete];
        $jours = $minutes / 1440;
        $ecrans[] = ['id' => 'heures', 'sur' => 'Le compteur', 'grand' => self::heures($minutes),
            'cases' => $jours >= 0.5 && $jours <= 60 ? self::cases($jours) : [], 'decorCles' => array_keys($tous),
            'phrase' => 'devant l\'écran en ' . $annee . ', soit ' . self::jours($minutes) . ($minutes >= 1440 ? ' sans dormir.' : '.')];
        $nFilms = count($parTitre['film']);
        $nSeries = count($parTitre['serie']);
        if ($nFilms > 0) {
            $ecrans[] = ['id' => 'films', 'sur' => 'Les films', 'grand' => (string) $nFilms, 'affiches' => $rangee(array_keys($parTitre['film']), 6),
                'phrase' => $nFilms > 1 ? 'films vus cette année, les plus regardés en haut.' : 'film vu cette année. Un bon, on espère.'];
        }
        if ($episodes > 0) {
            $classement = [];
            $max = max($episodesParSerie);
            foreach ($episodesParSerie as $cle => $n) {
                if (count($classement) >= 4) {
                    break;
                }
                if (($o = self::titre((string) $cle)) !== null) {
                    $classement[] = ['titre' => $o['titre'], 'episodes' => $n, 'part' => (int) round(100 * $n / $max)];
                }
            }
            $ecrans[] = ['id' => 'episodes', 'sur' => 'Les épisodes', 'grand' => (string) $episodes, 'classement' => $classement, 'decorCles' => array_keys($episodesParSerie),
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
                'valeur' => self::heures($max), 'decorCles' => self::parTemps($parMoisTitre[$fort] ?? []), 'phrase' => self::heures($max) . ' en un mois. ' . ucfirst($ton) . ' record de l\'année.'];
        }
        if (($b = Absurdes::binge($vis)) !== null) {
            $quoi = array_filter([$b['episodes'] > 0 ? $b['episodes'] . ' ' . ($b['episodes'] > 1 ? 'épisodes' : 'épisode') : null, $b['films'] > 0 ? $b['films'] . ' ' . ($b['films'] > 1 ? 'films' : 'film') : null]);
            $ecrans[] = ['id' => 'binge', 'sur' => 'Le plus gros binge', 'grand' => Stats::heures($b['minutes']), 'journee' => (int) round(100 * $b['minutes'] / 1440), 'decorCles' => [$b['cle']],
                'phrase' => 'le ' . self::jour($b['jour']) . "\u{00A0}: " . implode(' et ', $quoi) . ' cochés dans la journée.'];
        }
        if ($terminee !== null) {
            $ecrans[] = ['id' => 'terminee', 'sur' => 'La plus longue terminée', 'affiche' => $terminee, 'grand' => self::heures($terminee['minutes']),
                'compo' => $termineeImage ? 'plein' : 'geant',
                'phrase' => ($moi ? 'Tu as fini ' : $pseudo . ' a fini ') . $terminee['titre'] . "\u{00A0}: " . $terminee['episodes'] . ' ' . ($terminee['episodes'] > 1 ? 'épisodes' : 'épisode') . ' jusqu\'au bout.'];
        }
        if ($genres !== []) {
            arsort($genres);
            $g = (string) array_key_first($genres);
            arsort($parGenre[$g]);
            $ecrans[] = ['id' => 'genre', 'sur' => 'Le genre n°' . "\u{00A0}" . '1', 'grand' => $g, 'long' => true, 'affiches' => $rangee(array_keys($parGenre[$g]), 3), 'decorCles' => array_keys($parGenre[$g]),
                'phrase' => 'présent dans ' . (int) round(100 * $genres[$g] / $minutes) . "\u{00A0}" . '% de ' . $ton . ' temps.'];
        }
        if (($p = Absurdes::pays($vis)) !== null) {
            $ecrans[] = ['id' => 'pays', 'sur' => 'Le pays le plus vu', 'grand' => $p['nom'], 'long' => true, 'part' => (int) $p['part'], 'decorCles' => $p['cles'],
                'phrase' => 'de ' . $ton . ' temps vient de là, d\'après les pays de production des titres.'];
        }
        if (($a = Absurdes::annee($vis)) !== null) {
            $ecrans[] = ['id' => 'annee', 'sur' => 'L\'année de sortie', 'grand' => (string) $a['annee'], 'affiches' => $rangee($a['cles'], 3), 'decorCles' => $a['cles'],
                'phrase' => "la plus regardée\u{00A0}: " . $a['titres'] . "\u{00A0}" . 'titres sortis cette année-là.'];
        }
        if (($c = Absurdes::acteur($vis)) !== null) {
            $photo = self::photo($c['p']);
            $ecrans[] = ['id' => 'acteur', 'sur' => 'La tête la plus croisée', 'grand' => $c['nom'], 'long' => true, 'photo' => $photo, 'compo' => $photo !== null ? 'portrait' : 'mot', 'decorCles' => $c['cles'],
                'phrase' => 'en tête d\'affiche de ' . $c['titres'] . ' de ' . ($moi ? 'tes' : 'ses') . ' titres de l\'année.'];
        }
        if ($note !== null) {
            $ecrans[] = ['id' => 'note', 'sur' => 'Le mieux noté', 'affiche' => $note, 'compo' => $noteImage ? 'affiche' : 'geant', 'decorCles' => [$note['media'] . ':' . $note['tmdb_id']], 'decorMeme' => true,
                'grand' => str_replace('.', ',', (string) ($note['note'] / 2)), 'unite' => 'sur 5',
                'phrase' => $note['titre'] . ', ' . ($moi ? 'ta' : 'sa') . ' meilleure note de l\'année.'];
        }
        $refs = (array) config('recap.equivalences', []);
        foreach (Absurdes::equivalences($minutes) as $e) {
            $id = 'eq-' . str_replace('_', '-', $e['cle']);
            $ecrans[] = ['id' => $id, 'sur' => $e['sur'], 'grand' => $e['grand'], 'phrase' => $e['phrase'],
                'ratio' => $minutes / max(1, (int) ($refs[$e['cle']]['minutes'] ?? 1)), 'compo' => self::MISE[$id][0] ?? 'geant'];
        }
        if ($moi && ($ami = self::amiCompatible($membre, $depuis, $avant)) !== null) {
            $mien = Db::run('SELECT avatar FROM membres WHERE id = ?', [$membre])->fetchColumn();
            $ecrans[] = ['id' => 'ami', 'sur' => 'Ton âme sœur de l\'année', 'grand' => $ami['pourcent'] . "\u{00A0}%", 'avatar' => $ami,
                'moi' => Profil::avatar($mien === false ? null : $mien, $membre), 'decorCles' => array_values(array_intersect(array_map('strval', array_keys($tous)), $ami['cles'])),
                'phrase' => 'de compatibilité avec ' . $ami['pseudo'] . "\u{00A0}: " . $ami['nombre'] . ' ' . ($ami['nombre'] > 1 ? 'titres vus' : 'titre vu') . ' tous les deux cette année.'];
        }
        if ($annee === (int) date('Y', $t)) {
            if ($cim !== null && $cim['minutes'] > 0) {
                $ecrans[] = ['id' => 'cimetiere', 'sur' => 'Le cimetière', 'grand' => self::heures($cim['minutes']), 'tombes' => $tombes, 'decorCles' => array_column($cim['titres'], 'cle'), 'decorMeme' => true,
                    'phrase' => 'pour finir ' . self::cimetierePhrase($cim, $moi) . '. Repose en paix.'];
            }
            $pile = Absurdes::pile($membre);
            if ($pile !== null && $pile['minutes'] > 0) {
                $aVoir = array_map(static fn (array $l): string => $l['media'] . ':' . (int) $l['tmdb_id'],
                    Db::run("SELECT media, tmdb_id FROM suivis WHERE membre_id = ? AND statut = 'a_voir' ORDER BY COALESCE(ajoute_le, maj_le) DESC, id DESC LIMIT 40", [$membre])->fetchAll());
                $ecrans[] = ['id' => 'pile', 'sur' => 'La pile de la honte', 'grand' => self::heures($pile['minutes']), 'affiches' => $rangee($aVoir, 4), 'decorCles' => $aVoir,
                    'phrase' => ($pile['inconnus'] > 0 ? 'au moins, ' : '') . 'pour vider ' . ($moi ? 'ta' : 'sa') . ' liste À voir (' . self::titresTexte($pile['titres']) . '). Bon courage.'];
            }
        }
        // Décor de chaque écran : l'image de fond (sans texte incrusté) d'un de ses titres, jamais la même d'un écran à
        // l'autre ; jamais celle d'un titre dont l'affiche est déjà sur l'écran, sauf pour un écran à un titre (decorMeme :
        // le mieux noté, les tombes du cimetière, qui posent leur affiche sur leur propre image).
        $prisFond = [];
        foreach ([$tete, $termineeImage ? $terminee : null] as $o) {
            if (($o['oeuvre_id'] ?? null) !== null) {
                $prisFond[$o['oeuvre_id']] = true;
            }
        }
        foreach ($ecrans as &$e) {
            $e['compo'] ??= self::MISE[$e['id']][0] ?? 'geant';
            $e['duree'] = self::duree($e);
            $ici = [];
            if (empty($e['decorMeme'])) {
                foreach ([...($e['affiches'] ?? []), ...array_column($e['tombes'] ?? [], 'affiche')] as $o) {
                    if (($o['oeuvre_id'] ?? null) !== null) {
                        $ici[$o['oeuvre_id']] = true;
                    }
                }
            }
            foreach (array_slice((array) ($e['decorCles'] ?? []), 0, 30) as $cle) {
                $o = self::titre((string) $cle);
                if ($o !== null && $o['oeuvre_id'] !== null && $o['fond'] !== null && !isset($prisFond[$o['oeuvre_id']]) && !isset($ici[$o['oeuvre_id']])) {
                    $prisFond[$o['oeuvre_id']] = true;
                    $e['decor'] = $o;
                    break;
                }
            }
            unset($e['decorCles'], $e['decorMeme']);
        }
        unset($e);
        $ecrans = self::tons($ecrans);
        $fin = ['annee' => $annee, 'pseudo' => $pseudo, 'heures' => self::heures($minutes), 'jours' => self::jours($minutes), 'films' => $nFilms, 'episodes' => $episodes,
            'genre' => $genres !== [] ? (string) array_key_first($genres) : null, 'tete' => $tete,
            'podium' => array_column(self::titres(array_keys($tous), 3), 'titre')];
        return ['ecrans' => $ecrans, 'fin' => $fin, 'minutes' => $minutes];
    }

    /** Compositions qui se regardent avant de se lire (affiches, photo) : une seconde de plus à l'écran. */
    private const A_REGARDER = ['plein', 'grille', 'eventail', 'portrait', 'affiche', 'pile', 'mot'];

    /**
     * Durée d'un écran en lecture automatique (recap.js), en millisecondes : le temps de lire son texte (60 ms par
     * caractère, environ 200 mots par minute), une seconde de plus pour un écran d'affiches et 900 ms par ligne d'un
     * classement ou par tombe, entre 5 et 12 secondes, arrondi au dixième de seconde. @param array<string, mixed> $e
     */
    public static function duree(array $e): int
    {
        $texte = mb_strlen(implode(' ', [(string) ($e['sur'] ?? ''), (string) ($e['grand'] ?? ''), (string) ($e['unite'] ?? ''), (string) ($e['phrase'] ?? '')]));
        $lignes = count((array) ($e['classement'] ?? [])) + count((array) ($e['tombes'] ?? []));
        $ms = 2500 + 60 * $texte + 900 * $lignes + (in_array($e['compo'] ?? '', self::A_REGARDER, true) ? 1000 : 0);
        return max(5000, min(12000, (int) round($ms / 100) * 100));
    }

    /**
     * Couleur de chaque écran : la préférée (MISE), sauf si elle répète celle du voisin d'avant ; une composition posée
     * sur une image reste dans la salle, c'est alors l'écran d'avant qui change. @param list<array<string, mixed>> $ecrans
     * @return list<array<string, mixed>>
     */
    public static function tons(array $ecrans): array
    {
        $tons = ['salle', 'ambre', 'rouge'];
        foreach ($ecrans as &$e) {
            $e['ton'] = in_array($e['compo'], self::SUR_IMAGE, true) ? 'salle' : (self::MISE[$e['id']][1] ?? 'salle');
        }
        unset($e);
        $n = count($ecrans);
        for ($i = 1; $i < $n; $i++) {
            if ($ecrans[$i]['ton'] !== $ecrans[$i - 1]['ton']) {
                continue;
            }
            $k = in_array($ecrans[$i]['compo'], self::SUR_IMAGE, true) && !in_array($ecrans[$i - 1]['compo'], self::SUR_IMAGE, true) && $i - 1 > 0 ? $i - 1 : $i;
            $voisins = [$ecrans[$k - 1]['ton'] ?? null, $ecrans[$k + 1]['ton'] ?? null];
            foreach ($tons as $c) {
                if (!in_array($c, $voisins, true)) {
                    $ecrans[$k]['ton'] = $c;
                    break;
                }
            }
        }
        return $ecrans;
    }

    /** Clés « media:tmdb_id » d'un relevé de temps, la plus regardée d'abord. @param array<string, int> $temps @return list<string> */
    private static function parTemps(array $temps): array
    {
        arsort($temps);
        return array_map('strval', array_keys($temps));
    }

    /** Une case par jour, remplie à sa part (4,5 jours : quatre pleines et une à moitié). @return list<float> */
    private static function cases(float $jours): array
    {
        $cases = [];
        for ($reste = $jours; $reste > 0.04; $reste -= 1) {
            $cases[] = round(min(1.0, $reste), 2);
        }
        return $cases;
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
            . ' WHERE s.membre_id = ? AND s.note IS NOT NULL AND v.vu_le >= ? AND v.vu_le < ?' . Durees::dates() . ' GROUP BY s.media, s.tmdb_id, s.note ORDER BY s.note DESC, dernier DESC LIMIT 1', [$membre, $depuis, $avant])->fetch();
        if (!is_array($l)) {
            return null;
        }
        $t = self::titre($l['media'] . ':' . (int) $l['tmdb_id']);
        return $t !== null ? $t + ['note' => (int) $l['note']] : null;
    }

    /**
     * Ami au plus fort pourcentage sur les titres vus dans la période par chacun (règle de Amis::chiffres), profil
     * visible seulement, au moins un titre en commun ; cles : les titres vus par les deux.
     * @return ?array{id: int, pseudo: string, avatar: string, pourcent: int, nombre: int, cles: list<string>}
     */
    private static function amiCompatible(int $membre, string $depuis, string $avant): ?array
    {
        $vus = static function (int $id) use ($depuis, $avant): array {
            $t = [];
            foreach (Db::run('SELECT DISTINCT media, tmdb_id FROM visionnages WHERE membre_id = ? AND vu_le >= ? AND vu_le < ?' . Durees::dates(''), [$id, $depuis, $avant]) as $l) {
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
                $mieux = ['id' => (int) $a['id'], 'pseudo' => (string) $a['pseudo'], 'avatar' => (string) $a['avatar'], 'pourcent' => $c['pourcent'], 'nombre' => $c['nombre'],
                    'cles' => array_map('strval', array_keys(array_intersect_key($miens, $vus((int) $a['id']))))];
            }
        }
        return $mieux;
    }
}
