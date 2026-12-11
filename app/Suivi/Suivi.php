<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Core\Db;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Oeuvres\SourceIndisponible;

/**
 * Suivi d'un membre (F6 à F8, F27, F29, F34, F35) : statuts, coches, passages, annulation.
 * Toutes les requêtes portent le membre connecté : un membre ne lit ni n'écrit que ses lignes.
 *
 * Règles de calcul retenues (cahier des charges, section 8) :
 * - Passage d'une série : les épisodes des saisons 1 et suivantes, diffusés (date passée ou inconnue) ; les épisodes
 *   spéciaux (saison 0) se cochent et comptent dans le temps, pas dans la progression.
 * - Série finie quand tous les épisodes du passage sont cochés : statut Vu, fois = numéro du passage (« Vu 2× »).
 * - Un épisode déjà vu dans le passage, une saison ou une série déjà cochées, un film déjà vu : « Tu l'as revu ? »
 *   d'abord ; confirmé, chaque visionnage s'ajoute (jamais écrasé).
 * - Durée manquante : moyenne des épisodes connus de la série, sinon durée annoncée par TMDB, sinon 45 min
 *   (série), 24 min (anime), 100 min (film). Temps restant = somme des durées des épisodes non cochés du passage.
 *   La durée n'est jamais copiée dans l'historique : elle se lit dans le cache des fiches (Durees).
 * - Date de visionnage (F8) : aujourd'hui par défaut, ou un jour passé choisi par le membre (jamais dans le futur).
 * - Note (F8) : lue de soi et de ses amis seulement (F38), sur 5 avec demi-points, sur un titre de la liste ; rangée en demi-points (1 à 10).
 * - Annuler : le dernier geste sur un titre, dans les 10 minutes ; « Annuler » reste à côté du bouton utilisé jusqu'à
 *   l'action suivante ou au changement de page (décision du 2026-12-05, sans délai à l'écran) ; un geste plus récent
 *   sur le même titre ferme l'annulation du précédent.
 * - Retirer (retirer()) : à tout moment, un épisode, une saison ou toute la série du passage en cours, ou le dernier
 *   visionnage d'un film ; lui aussi s'annule.
 */
final class Suivi
{
    public const STATUTS = ['a_voir' => 'À voir', 'en_cours' => 'En cours', 'vu' => 'Vu', 'pause' => 'En pause', 'abandon' => 'Abandonné'];
    public const STATUTS_FILM = ['a_voir', 'vu', 'abandon'];
    public const PORTEES = ['film', 'episode', 'saison', 'serie'];
    /**
     * « Vu quand ? » d'une coche en lot (décision du 2026-12-09) : maintenant ; à la sortie (date de diffusion de chaque
     * épisode, date de sortie d'un film, jamais dans le futur ; sans date connue : sans date) ; sans date (date_inconnue).
     */
    public const QUAND = ['aujourdhui' => 'Aujourd\'hui', 'sortie' => 'À la sortie des épisodes', 'inconnu' => 'Je ne sais plus'];
    /** Délai d'annulation tenu par le serveur (F27) ; à l'écran, « Annuler » reste jusqu'à l'action suivante, sans délai. */
    public const ANNULATION_SECONDES = 600;
    public const DUREE_DEFAUT = ['film' => 100, 'serie' => 45, 'anime' => 24];
    /** Notes possibles en demi-points : 1 = 0,5 ; 10 = 5. */
    public const NOTE_MAX = 10;

    /** Clé d'idempotence d'un formulaire : 32 caractères hexadécimaux, nouvelle à chaque affichage. */
    public static function cle(): string
    {
        return bin2hex(random_bytes(16));
    }

    // ---------------------------------------------------------------- lecture

    /** @return ?array<string, mixed> */
    public static function ligne(int $membre, string $media, int $tmdb): ?array
    {
        $l = Db::run('SELECT statut, passage, fois, maj_le, note FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb])->fetch();
        return $l ? ['statut' => (string) $l['statut'], 'passage' => (int) $l['passage'], 'fois' => (int) $l['fois'], 'maj_le' => (string) $l['maj_le'], 'note' => $l['note'] !== null ? (int) $l['note'] : null] : null;
    }

    /** Note en demi-points écrite pour un humain : 7 => « 3,5 ». */
    public static function noteTexte(int $demiPoints): string
    {
        return str_replace('.', ',', (string) ($demiPoints / 2));
    }

    /**
     * Lignes de suivi de plusieurs œuvres (résultats de recherche), indexées « media:tmdb_id ».
     * @param list<array<string, mixed>> $oeuvres @return array<string, array<string, mixed>>
     */
    public static function lignes(int $membre, array $oeuvres): array
    {
        $sortie = [];
        foreach (['film', 'serie'] as $media) {
            $ids = array_values(array_unique(array_map(static fn (array $o): int => (int) $o['tmdb_id'], array_filter($oeuvres, static fn (array $o): bool => ($o['media'] ?? '') === $media))));
            if ($ids === []) {
                continue;
            }
            $lignes = Db::run('SELECT tmdb_id, statut, passage, fois FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')', [$membre, $media, ...$ids])->fetchAll();
            foreach ($lignes as $l) {
                $sortie[$media . ':' . (int) $l['tmdb_id']] = ['statut' => (string) $l['statut'], 'passage' => (int) $l['passage'], 'fois' => (int) $l['fois']];
            }
        }
        return $sortie;
    }

    /** État écrit en toutes lettres (F34) : « Vu 2× », « Vu », « En cours », « À voir »… ou vide. @param ?array<string, mixed> $ligne */
    public static function libelle(?array $ligne): string
    {
        if ($ligne === null) {
            return '';
        }
        if ($ligne['statut'] === 'vu' || ($ligne['fois'] > 0 && $ligne['statut'] !== 'en_cours')) {
            return $ligne['fois'] > 1 ? 'Vu ' . $ligne['fois'] . '×' : 'Vu';
        }
        return self::STATUTS[$ligne['statut']] ?? '';
    }

    /** « 1re », « 2e », « 3e ». */
    public static function ordinal(int $n): string
    {
        return $n . ($n === 1 ? 're' : 'e');
    }

    /** « reste 3 h 20 », « reste 45 min ». */
    public static function reste(int $minutes): string
    {
        return $minutes > 0 ? "reste\u{00A0}" . Format::duree($minutes) : '';
    }

    /** Code d'un épisode : S02 É05. */
    public static function code(int $saison, int $episode): string
    {
        return sprintf('S%02d É%02d', $saison, $episode);
    }

    /**
     * État d'un film pour le membre : statut, fois vu, dates des visionnages (plus récent d'abord).
     * @param array<string, mixed> $oeuvre @return array<string, mixed>
     */
    public static function etatFilm(int $membre, array $oeuvre): array
    {
        $tmdb = (int) $oeuvre['tmdb_id'];
        $ligne = self::ligne($membre, 'film', $tmdb);
        $dates = Db::run('SELECT vu_le, passage FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ? ORDER BY vu_le DESC, id DESC', [$membre, 'film', $tmdb])->fetchAll();
        return [
            'media' => 'film',
            'tmdb' => $tmdb,
            'ligne' => $ligne,
            'statut' => $ligne['statut'] ?? null,
            'fois' => count($dates),
            'libelle' => self::libelle($ligne),
            'dates' => array_map(static fn (array $d): string => (string) $d['vu_le'], $dates),
        ];
    }

    /**
     * État d'une série ou d'un anime pour le membre (F7, F26, F35).
     * $charger : lit chez TMDB la saison de l'épisode suivant si elle n'est pas en base (jamais dans une transaction).
     * @param array<string, mixed> $oeuvre fiche de Catalogue::serie() (avec saisons)
     * @return array<string, mixed>
     */
    public static function etatSerie(int $membre, array $oeuvre, bool $charger = true): array
    {
        $tmdb = (int) $oeuvre['tmdb_id'];
        $ligne = self::ligne($membre, 'serie', $tmdb);
        $passage = $ligne['passage'] ?? 1;
        $dejaVus = [];
        $vusPassage = [];
        $lignes = Db::run('SELECT saison, episode, passage, MAX(vu_le) AS le FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND saison IS NOT NULL GROUP BY saison, episode, passage', [$membre, 'serie', $tmdb])->fetchAll();
        foreach ($lignes as $l) {
            $k = (int) $l['saison'] . ':' . (int) $l['episode'];
            $dejaVus[$k] = true;
            if ((int) $l['passage'] === $passage) {
                $vusPassage[$k] = max($vusPassage[$k] ?? '', (string) $l['le']);
            }
        }
        $moyenne = self::dureeEpisode($oeuvre);
        $aujourdhui = date('Y-m-d');
        $total = 0;
        $vus = 0;
        $reste = 0;
        $suivant = null;
        $diffusesSaison = [];
        foreach (self::saisonsNumerotees($oeuvre) as $s) {
            $n = (int) $s['numero'];
            $vusSaison = count(array_filter(array_keys($vusPassage), static fn (string $k): bool => str_starts_with($k, $n . ':')));
            $nb = $s['nb_episodes'] !== null ? (int) $s['nb_episodes'] : null;
            $episodes = $s['episodes_le'] !== null ? self::episodesEnBase((int) $s['id']) : null;
            if ($episodes === null && $charger && $suivant === null && ($nb === null || $vusSaison < $nb)) {
                try {
                    $lue = Catalogue::saison($oeuvre, $n);
                    $episodes = $lue !== null ? $lue['episodes'] : null;
                } catch (SourceIndisponible $e) {
                    error_log('Suivi, saison TMDB : ' . $e->getMessage());
                }
            }
            if ($episodes !== null) {
                $diffusesSaison[$n] = 0;
                foreach ($episodes as $ep) {
                    if (is_string($ep['date_diffusion']) && $ep['date_diffusion'] > $aujourdhui) {
                        continue; // pas encore diffusé
                    }
                    $total++;
                    $diffusesSaison[$n]++;
                    $k = $n . ':' . (int) $ep['numero'];
                    if (isset($vusPassage[$k])) {
                        $vus++;
                        continue;
                    }
                    $reste += $ep['duree'] !== null ? (int) $ep['duree'] : $moyenne;
                    $suivant ??= [
                        'saison' => $n,
                        'episode' => (int) $ep['numero'],
                        'code' => self::code($n, (int) $ep['numero']),
                        // Titre toujours montré (décision du 2026-12-09) ; seuls le résumé et l'image restent cachés.
                        'titre' => is_string($ep['titre']) && $ep['titre'] !== '' ? $ep['titre'] : null,
                        'duree' => $ep['duree'] !== null ? (int) $ep['duree'] : $moyenne,
                    ];
                }
            } else {
                $nb ??= 0;
                $total += $nb;
                $v = min($vusSaison, $nb);
                $vus += $v;
                $reste += ($nb - $v) * $moyenne;
            }
        }
        return [
            'media' => 'serie',
            'tmdb' => $tmdb,
            'ligne' => $ligne,
            'statut' => $ligne['statut'] ?? null,
            'passage' => $passage,
            'fois' => $ligne['fois'] ?? 0,
            'libelle' => self::libelle($ligne),
            'total' => $total,
            'vus' => $vus,
            'reste' => $reste,
            'suivant' => $suivant,
            'complet' => $total > 0 && $vus >= $total,
            'dejaVus' => $dejaVus,
            'vusPassage' => $vusPassage,
            // Épisodes déjà diffusés par saison, pour les saisons dont les épisodes sont connus (pastilles des saisons).
            'diffusesSaison' => $diffusesSaison,
        ];
    }

    // ---------------------------------------------------------------- actions

    /**
     * Coche (F7, F8, F29). $d : media, tmdb, portee (film, episode, saison, serie), saison, episode, revu, cle,
     * le (facultatif : jour du visionnage AAAA-MM-JJ, déjà validé ; aujourd'hui par défaut), sans_date (facultatif : import
     * sans date dans l'export, visionnage marqué date_inconnue, hors des périodes), quand (facultatif, coche en lot : « Vu
     * quand ? », QUAND ; décision du 2026-12-09).
     * Résultat : etat = ok, deja (double envoi), confirmer (« Tu l'as revu ? »), introuvable, refuse.
     * @param array{media: string, tmdb: int, portee: string, saison: ?int, episode: ?int, revu: bool, cle: string, le?: ?string, sans_date?: bool, quand?: ?string} $d
     * @return array<string, mixed>
     */
    public static function cocher(int $membre, array $d, bool $simuler = false): array
    {
        $oeuvre = $d['media'] === 'film' ? Catalogue::film($d['tmdb']) : Catalogue::serie($d['tmdb']);
        if ($oeuvre === null || ($d['media'] === 'film') !== ($d['portee'] === 'film')) {
            return ['etat' => 'introuvable'];
        }
        // Épisodes visés, lus avant la transaction (la lecture chez TMDB n'a jamais lieu pendant une écriture).
        $cibles = [];
        if ($d['media'] === 'serie') {
            $numeros = match ($d['portee']) {
                'serie' => array_map(static fn (array $s): int => (int) $s['numero'], self::saisonsNumerotees($oeuvre)),
                default => [(int) $d['saison']],
            };
            foreach ($numeros as $n) {
                $saison = Catalogue::saison($oeuvre, $n);
                if ($saison === null) {
                    return ['etat' => 'introuvable'];
                }
                foreach ($saison['episodes'] as $ep) {
                    if ($d['portee'] === 'episode' && (int) $ep['numero'] !== $d['episode']) {
                        continue;
                    }
                    if ($d['portee'] !== 'episode' && is_string($ep['date_diffusion']) && $ep['date_diffusion'] > date('Y-m-d')) {
                        continue;
                    }
                    $cibles[] = ['saison' => $n, 'episode' => (int) $ep['numero'], 'date' => $ep['date_diffusion']];
                }
            }
            if ($cibles === []) {
                return ['etat' => 'introuvable'];
            }
            // Saisons relues après leur lecture : sinon l'état calculé après la coche compte, pour une saison jamais ouverte,
            // le nombre d'épisodes annoncé par TMDB (épisodes à venir compris) ; « Tout vu » laissait alors la série En cours.
            $oeuvre['saisons'] = Db::run('SELECT * FROM saisons WHERE oeuvre_id = ? ORDER BY numero', [$oeuvre['id']])->fetchAll();
        }
        $titre = (string) $oeuvre['titre'];
        try {
            return self::ecrire($membre, $d['cle'], $d['media'], $d['tmdb'], $simuler, static function (?array $ligne, int $action) use ($membre, $d, $oeuvre, $cibles, $titre): array {
                if ($d['media'] === 'film') {
                    $fois = (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, 'film', $d['tmdb']])->fetchColumn();
                    if ($fois > 0 && !$d['revu']) {
                        throw new Confirmer('Tu l\'as revu ?', 'Oui, je l\'ai revu (' . self::ordinal($fois + 1) . ' fois)', $titre . ' est déjà dans tes films vus.', $fois > 1 ? 'Retirer le dernier visionnage' : 'Pas vu, le retirer');
                    }
                    [$le, $sansDate] = self::jour($d, $oeuvre['date_sortie'] ?? null);
                    self::visionnage($membre, 'film', $d['tmdb'], null, null, $fois + 1, $le, $action, $sansDate);
                    self::poser($membre, 'film', $d['tmdb'], 'vu', 1, $fois + 1);
                    return ['message' => $fois > 0 ? $titre . ' : vu ' . ($fois + 1) . ' fois.' : $titre . ' : vu.', 'recharger' => false];
                }
                $passage = $ligne['passage'] ?? 1;
                $fois = $ligne['fois'] ?? 0;
                $vus = self::vusPassage($membre, $d['tmdb'], $passage);
                $nouvelles = array_values(array_filter($cibles, static fn (array $c): bool => !isset($vus[$c['saison'] . ':' . $c['episode']])));
                if ($nouvelles === []) {
                    if (!$d['revu']) {
                        throw match ($d['portee']) {
                            'episode' => new Confirmer('Tu l\'as revu ?', 'Oui, je l\'ai revu', self::code((int) $d['saison'], (int) $d['episode']) . ' de ' . $titre . ' est déjà coché.', 'Pas vu, le décocher'),
                            'saison' => new Confirmer('Tu as revu toute la saison ' . $d['saison'] . ' ?', 'Oui, je l\'ai revue', 'Tous les épisodes de cette saison sont déjà cochés.'),
                            default => new Confirmer('Tu as revu toute la série ?', 'Oui, je l\'ai revue (' . self::ordinal($passage + 1) . ' fois)', $titre . ' est déjà vue en entier.'),
                        };
                    }
                    // Revisionnage confirmé : une série entière ouvre un nouveau passage, un épisode ou une saison s'ajoutent au passage en cours.
                    if ($d['portee'] === 'serie') {
                        $passage++;
                    }
                    $nouvelles = $cibles;
                }
                foreach ($nouvelles as $c) {
                    [$le, $sansDate] = self::jour($d, $c['date'] ?? null);
                    self::visionnage($membre, 'serie', $d['tmdb'], $c['saison'], $c['episode'], $passage, $le, $action, $sansDate);
                }
                self::poser($membre, 'serie', $d['tmdb'], 'en_cours', $passage, $fois);
                $etat = self::etatSerie($membre, $oeuvre, false);
                if ($etat['complet']) {
                    self::poser($membre, 'serie', $d['tmdb'], 'vu', $passage, max($fois, $passage));
                }
                $message = match ($d['portee']) {
                    'episode' => self::code((int) $d['saison'], (int) $d['episode']) . ' coché.',
                    'saison' => 'Saison ' . $d['saison'] . ' cochée (' . count($nouvelles) . (count($nouvelles) > 1 ? ' épisodes).' : ' épisode).'),
                    default => $titre . ' cochée en entier.',
                };
                if ($etat['complet']) {
                    // Série cochée d'un coup (« Tout vu ») : une seule phrase, sans redire le titre.
                    $fin = $titre . ' : vue en entier' . ($passage > 1 ? ' (' . $passage . ' fois).' : '.');
                    $message = $d['portee'] === 'serie' ? $fin : $message . ' ' . $fin;
                }
                // Épisode ou saison : la phrase affichée ne redit pas la série (elle est à côté) ; lue seule par un lecteur
                // d'écran, elle la nomme (contexte, texte masqué).
                $contexte = in_array($d['portee'], ['episode', 'saison'], true) && !$etat['complet'] ? $titre : null;
                return ['message' => $message, 'contexte' => $contexte, 'recharger' => $d['portee'] !== 'episode' || $etat['complet']];
            });
        } catch (Confirmer $c) {
            return ['etat' => 'confirmer', 'question' => $c->getMessage(), 'bouton' => $c->bouton, 'texte' => $c->texte, 'retirer' => $c->retirer, 'oeuvre' => $oeuvre];
        }
    }

    /**
     * Retirer un visionnage (retour de l'humain du 2026-12-09 : un « Vu » doit pouvoir s'enlever à tout moment, pas
     * seulement pendant « Annuler »). $d : media, tmdb, portee (film, episode, saison, serie), saison, episode, cle.
     * Film : le dernier visionnage (le plus récent ; un film revu se retire un visionnage à la fois, le journal « Mes
     * visionnages » dit lequel part) ; plus aucun : de retour dans « À voir ». Série : les visionnages du passage en cours
     * de l'épisode, de la saison ou de toute la série (les passages finis restent comptés) ; un passage revu décoché en
     * entier (« Tout décocher la série ») : retour au passage d'avant, vu en entier. Statut et « Vu N× » recalculés ;
     * les heures, Ma liste, les stats et les défis se lisent dans les visionnages. Visionnages retirés gardés dans
     * l'action : « Annuler » les remet.
     * Résultat : etat = ok, deja (double envoi), refuse (rien à retirer, titre hors de la liste), introuvable.
     * @param array{media: string, tmdb: int, portee: string, saison: ?int, episode: ?int, cle: string} $d
     * @return array<string, mixed>
     */
    public static function retirer(int $membre, array $d): array
    {
        $oeuvre = $d['media'] === 'film' ? Catalogue::film($d['tmdb']) : Catalogue::serie($d['tmdb']);
        if ($oeuvre === null || ($d['media'] === 'film') !== ($d['portee'] === 'film')) {
            return ['etat' => 'introuvable'];
        }
        $titre = (string) $oeuvre['titre'];
        return self::ecrire($membre, $d['cle'], $d['media'], $d['tmdb'], false, static function (?array $ligne, int $action) use ($membre, $d, $oeuvre, $titre): array {
            if ($ligne === null) {
                throw new Annulation('Ce titre n\'est pas dans ta liste.');
            }
            $colonnes = 'id, media, tmdb_id, saison, episode, passage, vu_le' . (Durees::marquesSansDate() ? ', date_inconnue' : '');
            if ($d['media'] === 'film') {
                $retires = Db::run('SELECT ' . $colonnes . ' FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ? ORDER BY vu_le DESC, id DESC LIMIT 1', [$membre, 'film', $d['tmdb']])->fetchAll();
            } else {
                $passage = (int) $ligne['passage'];
                [$filtre, $valeurs] = match ($d['portee']) {
                    'episode' => [' AND saison = ? AND episode = ?', [(int) $d['saison'], (int) $d['episode']]],
                    'saison' => [' AND saison = ?', [(int) $d['saison']]],
                    default => [' AND saison IS NOT NULL', []],
                };
                $retires = Db::run('SELECT ' . $colonnes . ' FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND passage = ?' . $filtre, [$membre, 'serie', $d['tmdb'], $passage, ...$valeurs])->fetchAll();
            }
            if ($retires === []) {
                throw new Annulation($d['media'] === 'film' ? 'Aucun visionnage à retirer : ' . $titre . ' n\'est pas coché.' : 'Rien à décocher : ce n\'est pas coché.');
            }
            // État d'avant et visionnages retirés gardés dans l'action : « Annuler » remet les deux (defaire).
            Db::run('UPDATE suivi_actions SET avant = ? WHERE id = ?', [json_encode($ligne + ['retires' => $retires], JSON_THROW_ON_ERROR), $action]);
            Db::run('DELETE FROM visionnages WHERE membre_id = ? AND id IN (' . implode(', ', array_fill(0, count($retires), '?')) . ')', [$membre, ...array_map(static fn (array $v): int => (int) $v['id'], $retires)]);
            if ($d['media'] === 'film') {
                $reste = (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, 'film', $d['tmdb']])->fetchColumn();
                $statut = $reste > 0 ? 'vu' : ($ligne['statut'] === 'vu' ? 'a_voir' : (string) $ligne['statut']);
                self::poser($membre, 'film', $d['tmdb'], $statut, 1, $reste);
                $jour = Format::date(substr((string) $retires[0]['vu_le'], 0, 10));
                return ['message' => $reste > 0
                    ? $titre . ' : visionnage du ' . $jour . ' retiré (vu ' . $reste . ' fois).'
                    : $titre . ' : visionnage retiré, de retour dans « À voir ».', 'recharger' => true];
            }
            $passage = (int) $ligne['passage'];
            $fois = (int) $ligne['fois'];
            $statut = (string) $ligne['statut'];
            $etat = self::etatSerie($membre, $oeuvre, false);
            if ($d['portee'] === 'serie' && $etat['vusPassage'] === [] && $passage > 1) {
                // Passage revu décoché en entier : retour au passage d'avant, fini (un épisode ou une saison décochés
                // laissent le passage en cours ouvert, même vide).
                $passage--;
                $statut = 'vu';
                $fois = max(1, min($fois, $passage));
            } elseif ($etat['complet']) {
                $statut = 'vu';
            } else {
                $fois = min($fois, $passage - 1);
                if ($statut === 'vu') {
                    $statut = $etat['vusPassage'] !== [] || $fois > 0 ? 'en_cours' : 'a_voir';
                }
            }
            self::poser($membre, 'serie', $d['tmdb'], $statut, $passage, $fois);
            $n = count($retires);
            return ['message' => match ($d['portee']) {
                'episode' => self::code((int) $d['saison'], (int) $d['episode']) . ' décoché.',
                'saison' => ($d['saison'] === 0 ? 'Épisodes spéciaux décochés' : 'Saison ' . $d['saison'] . ' décochée') . ' (' . $n . ($n > 1 ? ' épisodes).' : ' épisode).'),
                default => $titre . ' : tout décoché (' . $n . ($n > 1 ? ' épisodes).' : ' épisode).'),
            }, 'contexte' => $d['portee'] === 'serie' ? null : $titre, 'recharger' => true];
        });
    }

    /**
     * Question « Tu l'as revu ? » sans rien écrire (page de confirmation sans JavaScript), ou null si rien n'est déjà vu.
     * @param array{media: string, tmdb: int, portee: string, saison: ?int, episode: ?int, revu: bool, cle: string} $d
     * @return ?array<string, mixed>
     */
    public static function question(int $membre, array $d): ?array
    {
        // Simulation : la coche est calculée dans une transaction toujours annulée, rien n'est écrit.
        $r = self::cocher($membre, ['revu' => false, 'cle' => self::cle()] + $d, true);
        return $r['etat'] === 'confirmer' ? $r : null;
    }

    /**
     * Statut choisi par le membre (F6). « Vu » coche le film, ou la série entière.
     * @return array<string, mixed>
     */
    public static function changerStatut(int $membre, string $media, int $tmdb, string $statut, string $cle, bool $revu = false): array
    {
        if (!isset(self::STATUTS[$statut]) || ($media === 'film' && !in_array($statut, self::STATUTS_FILM, true))) {
            return ['etat' => 'refuse', 'message' => 'Ce statut n\'existe pas pour ce titre.'];
        }
        if ((self::ligne($membre, $media, $tmdb)['statut'] ?? null) === $statut) {
            return ['etat' => 'refuse', 'message' => 'Statut inchangé.'];
        }
        if ($statut === 'vu') {
            return self::cocher($membre, ['media' => $media, 'tmdb' => $tmdb, 'portee' => $media === 'film' ? 'film' : 'serie', 'saison' => null, 'episode' => null, 'revu' => $revu, 'cle' => $cle]);
        }
        $oeuvre = $media === 'film' ? Catalogue::film($tmdb) : Catalogue::serie($tmdb);
        if ($oeuvre === null) {
            return ['etat' => 'introuvable'];
        }
        return self::ecrire($membre, $cle, $media, $tmdb, false, static function (?array $ligne) use ($membre, $media, $tmdb, $statut, $oeuvre): array {
            self::poser($membre, $media, $tmdb, $statut, $ligne['passage'] ?? 1, $ligne['fois'] ?? 0);
            // Titre qui entre dans la liste (« Ajouter à Ma liste ») : la phrase dit où il est rangé (décision du 2026-12-08).
            return ['message' => $ligne === null
                ? $oeuvre['titre'] . ' : ajouté à Ma liste, dans « ' . self::STATUTS[$statut] . ' ».'
                : $oeuvre['titre'] . ' : ' . mb_strtolower(self::STATUTS[$statut]) . '.', 'recharger' => true];
        });
    }

    /**
     * Note d'un titre de la liste (F8) : $note en demi-points (1 à 10), null pour l'effacer.
     * Hors de « Annuler » : la note se change ou s'efface par un autre envoi.
     * @return array{etat: string, message: string}
     */
    public static function noter(int $membre, string $media, int $tmdb, ?int $note): array
    {
        if (!in_array($media, ['film', 'serie'], true) || ($note !== null && ($note < 1 || $note > self::NOTE_MAX))) {
            return ['etat' => 'refuse', 'message' => 'Cette note n\'existe pas.'];
        }
        $n = Db::run('UPDATE suivis SET note = ? WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$note, $membre, $media, $tmdb])->rowCount();
        if ($n !== 1) {
            return ['etat' => 'refuse', 'message' => 'Ajoute d\'abord ce titre à ta liste pour le noter.'];
        }
        return ['etat' => 'ok', 'message' => $note === null ? 'Note effacée.' : 'Noté ' . self::noteTexte($note) . ' sur 5.'];
    }

    /** « Revoir la série » (P6) : nouveau passage, les cases repartent de zéro, les passages précédents restent comptés. @return array<string, mixed> */
    public static function revoir(int $membre, int $tmdb, string $cle): array
    {
        $oeuvre = Catalogue::serie($tmdb);
        if ($oeuvre === null) {
            return ['etat' => 'introuvable'];
        }
        $ligne = self::ligne($membre, 'serie', $tmdb);
        if ($ligne === null || $ligne['fois'] < $ligne['passage']) {
            return ['etat' => 'refuse', 'message' => 'Termine d\'abord ton passage en cours.'];
        }
        return self::ecrire($membre, $cle, 'serie', $tmdb, false, static function (?array $l) use ($membre, $tmdb, $oeuvre): array {
            $passage = ($l['passage'] ?? 1) + 1;
            self::poser($membre, 'serie', $tmdb, 'en_cours', $passage, $l['fois'] ?? 0);
            return ['message' => self::ordinal($passage) . ' passage de ' . $oeuvre['titre'] . ' : les cases repartent de zéro.', 'recharger' => true];
        });
    }

    /**
     * Annule la dernière action du membre sur un titre (F27). etat : ok, deja, tard, interdit (action d'un autre membre), introuvable.
     * @return array{etat: string, message: string}
     */
    public static function annuler(int $membre, string $jeton): array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $jeton) !== 1) {
            return ['etat' => 'introuvable', 'message' => 'Annulation impossible.'];
        }
        $action = Db::run('SELECT * FROM suivi_actions WHERE jeton_hash = ?', [hash('sha256', $jeton)])->fetch();
        if (!$action) {
            return ['etat' => 'introuvable', 'message' => 'Annulation impossible.'];
        }
        if ((int) $action['membre_id'] !== $membre) {
            return ['etat' => 'interdit', 'message' => 'Accès refusé.'];
        }
        if ($action['annule_le'] !== null) {
            return ['etat' => 'deja', 'message' => 'C\'est déjà annulé.'];
        }
        if ((string) $action['cree_le'] < date('Y-m-d H:i:s', time() - self::ANNULATION_SECONDES)) {
            return ['etat' => 'tard', 'message' => 'Trop tard pour annuler.'];
        }
        $id = (int) $action['id'];
        try {
            return self::defaire($id, $membre, $action);
        } catch (Annulation $e) {
            return ['etat' => 'tard', 'message' => $e->getMessage()];
        }
    }

    /** @param array<string, mixed> $action @return array{etat: string, message: string} */
    private static function defaire(int $id, int $membre, array $action): array
    {
        return Db::transaction(static function () use ($id, $membre, $action): array {
            // Écriture d'abord : le verrou est pris avant toute lecture, un double clic n'annule qu'une fois.
            if (Db::run('UPDATE suivi_actions SET annule_le = ? WHERE id = ? AND membre_id = ? AND annule_le IS NULL', [now(), $id, $membre])->rowCount() !== 1) {
                return ['etat' => 'deja', 'message' => 'C\'est déjà annulé.'];
            }
            $plusRecente = Db::run('SELECT COUNT(*) FROM suivi_actions WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND id > ? AND annule_le IS NULL', [$membre, $action['media'], $action['tmdb_id'], $id])->fetchColumn();
            if ((int) $plusRecente > 0) {
                throw new Annulation('Trop tard pour annuler : tu as fait autre chose sur ce titre depuis.');
            }
            Db::run('DELETE FROM visionnages WHERE action_id = ? AND membre_id = ?', [$id, $membre]);
            $avant = is_string($action['avant']) ? json_decode($action['avant'], true) : null;
            // Visionnages retirés par cette action (retirer) : remis tels qu'ils étaient (jour, passage, sans date).
            foreach (is_array($avant['retires'] ?? null) ? $avant['retires'] : [] as $v) {
                $sansDate = Durees::marquesSansDate() && !empty($v['date_inconnue']);
                Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le' . ($sansDate ? ', date_inconnue' : '') . ') VALUES (?, ?, ?, ?, ?, ?, ?' . ($sansDate ? ', 1' : '') . ')',
                    [$membre, (string) $action['media'], (int) $action['tmdb_id'], $v['saison'] !== null ? (int) $v['saison'] : null, $v['episode'] !== null ? (int) $v['episode'] : null, (int) $v['passage'], (string) $v['vu_le']]);
            }
            if (is_array($avant)) {
                self::poser($membre, (string) $action['media'], (int) $action['tmdb_id'], (string) $avant['statut'], (int) $avant['passage'], (int) $avant['fois'], (string) $avant['maj_le']);
            } else {
                Db::run('DELETE FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $action['media'], $action['tmdb_id']]);
            }
            return ['etat' => 'ok', 'message' => 'Annulé.'];
        });
    }

    // ---------------------------------------------------------------- accueil, export, purge

    /**
     * Accueil connecté : séries en cours avec leur épisode suivant (la plus récente d'abord, puis les presque finies),
     * titres À voir, chiffres des 7 derniers jours.
     * @return array{encours: list<array<string, mixed>>, avoir: list<array<string, mixed>>, semaine: array<string, int>}
     */
    public static function accueil(int $membre): array
    {
        $encours = [];
        $lignes = Db::run('SELECT tmdb_id FROM suivis WHERE membre_id = ? AND media = ? AND statut = ? ORDER BY maj_le DESC, id DESC LIMIT 13', [$membre, 'serie', 'en_cours'])->fetchAll();
        foreach ($lignes as $l) {
            try {
                $oeuvre = Catalogue::serie((int) $l['tmdb_id']);
            } catch (SourceIndisponible $e) {
                error_log('Accueil, série TMDB : ' . $e->getMessage());
                continue;
            }
            if ($oeuvre === null) {
                continue;
            }
            $etat = self::etatSerie($membre, $oeuvre);
            if ($etat['suivant'] !== null) {
                $encours[] = ['oeuvre' => $oeuvre, 'etat' => $etat];
            }
        }
        if (count($encours) > 2) {
            $suite = array_slice($encours, 1);
            usort($suite, static fn (array $a, array $b): int => $a['etat']['reste'] <=> $b['etat']['reste']);
            $encours = [$encours[0], ...$suite];
        }
        $avoir = Db::run('SELECT o.* FROM suivis s JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id WHERE s.membre_id = ? AND s.statut = ? ORDER BY s.maj_le DESC, s.id DESC LIMIT 6', [$membre, 'a_voir'])->fetchAll();
        $semaine = ['minutes' => 0, 'episodes' => 0, 'films' => 0];
        foreach (Durees::visionnages($membre, date('Y-m-d H:i:s', time() - 7 * 86400)) as $v) {
            $semaine['minutes'] += $v['duree'];
            $semaine[$v['episode'] !== null ? 'episodes' : 'films']++;
        }
        // Nombre de titres par statut : « Tout voir » seulement s'il reste des séries en cours non montrées, et état vide
        // seulement sans aucun titre suivi (un historique sans rien en cours ni à voir n'est pas une liste vide).
        $statuts = array_map('intval', Db::run('SELECT statut, COUNT(*) FROM suivis WHERE membre_id = ? GROUP BY statut', [$membre])->fetchAll(\PDO::FETCH_KEY_PAIR));
        return ['encours' => $encours, 'avoir' => $avoir, 'semaine' => $semaine, 'statuts' => $statuts];
    }

    /** Données de suivi du membre pour l'export de son compte (RGPD art. 15 et 20). @return array<string, mixed> */
    public static function exporter(int $membre): array
    {
        return [
            'suivis' => array_map(static fn (array $l): array => ['note' => $l['note'] !== null ? (int) $l['note'] / 2 : null] + $l,
                Db::run('SELECT media, tmdb_id, statut, passage, fois, note, ajoute_le, maj_le FROM suivis WHERE membre_id = ? ORDER BY id', [$membre])->fetchAll()),
            'visionnages' => Db::run('SELECT media, tmdb_id, saison, episode, passage, vu_le' . (Durees::marquesSansDate() ? ', date_inconnue' : '') . ' FROM visionnages WHERE membre_id = ? ORDER BY vu_le, id', [$membre])->fetchAll(),
        ];
    }

    /** Actions de plus d'un jour supprimées (clés d'idempotence et jetons d'annulation) ; les visionnages restent. */
    public static function purger(): int
    {
        $limite = date('Y-m-d H:i:s', time() - 86400);
        return Db::transaction(static function () use ($limite): int {
            Db::run('UPDATE visionnages SET action_id = NULL WHERE action_id IN (SELECT id FROM suivi_actions WHERE cree_le < ?)', [$limite]);
            return Db::run('DELETE FROM suivi_actions WHERE cree_le < ?', [$limite])->rowCount();
        });
    }

    // ---------------------------------------------------------------- outils

    /** Saisons 1 et suivantes, dans l'ordre (les épisodes spéciaux restent hors du passage). @param array<string, mixed> $oeuvre @return list<array<string, mixed>> */
    public static function saisonsNumerotees(array $oeuvre): array
    {
        $saisons = array_values(array_filter((array) ($oeuvre['saisons'] ?? []), static fn (array $s): bool => (int) $s['numero'] >= 1));
        usort($saisons, static fn (array $a, array $b): int => (int) $a['numero'] <=> (int) $b['numero']);
        return $saisons;
    }

    /** Durée d'un épisode sans durée connue : moyenne des épisodes en base, sinon durée annoncée, sinon 45 ou 24 min. @param array<string, mixed> $oeuvre */
    public static function dureeEpisode(array $oeuvre): int
    {
        $moyenne = Db::run('SELECT AVG(e.duree) FROM episodes e JOIN saisons s ON s.id = e.saison_id WHERE s.oeuvre_id = ? AND s.numero >= 1 AND e.duree IS NOT NULL', [$oeuvre['id']])->fetchColumn();
        if (is_numeric($moyenne) && (float) $moyenne > 0) {
            return (int) round((float) $moyenne);
        }
        if ($oeuvre['duree'] !== null && (int) $oeuvre['duree'] > 0) {
            return (int) $oeuvre['duree'];
        }
        return self::DUREE_DEFAUT[$oeuvre['type'] === 'anime' ? 'anime' : 'serie'];
    }

    /** @return list<array<string, mixed>> */
    private static function episodesEnBase(int $saisonId): array
    {
        return Db::run('SELECT numero, titre, duree, date_diffusion FROM episodes WHERE saison_id = ? ORDER BY numero', [$saisonId])->fetchAll();
    }

    /** @return array<string, true> épisodes cochés dans le passage, clés « saison:épisode » */
    private static function vusPassage(int $membre, int $tmdb, int $passage): array
    {
        $vus = [];
        foreach (Db::run('SELECT DISTINCT saison, episode FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND passage = ? AND saison IS NOT NULL', [$membre, 'serie', $tmdb, $passage])->fetchAll() as $v) {
            $vus[(int) $v['saison'] . ':' . (int) $v['episode']] = true;
        }
        return $vus;
    }

    /**
     * Une action d'écriture, tout ou rien : clé d'idempotence réservée en premier (un second envoi de la même clé
     * échoue sur l'unicité et ne fait rien), état d'avant gardé pour « Annuler », puis le travail.
     * @param callable(?array<string, mixed>, int): array<string, mixed> $travail
     * @return array<string, mixed>
     */
    private static function ecrire(int $membre, string $cle, string $media, int $tmdb, bool $simuler, callable $travail): array
    {
        $jeton = bin2hex(random_bytes(16));
        try {
            return Db::transaction(static function () use ($membre, $cle, $media, $tmdb, $simuler, $travail, $jeton): array {
                $action = Db::insert('INSERT INTO suivi_actions (membre_id, cle, media, tmdb_id, avant, jeton_hash, cree_le) VALUES (?, ?, ?, ?, NULL, ?, ?)', [$membre, $cle, $media, $tmdb, hash('sha256', $jeton), now()]);
                $ligne = self::ligne($membre, $media, $tmdb);
                if ($ligne !== null) {
                    Db::run('UPDATE suivi_actions SET avant = ? WHERE id = ?', [json_encode($ligne, JSON_THROW_ON_ERROR), $action]);
                }
                $resultat = ['etat' => 'ok', 'jeton' => $jeton] + $travail($ligne, $action);
                if ($simuler) {
                    throw new Simulation();
                }
                return $resultat;
            });
        } catch (Simulation) {
            return ['etat' => 'simule'];
        } catch (\PDOException $e) {
            if (self::doublon($e) && Db::run('SELECT 1 FROM suivi_actions WHERE membre_id = ? AND cle = ?', [$membre, $cle])->fetchColumn() !== false) {
                return ['etat' => 'deja', 'message' => 'C\'est déjà noté.', 'recharger' => true];
            }
            throw $e;
        } catch (Annulation $e) {
            return ['etat' => 'refuse', 'message' => $e->getMessage()];
        }
    }

    private static function doublon(\PDOException $e): bool
    {
        return (string) $e->getCode() === '23000' || str_contains($e->getMessage(), 'UNIQUE');
    }

    /**
     * Réponse cochée d'avance à « Vu quand ? » : « Je ne sais plus » pour une série de plus d'une saison (rattrapage d'un
     * long historique), sinon « Aujourd'hui » (film, saison, série d'une saison).
     */
    public static function quandParDefaut(string $portee, int $tmdb): string
    {
        if ($portee !== 'serie') {
            return 'aujourdhui';
        }
        $n = Db::run('SELECT nb_saisons FROM oeuvres WHERE media = ? AND tmdb_id = ?', ['serie', $tmdb])->fetchColumn();
        return is_numeric($n) && (int) $n > 1 ? 'inconnu' : 'aujourdhui';
    }

    /**
     * Jour d'un visionnage et marque « sans date », d'après la demande ($d : le, sans_date, quand) et la date de sortie de
     * l'épisode ou du film. @param array<string, mixed> $d @return array{0: ?string, 1: bool}
     */
    private static function jour(array $d, mixed $sortie): array
    {
        if (!empty($d['sans_date']) || ($d['quand'] ?? null) === 'inconnu') {
            return [$d['le'] ?? null, true];
        }
        if (($d['quand'] ?? null) === 'sortie') {
            $ok = is_string($sortie) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sortie) === 1 && $sortie >= '1900-01-01' && $sortie <= date('Y-m-d');
            return $ok ? [$sortie, false] : [null, true];
        }
        return [$d['le'] ?? null, false];
    }

    /** $le : jour choisi (AAAA-MM-JJ) ; vu à midi ce jour-là, ou maintenant si c'est aujourd'hui ou rien. */
    private static function visionnage(int $membre, string $media, int $tmdb, ?int $saison, ?int $episode, int $passage, ?string $le, int $action, bool $sansDate = false): void
    {
        $vuLe = $le !== null && $le !== date('Y-m-d') ? $le . ' 12:00:00' : now();
        if ($sansDate && Durees::marquesSansDate()) {
            Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le, action_id, date_inconnue) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)', [$membre, $media, $tmdb, $saison, $episode, $passage, $vuLe, $action]);
            return;
        }
        Db::run('INSERT INTO visionnages (membre_id, media, tmdb_id, saison, episode, passage, vu_le, action_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$membre, $media, $tmdb, $saison, $episode, $passage, $vuLe, $action]);
    }

    private static function poser(int $membre, string $media, int $tmdb, string $statut, int $passage, int $fois, ?string $majLe = null): void
    {
        $maj = $majLe ?? now();
        if (Db::run('SELECT 1 FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb])->fetchColumn() !== false) {
            Db::run('UPDATE suivis SET statut = ?, passage = ?, fois = ?, maj_le = ? WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$statut, $passage, $fois, $maj, $membre, $media, $tmdb]);
        } else {
            Db::run('INSERT INTO suivis (membre_id, media, tmdb_id, statut, passage, fois, maj_le, ajoute_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$membre, $media, $tmdb, $statut, $passage, $fois, $maj, now()]);
        }
    }
}
