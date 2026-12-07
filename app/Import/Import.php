<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

use App\Core\Db;
use App\Oeuvres\SourceIndisponible;
use App\Suivi\Suivi;

/**
 * Import de l'historique (F16, P5) : un envoi lu en mémoire (Formats), rangé en titres et en lignes, puis traité par lots
 * (« Continuer » ou tâche planifiée) : chaque titre rapproché une fois de TMDB, chaque ligne appliquée au suivi par les
 * fonctions de App\Suivi\Suivi (jamais d'écriture à côté).
 *
 * Règles :
 * - Un import par compte à la fois ; toutes les requêtes portent le membre : un import ne touche que son compte.
 * - Rapprochement : identifiant fourni par l'export (TheTVDB) d'abord, sinon recherche titre + année. Un seul résultat
 *   possible : retenu ; plusieurs : « à vérifier » (le membre choisit parmi les candidats ou n'en retient aucun) ;
 *   aucun : « non importé ». Jamais de titre deviné ni remplacé.
 * - Idempotence : l'empreinte de chaque ligne traitée est gardée avec le compte (import_faits) ; un nouvel envoi du même
 *   fichier ne double rien. La clé d'idempotence du suivi est tirée de l'empreinte (reprise après un arrêt brutal).
 * - Un film déjà vu dans Kinzo n'est pas recompté par une ligne d'export qui n'est pas un revisionnage ; un épisode déjà
 *   coché dans le passage en cours non plus. Un titre déjà dans la liste n'est pas remis « À voir » ; une note déjà
 *   posée dans Kinzo est gardée.
 * - Une ligne sans date de visionnage lisible n'est pas importée (jamais de date inventée).
 */
final class Import
{
    public const ETATS_LIGNE = ['importe' => 'Importés', 'deja' => 'Déjà dans ton suivi', 'non_importe' => 'Non importés', 'attente' => 'En attente'];

    /** Source des rapprochements (TMDB par défaut ; les tests posent une fausse source). */
    public static ?Correspondances $source = null;

    /** @var ?array<string, mixed> */
    private static ?array $reglages = null;

    public static function source(): Correspondances
    {
        return self::$source ??= TmdbCorrespondances::depuisConfig();
    }

    /** Réglage de config/import.php (lu une fois). */
    public static function reglage(string $cle): mixed
    {
        self::$reglages ??= (array) require ROOT . '/config/import.php';
        return self::$reglages[$cle] ?? null;
    }

    // ---------------------------------------------------------------- envoi

    /**
     * Nouvel import du membre à partir des fichiers envoyés.
     * @param list<array{nom: string, octets: string}> $fichiers
     * @return int identifiant de l'import
     * @throws ErreurImport fichier refusé, import déjà en cours
     */
    public static function creer(int $membre, array $fichiers): int
    {
        if (self::enCours($membre) !== null) {
            throw new ErreurImport('Un import est déjà en cours : termine-le ou arrête-le avant d\'en envoyer un autre.');
        }
        $lu = Formats::lire($fichiers, ['archive' => (array) self::reglage('archive'), 'csv' => (array) self::reglage('csv')]);
        $entrees = $lu['entrees'];
        if (count($entrees) > (int) self::reglage('lignes_max')) {
            throw new ErreurImport('Cet export compte trop de lignes pour un seul import (' . number_format((int) self::reglage('lignes_max'), 0, ',', "\u{202F}") . ' au plus).');
        }
        if ($entrees === []) {
            throw new ErreurImport('Ces fichiers ne contiennent aucun visionnage, aucune note ni aucun titre à voir.');
        }
        $faits = [];
        foreach (Db::run('SELECT empreinte FROM import_faits WHERE membre_id = ?', [$membre])->fetchAll(\PDO::FETCH_COLUMN) as $f) {
            $faits[(string) $f] = true;
        }
        $nouvelles = array_values(array_filter($entrees, static fn (array $e): bool => !isset($faits[$e['empreinte']])));
        $deja = count($entrees) - count($nouvelles);
        // Ordre d'application : fichier (visionnages d'abord), puis date, puis ordre du fichier.
        usort($nouvelles, static fn (array $a, array $b): int => [intdiv($a['ordre'], 1000000), $a['date'] ?? '', $a['ordre']] <=> [intdiv($b['ordre'], 1000000), $b['date'] ?? '', $b['ordre']]);
        $titres = [];
        foreach ($nouvelles as $e) {
            $titres[self::cleTitre($e)] ??= $e;
        }
        if (count($titres) > (int) self::reglage('titres_max')) {
            throw new ErreurImport('Cet export compte trop de titres différents pour un seul import.');
        }
        return Db::transaction(static function () use ($membre, $lu, $nouvelles, $titres, $deja): int {
            $id = Db::insert('INSERT INTO imports (membre_id, source, fichiers, etat, nb_lignes, nb_titres, nb_deja, cree_le, maj_le, fini_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $membre, $lu['source'], mb_substr(implode(', ', $lu['fichiers']), 0, 300), $nouvelles === [] ? 'termine' : 'en_cours',
                count($nouvelles), count($titres), $deja, now(), now(), $nouvelles === [] ? now() : null,
            ]);
            $ids = [];
            foreach ($titres as $cle => $e) {
                $ids[$cle] = Db::insert('INSERT INTO import_titres (import_id, media, titre, annee, ext_source, ext_id, etat) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$id, $e['media'], $e['titre'], $e['annee'], $e['ext_source'], $e['ext_id'], 'a_chercher']);
            }
            $st = Db::pdo()->prepare('INSERT INTO import_lignes (import_id, titre_id, rang, sorte, saison, episode, vu_le, note, revu, empreinte, etat) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($nouvelles as $rang => $e) {
                $st->execute([$id, $ids[self::cleTitre($e)], $rang, $e['sorte'], $e['saison'], $e['episode'], $e['date'], $e['note'], $e['revu'] ? 1 : 0, $e['empreinte'], 'attente']);
            }
            return $id;
        });
    }

    /** Import en cours du membre (au plus un), ou null. @return ?array<string, mixed> */
    public static function enCours(int $membre): ?array
    {
        $i = Db::run('SELECT * FROM imports WHERE membre_id = ? AND etat = ? ORDER BY id DESC LIMIT 1', [$membre, 'en_cours'])->fetch();
        return $i ?: null;
    }

    /** Dernier import du membre (en cours ou fini, encore gardé), ou null. @return ?array<string, mixed> */
    public static function dernier(int $membre): ?array
    {
        $i = Db::run('SELECT * FROM imports WHERE membre_id = ? ORDER BY id DESC LIMIT 1', [$membre])->fetch();
        return $i ?: null;
    }

    // ---------------------------------------------------------------- traitement par lots

    /**
     * Avance un import : titres rapprochés, puis lignes appliquées, dans la limite du lot (titres, lignes, secondes).
     * Un seul traitement à la fois par import (verrou pris par écriture conditionnelle). TMDB en panne : arrêt du lot,
     * reprise au suivant.
     * @param array{titres: int, lignes: int, secondes: int|float} $lot
     * @return array{titres: int, lignes: int, panne: bool, occupe: bool}
     */
    public static function avancer(int $id, array $lot): array
    {
        $compte = ['titres' => 0, 'lignes' => 0, 'panne' => false, 'occupe' => false];
        $limite = date('Y-m-d H:i:s', time() - (int) self::reglage('verrou_secondes'));
        $pris = Db::run('UPDATE imports SET verrou_le = ? WHERE id = ? AND etat = ? AND (verrou_le IS NULL OR verrou_le < ?)', [now(), $id, 'en_cours', $limite])->rowCount();
        if ($pris !== 1) {
            $compte['occupe'] = true;
            return $compte;
        }
        $import = Db::run('SELECT * FROM imports WHERE id = ?', [$id])->fetch();
        $membre = (int) $import['membre_id'];
        $debut = microtime(true);
        $tempsEcoule = static fn (): bool => microtime(true) - $debut > (float) $lot['secondes'];
        try {
            $titres = Db::run('SELECT * FROM import_titres WHERE import_id = ? AND etat = ? ORDER BY id LIMIT ' . max(0, (int) $lot['titres']), [$id, 'a_chercher'])->fetchAll();
            foreach ($titres as $t) {
                if ($tempsEcoule()) {
                    break;
                }
                self::rapprocher($t);
                $compte['titres']++;
            }
            if (!$tempsEcoule()) {
                $lignes = Db::run('SELECT l.*, t.media, t.tmdb_id, t.titre FROM import_lignes l JOIN import_titres t ON t.id = l.titre_id'
                    . ' WHERE l.import_id = ? AND l.etat = ? AND t.etat = ? ORDER BY l.titre_id, l.rang LIMIT ' . max(0, (int) $lot['lignes']), [$id, 'attente', 'trouve'])->fetchAll();
                foreach ($lignes as $l) {
                    if ($tempsEcoule()) {
                        break;
                    }
                    self::appliquer($membre, $l);
                    $compte['lignes']++;
                }
            }
        } catch (SourceIndisponible $e) {
            error_log('Import ' . $id . ', TMDB : ' . $e->getMessage());
            $compte['panne'] = true;
        } finally {
            self::terminerSiFini($id);
            Db::run('UPDATE imports SET verrou_le = NULL, maj_le = ? WHERE id = ?', [now(), $id]);
        }
        return $compte;
    }

    /** Tâche planifiée : imports en cours avancés (les plus anciens d'abord), abandonnés arrêtés, anciens supprimés. */
    public static function tache(): string
    {
        $lot = (array) self::reglage('lot_cron');
        $debut = microtime(true);
        $faits = 0;
        $abandon = date('Y-m-d H:i:s', time() - (int) self::reglage('abandon_jours') * 86400);
        foreach (Db::run('SELECT id, membre_id FROM imports WHERE etat = ? AND maj_le < ?', ['en_cours', $abandon])->fetchAll() as $i) {
            self::arreter((int) $i['membre_id'], (int) $i['id'], 'Import arrêté : resté sans suite trop longtemps.');
        }
        foreach (Db::run('SELECT id FROM imports WHERE etat = ? ORDER BY cree_le, id', ['en_cours'])->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $reste = (float) $lot['secondes'] - (microtime(true) - $debut);
            if ($reste <= 0) {
                break;
            }
            $r = self::avancer((int) $id, ['titres' => (int) $lot['titres'], 'lignes' => (int) $lot['lignes'], 'secondes' => $reste]);
            $faits += $r['lignes'];
            if ($r['panne']) {
                break;
            }
        }
        return $faits . ' ligne(s) importée(s), ' . self::purger() . ' import(s) ancien(s) supprimé(s)';
    }

    /** Imports finis depuis config import.conservation_jours, et réponses de TMDB aussi anciennes, supprimés. */
    public static function purger(): int
    {
        $limite = date('Y-m-d H:i:s', time() - (int) self::reglage('conservation_jours') * 86400);
        Db::run('DELETE FROM import_cache WHERE cree_le < ?', [$limite]);
        return Db::run('DELETE FROM imports WHERE etat <> ? AND fini_le IS NOT NULL AND fini_le < ?', ['en_cours', $limite])->rowCount();
    }

    // ---------------------------------------------------------------- choix du membre

    /**
     * Titres « à vérifier » tranchés par le membre : $choix titre_id => identifiant TMDB d'un candidat, ou « aucun ».
     * Seuls les titres de son import en cours et les candidats proposés sont acceptés ; le reste est ignoré.
     * @param array<mixed> $choix
     * @return int titres tranchés
     */
    public static function choisir(int $membre, array $choix): int
    {
        $import = self::enCours($membre);
        if ($import === null) {
            return 0;
        }
        $n = 0;
        foreach ($choix as $titreId => $valeur) {
            if (!is_int($titreId) || $titreId < 1 || !is_string($valeur)) {
                continue;
            }
            $t = Db::run('SELECT * FROM import_titres WHERE id = ? AND import_id = ? AND etat = ?', [(int) $titreId, $import['id'], 'a_verifier'])->fetch();
            if (!$t) {
                continue;
            }
            if ($valeur === 'aucun') {
                self::ecarter((int) $t['id'], 'ecarte', 'Aucun des titres proposés retenu.');
                $n++;
                continue;
            }
            $ids = array_map(static fn (array $c): int => (int) $c['id'], self::candidats($t));
            if (preg_match('/^[1-9][0-9]{0,9}$/', $valeur) === 1 && in_array((int) $valeur, $ids, true)) {
                Db::run('UPDATE import_titres SET etat = ?, tmdb_id = ? WHERE id = ? AND etat = ?', ['trouve', (int) $valeur, $t['id'], 'a_verifier']);
                $n++;
            }
        }
        if ($n > 0) {
            Db::run('UPDATE imports SET maj_le = ? WHERE id = ?', [now(), $import['id']]);
            self::terminerSiFini((int) $import['id']);
        }
        return $n;
    }

    /** Arrête l'import en cours du membre : lignes pas encore traitées non importées, ce qui est fait reste. */
    public static function arreter(int $membre, int $id, string $raison = 'Import arrêté avant cette ligne.'): bool
    {
        return Db::transaction(static function () use ($membre, $id, $raison): bool {
            $n = Db::run('UPDATE imports SET etat = ?, fini_le = ?, maj_le = ?, verrou_le = NULL WHERE id = ? AND membre_id = ? AND etat = ?', ['arrete', now(), now(), $id, $membre, 'en_cours'])->rowCount();
            if ($n !== 1) {
                return false;
            }
            Db::run('UPDATE import_lignes SET etat = ?, raison = ? WHERE import_id = ? AND etat = ?', ['non_importe', $raison, $id, 'attente']);
            return true;
        });
    }

    // ---------------------------------------------------------------- compte rendu

    /**
     * Où en est un import : lignes par état, titres à vérifier (avec candidats), titres non importés (avec la raison).
     * @param array<string, mixed> $import
     * @return array<string, mixed>
     */
    public static function bilan(array $import, int $maxListe = 50): array
    {
        $id = (int) $import['id'];
        $etats = array_fill_keys(array_keys(self::ETATS_LIGNE), 0);
        foreach (Db::run('SELECT etat, COUNT(*) AS n FROM import_lignes WHERE import_id = ? GROUP BY etat', [$id])->fetchAll() as $r) {
            $etats[(string) $r['etat']] = (int) $r['n'];
        }
        $etats['deja'] += (int) $import['nb_deja'];
        $titresEtat = [];
        foreach (Db::run('SELECT etat, COUNT(*) AS n FROM import_titres WHERE import_id = ? GROUP BY etat', [$id])->fetchAll() as $r) {
            $titresEtat[(string) $r['etat']] = (int) $r['n'];
        }
        $aVerifier = array_map(static fn (array $t): array => $t + ['choix' => self::candidats($t)],
            Db::run('SELECT * FROM import_titres WHERE import_id = ? AND etat = ? ORDER BY id LIMIT ' . $maxListe, [$id, 'a_verifier'])->fetchAll());
        $nonImportes = Db::run('SELECT t.titre, t.annee, t.media, l.raison, COUNT(*) AS n, MIN(l.saison) AS saison, MIN(l.episode) AS episode FROM import_lignes l JOIN import_titres t ON t.id = l.titre_id'
            . ' WHERE l.import_id = ? AND l.etat = ? GROUP BY t.id, t.titre, t.annee, t.media, l.raison ORDER BY t.titre LIMIT ' . $maxListe, [$id, 'non_importe'])->fetchAll();
        $nbNonImportes = (int) Db::run('SELECT COUNT(*) FROM (SELECT 1 FROM import_lignes WHERE import_id = ? AND etat = ? GROUP BY titre_id, raison) x', [$id, 'non_importe'])->fetchColumn();
        $total = (int) $import['nb_lignes'];
        $faites = $total - $etats['attente'];
        // Travail que « Continuer » peut faire : titres à rapprocher, lignes de titres reconnus (pas celles des titres à vérifier).
        $reste = (int) Db::run('SELECT COUNT(*) FROM import_lignes l JOIN import_titres t ON t.id = l.titre_id WHERE l.import_id = ? AND l.etat = ? AND t.etat IN (?, ?)', [$id, 'attente', 'a_chercher', 'trouve'])->fetchColumn();
        return [
            'lignes' => $etats,
            'titres' => $titresEtat,
            'a_chercher' => $titresEtat['a_chercher'] ?? 0,
            'a_verifier' => $aVerifier,
            'nb_a_verifier' => $titresEtat['a_verifier'] ?? 0,
            'non_importes' => $nonImportes,
            'nb_non_importes' => $nbNonImportes,
            'part' => $total > 0 ? (int) floor(100 * $faites / $total) : 100,
            'faites' => $faites,
            'reste' => $reste,
        ];
    }

    /** Résumé des imports du membre pour l'export de son compte (RGPD art. 15 et 20). @return list<array<string, mixed>> */
    public static function exporter(int $membre): array
    {
        return Db::run('SELECT source, fichiers, etat, nb_lignes, nb_titres, nb_deja, cree_le, fini_le FROM imports WHERE membre_id = ? ORDER BY id', [$membre])->fetchAll();
    }

    // ---------------------------------------------------------------- rapprochement

    /**
     * Décision sur les résultats de TMDB, sans rien deviner : un seul résultat possible => trouve ; plusieurs =>
     * a_verifier (candidats) ; aucun => introuvable.
     * @param list<array{id: int, titre: string, titre_original: string, annee: ?int}> $resultats
     * @return array{etat: string, id?: int, candidats?: list<array{id: int, titre: string, annee: ?int}>}
     */
    public static function decider(string $titre, ?int $annee, array $resultats, int $ecart = 1, int $max = 5): array
    {
        $n = self::normaliser($titre);
        $exact = static fn (array $r): bool => $n !== '' && (self::normaliser($r['titre']) === $n || self::normaliser($r['titre_original']) === $n);
        $choisir = static function (array $liste) use ($max): array {
            $liste = array_values($liste);
            return count($liste) === 1 ? ['etat' => 'trouve', 'id' => (int) $liste[0]['id']] : self::aVerifier($liste, $max);
        };
        if ($annee !== null) {
            $memeAnnee = array_filter($resultats, static fn (array $r): bool => $r['annee'] === $annee);
            $exacts = array_filter($memeAnnee, $exact);
            if ($exacts !== []) {
                return $choisir($exacts);
            }
            if ($memeAnnee !== []) {
                return $choisir($memeAnnee);
            }
            // Année voisine (date de sortie différente d'un pays à l'autre) : jamais retenue seule, toujours à vérifier.
            $proches = array_values(array_filter($resultats, static fn (array $r): bool => $r['annee'] !== null && abs($r['annee'] - $annee) <= $ecart));
            return $proches !== [] ? self::aVerifier($proches, $max) : ['etat' => 'introuvable'];
        }
        $exacts = array_filter($resultats, $exact);
        if ($exacts !== []) {
            return $choisir($exacts);
        }
        return $resultats !== [] ? self::aVerifier($resultats, $max) : ['etat' => 'introuvable'];
    }

    /** Titre comparable : minuscules, sans accents ni ponctuation, espaces réduits. */
    public static function normaliser(string $titre): string
    {
        $t = mb_strtolower($titre);
        $t = strtr($t, ['à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o', 'œ' => 'oe',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss', '&' => ' and ']);
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t));
    }

    /** @param array<string, mixed> $e entrée de Formats */
    private static function cleTitre(array $e): string
    {
        return $e['ext_id'] !== null
            ? $e['media'] . '|' . $e['ext_source'] . ':' . $e['ext_id']
            : $e['media'] . '|' . self::normaliser((string) $e['titre']) . '|' . ($e['annee'] ?? '');
    }

    /** @param list<array{id: int, titre: string, titre_original: string, annee: ?int}> $liste @return array<string, mixed> */
    private static function aVerifier(array $liste, int $max): array
    {
        return ['etat' => 'a_verifier', 'candidats' => array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'titre' => $r['titre'] !== '' ? $r['titre'] : $r['titre_original'], 'titre_original' => $r['titre_original'], 'annee' => $r['annee'],
        ], array_slice(array_values($liste), 0, $max))];
    }

    /** @param array<string, mixed> $t ligne de import_titres */
    private static function rapprocher(array $t): void
    {
        $media = (string) $t['media'];
        $titre = (string) $t['titre'];
        $annee = $t['annee'] !== null ? (int) $t['annee'] : null;
        $decision = null;
        if ($t['ext_source'] !== null && $t['ext_id'] !== null) {
            $id = self::enCache(['trouver', $media, $t['ext_source'], $t['ext_id']], static fn (): ?int => self::source()->trouver($media, (string) $t['ext_source'], (string) $t['ext_id']));
            if (is_int($id)) {
                $decision = ['etat' => 'trouve', 'id' => $id];
            }
        }
        if ($decision === null) {
            $resultats = self::enCache(['chercher', $media, $titre, $annee], static fn (): array => self::source()->chercher($media, $titre, $annee));
            if ($resultats === [] && $annee !== null) {
                $resultats = self::enCache(['chercher', $media, $titre, null], static fn (): array => self::source()->chercher($media, $titre, null));
            }
            $decision = self::decider($titre, $annee, (array) $resultats, (int) self::reglage('ecart_annee'), (int) self::reglage('candidats'));
        }
        if ($decision['etat'] === 'introuvable') {
            self::ecarter((int) $t['id'], 'introuvable', $media === 'film' ? 'Film introuvable chez TMDB.' : 'Série introuvable chez TMDB.');
            return;
        }
        Db::run('UPDATE import_titres SET etat = ?, tmdb_id = ?, candidats = ? WHERE id = ? AND etat = ?', [
            $decision['etat'], $decision['id'] ?? null, isset($decision['candidats']) ? json_encode($decision['candidats'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null, $t['id'], 'a_chercher',
        ]);
    }

    /**
     * Réponse de TMDB gardée config import.conservation_jours (même demande : aucun nouvel appel).
     * @param list<mixed> $demande
     */
    private static function enCache(array $demande, callable $appel): mixed
    {
        $cle = hash('sha256', json_encode($demande, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $limite = date('Y-m-d H:i:s', time() - (int) self::reglage('conservation_jours') * 86400);
        $garde = Db::run('SELECT reponse FROM import_cache WHERE cle = ? AND cree_le >= ?', [$cle, $limite])->fetchColumn();
        if (is_string($garde)) {
            return json_decode($garde, true, 16, JSON_THROW_ON_ERROR)['r'] ?? null;
        }
        $r = $appel();
        Db::run('DELETE FROM import_cache WHERE cle = ?', [$cle]);
        Db::run('INSERT INTO import_cache (cle, reponse, cree_le) VALUES (?, ?, ?)', [$cle, json_encode(['r' => $r], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), now()]);
        return $r;
    }

    /** Titre écarté (introuvable, ou aucun candidat retenu) : ses lignes en attente ne sont pas importées. */
    private static function ecarter(int $titreId, string $etat, string $raison): void
    {
        Db::transaction(static function () use ($titreId, $etat, $raison): void {
            Db::run('UPDATE import_titres SET etat = ? WHERE id = ?', [$etat, $titreId]);
            Db::run('UPDATE import_lignes SET etat = ?, raison = ? WHERE titre_id = ? AND etat = ?', ['non_importe', $raison, $titreId, 'attente']);
        });
    }

    /** @param array<string, mixed> $t @return list<array{id: int, titre: string, titre_original?: string, annee: ?int}> */
    private static function candidats(array $t): array
    {
        if (!is_string($t['candidats'] ?? null)) {
            return [];
        }
        $c = json_decode($t['candidats'], true);
        return is_array($c) ? array_values(array_filter($c, static fn (mixed $x): bool => is_array($x) && is_int($x['id'] ?? null))) : [];
    }

    // ---------------------------------------------------------------- application au suivi

    /** @param array<string, mixed> $l ligne de import_lignes avec media, tmdb_id et titre de son titre */
    private static function appliquer(int $membre, array $l): void
    {
        $empreinte = (string) $l['empreinte'];
        if (Db::run('SELECT 1 FROM import_faits WHERE membre_id = ? AND empreinte = ?', [$membre, $empreinte])->fetchColumn() !== false) {
            self::marquer($membre, $l, 'deja', null);
            return;
        }
        $media = (string) $l['media'];
        $tmdb = (int) $l['tmdb_id'];
        // Clé d'idempotence du suivi tirée de l'empreinte : une ligne rejouée après un arrêt brutal ne fait qu'un effet.
        $cle = substr(hash('sha256', 'import|' . $membre . '|' . $empreinte), 0, 32);
        $date = is_string($l['vu_le']) ? $l['vu_le'] : null;
        [$etat, $raison] = match ((string) $l['sorte']) {
            'vu' => $date === null ? ['non_importe', 'Date de visionnage absente du fichier.'] : ($media === 'film'
                ? self::filmVu($membre, $tmdb, (bool) $l['revu'], $date, $cle)
                : self::episodeVu($membre, $tmdb, (int) $l['saison'], (int) $l['episode'], (bool) $l['revu'], $date, $cle)),
            'a_voir' => self::aVoir($membre, $media, $tmdb, $cle),
            'note' => self::note($membre, $media, $tmdb, (int) $l['note']),
            default => ['non_importe', 'Ligne non reconnue.'],
        };
        self::marquer($membre, $l, $etat, $raison);
    }

    /** @return array{0: string, 1: ?string} */
    private static function filmVu(int $membre, int $tmdb, bool $revu, string $date, string $cle): array
    {
        $fois = (int) Db::run('SELECT COUNT(*) FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, 'film', $tmdb])->fetchColumn();
        if (!$revu && $fois > 0) {
            return ['deja', null];
        }
        $r = Suivi::cocher($membre, ['media' => 'film', 'tmdb' => $tmdb, 'portee' => 'film', 'saison' => null, 'episode' => null, 'revu' => true, 'cle' => $cle, 'le' => $date]);
        return self::resultat($r, 'Film introuvable chez TMDB.');
    }

    /** @return array{0: string, 1: ?string} */
    private static function episodeVu(int $membre, int $tmdb, int $saison, int $episode, bool $revu, string $date, string $cle): array
    {
        $r = Suivi::cocher($membre, ['media' => 'serie', 'tmdb' => $tmdb, 'portee' => 'episode', 'saison' => $saison, 'episode' => $episode, 'revu' => $revu, 'cle' => $cle, 'le' => $date]);
        if ($r['etat'] === 'confirmer') {
            return ['deja', null]; // déjà coché dans le passage en cours, et la ligne n'est pas un revisionnage
        }
        return self::resultat($r, 'Épisode ' . Suivi::code($saison, $episode) . ' inconnu chez TMDB.');
    }

    /** @return array{0: string, 1: ?string} */
    private static function aVoir(int $membre, string $media, int $tmdb, string $cle): array
    {
        if (Suivi::ligne($membre, $media, $tmdb) !== null) {
            return ['deja', null];
        }
        return self::resultat(Suivi::changerStatut($membre, $media, $tmdb, 'a_voir', $cle), 'Titre introuvable chez TMDB.');
    }

    /** @return array{0: string, 1: ?string} */
    private static function note(int $membre, string $media, int $tmdb, int $note): array
    {
        $ligne = Suivi::ligne($membre, $media, $tmdb);
        if ($ligne === null) {
            return ['non_importe', 'Note d\'un titre absent de ta liste.'];
        }
        if ($ligne['note'] !== null) {
            return ['deja', null]; // la note posée dans Kinzo est gardée
        }
        $r = Suivi::noter($membre, $media, $tmdb, $note);
        return $r['etat'] === 'ok' ? ['importe', null] : ['non_importe', $r['message']];
    }

    /** @param array<string, mixed> $r résultat de Suivi @return array{0: string, 1: ?string} */
    private static function resultat(array $r, string $introuvable): array
    {
        return match ($r['etat']) {
            'ok', 'deja' => ['importe', null], // deja : même clé, ligne déjà appliquée avant un arrêt brutal
            'introuvable' => ['non_importe', $introuvable],
            default => ['non_importe', is_string($r['message'] ?? null) ? $r['message'] : 'Refusé par le suivi.'],
        };
    }

    /** @param array<string, mixed> $l */
    private static function marquer(int $membre, array $l, string $etat, ?string $raison): void
    {
        Db::transaction(static function () use ($membre, $l, $etat, $raison): void {
            if ($etat !== 'non_importe' && Db::run('SELECT 1 FROM import_faits WHERE membre_id = ? AND empreinte = ?', [$membre, $l['empreinte']])->fetchColumn() === false) {
                Db::run('INSERT INTO import_faits (membre_id, empreinte, fait_le) VALUES (?, ?, ?)', [$membre, $l['empreinte'], now()]);
            }
            Db::run('UPDATE import_lignes SET etat = ?, raison = ? WHERE id = ?', [$etat, $raison, $l['id']]);
        });
    }

    private static function terminerSiFini(int $id): void
    {
        $reste = (int) Db::run('SELECT COUNT(*) FROM import_lignes WHERE import_id = ? AND etat = ?', [$id, 'attente'])->fetchColumn()
            + (int) Db::run('SELECT COUNT(*) FROM import_titres WHERE import_id = ? AND etat IN (?, ?)', [$id, 'a_chercher', 'a_verifier'])->fetchColumn();
        if ($reste === 0) {
            Db::run('UPDATE imports SET etat = ?, fini_le = ? WHERE id = ? AND etat = ?', ['termine', now(), $id, 'en_cours']);
        }
    }
}
