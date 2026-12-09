<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Social;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Oeuvres\Catalogue;
use App\Suivi\Stats;
use App\Suivi\SuiviController;

/**
 * Pages et formulaires du social : Amis (/amis/), profils (/@pseudo/, /@pseudo/stats/), « Vu avec… » (/suivi/vu-avec/).
 * Réservés aux comptes : un visiteur est renvoyé vers la connexion, quelle que soit l'adresse (même réponse pour un
 * pseudo qui existe ou non). noindex et jamais en cache (security.private_prefixes : /amis, /@, /suivi).
 * Envois : POST, jeton CSRF et origine vérifiés (403 générique), puis session ; redirection 303, message dans la page.
 * Chaque action vérifie le lien réel entre les deux comptes (demande qui attend, amitié, blocage) : un pseudo posté à la
 * main n'ouvre rien de plus que l'interface.
 */
final class SocialController
{
    private const FORMULAIRE = 'ajout-ami';

    // ---------------------------------------------------------------- pages

    /** Tris de la grille des amis (/amis/?tri=) : libellé du bouton. Sans paramètre : le plus en commun d'abord. */
    public const TRIS = ['commun' => 'Plus en commun', 'pseudo' => 'Pseudo', 'recent' => 'Récents'];

    /** GET /amis/ */
    public static function amis(): void
    {
        $membre = self::membre();
        $id = (int) $membre['id'];
        $saisie = Session::old(self::FORMULAIRE);
        $tri = is_string($_GET['tri'] ?? null) && isset(self::TRIS[$_GET['tri']]) ? $_GET['tri'] : 'commun';
        $mesVus = Amis::titresVus($id);
        $amis = [];
        foreach (Amis::liste($id) as $a) {
            // Profil privé : rien de son historique, pas même le pourcentage en commun ; sinon rien de plus que son profil.
            $a['profil'] = Profils::peutVoir($id, $a['id'], $a['visibilite']);
            $c = $a['profil'] ? Amis::chiffres($mesVus, Amis::titresVus($a['id'])) : ['pourcent' => null, 'nombre' => 0];
            $a['compatibilite'] = $c['pourcent'];
            $a['nombre'] = $c['nombre'];
            $a['communs'] = $c['nombre'] > 0 ? Amis::enCommun($id, $a['id']) : [];
            $a['dernier'] = $a['profil'] ? (Profils::derniersVus($a['id'], 1)[0] ?? null) : null;
            $amis[] = $a;
        }
        usort($amis, static fn (array $x, array $y): int => match ($tri) {
            'pseudo' => $x['pseudo'] <=> $y['pseudo'],
            'recent' => [$y['depuis'], $x['pseudo']] <=> [$x['depuis'], $y['pseudo']],
            default => [$y['compatibilite'] ?? -1, $y['nombre'], $x['pseudo']] <=> [$x['compatibilite'] ?? -1, $x['nombre'], $y['pseudo']],
        });
        $recues = [];
        foreach (Amis::recues($id) as $d) {
            $d['profil'] = Profils::peutVoir($id, $d['id'], $d['visibilite']);
            $d['compatibilite'] = $d['profil'] ? Amis::chiffres($mesVus, Amis::titresVus($d['id']))['pourcent'] : null;
            $recues[] = $d;
        }
        self::page('social/amis', 'Amis', [
            'amis' => $amis,
            'recues' => $recues,
            'moi' => (string) $membre['pseudo'],
            'monAvatar' => (string) $membre['avatar'],
            'bloques' => Amis::bloques($id),
            'tri' => $tri,
            'saisie' => is_string($saisie['pseudo'] ?? null) ? $saisie['pseudo'] : '',
            'erreur' => is_string($saisie['erreur'] ?? null) ? $saisie['erreur'] : null,
        ], ['/assets/css/profil.css'], ['/assets/js/amis.js']);
    }

    /** GET /@{pseudo}/ */
    public static function profil(string $pseudo): void
    {
        $membre = self::membre();
        $lecteur = (int) $membre['id'];
        $p = self::profilVisible($lecteur, $pseudo);
        $relation = Profils::relation($lecteur, $p['id']);
        // « En ce moment » : ses séries en cours d'abord, puis ses derniers titres vus (sans les doubler) ; montré à qui voit
        // ce profil (Profils::visible : lui-même, ses amis, les membres si le profil est public ; décision du 2026-12-08, G).
        $enCours = Profils::enCours($p['id']);
        $derniers = Profils::derniersVus($p['id'], Profils::GALERIE + count($enCours));
        $lien = $relation === 'amis' ? Amis::lien($lecteur, $p['id']) : null;
        self::page('social/profil', $p['pseudo'], [
            'profil' => $p,
            'relation' => $relation,
            'stats' => Stats::calculer($p['id'], 'tout'),
            'derniers' => $derniers,
            'enCours' => $enCours,
            'vousDeux' => $relation === 'amis' ? self::vousDeux($lecteur, $p['id']) : null,
            // Notes : seulement pour qui peut déjà les lire sur les fiches (lui-même, un ami, profil non privé).
            'notes' => \App\Avis\Avis::peutLire($lecteur, $p['id'], $p['visibilite']) ? Profils::notes($p['id'], $derniers) : [],
            'compatibilite' => $relation === 'moi' ? null : Amis::compatibilite($lecteur, $p['id']),
            'amisDepuis' => $lien !== null ? substr($lien['maj_le'], 0, 10) : null,
            'reglages' => MembreMails::page(),
            // V3 : ses listes perso et ses favoris, selon ce que le lecteur peut en voir.
            'communaute' => \App\Communaute\Blocs::profil($p, $lecteur),
        ], ['/assets/css/profil.css', '/assets/css/profil-onglets.css', ...(\App\Communaute\Blocs::actif() ? ['/assets/css/listes.css', '/assets/css/communaute.css', '/assets/css/communaute-pages.css'] : [])], [], false);
    }

    /** GET /@{pseudo}/stats/ */
    public static function profilStats(string $pseudo): void
    {
        $membre = self::membre();
        $p = self::profilVisible((int) $membre['id'], $pseudo);
        if ($p['id'] === (int) $membre['id']) {
            // Ses propres stats : la page complète, avec le choix de période.
            throw HttpException::redirect('/stats/');
        }
        self::page('social/profil-stats', 'Stats de ' . $p['pseudo'], [
            'profil' => $p,
            'moi' => false,
            'relation' => Profils::relation((int) $membre['id'], $p['id']),
            'compatibilite' => Amis::compatibilite((int) $membre['id'], $p['id']),
            'communs' => Amis::enCommun((int) $membre['id'], $p['id'], 6),
            'stats' => Stats::calculer($p['id'], 'tout'),
        ], ['/assets/css/profil.css', '/assets/css/profil-onglets.css'], [], false);
    }

    /** GET /suivi/vu-avec/?media=&id=&retour= : avec quels amis tu as regardé ce titre (F23). */
    public static function vuAvec(): void
    {
        $membre = self::membre();
        $id = (int) $membre['id'];
        [$media, $tmdb] = self::titre($_GET);
        $retour = SuiviController::retour($_GET['retour'] ?? null);
        $ligne = \App\Suivi\Suivi::ligne($id, $media, $tmdb);
        $oeuvre = $ligne !== null ? ($media === 'film' ? Catalogue::film($tmdb) : Catalogue::serie($tmdb)) : null;
        if ($ligne === null || $oeuvre === null) {
            throw HttpException::notFound('Ce titre n\'est pas dans ta liste.');
        }
        self::page('social/vu-avec', 'Vu avec', [
            'oeuvre' => $oeuvre,
            'media' => $media,
            'tmdb' => $tmdb,
            'retour' => $retour,
            'amis' => Amis::liste($id),
            'avec' => array_column(VuAvec::amisDuTitre($id, $media, $tmdb), 'pseudo'),
        ]);
    }

    // ---------------------------------------------------------------- formulaires

    /** POST /amis/demander/ */
    public static function demander(): void
    {
        $id = self::membrePost();
        $brut = is_string($_POST['pseudo'] ?? null) ? mb_substr(trim($_POST['pseudo']), 0, 60) : '';
        $pseudo = Amis::pseudo($brut);
        if ($pseudo === null) {
            Session::old(self::FORMULAIRE, ['pseudo' => $brut, 'erreur' => $brut === '' ? 'Écris le pseudo de ton ami.' : Amis::PSEUDO_INVALIDE]);
            throw HttpException::redirect('/amis/#ajout');
        }
        $r = Amis::demander($id, $pseudo);
        Session::flash($r['message'], $r['etat'] === 'refuse' ? 'info' : 'succes');
        throw HttpException::redirect(self::retour('/amis/'));
    }

    /** POST /amis/accepter/ */
    public static function accepter(): void
    {
        self::repondre(true);
    }

    /** POST /amis/refuser/ */
    public static function refuser(): void
    {
        self::repondre(false);
    }

    /** POST /amis/retirer/ */
    public static function retirer(): void
    {
        $id = self::membrePost();
        $autre = self::autre();
        if ($autre === null || !Amis::retirer($id, $autre['id'])) {
            throw HttpException::notFound('Vous n\'êtes pas amis. Recharge la page.');
        }
        Session::flash($autre['pseudo'] . ' ne fait plus partie de tes amis.', 'succes');
        throw HttpException::redirect('/amis/');
    }

    /** POST /amis/bloquer/ : même réponse que le pseudo existe ou non. */
    public static function bloquer(): void
    {
        $id = self::membrePost();
        $pseudo = Amis::pseudo($_POST['pseudo'] ?? null);
        if ($pseudo === null) {
            throw new HttpException(400, 'Demande invalide. Recharge la page et recommence.');
        }
        $autre = Amis::membre($pseudo);
        if ($autre !== null) {
            Amis::bloquer($id, $autre['id']);
        }
        Session::flash($pseudo . ' est bloqué : il ne voit plus rien de toi et ne peut plus te demander en ami.', 'succes');
        throw HttpException::redirect('/amis/');
    }

    /** POST /amis/debloquer/ */
    public static function debloquer(): void
    {
        $id = self::membrePost();
        $autre = self::autre();
        if ($autre === null || !Amis::debloquer($id, $autre['id'])) {
            throw HttpException::notFound('Ce membre n\'est pas bloqué. Recharge la page.');
        }
        Session::flash($autre['pseudo'] . ' est débloqué. Vous n\'êtes pas amis pour autant : une nouvelle demande est possible.', 'succes');
        throw HttpException::redirect('/amis/');
    }

    /** POST /suivi/vu-avec/ */
    public static function enregistrerVuAvec(): void
    {
        $id = self::membrePost();
        [$media, $tmdb] = self::titre($_POST);
        $retour = SuiviController::retour($_POST['retour'] ?? null);
        $choix = $_POST['avec'] ?? [];
        if (!is_array($choix) || count($choix) > 200) {
            throw new HttpException(400, 'Demande invalide. Recharge la page et recommence.');
        }
        $pseudos = [];
        foreach ($choix as $c) {
            $p = Amis::pseudo($c);
            if ($p === null) {
                throw new HttpException(400, 'Demande invalide. Recharge la page et recommence.');
            }
            $pseudos[] = $p;
        }
        $r = VuAvec::enregistrer($id, $media, $tmdb, $pseudos);
        if ($r['etat'] === 'introuvable') {
            throw HttpException::notFound($r['message']);
        }
        if ($r['etat'] === 'refuse') {
            throw new HttpException(400, $r['message']);
        }
        // Retour sur la fiche du titre : la phrase se pose sous la ligne « Vu avec… » du panneau (vu-avec-ligne), à côté de
        // ce qu'elle confirme ; ailleurs, sous le titre de la page.
        $fiches = $media === 'film' ? [Catalogue::lien('film', $tmdb)] : [Catalogue::lien('serie', $tmdb), Catalogue::lien('anime', $tmdb)];
        if (in_array(parse_url($retour, PHP_URL_PATH), $fiches, true)) {
            \App\Communaute\Blocs::poser($r['message'], 'succes', VuAvec::cible($media, $tmdb));
        } else {
            Session::flash($r['message'], 'succes');
        }
        throw HttpException::redirect($retour);
    }

    // ---------------------------------------------------------------- outils

    /**
     * « Vous deux » du profil d'un ami (maquette refonte-parcours/@pseudo.md, point 7) : titres en commun, le genre que
     * vous partagez le plus (au moins 2 titres chacun), et trois titres À voir chez vous deux (à défaut, trois vus par
     * les deux). Les mêmes données que /@pseudo/vs/. Null quand il n'y a rien à dire.
     * @return ?array{communs: int, genre: ?string, sorte: string, titres: list<array<string, mixed>>}
     */
    private static function vousDeux(int $moi, int $ami): ?array
    {
        $chiffres = \App\Comparaison\Comparaison::chiffres($moi, $ami);
        $titres = \App\Comparaison\Comparaison::aRegarder($moi, $ami, 3)['titres'];
        $sorte = 'a_regarder';
        if ($titres === [] && $chiffres['communs'] > 0) {
            $titres = \App\Comparaison\Comparaison::vusEnsemble($moi, $ami, 3);
            $sorte = 'vus';
        }
        if ($chiffres['communs'] === 0 && $titres === []) {
            return null;
        }
        $genre = null;
        $meilleur = 1;
        foreach (\App\Comparaison\Comparaison::genres($moi, $ami) as $g) {
            if (min($g['toi'], $g['lui']) > $meilleur) {
                $meilleur = min($g['toi'], $g['lui']);
                $genre = $g['genre'];
            }
        }
        return ['communs' => $chiffres['communs'], 'genre' => $genre, 'sorte' => $sorte, 'titres' => $titres];
    }

    private static function repondre(bool $accepter): void
    {
        $id = self::membrePost();
        $autre = self::autre();
        if ($autre === null || !Amis::repondre($id, $autre['id'], $accepter)) {
            throw HttpException::notFound(Amis::INTROUVABLE);
        }
        Session::flash($accepter ? 'Vous êtes amis, ' . $autre['pseudo'] . ' et toi.' : 'Demande de ' . $autre['pseudo'] . ' refusée. Il n\'en saura rien.', 'succes');
        throw HttpException::redirect(self::retour('/amis/'));
    }

    /** Membre visé par un formulaire (champ pseudo), compte confirmé ; null sinon. @return ?array{id: int, pseudo: string, avatar: string, visibilite: string} */
    private static function autre(): ?array
    {
        $pseudo = Amis::pseudo($_POST['pseudo'] ?? null);
        return $pseudo !== null ? Amis::membre($pseudo) : null;
    }

    /** @return array{id: int, pseudo: string, avatar: string, visibilite: string} profil visible, sinon 404 identique */
    private static function profilVisible(int $lecteur, string $brut): array
    {
        // Le segment arrive décodé : seule la forme exacte d'un pseudo est cherchée (« Alex » ou « alex%20 » : 404).
        $p = preg_match(Amis::PSEUDO, $brut) === 1 ? Profils::visible($lecteur, $brut) : null;
        if ($p === null) {
            throw HttpException::notFound(Profils::INTROUVABLE);
        }
        return $p;
    }

    /** @param array<mixed> $src @return array{0: string, 1: int} */
    private static function titre(array $src): array
    {
        $media = $src['media'] ?? null;
        $id = $src['id'] ?? null;
        if (!in_array($media, ['film', 'serie'], true) || !is_string($id) || preg_match('/^[1-9][0-9]{0,9}$/', $id) !== 1) {
            throw new HttpException(400, 'Demande invalide. Recharge la page et recommence.');
        }
        return [$media, (int) $id];
    }

    /** Chemin de retour posté (profil, par exemple), local seulement ; sinon $defaut. */
    private static function retour(string $defaut): string
    {
        $r = SuiviController::retour($_POST['retour'] ?? null);
        return isset($_POST['retour']) && $r !== '/' ? $r : $defaut;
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

    /** Membre connecté pour un envoi : jeton CSRF et origine d'abord (403 générique), puis session ; sinon 403. */
    private static function membrePost(): int
    {
        header('Cache-Control: no-store');
        Csrf::check();
        $m = MembreAuth::current();
        if ($m === null) {
            throw HttpException::forbidden('Connecte-toi pour continuer.');
        }
        return (int) $m['id'];
    }

    /**
     * @param array<string, mixed> $donnees @param list<string> $styles @param list<string> $scripts
     * @param bool $communs espace-membre.css et social.css (Amis, Vu avec), plus oeuvres.css et suivi.css pour Vu avec
     *   (cases et formulaire de suivi) ; les pages du profil n'ont besoin que de profil.css (moins de 100 Ko par page).
     */
    private static function page(string $gabarit, string $titre, array $donnees, array $styles = [], array $scripts = [], bool $communs = true): void
    {
        $vuAvec = $gabarit === 'social/vu-avec';
        View::render($gabarit, $donnees + [
            'title' => $titre . ' · Kinzo',
            'noindex' => true,
            'styles' => $communs ? [...($vuAvec ? ['/assets/css/oeuvres.css'] : []), '/assets/css/espace-membre.css', ...$styles, '/assets/css/social.css', ...($vuAvec ? ['/assets/css/suivi.css'] : [])] : $styles,
            'scripts' => $scripts,
        ], (string) config('app.layout', 'layout'));
    }
}
