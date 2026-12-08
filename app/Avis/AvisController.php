<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Avis;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Social\Amis;
use App\Social\Profils;
use App\Suivi\SuiviController;

/**
 * Page du top 10 (/@pseudo/top/) et formulaires des notes, avis, réactions et du top (F37 à F40).
 * Page : réservée aux comptes (visiteur renvoyé vers la connexion), visible selon les règles du profil
 * (Profils::visible) ; sinon 404 identique à un pseudo inconnu. noindex, jamais en cache (security.private_prefixes : /@).
 * Envois : POST sous /suivi/ (noindex, jamais en cache), jeton CSRF et origine vérifiés (403 générique), puis session ;
 * chaque ressource est vérifiée côté serveur (avis lisible, réponse supprimable, titre de la liste) : un identifiant
 * posté à la main n'ouvre rien de plus que l'interface. Redirection 303 vers la page d'origine, ancre sur le bloc ;
 * le message s'affiche dans le bloc (Blocs::message), jamais dans une bulle flottante.
 */
final class AvisController
{
    private const ID = '/^[1-9][0-9]{0,9}$/';
    private const SAISON = '/^(0|[1-9][0-9]{0,3})$/';
    private const DEMANDE_INVALIDE = 'Demande invalide. Recharge la page et recommence.';

    // ---------------------------------------------------------------- page du top

    /** GET /@{pseudo}/top/?liste=film|serie|anime|mixte */
    public static function top(string $pseudo): void
    {
        $membre = self::membre();
        $lecteur = (int) $membre['id'];
        $p = preg_match(Amis::PSEUDO, $pseudo) === 1 ? Profils::visible($lecteur, $pseudo) : null;
        if ($p === null) {
            throw HttpException::notFound(Profils::INTROUVABLE);
        }
        $comptes = Top::comptes($p['id']);
        $choix = $_GET['liste'] ?? null;
        $liste = is_string($choix) && isset(Top::LISTES[$choix]) ? $choix : Top::parDefaut($comptes);
        $moi = $p['id'] === $lecteur;
        $titres = Top::lire($p['id'], $liste);
        if (!$moi) {
            // Fiche sortie du cache : rien à montrer à un autre que le propriétaire (il peut, lui, la retirer).
            $titres = array_values(array_filter($titres, static fn (array $t): bool => $t['oeuvre'] !== null));
        }
        View::render('avis/top', [
            'profil' => $p,
            'moi' => $moi,
            'liste' => $liste,
            'comptes' => $comptes,
            'titres' => $titres,
            'message' => Blocs::message('top'),
            'saisies' => $moi ? self::saisies('top') : [],
            'title' => ($moi ? 'Mon top 10' : 'Top 10 de ' . $p['pseudo']) . ' · Kinzo',
            'noindex' => true,
            'styles' => ['/assets/css/avis.css', '/assets/css/top.css', '/assets/css/profil.css', '/assets/css/profil-onglets.css'],
            'scripts' => $moi && count($titres) > 1 ? ['/assets/js/top.js'] : [],
        ], (string) config('app.layout', 'layout'));
    }

    /** Adresse du top d'un membre, liste et ancre comprises. */
    public static function adresseTop(string $pseudo, string $liste, ?string $cle = null): string
    {
        return '/@' . $pseudo . '/top/?liste=' . rawurlencode($liste) . ($cle !== null ? '#top-' . str_replace(':', '-', $cle) : '');
    }

    // ---------------------------------------------------------------- avis (F39) et notes de saison (F38)

    /**
     * POST /suivi/avis/ecrire/ : media, id, saison, texte, spoiler, visibilite (amis, public), retour ; saison : note aussi (vide : sans note), un
     * seul envoi pour la note et l'avis. Avis vide d'une saison : la note seule s'enregistre (si elle dit quelque chose).
     */
    public static function ecrire(): void
    {
        $membre = self::membrePost();
        [$media, $tmdb, $saison] = self::cible();
        $retour = self::retour();
        // « Mes amis » ou « Public » (Publics::VISIBILITES) ; absent (formulaire d'avant le choix) : inchangé.
        $visibilite = Publics::choix($_POST['visibilite'] ?? null);
        if ($visibilite === false) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        $avecNote = $saison > 0 && array_key_exists('note', $_POST);
        $note = null;
        if ($avecNote) {
            $brute = $_POST['note'];
            if (!is_string($brute) || ($brute !== '' && preg_match('/^([1-9]|10)$/', $brute) !== 1)) {
                throw new HttpException(400, self::DEMANDE_INVALIDE);
            }
            $note = $brute === '' ? null : (int) $brute;
        }
        $erreur = static function (string $message) use ($media, $tmdb, $saison, $avecNote, $note, $retour, $visibilite): never {
            self::garder('avis', self::cleCible($media, $tmdb, $saison), [
                'texte' => is_string($_POST['texte'] ?? null) ? mb_substr($_POST['texte'], 0, 2 * Avis::TEXTE_MAX) : '',
                'spoiler' => ($_POST['spoiler'] ?? '') === '1',
                'erreur' => $message,
            ] + ($visibilite !== null ? ['visibilite' => $visibilite] : []) + ($avecNote ? ['note' => $note === null ? '' : (string) $note] : []));
            self::fin(['etat' => 'erreur', 'message' => $message], $retour, 'avis-moi');
        };
        if (!$avecNote) {
            $r = Avis::ecrire($membre, $media, $tmdb, $saison, $_POST['texte'] ?? null, ($_POST['spoiler'] ?? '') === '1', $visibilite);
            if ($r['etat'] === 'erreur') {
                $erreur($r['message']);
            }
            self::fin($r, $retour, 'avis-moi');
        }
        $mien = Avis::mien($membre, $media, $tmdb, $saison);
        $avant = $mien['note'] ?? null;
        if (Avis::nettoyer($_POST['texte'] ?? null, Avis::TEXTE_MAX, false) === ['texte' => null, 'erreur' => null]) {
            if ($mien !== null && $mien['texte'] !== null) {
                $erreur('Ton avis est vide : écris quelques mots, ou supprime-le.');
            }
            if ($note === null && $avant === null) {
                $erreur('Choisis une note ou écris quelques mots.');
            }
            self::fin(Avis::noterSaison($membre, $tmdb, $saison, $note), $retour, 'avis-moi');
        }
        $r = Avis::ecrire($membre, $media, $tmdb, $saison, $_POST['texte'], ($_POST['spoiler'] ?? '') === '1', $visibilite);
        if ($r['etat'] === 'erreur') {
            $erreur($r['message']);
        }
        if ($r['etat'] === 'ok' && $note !== $avant) {
            $n = Avis::noterSaison($membre, $tmdb, $saison, $note);
            $suite = mb_strtolower(mb_substr($n['message'], 0, 1)) . mb_substr($n['message'], 1);
            $r = $n['etat'] === 'ok' ? ['etat' => 'ok', 'message' => rtrim($r['message'], '.') . ', ' . $suite] : $n;
        }
        self::fin($r, $retour, 'avis-moi');
    }

    /** POST /suivi/avis/supprimer/ */
    public static function supprimer(): void
    {
        $membre = self::membrePost();
        [$media, $tmdb, $saison] = self::cible();
        $retour = self::retour();
        $ok = Avis::supprimer($membre, $media, $tmdb, $saison);
        self::fin(['etat' => $ok ? 'ok' : 'introuvable', 'message' => $ok ? 'Avis supprimé, avec ses réactions.' : 'Tu n\'as pas d\'avis ici. Recharge la page.'], $retour, 'avis-moi');
    }

    /** POST /suivi/avis/noter/ : note d'une saison (vide efface). */
    public static function noter(): void
    {
        $membre = self::membrePost();
        [$media, $tmdb, $saison] = self::cible();
        $note = is_string($_POST['note'] ?? null) ? $_POST['note'] : null;
        if ($media !== 'serie' || $saison < 1 || $note === null || ($note !== '' && preg_match('/^([1-9]|10)$/', $note) !== 1)) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        self::fin(Avis::noterSaison($membre, $tmdb, $saison, $note === '' ? null : (int) $note), self::retour(), 'ta-note');
    }

    // ---------------------------------------------------------------- réactions (F40)

    /** POST /suivi/avis/jaime/ : avis, aime (1 poser, 0 retirer) */
    public static function jaime(): void
    {
        $membre = self::membrePost();
        $avis = self::entier('avis');
        $aime = $_POST['aime'] ?? null;
        if (!in_array($aime, ['0', '1'], true)) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        self::fin(Avis::aimer($membre, $avis, $aime === '1'), self::retour(), 'avis-' . $avis);
    }

    /** POST /suivi/avis/repondre/ : avis, texte */
    public static function repondre(): void
    {
        $membre = self::membrePost();
        $avis = self::entier('avis');
        $r = Avis::repondre($membre, $avis, $_POST['texte'] ?? null);
        if ($r['etat'] === 'erreur') {
            self::garder('reponse', (string) $avis, [
                'texte' => is_string($_POST['texte'] ?? null) ? mb_substr($_POST['texte'], 0, 2 * Avis::REPONSE_MAX) : '',
                'erreur' => $r['message'],
            ]);
        }
        self::fin($r, self::retour(), 'avis-' . $avis);
    }

    /** POST /suivi/avis/reponse/supprimer/ : reponse, avis (ancre) */
    public static function supprimerReponse(): void
    {
        $membre = self::membrePost();
        $reponse = self::entier('reponse');
        $avis = is_string($_POST['avis'] ?? null) && preg_match(self::ID, $_POST['avis']) === 1 ? (int) $_POST['avis'] : null;
        $ok = Avis::supprimerReponse($membre, $reponse);
        self::fin(['etat' => $ok ? 'ok' : 'introuvable', 'message' => $ok ? 'Réponse supprimée.' : 'Cette réponse n\'existe plus. Recharge la page.'],
            self::retour(), $avis !== null ? 'avis-' . $avis : 'avis');
    }

    // ---------------------------------------------------------------- top 10 (F37)

    /** POST /suivi/top/ajouter/ : media, id, liste, retour (la fiche) */
    public static function topAjouter(): void
    {
        $membre = self::membrePost();
        [$media, $tmdb] = self::cible();
        $liste = self::liste();
        self::fin(Top::ajouter($membre, $liste, $media, $tmdb), self::retour(), 'avis-top');
    }

    /**
     * POST /suivi/top/ordre/ : liste et, soit cle et sens (boutons Monter et Descendre, sans JavaScript), soit ids
     * (ordre complet, glisser-déposer : réponse JSON).
     */
    public static function topOrdre(): void
    {
        $m = self::membreConnectePost();
        $membre = (int) $m['id'];
        $liste = self::liste();
        if (isset($_POST['ids'])) {
            $ids = is_string($_POST['ids']) && strlen($_POST['ids']) <= 400 ? explode(',', $_POST['ids']) : [];
            $valides = $ids !== [] && count(array_filter($ids, static fn (string $c): bool => preg_match(Top::CLE, $c) === 1)) === count($ids);
            $ok = $valides && Top::ordonner($membre, $liste, $ids);
            if (wants_json()) {
                json_response(['ok' => $ok, 'message' => $ok ? 'Ordre enregistré.' : 'Ton top vient de changer. Recharge la page.'], $ok ? 200 : 409);
            }
            self::fin(['etat' => $ok ? 'ok' : 'refuse', 'message' => $ok ? 'Ordre enregistré.' : 'Ton top vient de changer. Recharge la page.'], self::adresseTop((string) $m['pseudo'], $liste), 'top', 'top');
        }
        $cle = self::cleTop();
        $sens = $_POST['sens'] ?? null;
        if (!in_array($sens, ['haut', 'bas'], true)) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        $ok = Top::deplacer($membre, $liste, $cle, $sens);
        Session::start();
        $_SESSION['avis_message'] = ['message' => $ok ? 'Ordre enregistré.' : 'Ce titre est déjà au bout, ou ton top a changé.', 'type' => $ok ? 'succes' : 'info', 'zone' => 'top', 'cible' => $cle];
        throw HttpException::redirect(self::adresseTop((string) $m['pseudo'], $liste, $cle));
    }

    /** POST /suivi/top/phrase/ : liste, cle, phrase */
    public static function topPhrase(): void
    {
        $m = self::membreConnectePost();
        $liste = self::liste();
        $cle = self::cleTop();
        $r = Top::phrase((int) $m['id'], $liste, $cle, $_POST['phrase'] ?? null);
        if ($r['etat'] === 'erreur') {
            self::garder('top', $liste . '|' . $cle, ['texte' => is_string($_POST['phrase'] ?? null) ? mb_substr($_POST['phrase'], 0, 2 * Top::PHRASE_MAX) : '', 'erreur' => $r['message']]);
        }
        Session::start();
        $_SESSION['avis_message'] = ['message' => $r['message'], 'type' => $r['etat'] === 'ok' ? 'succes' : 'erreur', 'zone' => 'top', 'cible' => $cle];
        throw HttpException::redirect(self::adresseTop((string) $m['pseudo'], $liste, $cle));
    }

    /** POST /suivi/top/retirer/ : liste, cle */
    public static function topRetirer(): void
    {
        $m = self::membreConnectePost();
        $liste = self::liste();
        $ok = Top::retirer((int) $m['id'], $liste, self::cleTop());
        self::fin(['etat' => $ok ? 'ok' : 'introuvable', 'message' => $ok ? 'Retiré de ton top.' : 'Ce titre n\'est plus dans ton top. Recharge la page.'],
            self::adresseTop((string) $m['pseudo'], $liste), 'top', 'top');
    }

    // ---------------------------------------------------------------- outils

    /**
     * Message pour la page suivante, puis redirection 303 vers $retour. Ressource introuvable : 404.
     * Réussite sur une fiche : sans ancre, car la confirmation porte autofocus (coche et phrase, à côté de ce qu'elle
     * confirme, avis/fiche) et un navigateur n'applique jamais autofocus sur une page ouverte à une ancre : elle serait
     * affichée sans être lue. Refus, ou page du top : vers l'ancre de l'endroit visé, où s'écrit le message.
     * @param array{etat: string, message: string} $r
     */
    private static function fin(array $r, string $retour, string $ancre, string $zone = 'fiche'): never
    {
        if ($r['etat'] === 'introuvable') {
            throw HttpException::notFound($r['message']);
        }
        Session::start();
        $_SESSION['avis_message'] = ['message' => $r['message'], 'type' => $r['etat'] === 'ok' ? 'succes' : 'erreur', 'zone' => $zone, 'cible' => $ancre];
        throw HttpException::redirect($r['etat'] === 'ok' && $zone === 'fiche' ? $retour : $retour . '#' . $ancre);
    }

    /** Saisie rendue au formulaire après une erreur. @param array<string, mixed> $valeurs */
    private static function garder(string $sorte, string $cle, array $valeurs): void
    {
        Session::start();
        $_SESSION['avis_saisie'][$sorte][$cle] = $valeurs;
    }

    /** Saisies gardées d'une sorte, lues une fois. @return array<string, array<string, mixed>> */
    public static function saisies(string $sorte): array
    {
        Session::resume();
        $s = $_SESSION['avis_saisie'][$sorte] ?? [];
        unset($_SESSION['avis_saisie'][$sorte]);
        return is_array($s) ? $s : [];
    }

    public static function cleCible(string $media, int $tmdb, int $saison): string
    {
        return $media . ':' . $tmdb . ':' . $saison;
    }

    /** @return array{0: string, 1: int, 2: int} media, tmdb_id, saison (0 : le titre) */
    private static function cible(): array
    {
        $media = $_POST['media'] ?? null;
        $id = $_POST['id'] ?? null;
        $saison = $_POST['saison'] ?? '0';
        if (!in_array($media, ['film', 'serie'], true) || !is_string($id) || preg_match(self::ID, $id) !== 1
            || !is_string($saison) || preg_match(self::SAISON, $saison) !== 1 || ($media === 'film' && $saison !== '0')) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        return [$media, (int) $id, (int) $saison];
    }

    private static function entier(string $champ): int
    {
        $v = $_POST[$champ] ?? null;
        if (!is_string($v) || preg_match(self::ID, $v) !== 1) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        return (int) $v;
    }

    private static function liste(): string
    {
        $l = $_POST['liste'] ?? ($_GET['liste'] ?? null);
        if (!is_string($l) || !isset(Top::LISTES[$l])) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        return $l;
    }

    private static function cleTop(): string
    {
        $c = $_POST['cle'] ?? null;
        if (!is_string($c) || preg_match(Top::CLE, $c) !== 1) {
            throw new HttpException(400, self::DEMANDE_INVALIDE);
        }
        return $c;
    }

    /** Chemin de retour posté (la fiche), local seulement ; sinon l'accueil. */
    private static function retour(): string
    {
        return SuiviController::retour($_POST['retour'] ?? null);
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

    private static function membrePost(): int
    {
        return (int) self::membreConnectePost()['id'];
    }

    /** Envoi : jeton CSRF et origine d'abord (403 générique), puis session ; sinon 403. @return array<string, mixed> */
    private static function membreConnectePost(): array
    {
        header('Cache-Control: no-store');
        Csrf::check();
        $m = MembreAuth::current();
        if ($m === null) {
            throw HttpException::forbidden('Connecte-toi pour continuer.');
        }
        return $m;
    }
}
