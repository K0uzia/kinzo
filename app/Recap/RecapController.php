<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Recap;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Social\Profils;

/**
 * Pages du Wrapped (récap annuel, F19 ; nom du 2026-12-10). Le Wrapped d'un membre n'est visible que de lui (décision du
 * 2026-12-09) :
 * - /stats/wrapped/{annee}/ : le sien, réservé aux comptes (visiteur renvoyé vers la connexion) ;
 * - /wrapped/{jeton}/ : lien secret créé par le membre à la fin de son Wrapped (App\Recap\Liens), en lecture pour qui le
 *   reçoit, avec ou sans compte, sans aucune action (ni partage, ni lien) ; faux jeton, lien coupé ou remplacé : 404 ;
 * - POST /stats/wrapped/{annee}/lien/ et /stats/wrapped/{annee}/lien/couper/ : créer (l'ancien ne marche plus) ou couper
 *   le lien ; jeton CSRF et origine vérifiés ; JSON pour le script (recap-partage.js), sinon retour sur la fin.
 * Anciennes adresses : /stats/recap/{annee}/ et /recap/{jeton}/ en 301 vers les nouvelles (le jeton suit, sans jamais
 * partir dans un Referer) ; /@{pseudo}/recap/{annee}/ : son propre pseudo renvoie vers son Wrapped, tout autre cas (autre
 * membre, pseudo inconnu, visiteur) reçoit la même 404 qu'un profil introuvable, rien ne révèle le compte.
 * Toutes en noindex et jamais en cache (security.private_prefixes : /stats, /@, /wrapped, /recap). Année : quatre
 * chiffres ; une année future est une 404.
 */
final class RecapController
{
    /** GET /stats/wrapped/{annee}/ */
    public static function moi(string $annee): void
    {
        $membre = self::membre();
        $a = self::annee($annee);
        $id = (int) $membre['id'];
        $lien = null;
        if (Liens::actif()) {
            $garde = Liens::reprendre($a);
            $lien = ['annee' => $a, 'adresse' => $garde['jeton'] !== null ? Liens::adresse($garde['jeton']) : null, 'depuis' => Liens::depuis($id, $a), 'message' => $garde['message']];
        }
        self::page($id, (string) $membre['pseudo'], $a, true, true,
            [['/', 'Accueil'], ['/stats/', 'Mes stats'], [Recap::adresse($a), Recap::NOM . ' ' . $a]], $lien);
    }

    /** GET /@{pseudo}/recap/{annee}/ : son propre Wrapped seulement (renvoi), sinon 404 identique à un pseudo inconnu. */
    public static function ami(string $pseudo, string $annee): void
    {
        self::prive();
        $membre = MembreAuth::current();
        if ($membre === null || $pseudo !== (string) $membre['pseudo']) {
            throw HttpException::notFound(Profils::INTROUVABLE);
        }
        throw HttpException::redirect(Recap::adresse(self::annee($annee)));
    }

    /** GET /stats/recap/{annee}/ : ancienne adresse, 301 vers /stats/wrapped/{annee}/ (forme de l'année vérifiée). */
    public static function ancienne(string $annee): void
    {
        self::prive();
        throw HttpException::redirect(Recap::adresse(self::annee($annee)), 301);
    }

    /**
     * GET /recap/{jeton}/ : ancien lien secret, 301 vers /wrapped/{jeton}/ (même jeton, chemin du site). Seul un jeton de
     * la bonne forme suit ; sinon 404, comme un lien coupé. Referrer-Policy same-origin : le jeton ne part vers aucun
     * autre site.
     */
    public static function ancienLien(string $jeton): void
    {
        self::prive();
        header('Referrer-Policy: same-origin');
        if (!Liens::forme($jeton)) {
            throw HttpException::notFound();
        }
        throw HttpException::redirect(Liens::CHEMIN . $jeton . '/', 301);
    }

    /** GET /wrapped/{jeton}/ : Wrapped partagé par son membre, en lecture. */
    public static function partage(string $jeton): void
    {
        self::prive();
        // Page ouverte par un lien à jeton : le jeton ne part jamais vers un autre site par le Referer (rule lecons-securite).
        header('Referrer-Policy: same-origin');
        $l = Liens::lire($jeton);
        if ($l === null || Recap::etat($l['annee']) !== 'ouvert') {
            throw HttpException::notFound();
        }
        $membre = MembreAuth::current();
        $retour = $membre !== null ? ['/', 'Retour à l\'accueil'] : ['/', 'Découvrir Kinzo'];
        // Ni l'ami le plus compatible ni les notes (réservées aux amis) : seulement ce que le récap dit de son membre.
        self::page($l['id'], $l['pseudo'], $l['annee'], false, false,
            [['/', 'Accueil'], [Liens::CHEMIN . $jeton . '/', Recap::NOM . ' ' . $l['annee'] . ' de ' . $l['pseudo']]], null, $retour);
    }

    /** POST /stats/wrapped/{annee}/lien/ : nouveau lien secret (l'ancien ne marche plus). */
    public static function creerLien(string $annee): void
    {
        [$id, $a] = self::envoi($annee);
        $jeton = Liens::creer($id, $a);
        if (wants_json()) {
            json_response(['ok' => true, 'url' => Liens::adresse($jeton), 'message' => 'Lien créé.']);
        }
        Liens::garder($a, $jeton);
        throw HttpException::redirect(Recap::adresse($a) . '#ecran-fin');
    }

    /** POST /stats/wrapped/{annee}/lien/couper/ : le lien ne marche plus. */
    public static function couperLien(string $annee): void
    {
        [$id, $a] = self::envoi($annee);
        Liens::couper($id, $a);
        if (wants_json()) {
            json_response(['ok' => true, 'message' => 'Lien coupé : il ne s\'ouvre plus.']);
        }
        Liens::garder($a, null, 'Lien coupé : il ne s\'ouvre plus.');
        throw HttpException::redirect(Recap::adresse($a) . '#ecran-fin');
    }

    /** Envoi d'un formulaire du lien : jeton CSRF et origine d'abord (403 générique), puis session et année ouverte. @return array{0: int, 1: int} */
    private static function envoi(string $annee): array
    {
        Csrf::check();
        $membre = self::membre();
        $a = self::annee($annee);
        if (!Liens::actif() || Recap::etat($a) !== 'ouvert') {
            throw HttpException::notFound('Ce Wrapped n\'existe pas.');
        }
        return [(int) $membre['id'], $a];
    }

    /**
     * @param list<array{0: string, 1: string}> $ariane
     * @param ?array{annee: int, adresse: ?string, depuis: ?string} $lien lien secret (son propre récap seulement)
     * @param ?array{0: string, 1: string} $retour lien de retour d'un récap partagé
     */
    private static function page(int $membre, string $pseudo, int $annee, bool $moi, bool $notes, array $ariane, ?array $lien = null, ?array $retour = null): void
    {
        $etat = Recap::etat($annee);
        $recap = $etat === 'ouvert' ? Recap::calculer($membre, $annee, $moi, $notes, $pseudo) : ['ecrans' => [], 'fin' => null, 'minutes' => 0];
        View::render('recap/recap', [
            'title' => Recap::NOM . ' ' . $annee . ($moi ? '' : ' de ' . $pseudo) . ' · Kinzo',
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
            'lien' => $lien,
            'retour' => $retour,
        ], (string) config('app.layout', 'layout'));
    }

    private static function annee(string $brut): int
    {
        if (preg_match('/^(19|20)[0-9]{2}$/', $brut) !== 1 || Recap::etat((int) $brut) === 'futur') {
            throw HttpException::notFound('Ce Wrapped n\'existe pas.');
        }
        return (int) $brut;
    }

    private static function prive(): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
    }

    /** @return array<string, mixed> membre connecté, sinon redirection vers la connexion (retour sur cette page) */
    private static function membre(): array
    {
        self::prive();
        $membre = MembreAuth::current();
        if ($membre !== null) {
            return $membre;
        }
        $retour = MembreController::retour($_SERVER['REQUEST_URI'] ?? null);
        throw HttpException::redirect(MembreMails::chemin('connexion/') . ($retour !== null ? '?retour=' . rawurlencode($retour) : ''));
    }
}
