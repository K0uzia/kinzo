<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Recap;

use App\Avis\Avis;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Social\Amis;
use App\Social\Profils;

/**
 * Pages du récap annuel (F19) : /stats/recap/{annee}/ (le membre) et /@{pseudo}/recap/{annee}/ (un autre membre, selon
 * son réglage « Qui voit mon récap » : Recap::peutVoir, moi seul au départ, indépendant du profil ; décision du
 * 2026-12-09). Réservées aux comptes (visiteur renvoyé vers la connexion), noindex, jamais en cache. Année : quatre
 * chiffres ; une année future est une 404. Récap fermé au lecteur : même 404 que /@pseudo/ (Profils::INTROUVABLE), rien
 * ne révèle le compte. POST /stats/recap/visibilite/ : le réglage, depuis le talon du profil.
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
        // Le segment arrive décodé : seule la forme exacte d'un pseudo est cherchée. Récap fermé au lecteur (son réglage,
        // indépendant du profil) : même 404 qu'un pseudo inconnu.
        $p = preg_match(Amis::PSEUDO, $pseudo) === 1 ? Amis::membre($pseudo) : null;
        if ($p === null || !Recap::peutVoir($lecteur, $p['id'])) {
            throw HttpException::notFound(Profils::INTROUVABLE);
        }
        $a = self::annee($annee);
        if ($p['id'] === $lecteur) {
            throw HttpException::redirect('/stats/recap/' . $a . '/');
        }
        $profil = '/@' . rawurlencode($p['pseudo']) . '/';
        // Profil fermé au lecteur (récap ouvert à tous, profil privé) : le fil d'Ariane ne mène pas vers une 404.
        $ariane = Profils::peutVoir($lecteur, $p['id'], $p['visibilite'])
            ? [['/', 'Accueil'], [$profil, $p['pseudo']], [$profil . 'recap/' . $a . '/', 'Récap ' . $a]]
            : [['/', 'Accueil'], [$profil . 'recap/' . $a . '/', 'Récap ' . $a . ' de ' . $p['pseudo']]];
        self::page($p['id'], $p['pseudo'], $a, false, Avis::peutLire($lecteur, $p['id'], $p['visibilite']), $ariane);
    }

    /** POST /stats/recap/visibilite/ (raccourci du talon, sur son profil) : « Qui voit mon récap ». Retour sur le talon. */
    public static function visibilite(): void
    {
        Csrf::check();
        $membre = self::membre();
        $choix = $_POST['recap_visibilite'] ?? null;
        if (Recap::choisirVisibilite((int) $membre['id'], $choix)) {
            Session::flash(match ($choix) {
                'amis' => 'C\'est noté : tes amis voient ton récap.',
                'membres' => 'C\'est noté : tous les membres peuvent voir ton récap.',
                default => 'C\'est noté : ton récap reste pour toi.',
            });
        } else {
            Session::flash('Choisis qui voit ton récap : toi seul, tes amis ou tous les membres.', 'error');
        }
        throw HttpException::redirect('/@' . rawurlencode((string) $membre['pseudo']) . '/#recap');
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
