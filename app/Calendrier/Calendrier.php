<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Calendrier;

use App\Core\Db;
use App\Oeuvres\Catalogue;
use App\Oeuvres\SourceIndisponible;
use App\Suivi\Suivi;

/**
 * Calendrier des prochains épisodes des séries suivies (F25 ; maquette docs/maquettes/calendrier.md).
 * Règles retenues :
 * - Séries suivies : statut En cours, ou Vu d'une série toujours diffusée (tout vu, on attend la suite) ; jamais une
 *   série terminée chez TMDB (Ended, Canceled), en pause, abandonnée ou seulement À voir (config calendrier.statuts).
 * - Dates de diffusion : celles de TMDB, lues dans le cache des fiches (saisons 1 et suivantes ; épisodes spéciaux
 *   exclus, comme la progression du suivi). Jamais inventées : épisode sans date, saison annoncée sans épisode daté ou
 *   série relancée sans rien d'annoncé : « date pas encore annoncée ».
 * - Prochain épisode : le premier après le dernier épisode déjà diffusé, dans la dernière saison (et l'avant-dernière
 *   quand la dernière n'a pas encore commencé).
 * - Jours comptés au fuseau Europe/Paris (aujourd'hui, demain, la semaine), par dates de calendrier : un changement
 *   d'heure ne décale rien. Les dates de TMDB sont des jours sans heure, montrés tels quels.
 * - Plusieurs épisodes d'une série le même jour (saison mise en ligne d'un coup) : une seule ligne « S02 É01 à É08 ».
 * Toutes les lectures portent le membre demandé : un membre ne lit que ses séries.
 */
final class Calendrier
{
    public const JOURS = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    public const MOIS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** Horloge figée par les tests (changement d'heure, semaine du récap) ; null : l'heure réelle. */
    public static ?\DateTimeImmutable $maintenant = null;

    /** Réglage de config/calendrier.php (fichier lu une fois). */
    public static function reglage(string $cle, mixed $defaut = null): mixed
    {
        static $reglages = null;
        $reglages ??= (array) require ROOT . '/config/calendrier.php';
        return $reglages[$cle] ?? $defaut;
    }

    public static function fuseau(): \DateTimeZone
    {
        return new \DateTimeZone((string) self::reglage('fuseau', 'Europe/Paris'));
    }

    /** Instant présent au fuseau du calendrier. */
    public static function maintenant(): \DateTimeImmutable
    {
        return (self::$maintenant ?? new \DateTimeImmutable('now'))->setTimezone(self::fuseau());
    }

    /** Minuit du jour courant, au fuseau du calendrier. */
    public static function aujourdhui(): \DateTimeImmutable
    {
        return self::maintenant()->setTime(0, 0);
    }

    /**
     * $nombre jours AAAA-MM-JJ à partir de $debut, par dates de calendrier (jamais par paquets de 86 400 secondes).
     * @return list<string>
     */
    public static function jours(\DateTimeImmutable $debut, int $nombre): array
    {
        $jours = [];
        for ($i = 0; $i < max(1, $nombre); $i++) {
            $jours[] = $debut->modify('+' . $i . ' day')->format('Y-m-d');
        }
        return $jours;
    }

    /** « Aujourd'hui », « Demain », sinon « jeudi 10 décembre » (année ajoutée hors de l'année en cours). */
    public static function libelleJour(string $date): string
    {
        $aujourdhui = self::aujourdhui();
        return match ($date) {
            $aujourdhui->format('Y-m-d') => 'Aujourd\'hui',
            $aujourdhui->modify('+1 day')->format('Y-m-d') => 'Demain',
            default => self::dateLongue($date),
        };
    }

    /** « jeudi 10 décembre », « jeudi 14 janvier 2027 » hors de l'année en cours ; vide si la date est illisible. */
    public static function dateLongue(string $date, bool $avecJour = true): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, self::fuseau());
        if ($d === false || $d->format('Y-m-d') !== $date) {
            return '';
        }
        $texte = ($avecJour ? self::JOURS[(int) $d->format('N')] . ' ' : '') . (int) $d->format('j') . ($d->format('j') === '1' ? 'er' : '')
            . ' ' . self::MOIS[(int) $d->format('n')];
        return $d->format('Y') !== self::aujourdhui()->format('Y') ? $texte . ' ' . $d->format('Y') : $texte;
    }

    /** Code d'une sortie : « S02 É05 », « S02 É01 à É08 », « Saison 3 » (saison annoncée sans épisode connu). */
    public static function code(int $saison, ?int $debut, ?int $fin = null): string
    {
        if ($debut === null) {
            return 'Saison ' . $saison;
        }
        return Suivi::code($saison, $debut) . ($fin !== null && $fin > $debut ? ' à É' . sprintf('%02d', $fin) : '');
    }

    /**
     * Séries suivies par le membre (la plus récemment touchée d'abord), sans celles que TMDB dit terminées.
     * @return list<int> identifiants TMDB
     */
    public static function suivies(int $membre): array
    {
        $statuts = array_values(array_intersect((array) self::reglage('statuts', ['en_cours', 'vu']), array_keys(Suivi::STATUTS)));
        if ($statuts === []) {
            return [];
        }
        $terminees = array_map('strval', (array) self::reglage('terminees', ['Ended', 'Canceled']));
        $lignes = Db::run(
            'SELECT s.tmdb_id, o.statut AS diffusion FROM suivis s LEFT JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id'
            . ' WHERE s.membre_id = ? AND s.media = ? AND s.statut IN (' . implode(', ', array_fill(0, count($statuts), '?')) . ') ORDER BY s.maj_le DESC, s.id DESC',
            [$membre, 'serie', ...$statuts]
        )->fetchAll();
        $ids = [];
        foreach ($lignes as $l) {
            if (!in_array((string) $l['diffusion'], $terminees, true)) {
                $ids[] = (int) $l['tmdb_id'];
            }
        }
        return $ids;
    }

    /**
     * Calendrier du membre : sorties de $nombre jours à partir de $debut (aujourd'hui par défaut), regroupées par jour,
     * puis « Plus tard » (prochaine date connue, ou « date pas encore annoncée ») pour les autres séries suivies.
     * $appels : lectures de TMDB permises (0 : cache seul) ; une série jamais lue et hors budget compte dans enAttente.
     * @return array{suivies: int, jours: list<array{date: string, sorties: list<array<string, mixed>>}>, plusTard: list<array<string, mixed>>, enAttente: int, debut: string, fin: string}
     */
    public static function lire(int $membre, ?\DateTimeImmutable $debut = null, ?int $nombre = null, ?int $appels = null): array
    {
        $debut ??= self::aujourdhui();
        $jours = self::jours($debut, $nombre ?? (int) self::reglage('jours', 7));
        $premier = $jours[0];
        $dernier = $jours[count($jours) - 1];
        $appels ??= (int) self::reglage('page_appels', 3);
        $terminees = array_map('strval', (array) self::reglage('terminees', ['Ended', 'Canceled']));
        $parJour = array_fill_keys($jours, []);
        $plusTard = [];
        $enAttente = 0;
        $finies = 0;
        $suivies = self::suivies($membre);
        foreach ($suivies as $tmdb) {
            $oeuvre = self::serie($tmdb, $appels);
            if ($oeuvre === null) {
                $enAttente++;
                continue;
            }
            if (in_array((string) $oeuvre['statut'], $terminees, true)) {
                $finies++;
                continue;
            }
            $d = self::diffusions($oeuvre, $premier, $appels);
            $dansFenetre = array_values(array_filter($d['avenir'], static fn (array $e): bool => $e['date'] !== null && $e['date'] >= $premier && $e['date'] <= $dernier));
            foreach (self::grouper($dansFenetre) as $sortie) {
                $parJour[$sortie['date']][] = $sortie + ['oeuvre' => $oeuvre];
            }
            if ($dansFenetre === []) {
                $suite = array_values(array_filter($d['avenir'], static fn (array $e): bool => $e['date'] === null || $e['date'] > $dernier));
                $plusTard[] = ['oeuvre' => $oeuvre, 'prochain' => $suite[0] ?? null];
            }
        }
        $sortiesJours = [];
        foreach ($parJour as $date => $sorties) {
            if ($sorties !== []) {
                usort($sorties, static fn (array $a, array $b): int => [mb_strtolower((string) $a['oeuvre']['titre']), $a['saison'], $a['debut']] <=> [mb_strtolower((string) $b['oeuvre']['titre']), $b['saison'], $b['debut']]);
                $sortiesJours[] = ['date' => (string) $date, 'sorties' => $sorties];
            }
        }
        // Prochaine date connue d'abord (la plus proche en tête), puis les séries sans date, par titre.
        usort($plusTard, static fn (array $a, array $b): int => [($a['prochain']['date'] ?? null) === null, $a['prochain']['date'] ?? '', mb_strtolower((string) $a['oeuvre']['titre'])]
            <=> [($b['prochain']['date'] ?? null) === null, $b['prochain']['date'] ?? '', mb_strtolower((string) $b['oeuvre']['titre'])]);
        return ['suivies' => count($suivies) - $finies, 'jours' => $sortiesJours, 'plusTard' => $plusTard, 'enAttente' => $enAttente, 'debut' => $premier, 'fin' => $dernier];
    }

    /**
     * Aperçu de l'accueil (« Sorties de la semaine », maquette accueil.md, bloc 8) : les premières sorties des 7 jours
     * qui viennent, dans l'ordre des jours, une seule par série (sa première de la semaine), sans aucun appel à TMDB (copie en base seule : l'accueil reste rapide, la
     * tâche planifiée tient les dates à jour). Vide sans sortie : la section est masquée.
     * @return list<array<string, mixed>> sorties de Calendrier::lire, chacune avec sa « date »
     */
    public static function apercu(int $membre, int $nombre = 6): array
    {
        $sortie = [];
        foreach (self::lire($membre, null, null, 0)['jours'] as $j) {
            foreach ($j['sorties'] as $s) {
                $cle = (int) $s['oeuvre']['tmdb_id'];
                if (isset($sortie[$cle])) {
                    continue; // une émission quotidienne ne remplit pas toute la rangée
                }
                $sortie[$cle] = $s;
                if (count($sortie) >= $nombre) {
                    return array_values($sortie);
                }
            }
        }
        return array_values($sortie);
    }

    /**
     * Tâche planifiée : fiches et saisons en cours des séries suivies par au moins un membre, relues avant d'être
     * périmées pour le calendrier (les plus anciennes d'abord), au plus calendrier.cron_appels appels à TMDB.
     * @return int nombre de lectures faites
     */
    public static function rafraichir(?int $appels = null): int
    {
        $appels ??= (int) self::reglage('cron_appels', 40);
        $budget = $appels;
        $statuts = array_values(array_intersect((array) self::reglage('statuts', ['en_cours', 'vu']), array_keys(Suivi::STATUTS)));
        if ($statuts === [] || $budget <= 0) {
            return 0;
        }
        $terminees = array_map('strval', (array) self::reglage('terminees', ['Ended', 'Canceled']));
        $ids = Db::run(
            'SELECT s.tmdb_id, MIN(o.recupere_le) AS lu, MIN(o.statut) AS diffusion FROM suivis s LEFT JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id'
            . ' WHERE s.media = ? AND s.statut IN (' . implode(', ', array_fill(0, count($statuts), '?')) . ') GROUP BY s.tmdb_id ORDER BY lu',
            ['serie', ...$statuts]
        )->fetchAll();
        foreach ($ids as $l) {
            if ($budget <= 0) {
                break;
            }
            if (in_array((string) $l['diffusion'], $terminees, true)) {
                continue;
            }
            $oeuvre = self::serie((int) $l['tmdb_id'], $budget);
            if ($oeuvre !== null && !in_array((string) $oeuvre['statut'], $terminees, true)) {
                self::diffusions($oeuvre, self::aujourdhui()->format('Y-m-d'), $budget);
            }
        }
        return $appels - $budget;
    }

    /**
     * Tâche planifiée du calendrier (un seul appel dans scripts/cron.php, avant l'envoi des e-mails différés) : dates des
     * séries suivies rafraîchies, récaps de la semaine mis en file, liens de désinscription périmés purgés.
     */
    public static function tache(): string
    {
        $lus = self::rafraichir();
        $recaps = Recap::envoyer();
        $purges = Recap::purger();
        return $lus . ' lecture(s) TMDB, ' . $recaps . ' récap(s) en file, ' . $purges . ' lien(s) purgé(s)';
    }

    // ---------------------------------------------------------------- interne

    /**
     * Fiche de la série : depuis la base si elle est assez fraîche pour le calendrier, relue chez TMDB sinon (si le
     * budget le permet ; sans budget, la copie en base sert telle quelle). null : ni copie, ni lecture possible.
     * @return ?array<string, mixed>
     */
    private static function serie(int $tmdb, int &$appels): ?array
    {
        $jours = (int) self::reglage('serie_jours', 2);
        $l = Db::run('SELECT recupere_le, complet, details FROM oeuvres WHERE media = ? AND tmdb_id = ?', ['serie', $tmdb])->fetch();
        $enBase = $l !== false && (int) $l['complet'] === 1 && $l['details'] !== null;
        $fraiche = $enBase && (string) $l['recupere_le'] >= date('Y-m-d H:i:s', time() - $jours * 86400);
        try {
            if (!$fraiche && $appels > 0) {
                $appels--;
                return Catalogue::serie($tmdb, $jours);
            }
            // Copie en base servie telle quelle (aucun appel) : fraîcheur large, la purge à 6 mois reste la limite.
            return $enBase ? Catalogue::serie($tmdb, (int) config('tmdb.conservation_jours', 180)) : null;
        } catch (SourceIndisponible $e) {
            error_log('Calendrier, série TMDB : ' . $e->getMessage());
            return $enBase ? Catalogue::serie($tmdb, (int) config('tmdb.conservation_jours', 180)) : null;
        }
    }

    /**
     * Épisodes à venir d'une série, dans l'ordre : chaque élément porte saison, épisode (null : saison annoncée sans
     * épisode connu) et date (null : pas encore annoncée). Le premier est le prochain épisode.
     * @param array<string, mixed> $oeuvre fiche avec ses saisons
     * @return array{avenir: list<array{saison: int, episode: ?int, date: ?string}>}
     */
    private static function diffusions(array $oeuvre, string $aujourdhui, int &$appels): array
    {
        $saisons = Suivi::saisonsNumerotees($oeuvre);
        if ($saisons === []) {
            return ['avenir' => []];
        }
        $derniere = $saisons[count($saisons) - 1];
        $candidates = [$derniere];
        $commencee = is_string($derniere['date_diffusion']) && $derniere['date_diffusion'] < $aujourdhui;
        if (!$commencee && count($saisons) > 1) {
            array_unshift($candidates, $saisons[count($saisons) - 2]);
        }
        $elements = [];
        foreach ($candidates as $s) {
            $episodes = self::episodes($oeuvre, $s, $appels);
            if ($episodes === null || $episodes === []) {
                // Épisodes inconnus : la saison seule, à sa date annoncée s'il y en a une.
                $elements[] = ['saison' => (int) $s['numero'], 'episode' => null, 'date' => is_string($s['date_diffusion']) ? $s['date_diffusion'] : null];
                continue;
            }
            foreach ($episodes as $ep) {
                $elements[] = ['saison' => (int) $s['numero'], 'episode' => (int) $ep['numero'], 'date' => is_string($ep['date_diffusion']) ? $ep['date_diffusion'] : null];
            }
        }
        // Tout ce qui suit le dernier élément déjà diffusé (date passée) est à venir.
        $dernierDiffuse = -1;
        foreach ($elements as $i => $e) {
            if ($e['date'] !== null && $e['date'] < $aujourdhui) {
                $dernierDiffuse = $i;
            }
        }
        return ['avenir' => array_values(array_slice($elements, $dernierDiffuse + 1))];
    }

    /**
     * Épisodes d'une saison (numéro, date) : relus chez TMDB s'ils sont périmés pour le calendrier et que le budget le
     * permet, sinon ceux de la base ; null si la saison n'a jamais été lue.
     * @param array<string, mixed> $oeuvre @param array<string, mixed> $saison
     * @return ?list<array<string, mixed>>
     */
    private static function episodes(array $oeuvre, array $saison, int &$appels): ?array
    {
        $jours = (int) self::reglage('saison_jours', 1);
        $perimee = $saison['episodes_le'] === null || (string) $saison['episodes_le'] < date('Y-m-d H:i:s', time() - $jours * 86400);
        if ($perimee && $appels > 0) {
            $appels--;
            try {
                $lue = Catalogue::saison($oeuvre, (int) $saison['numero'], $jours);
                return $lue !== null ? $lue['episodes'] : null;
            } catch (SourceIndisponible $e) {
                error_log('Calendrier, saison TMDB : ' . $e->getMessage());
            }
        }
        $le = Db::run('SELECT episodes_le FROM saisons WHERE id = ?', [$saison['id']])->fetchColumn();
        if ($le === false || $le === null) {
            return null;
        }
        return Db::run('SELECT numero, date_diffusion FROM episodes WHERE saison_id = ? ORDER BY numero', [$saison['id']])->fetchAll();
    }

    /**
     * Épisodes datés regroupés par jour et par saison : une sortie « S02 É01 à É08 » quand ils se suivent.
     * @param list<array{saison: int, episode: ?int, date: ?string}> $elements
     * @return list<array{date: string, saison: int, debut: ?int, fin: ?int, nouvelleSaison: bool}>
     */
    private static function grouper(array $elements): array
    {
        $sorties = [];
        foreach ($elements as $e) {
            $n = count($sorties) - 1;
            if ($n >= 0 && $e['episode'] !== null && $sorties[$n]['date'] === $e['date'] && $sorties[$n]['saison'] === $e['saison']
                && $sorties[$n]['fin'] !== null && $e['episode'] === $sorties[$n]['fin'] + 1) {
                $sorties[$n]['fin'] = $e['episode'];
                continue;
            }
            $sorties[] = ['date' => (string) $e['date'], 'saison' => $e['saison'], 'debut' => $e['episode'], 'fin' => $e['episode'], 'nouvelleSaison' => $e['episode'] === null || $e['episode'] === 1];
        }
        return $sorties;
    }
}
