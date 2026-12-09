<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Defis;

use App\Communaute\ListesPerso;
use App\Communaute\Objets;
use App\Core\Db;
use App\Listes\Listes;

/**
 * Badges (F18 et F24, décision du 2026-12-07) : paliers de 25, 50 et 100 % (Listes::PALIERS) atteints sur un défi
 * rejoint, un Incontournable, ou une liste perso (les siennes et celles en favori, d'au moins badges.liste_min_titres
 * titres). Un badge se gagne une fois et se garde : la liste qui change, le défi supprimé ou quitté ne l'enlèvent pas.
 * Attribués à la lecture (actualiser : pages des défis, profil), d'après les progressions calculées : rien n'est saisi.
 * Montrés selon le lecteur : un badge de défi ou de liste d'un membre n'apparaît aux autres que si l'objet leur est
 * visible (jamais le nom d'une liste privée) ; son titulaire voit tous les siens.
 */
final class Badges
{
    public const SORTES = ['defi_kinzo' => 'Défi', 'defi' => 'Défi', 'incontournable' => 'Incontournable', 'liste' => 'Liste'];

    /**
     * Badges écrits par actualiser() pendant cette requête (« sorte|cle|palier ») : la page qui les montre les salue une
     * fois (moment fort, data-moment-nouveau dans defis/liste-badges).
     * @var array<string, true>
     */
    private static array $nouveaux = [];

    /** Vrai si l'un de ces paliers du badge vient d'être gagné dans cette requête. @param list<int> $paliers */
    public static function nouveau(string $sorte, string $cle, array $paliers): bool
    {
        foreach ($paliers as $palier) {
            if (isset(self::$nouveaux[$sorte . '|' . $cle . '|' . $palier])) {
                return true;
            }
        }
        return false;
    }

    /** Badges manquants de $membre écrits (une ligne par palier atteint). Renvoie le nombre de badges gagnés. */
    public static function actualiser(int $membre): int
    {
        $atteints = [];
        $rejoints = Defis::rejoints($membre);
        Progression::preparer($membre, $rejoints);
        foreach ($rejoints as $d) {
            $p = Progression::calculer($membre, $d);
            foreach (Listes::PALIERS as $palier) {
                if ($p['part'] >= $palier) {
                    $atteints[] = [$d['origine'] === 'kinzo' ? 'defi_kinzo' : 'defi', $d['origine'] === 'kinzo' ? $d['slug'] : (string) $d['id'], $palier, $d['nom']];
                }
            }
        }
        foreach (Listes::progressions($membre) as $slug => $p) {
            $def = Listes::definition($slug);
            if ($def === null || $p['total'] === 0) {
                continue;
            }
            $part = Listes::palier($p['vus'], $p['total'])['part'];
            foreach (Listes::PALIERS as $palier) {
                if ($part >= $palier) {
                    $atteints[] = ['incontournable', $slug, $palier, (string) $def['nom']];
                }
            }
        }
        $ids = array_map('intval', Db::run('SELECT id FROM listes_perso WHERE membre_id = ? UNION SELECT objet_id FROM favoris WHERE membre_id = ? AND sorte = ?', [$membre, $membre, 'liste'])->fetchAll(\PDO::FETCH_COLUMN));
        $min = (int) config('defis.badges.liste_min_titres', 10);
        foreach (ListesPerso::progressions($membre, $ids) as $id => $p) {
            $o = Objets::decrire('liste', $id, $membre);
            if ($o === null || $p['total'] < $min) {
                continue;
            }
            $part = Listes::palier($p['vus'], $p['total'])['part'];
            foreach (Listes::PALIERS as $palier) {
                if ($part >= $palier) {
                    $atteints[] = ['liste', (string) $id, $palier, (string) $o['nom']];
                }
            }
        }
        if ($atteints === []) {
            return 0;
        }
        $deja = [];
        foreach (Db::run('SELECT sorte, cle, palier FROM badges WHERE membre_id = ?', [$membre])->fetchAll() as $b) {
            $deja[$b['sorte'] . '|' . $b['cle'] . '|' . $b['palier']] = true;
        }
        $n = 0;
        foreach ($atteints as [$sorte, $cle, $palier, $nom]) {
            if (isset($deja[$sorte . '|' . $cle . '|' . $palier])) {
                continue;
            }
            try {
                Db::run('INSERT INTO badges (membre_id, sorte, cle, palier, nom, obtenu_le) VALUES (?, ?, ?, ?, ?, ?)', [$membre, $sorte, $cle, $palier, mb_substr($nom, 0, 120), now()]);
                self::$nouveaux[$sorte . '|' . $cle . '|' . $palier] = true;
                $n++;
            } catch (\PDOException) {
                // Deux lectures simultanées : la clé primaire a gardé la première.
            }
            $deja[$sorte . '|' . $cle . '|' . $palier] = true;
        }
        return $n;
    }

    /**
     * Badges de $membre que $lecteur peut voir, le palier le plus haut seulement par objet, du plus récent au plus ancien.
     * @return list<array{sorte: string, cle: string, palier: int, nom: string, obtenu_le: string, adresse: ?string, paliers: list<int>}>
     */
    public static function duMembre(int $membre, int $lecteur): array
    {
        $parObjet = [];
        foreach (Db::run('SELECT sorte, cle, palier, nom, obtenu_le FROM badges WHERE membre_id = ? ORDER BY obtenu_le DESC, palier DESC', [$membre])->fetchAll() as $b) {
            $k = $b['sorte'] . '|' . $b['cle'];
            if (!isset($parObjet[$k])) {
                $parObjet[$k] = ['sorte' => (string) $b['sorte'], 'cle' => (string) $b['cle'], 'palier' => (int) $b['palier'], 'nom' => (string) $b['nom'], 'obtenu_le' => (string) $b['obtenu_le'], 'paliers' => []];
            }
            $parObjet[$k]['palier'] = max($parObjet[$k]['palier'], (int) $b['palier']);
            $parObjet[$k]['paliers'][] = (int) $b['palier'];
        }
        $sortie = [];
        foreach ($parObjet as $b) {
            $adresse = match ($b['sorte']) {
                'defi_kinzo' => Defis::kinzo($b['cle']) !== null ? '/defis/' . $b['cle'] . '/' : null,
                'incontournable' => Listes::definition($b['cle']) !== null ? '/incontournables/' . $b['cle'] . '/' : null,
                default => self::objet($b['sorte'], (int) $b['cle'], $lecteur)['adresse'] ?? null,
            };
            // Défi ou liste d'un membre : visible du lecteur, sinon seulement de son titulaire (nom gardé, sans lien).
            if (in_array($b['sorte'], ['defi', 'liste'], true) && $adresse === null && $lecteur !== $membre) {
                continue;
            }
            sort($b['paliers']);
            $sortie[] = $b + ['adresse' => $adresse];
        }
        return $sortie;
    }

    /** @return ?array<string, mixed> */
    private static function objet(string $sorte, int $id, int $lecteur): ?array
    {
        $o = Objets::decrire($sorte, $id, $lecteur);
        return $o !== null && !$o['masque'] ? $o : null;
    }

    /** @return list<array{sorte: string, cle: string, palier: int, nom: string, obtenu_le: string}> export du compte */
    public static function exporter(int $membre): array
    {
        return array_map(static fn (array $b): array => ['sorte' => (string) $b['sorte'], 'cle' => (string) $b['cle'], 'palier' => (int) $b['palier'], 'nom' => (string) $b['nom'], 'obtenu_le' => (string) $b['obtenu_le']],
            Db::run('SELECT sorte, cle, palier, nom, obtenu_le FROM badges WHERE membre_id = ? ORDER BY obtenu_le, sorte, cle, palier', [$membre])->fetchAll());
    }
}
