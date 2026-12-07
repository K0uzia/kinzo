<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Recap;

use App\Avis\Avis;
use App\Core\HttpException;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Social\Amis;
use App\Social\Profils;

/**
 * Pages du récap annuel (F19) : /stats/recap/{annee}/ (le membre) et /@{pseudo}/recap/{annee}/ (un autre membre, selon
 * la visibilité de son profil, règle de /@pseudo/stats/ : App\Social\Profils::visible). Réservées aux comptes (visiteur
 * renvoyé vers la connexion), noindex, jamais en cache. Année : quatre chiffres ; une année future est une 404.
 * Profil invisible : même 404 que /@pseudo/ (Profils::INTROUVABLE), rien ne révèle le compte.
 */
final class RecapController
{
    /** GET /stats/recap/{annee}/ */
    public static function moi(string $annee): void
    {
        $membre = self::membre();
        $a = self::annee($annee);
        self::page((int) $membre['id'], (string) $membre['pseudo'], $a, true, true,
            [['/', 'Accueil'], ['/stats/', 'Mes stats'], ['/stats/recap/' . $a . '/', 'Récap ' . $a]]);
    }

    /** GET /@{pseudo}/recap/{annee}/ */
    public static function ami(string $pseudo, string $annee): void
    {
        $membre = self::membre();
        $lecteur = (int) $membre['id'];
        // Le segment arrive décodé : seule la forme exacte d'un pseudo est cherchée.
        $p = preg_match(Amis::PSEUDO, $pseudo) === 1 ? Profils::visible($lecteur, $pseudo) : null;
        if ($p === null) {
            throw HttpException::notFound(Profils::INTROUVABLE);
        }
        $a = self::annee($annee);
        if ($p['id'] === $lecteur) {
            throw HttpException::redirect('/stats/recap/' . $a . '/');
        }
        $profil = '/@' . rawurlencode($p['pseudo']) . '/';
        self::page($p['id'], $p['pseudo'], $a, false, Avis::peutLire($lecteur, $p['id'], $p['visibilite']),
            [['/', 'Accueil'], [$profil, $p['pseudo']], [$profil . 'recap/' . $a . '/', 'Récap ' . $a]]);
    }

    /** @param list<array{0: string, 1: string}> $ariane */
    private static function page(int $membre, string $pseudo, int $annee, bool $moi, bool $notes, array $ariane): void
    {
        $etat = Recap::etat($annee);
        $recap = $etat === 'ouvert' ? Recap::calculer($membre, $annee, $moi, $notes, $pseudo) : ['ecrans' => [], 'fin' => null, 'minutes' => 0];
        View::render('recap/recap', [
            'title' => 'Récap ' . $annee . ($moi ? '' : ' de ' . $pseudo) . ' · Kinzo',
            'noindex' => true,
            'styles' => ['/assets/css/recap.css'],
            'scripts' => $recap['ecrans'] !== [] ? ['/assets/js/recap.js'] : [],
            'sansOnglets' => $recap['ecrans'] !== [],
            'ariane' => $ariane,
            'annee' => $annee,
            'etat' => $etat,
            'moi' => $moi,
            'pseudo' => $pseudo,
            'recap' => $recap,
        ], (string) config('app.layout', 'layout'));
    }

    private static function annee(string $brut): int
    {
        if (preg_match('/^(19|20)[0-9]{2}$/', $brut) !== 1 || Recap::etat((int) $brut) === 'futur') {
            throw HttpException::notFound('Ce récap n\'existe pas.');
        }
        return (int) $brut;
    }

    /** @return array<string, mixed> membre connecté, sinon redirection vers la connexion (retour sur cette page) */
    private static function membre(): array
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        $membre = MembreAuth::current();
        if ($membre !== null) {
            return $membre;
        }
        $retour = MembreController::retour($_SERVER['REQUEST_URI'] ?? null);
        throw HttpException::redirect(MembreMails::chemin('connexion/') . ($retour !== null ? '?retour=' . rawurlencode($retour) : ''));
    }
}
