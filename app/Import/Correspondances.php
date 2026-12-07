<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

/**
 * Rapprochement d'un titre de l'export avec TMDB. Panne, délai, clé absente : App\Oeuvres\SourceIndisponible.
 * Les tests fournissent une fausse source : aucun appel réseau.
 */
interface Correspondances
{
    /**
     * Recherche par titre, filtrée par année si elle est connue ; $media film ou serie.
     * @return list<array{id: int, titre: string, titre_original: string, annee: ?int}> 20 au plus, dans l'ordre de TMDB
     */
    public function chercher(string $media, string $titre, ?int $annee): array;

    /** Identifiant TMDB d'une œuvre d'après un identifiant externe ($source : tvdb ou imdb), null si TMDB ne le connaît pas. */
    public function trouver(string $media, string $source, string $id): ?int;

    /**
     * Saisons d'une série (F17) : identifiant interne de TMDB, numéro, épisodes annoncés ; [] si TMDB ne la connaît pas.
     * Sert à passer de l'identifiant de saison donné par la table AnimeAPI au numéro de saison.
     * @return list<array{id: int, numero: int, episodes: ?int}>
     */
    public function saisons(int $serie): array;
}
