<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Comparaison;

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
 * Pages de la comparaison (/@pseudo/vs/) et de « Ce soir » (/ce-soir/, envoi /ce-soir/lancer/).
 * Réservées aux comptes : un visiteur est renvoyé vers la connexion. noindex et jamais en cache
 * (security.private_prefixes : /@, /ce-soir). Comparaison refusée (pseudo inconnu, profil invisible, pas ami) : la
 * même 404 que les profils. Envoi : POST, jeton CSRF et origine vérifiés (403 générique), puis session ; chaque ami
 * posté est revérifié (amitié, profil visible).
 */
final class ComparaisonController
{
    private const ID = '/^[1-9][0-9]{0,9}$/';
    private const CLE = '/^[a-f0-9]{32}$/';
    private const INVALIDE = 'Demande invalide. Recharge la page et recommence.';

    /** GET /@{pseudo}/vs/ */
    public static function vs(string $pseudo): void
    {
        $membre = self::membre();
        $moi = (int) $membre['id'];
        if ($pseudo === (string) $membre['pseudo']) {
            // Se comparer à soi-même : la page Amis, où l'on choisit avec qui.
            throw HttpException::redirect('/amis/');
        }
        $ami = Comparaison::ami($moi, $pseudo);
        if ($ami === null) {
            throw HttpException::notFound(Profils::INTROUVABLE);
        }
        self::page('comparaison/vs', 'Toi et ' . $ami['pseudo'], [
            'ami' => $ami,
            'monAvatar' => (string) $membre['avatar'],
            'chiffres' => Comparaison::chiffres($moi, $ami['id']),
            'genres' => Comparaison::genres($moi, $ami['id']),
            'ensemble' => Comparaison::vusEnsemble($moi, $ami['id']),
            'aRegarder' => Comparaison::aRegarder($moi, $ami['id']),
        ], ['/assets/css/profil.css', '/assets/css/profil-onglets.css']);
    }

    /** GET /ce-soir/ ; propositions quand le temps est choisi (?temps=…&avec[]=…). */
    public static function ceSoir(): void
    {
        $membre = self::membre();
        $moi = (int) $membre['id'];
        $amis = CeSoir::amis($moi);
        $presents = CeSoir::presents($moi, self::pseudos($_GET['avec'] ?? []));
        if ($presents === null) {
            throw new HttpException(400, 'Choisis seulement parmi tes amis, ' . CeSoir::AMIS_MAX . ' au plus.');
        }
        $temps = $_GET['temps'] ?? null;
        if ($temps !== null && (!is_string($temps) || !isset(CeSoir::TEMPS[$temps]))) {
            throw new HttpException(400, self::INVALIDE);
        }
        self::page('comparaison/ce-soir', 'Ce soir', [
            'amis' => $amis['choix'],
            'caches' => $amis['caches'],
            'presents' => array_column($presents, 'pseudo'),
            'temps' => $temps,
            'propositions' => $temps !== null ? CeSoir::proposer($moi, $presents, CeSoir::TEMPS[$temps][0]) : null,
        ]);
    }

    /** POST /ce-soir/lancer/ : « On lance » (P8). */
    public static function lancer(): void
    {
        header('Cache-Control: no-store');
        Csrf::check();
        $m = MembreAuth::current();
        if ($m === null) {
            throw HttpException::forbidden('Connecte-toi pour continuer.');
        }
        $moi = (int) $m['id'];
        $media = $_POST['media'] ?? null;
        $id = $_POST['id'] ?? null;
        $cle = $_POST['cle'] ?? null;
        if (!in_array($media, ['film', 'serie'], true) || !is_string($id) || preg_match(self::ID, $id) !== 1 || !is_string($cle) || preg_match(self::CLE, $cle) !== 1) {
            throw new HttpException(400, self::INVALIDE);
        }
        $presents = CeSoir::presents($moi, self::pseudos($_POST['avec'] ?? []));
        if ($presents === null) {
            throw new HttpException(400, 'Choisis seulement parmi tes amis, ' . CeSoir::AMIS_MAX . ' au plus.');
        }
        $r = CeSoir::lancer($moi, $media, (int) $id, $presents, $cle);
        if ($r['etat'] !== 'ok') {
            throw HttpException::notFound($r['message']);
        }
        Session::flash($r['message'], 'succes');
        throw HttpException::redirect($r['lien']);
    }

    // ---------------------------------------------------------------- outils

    /** Pseudos reçus (avec[]) : liste de pseudos bien formés, sinon 400. @return list<string> */
    private static function pseudos(mixed $brut): array
    {
        if (!is_array($brut) || count($brut) > 50) {
            throw new HttpException(400, self::INVALIDE);
        }
        $sortie = [];
        foreach ($brut as $b) {
            $p = Amis::pseudo($b);
            if ($p === null) {
                throw new HttpException(400, self::INVALIDE);
            }
            $sortie[] = $p;
        }
        return $sortie;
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

    /** @param array<string, mixed> $donnees @param list<string> $apres feuilles posées après celles de la comparaison */
    private static function page(string $gabarit, string $titre, array $donnees, array $apres = []): void
    {
        View::render($gabarit, $donnees + [
            'title' => $titre . ' · Kinzo',
            'noindex' => true,
            'styles' => ['/assets/css/social.css', '/assets/css/comparaison.css', ...$apres],
        ], (string) config('app.layout', 'layout'));
    }
}
