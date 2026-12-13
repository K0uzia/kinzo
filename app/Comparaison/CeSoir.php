<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Comparaison;

use App\Core\Db;
use App\Oeuvres\Catalogue;
use App\Social\Amis;
use App\Social\Profils;
use App\Social\VuAvec;
use App\Suivi\Suivi;

/**
 * « Ce soir » (F22, parcours P8) : les amis présents et le temps disponible, puis les titres des listes À voir qui
 * tiennent dans ce temps.
 * Listes lues : la sienne et celles des amis cochés dont le profil lui est visible (un profil privé ne livre rien).
 * Un titre est proposé s'il est dans deux listes au moins (dans la sienne seule quand personne n'est coché).
 * Tenir dans le temps : un film par sa durée (sinon 100 min) ; une série ou un anime par la durée d'un épisode
 * (Suivi::dureeEpisode, même règle que les stats), avec le nombre d'épisodes qui tiennent. « Toute la nuit » : sans
 * limite.
 * « On lance » n'écrit que dans la liste de celui qui clique : la série passe En cours (un film n'a pas d'état En cours,
 * il entre dans sa liste À voir), et les amis présents sont notés « vu avec ». Les listes des amis ne changent pas.
 */
final class CeSoir
{
    /** Temps disponible : valeur du formulaire => [minutes (null : sans limite), libellé]. */
    public const TEMPS = ['90' => [90, '1 h 30'], '120' => [120, '2 h'], '180' => [180, '3 h'], 'nuit' => [null, 'Toute la nuit']];
    public const TEMPS_DEFAUT = '120';
    /** Amis présents au plus (une soirée, pas un festival). */
    public const AMIS_MAX = 8;
    /** Propositions montrées au plus. */
    public const PROPOSITIONS = 12;

    /**
     * Temps suivant, plus long, à proposer quand rien ne tient ; null après « Toute la nuit » ou pour un temps inconnu.
     * Les clés numériques de TEMPS sont des entiers pour PHP, la valeur reçue est une chaîne : comparées en texte.
     */
    public static function plusLong(string $temps): ?string
    {
        $cles = array_map('strval', array_keys(self::TEMPS));
        $i = array_search($temps, $cles, true);
        return $i === false ? null : ($cles[$i + 1] ?? null);
    }

    /**
     * Amis qu'on peut cocher : profil visible du membre. caches : amis au profil privé, passés sous silence.
     * @return array{choix: list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}>, caches: int}
     */
    public static function amis(int $moi): array
    {
        $choix = [];
        $caches = 0;
        foreach (Amis::liste($moi) as $a) {
            if (Profils::peutVoir($moi, $a['id'], $a['visibilite'])) {
                $choix[] = $a;
            } else {
                $caches++;
            }
        }
        return ['choix' => $choix, 'caches' => $caches];
    }

    /**
     * Amis présents d'après les pseudos reçus : chacun doit être parmi les amis qu'on peut cocher, sinon null (même
     * réponse qu'il existe ou non).
     * @param list<string> $pseudos
     * @return ?list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}>
     */
    public static function presents(int $moi, array $pseudos): ?array
    {
        if (count($pseudos) > self::AMIS_MAX) {
            return null;
        }
        $parPseudo = array_column(self::amis($moi)['choix'], null, 'pseudo');
        $sortie = [];
        foreach (array_unique($pseudos) as $p) {
            if (!isset($parPseudo[$p])) {
                return null;
            }
            $sortie[] = $parPseudo[$p];
        }
        return $sortie;
    }

    /**
     * Propositions pour ce soir, des titres présents dans le plus de listes aux autres, puis par titre.
     * @param list<array{id: int, pseudo: string}> $presents amis déjà vérifiés (presents())
     * @param ?int $minutes temps disponible, null : sans limite
     * @return array{titres: list<array{id: int, media: string, type: string, tmdb_id: int, titre: string, affiche: ?string, fond: ?string, duree: int, episodes: ?int, listes: int, qui: list<string>}>, total: int, listes: int, vides: bool, communs: int}
     *   total : propositions avant la coupe ; listes : listes lues ; vides : aucune liste À voir n'a de titre ;
     *   communs : titres dans assez de listes, avant le temps (0 : un temps plus long n'y changerait rien)
     */
    public static function proposer(int $moi, array $presents, ?int $minutes): array
    {
        $membres = [$moi => 'toi'];
        foreach ($presents as $a) {
            $membres[$a['id']] = $a['pseudo'];
        }
        $seuil = count($membres) === 1 ? 1 : 2;
        $qui = [];
        foreach ($membres as $id => $nom) {
            foreach (Db::run('SELECT media, tmdb_id FROM suivis WHERE membre_id = ? AND statut = ?', [$id, 'a_voir']) as $l) {
                $qui[$l['media'] . ':' . (int) $l['tmdb_id']][] = $nom;
            }
        }
        $vides = $qui === [];
        $qui = array_filter($qui, static fn (array $noms): bool => count($noms) >= $seuil);
        $communs = count($qui);
        $titres = [];
        foreach ($qui as $cle => $noms) {
            [$media, $tmdb] = explode(':', $cle, 2);
            $o = Db::run('SELECT id, media, type, titre, affiche, fond, duree, langue, genres FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, (int) $tmdb])->fetch();
            if (!$o) {
                continue;
            }
            $duree = self::duree($media, $o);
            if ($minutes !== null && $duree > $minutes) {
                continue;
            }
            $titres[] = [
                'id' => (int) $o['id'],
                'media' => $media,
                'type' => (string) $o['type'],
                'filmAnime' => Catalogue::estFilmAnime($o),
                'tmdb_id' => (int) $tmdb,
                'titre' => (string) $o['titre'],
                'affiche' => is_string($o['affiche']) ? $o['affiche'] : null,
                'fond' => is_string($o['fond']) ? $o['fond'] : null,
                'duree' => $duree,
                'episodes' => $media === 'serie' && $minutes !== null ? intdiv($minutes, $duree) : null,
                'listes' => count($noms),
                'qui' => $noms,
            ];
        }
        usort($titres, static fn (array $x, array $y): int => [$y['listes'], mb_strtolower($x['titre'])] <=> [$x['listes'], mb_strtolower($y['titre'])]);
        return ['titres' => array_slice($titres, 0, self::PROPOSITIONS), 'total' => count($titres), 'listes' => count($membres), 'vides' => $vides, 'communs' => $communs];
    }

    /**
     * « On lance » : le titre entre dans la liste du membre (série En cours, film À voir s'il n'y était pas) et les amis
     * présents sont ajoutés à ses « vu avec » sur ce titre (ceux déjà notés restent). Le titre doit être dans sa liste
     * ou dans la liste À voir d'un ami présent.
     * @param list<array{id: int, pseudo: string}> $presents amis déjà vérifiés (presents())
     * @return array{etat: string, message: string, lien: string} etat : ok, introuvable
     */
    public static function lancer(int $moi, string $media, int $tmdb, array $presents, string $cle): array
    {
        $introuvable = ['etat' => 'introuvable', 'message' => 'Ce titre n\'est plus dans vos listes. Recharge la page.', 'lien' => '/ce-soir/'];
        $ligne = Suivi::ligne($moi, $media, $tmdb);
        if ($ligne === null && !self::dansUneListe($media, $tmdb, array_column($presents, 'id'))) {
            return $introuvable;
        }
        $oeuvre = $media === 'film' ? Catalogue::film($tmdb) : Catalogue::serie($tmdb);
        if ($oeuvre === null) {
            return $introuvable;
        }
        $statut = $ligne['statut'] ?? null;
        $nouveau = match (true) {
            $media === 'serie' && in_array($statut, [null, 'a_voir', 'pause', 'abandon'], true) => 'en_cours',
            $media === 'film' && $statut === null => 'a_voir',
            default => null,
        };
        if ($nouveau !== null) {
            $r = Suivi::changerStatut($moi, $media, $tmdb, $nouveau, $cle);
            if ($r['etat'] === 'introuvable') {
                return $introuvable;
            }
        }
        $noms = array_column($presents, 'pseudo');
        if ($noms !== []) {
            $deja = array_column(VuAvec::amisDuTitre($moi, $media, $tmdb), 'pseudo');
            VuAvec::enregistrer($moi, $media, $tmdb, array_values(array_unique([...$deja, ...$noms])));
        }
        sort($noms);
        $titre = (string) $oeuvre['titre'];
        $avec = $noms !== [] ? ', vu avec ' . VuAvec::noms($noms) : '';
        $message = match (true) {
            $media === 'serie' && ($nouveau === 'en_cours' || $statut === 'en_cours') => 'C\'est parti : ' . $titre . ' passe en cours' . $avec . '. Bon visionnage !',
            $media === 'film' && $statut !== 'vu' => 'C\'est parti pour ' . $titre . $avec . '. Coche « Vu » au générique de fin.',
            default => 'C\'est noté pour ' . $titre . $avec . '. Bon visionnage !',
        };
        return ['etat' => 'ok', 'message' => $message, 'lien' => Catalogue::lien((string) $oeuvre['type'], $tmdb)];
    }

    /** Durée qui doit tenir : film entier, sinon un épisode. @param array<string, mixed> $o ligne de oeuvres */
    private static function duree(string $media, array $o): int
    {
        if ($media === 'film') {
            return is_numeric($o['duree']) && (int) $o['duree'] > 0 ? (int) $o['duree'] : Suivi::DUREE_DEFAUT['film'];
        }
        return Suivi::dureeEpisode(['id' => (int) $o['id'], 'duree' => $o['duree'] !== null ? (int) $o['duree'] : null, 'type' => (string) $o['type']]);
    }

    /** @param list<int> $amis */
    private static function dansUneListe(string $media, int $tmdb, array $amis): bool
    {
        if ($amis === []) {
            return false;
        }
        return Db::run('SELECT 1 FROM suivis WHERE media = ? AND tmdb_id = ? AND statut = ? AND membre_id IN (' . implode(', ', array_fill(0, count($amis), '?')) . ') LIMIT 1',
            [$media, $tmdb, 'a_voir', ...$amis])->fetchColumn() !== false;
    }
}
