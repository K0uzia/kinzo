<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Recap;

use App\Core\View;
use App\Membre\MembreAuth;
use App\Suivi\Durees;

/**
 * Blocs posés dans Mes stats (templates/suivi/stats.php) : « Les absurdes » (F18) et l'accès au récap annuel (F19).
 * Calculés pour le membre connecté ; vides sans compte ou sans donnée.
 */
final class Blocs
{
    /** « Les absurdes » pour la période de Mes stats (tout, annee, mois) ; cimetière et pile : l'état d'aujourd'hui. */
    public static function stats(string $periode, ?int $maintenant = null): string
    {
        $m = MembreAuth::current();
        if ($m === null) {
            return '';
        }
        $donnees = self::absurdes((int) $m['id'], $periode, $maintenant);
        return array_filter($donnees) === [] ? '' : View::capture('recap/absurdes', $donnees + ['periode' => $periode]);
    }

    /**
     * @return array{equivalences: list<array<string, string>>, binge: ?array<string, mixed>, terminee: ?array<string, mixed>,
     *   pays: ?array<string, mixed>, annee: ?array<string, mixed>, acteur: ?array<string, mixed>, cimetiere: ?array<string, mixed>, pile: ?array<string, mixed>}
     */
    public static function absurdes(int $membre, string $periode, ?int $maintenant = null): array
    {
        $t = $maintenant ?? time();
        $depuis = match ($periode) {
            'annee' => date('Y-01-01 00:00:00', $t),
            'mois' => date('Y-m-01 00:00:00', $t),
            default => null,
        };
        $vis = Durees::visionnages($membre, $depuis);
        $cimetiere = Absurdes::cimetiere($membre);
        $pile = Absurdes::pile($membre);
        return [
            'equivalences' => Absurdes::equivalences((int) array_sum(array_column($vis, 'duree'))),
            'binge' => Absurdes::binge($vis),
            'terminee' => Absurdes::plusLongueTerminee($membre, $depuis, null),
            'pays' => Absurdes::pays($vis),
            'annee' => Absurdes::annee($vis),
            'acteur' => Absurdes::acteur($vis),
            'cimetiere' => $cimetiere !== null && $cimetiere['minutes'] > 0 ? $cimetiere : null,
            'pile' => $pile !== null && $pile['minutes'] > 0 ? $pile : null,
        ];
    }

    /**
     * Accès au récap : en décembre (récap de l'année ouvert, avec des données), une carte mise en avant ; sinon les
     * années passées en liens. Vide sans aucune année ouverte.
     */
    public static function acces(?int $maintenant = null): string
    {
        $m = MembreAuth::current();
        if ($m === null) {
            return '';
        }
        $annees = Recap::annees((int) $m['id'], $maintenant);
        if ($annees === []) {
            return '';
        }
        $courante = (int) date('Y', $maintenant ?? time());
        $une = $annees[0] === $courante ? $courante : null;
        return View::capture('recap/acces', ['une' => $une, 'passees' => array_values(array_filter($annees, static fn (int $a): bool => $a !== $une))]);
    }
}
