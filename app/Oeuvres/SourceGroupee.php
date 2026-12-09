<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Oeuvres;

/**
 * Source qui sait regrouper ses lectures : saison jointe à la fiche d'une série (un appel au lieu de deux), images lues
 * en parallèle ; et relire une saison dans une autre langue. Facultative : une source qui ne l'a pas (fausses sources
 * des tests) est lue appel par appel, en français seulement.
 */
interface SourceGroupee
{
    /**
     * Fiche d'une série comme Source::serie(), avec les épisodes des saisons $numeros joints (append_to_response
     * season/N), chacun sous la clé « season/N » ; null si la série n'existe pas.
     * @param list<int> $numeros
     * @return ?array<string, mixed>
     */
    public function serieAvecSaisons(int $id, array $numeros): ?array;

    /**
     * Octets de plusieurs images à la même taille, lues en parallèle, par chemin ; null pour une image absente.
     * TMDB muet : SourceIndisponible.
     * @param list<string> $chemins
     * @return array<string, ?string>
     */
    public function images(array $chemins, string $taille): array;

    /**
     * Saison comme Source::saison(), dans la langue $langue (ex. en-US) au lieu de celle de la configuration.
     * @return ?array<string, mixed>
     */
    public function saisonEnLangue(int $serie, int $numero, string $langue): ?array;
}
