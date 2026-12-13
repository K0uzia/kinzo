<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Avis\Publics;
use App\Core\Db;
use App\Oeuvres\Catalogue;

/**
 * Objets du contenu des membres : un objet est une sorte et un identifiant, le même pour les favoris, les votes et les
 * signalements. Chaque sorte s'enregistre ici avec ce qu'elle sait faire :
 *   decrire(int $id, int $lecteur): ?array  ce que $lecteur peut en voir (null : rien, même réponse qu'un objet inconnu)
 *   masquer(int $id, string $raison): bool, retablir(int $id): bool, masques(): list<int>  (contenu public seulement)
 * Sortes connues : film et serie (œuvres de TMDB, favoris seulement), liste (ListesPerso), avis (avis publics des fiches,
 * App\Avis\Publics : signalements et modération seulement, migration 530). Les défis (F24) s'ajoutent par
 * Objets::enregistrer('defi', [...]) dans leurs routes, sans rien changer ici.
 * Description : sorte, id, nom, adresse, type (film, serie, anime, liste…), auteur (id du membre, null pour une œuvre),
 * public (contenu public d'un membre : votes et signalements permis), masque, raison (du masquage), texte (description).
 */
final class Objets
{
    /** Sortes qu'un membre peut mettre en favori, voter ou signaler (listes blanches des contraintes CHECK). */
    public const FAVORIS = ['film', 'serie', 'liste', 'defi'];
    public const PUBLICS = ['liste', 'defi'];
    /** Sortes qui se signalent et se modèrent : le contenu public, et les avis publics des fiches (sans vote ni favori). */
    public const SIGNALABLES = ['liste', 'defi', 'avis'];
    public const ID = '/^[1-9][0-9]{0,9}$/';
    /** Libellé d'une sorte, au singulier et dans une phrase (« ta liste »). */
    public const LIBELLES = ['film' => 'film', 'serie' => 'série', 'anime' => 'anime', 'liste' => 'liste', 'defi' => 'défi', 'avis' => 'avis'];

    /** @var array<string, array<string, callable>> */
    private static array $sortes = [];

    /** @param array<string, callable> $capacites */
    public static function enregistrer(string $sorte, array $capacites): void
    {
        self::$sortes[$sorte] = $capacites;
    }

    /** @return list<string> sortes enregistrées qui se modèrent (masquer, rétablir) */
    public static function moderables(): array
    {
        self::initialiser();
        return array_keys(array_filter(self::$sortes, static fn (array $c): bool => isset($c['masquer'], $c['retablir'], $c['masques'])));
    }

    /** @return ?array<string, mixed> ce que $lecteur voit de l'objet, null s'il n'existe pas ou ne lui est pas ouvert */
    public static function decrire(string $sorte, int $id, int $lecteur): ?array
    {
        self::initialiser();
        $c = self::$sortes[$sorte]['decrire'] ?? null;
        return $c !== null && $id > 0 ? $c($id, $lecteur) : null;
    }

    public static function masquer(string $sorte, int $id, string $raison): bool
    {
        self::initialiser();
        $c = self::$sortes[$sorte]['masquer'] ?? null;
        return $c !== null && $c($id, $raison);
    }

    public static function retablir(string $sorte, int $id): bool
    {
        self::initialiser();
        $c = self::$sortes[$sorte]['retablir'] ?? null;
        return $c !== null && $c($id);
    }

    /** @return list<array{sorte: string, id: int}> contenus masqués, toutes sortes */
    public static function masques(): array
    {
        self::initialiser();
        $sortie = [];
        foreach (self::$sortes as $sorte => $c) {
            foreach (isset($c['masques']) ? $c['masques']() : [] as $id) {
                $sortie[] = ['sorte' => $sorte, 'id' => (int) $id];
            }
        }
        return $sortie;
    }

    /** Objet disparu (liste supprimée) : ses favoris, votes et signalements partent ; le journal de modération reste. */
    public static function oublier(string $sorte, int $id): void
    {
        Db::run('DELETE FROM favoris WHERE sorte = ? AND objet_id = ?', [$sorte, $id]);
        Db::run('DELETE FROM votes WHERE sorte = ? AND objet_id = ?', [$sorte, $id]);
        Db::run('DELETE FROM signalements WHERE sorte = ? AND objet_id = ?', [$sorte, $id]);
    }

    /** Sorte et identifiant postés, validés en liste blanche ; null sinon. @param array<mixed> $src @param list<string> $sortes @return ?array{0: string, 1: int} */
    public static function poste(array $src, array $sortes): ?array
    {
        $sorte = $src['sorte'] ?? null;
        $id = $src['id'] ?? null;
        if (!is_string($sorte) || !in_array($sorte, $sortes, true) || !is_string($id) || preg_match(self::ID, $id) !== 1) {
            return null;
        }
        return [$sorte, (int) $id];
    }

    private static function initialiser(): void
    {
        if (isset(self::$sortes['liste'])) {
            return;
        }
        foreach (['film', 'serie'] as $media) {
            self::$sortes[$media] ??= ['decrire' => static fn (int $id, int $lecteur): ?array => self::oeuvre($media, $id)];
        }
        self::$sortes['liste'] = [
            'decrire' => static fn (int $id, int $lecteur): ?array => ListesPerso::decrire($id, $lecteur),
            'masquer' => static fn (int $id, string $raison): bool => ListesPerso::masquer($id, $raison),
            'retablir' => static fn (int $id): bool => ListesPerso::retablir($id),
            'masques' => static fn (): array => ListesPerso::masquees(),
        ];
        self::$sortes['avis'] ??= [
            'decrire' => static fn (int $id, int $lecteur): ?array => Publics::decrire($id, $lecteur),
            'masquer' => static fn (int $id, string $raison): bool => Publics::masquer($id, $raison),
            'retablir' => static fn (int $id): bool => Publics::retablir($id),
            'masques' => static fn (): array => Publics::masques(),
        ];
    }

    /** Œuvre du cache des fiches (ouverte au moins une fois) ; null si TMDB ne l'a pas ou si elle est sortie du cache. @return ?array<string, mixed> */
    private static function oeuvre(string $media, int $tmdb): ?array
    {
        $o = Db::run('SELECT id, media, type, titre, affiche, fond, annee, langue, genres FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdb])->fetch();
        if (!$o) {
            return null;
        }
        return [
            'sorte' => $media, 'id' => $tmdb, 'nom' => (string) $o['titre'], 'type' => (string) $o['type'],
            'adresse' => Catalogue::lien((string) $o['type'], $tmdb), 'auteur' => null, 'public' => false, 'masque' => false,
            'raison' => null, 'texte' => null, 'oeuvre_id' => (int) $o['id'], 'affiche' => is_string($o['affiche']) ? $o['affiche'] : null,
            'fond' => is_string($o['fond']) ? $o['fond'] : null, 'annee' => $o['annee'] !== null ? (int) $o['annee'] : null, 'langue' => $o['langue'],
            // Type de rangement (film anime en anime) et seconde étiquette Anime d'un film anime (décision du 2026-12-13).
            'rangement' => Catalogue::rangement($o), 'filmAnime' => Catalogue::estFilmAnime($o),
        ];
    }
}
