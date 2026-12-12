<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Oeuvres;

/**
 * Source des fiches : réponses brutes de l'API v3 de TMDB (tableaux décodés du JSON).
 * null : l'œuvre n'existe pas chez TMDB (404). Panne, délai dépassé, clé refusée : SourceIndisponible.
 * Les tests fournissent une fausse source : aucun appel réseau.
 */
interface Source
{
    /** @return array<string, mixed> page de résultats (page, total_pages, results) ; $type : tout, film, serie */
    public function recherche(string $texte, string $type, int $page): array;

    /** @return array<string, mixed> tendances de la semaine (results) ; $media : film ou serie */
    public function tendances(string $media): array;

    /** @return array<string, mixed> titres les plus connus, les plus notés d'abord (results) ; $media : film ou serie */
    public function connus(string $media): array;

    /** @return array<string, mixed> titres recommandés pour une œuvre (results) ; $media : film ou serie */
    public function recommandations(string $media, int $id): array;

    /**
     * @return ?array<string, mixed> fiche, avec credits, images (fonds sans texte, affiches), videos,
     * release_dates, recommendations et keywords
     */
    public function film(int $id): ?array;

    /** @return ?array<string, mixed> fiche, avec credits, images, videos, content_ratings, recommendations et keywords */
    public function serie(int $id): ?array;

    /** @return ?array<string, mixed> saga (collection) de films : nom et films (parts) ; null si inconnue */
    public function collection(int $id): ?array;

    /**
     * Découverte sans texte tapé (/discover) : $media film ou serie, $filtres parmi sort_by, with_genres, without_genres,
     * with_keywords, with_original_language, vote_count.gte, primary_release_date.gte et .lte, first_air_date.gte et .lte, page.
     * @param array<string, string|int> $filtres
     * @return array<string, mixed> page de résultats (page, total_pages, results)
     */
    public function decouvrir(string $media, array $filtres): array;

    /** @return ?array<string, mixed> */
    public function saison(int $serie, int $numero): ?array;

    /** Octets de l'image $chemin (ex. /abc.jpg) à la taille TMDB $taille (ex. w185), null si absente. */
    public function image(string $chemin, string $taille): ?string;
}
