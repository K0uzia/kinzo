<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Avis\Avis;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;
use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;
use App\Oeuvres\SourceIndisponible;

/**
 * Formulaires du suivi (POST, CSRF, redirection 303 vers la page d'origine) et accueil connecté.
 * Sans JavaScript : redirection 303, la page affiche « Annuler » à côté du bouton utilisé (Geste), sans délai.
 * Avec JavaScript (Accept: application/json) : réponse JSON, coche sans rechargement (public/assets/js/suivi.js), qui
 * pose « Annuler » sur place ; une action qui recharge la page passe par Geste comme sans JavaScript.
 * Identifiants validés en entiers avant toute requête ; chemin de retour : chemin local seulement (is_local_path).
 */
final class SuiviController
{
    private const ID = '/^[1-9][0-9]{0,9}$/';
    private const NUMERO = '/^(0|[1-9][0-9]{0,3})$/';
    private const CLE = '/^[a-f0-9]{32}$/';
    private const ANNULER = '/suivi/annuler/';

    // ---------------------------------------------------------------- formulaires

    /** POST /suivi/vu/ : cocher un film, un épisode, une saison ou une série (F7, F8, F29). */
    public static function vu(): void
    {
        $membre = self::membrePost();
        $retour = self::retour($_POST['retour'] ?? null);
        $d = self::demande($_POST);
        if ($d === null) {
            self::erreur(400, 'Demande invalide. Recharge la page et recommence.');
        }
        $r = self::sansPanne(static fn (): array => Suivi::cocher($membre, $d));
        self::repondre($membre, $r, $retour, $d, '/suivi/vu/');
    }

    /**
     * POST /suivi/retirer/ : retirer un visionnage à tout moment (« Pas vu », « Retirer ce visionnage », « Tout décocher
     * la saison » ; Suivi::retirer). Même réponse qu'une coche : « Annuler » à côté du bouton, page relue.
     */
    public static function retirer(): void
    {
        $membre = self::membrePost();
        $retour = self::retour($_POST['retour'] ?? null);
        // Champs d'une coche réutilisés tels quels (bouton « Pas vu » de la question « Tu l'as revu ? ») : le jour et
        // « Vu quand ? » ne servent pas ici.
        $d = self::demande(array_diff_key($_POST, ['le' => true, 'quand' => true, 'revu' => true]));
        if ($d === null) {
            self::erreur(400, 'Demande invalide. Recharge la page et recommence.');
        }
        $r = self::sansPanne(static fn (): array => Suivi::retirer($membre, $d));
        self::repondre($membre, $r, $retour, $d + ['retire' => true], '/suivi/retirer/');
    }

    /** POST /suivi/statut/ : À voir, En cours, Vu, En pause, Abandonné (F6). */
    public static function statut(): void
    {
        $membre = self::membrePost();
        $retour = self::retour($_POST['retour'] ?? null);
        $media = self::champ($_POST, 'media');
        $id = self::champ($_POST, 'id');
        $statut = self::champ($_POST, 'statut');
        $cle = self::champ($_POST, 'cle');
        if (!in_array($media, ['film', 'serie'], true) || preg_match(self::ID, $id) !== 1 || preg_match(self::CLE, $cle) !== 1 || !isset(Suivi::STATUTS[$statut])) {
            self::erreur(400, 'Demande invalide. Recharge la page et recommence.');
        }
        $r = self::sansPanne(static fn (): array => Suivi::changerStatut($membre, $media, (int) $id, $statut, $cle));
        $d = ['media' => $media, 'tmdb' => (int) $id, 'portee' => $media === 'film' ? 'film' : 'serie', 'saison' => null, 'episode' => null, 'revu' => false, 'cle' => $cle];
        self::repondre($membre, $r, $retour, $d, '/suivi/statut/');
    }

    /** POST /suivi/revoir/ : « Revoir la série », nouveau passage (P6). */
    public static function revoir(): void
    {
        $membre = self::membrePost();
        $retour = self::retour($_POST['retour'] ?? null);
        $id = self::champ($_POST, 'id');
        $cle = self::champ($_POST, 'cle');
        if (preg_match(self::ID, $id) !== 1 || preg_match(self::CLE, $cle) !== 1) {
            self::erreur(400, 'Demande invalide. Recharge la page et recommence.');
        }
        $r = self::sansPanne(static fn (): array => Suivi::revoir($membre, (int) $id, $cle));
        self::repondre($membre, $r, $retour, null, '/suivi/revoir/');
    }

    /** POST /suivi/note/ : note sur 5 avec demi-points (F8) ; vide efface la note. */
    public static function note(): void
    {
        $membre = self::membrePost();
        $retour = self::retour($_POST['retour'] ?? null);
        $media = self::champ($_POST, 'media');
        $id = self::champ($_POST, 'id');
        $note = self::champ($_POST, 'note');
        if (!in_array($media, ['film', 'serie'], true) || preg_match(self::ID, $id) !== 1 || ($note !== '' && preg_match('/^([1-9]|10)$/', $note) !== 1)) {
            self::erreur(400, 'Demande invalide. Recharge la page et recommence.');
        }
        $r = Suivi::noter($membre, $media, (int) $id, $note === '' ? null : (int) $note);
        if ($r['etat'] !== 'ok' && wants_json()) {
            json_response(['ok' => false, 'message' => $r['message']], 422);
        }
        // Phrase posée à côté du formulaire de la note (le focus y revient), sans « Annuler » : la note se change.
        // P10 : film noté sans avis écrit, « Écrire ton avis » mène au formulaire de l'avis, juste dessous dans la même carte ;
        // la fiche déplie alors le formulaire au lieu de doubler le lien par son propre « Écrire ton avis » (avis/fiche).
        $avis = $r['etat'] === 'ok' && $media === 'film' && $note !== '' && (Avis::mien($membre, 'film', (int) $id, 0)['texte'] ?? null) === null
            ? ['href' => self::lienAvis((int) $id), 'texte' => 'Écrire ton avis', 'detail' => ' sur ce film'] : null;
        Geste::retenir((string) Geste::cible('/suivi/note/', $_POST), $r['message'], null, $retour, $avis);
        if (wants_json()) {
            json_response(['ok' => true, 'recharger' => true]);
        }
        throw HttpException::redirect($retour);
    }

    /**
     * Lien « Écrire ton avis » de la phrase de la note d'un film : le formulaire de l'avis de sa fiche, déplié et repéré
     * (#avis-ecrire) seulement sur la page qui suit la note (avis/fiche) ; suivi.js pose le focus sur son champ.
     */
    public static function lienAvis(int $tmdb): string
    {
        return Catalogue::lien('film', $tmdb) . '#avis-ecrire';
    }

    /** POST /suivi/annuler/ : « Annuler » posé à côté du bouton utilisé (F27). Le jeton d'un autre membre : 403. */
    public static function annuler(): void
    {
        $membre = self::membrePost();
        $retour = self::retour($_POST['back'] ?? ($_POST['retour'] ?? null));
        $r = Suivi::annuler($membre, self::champ($_POST, 'token'));
        if ($r['etat'] === 'interdit') {
            self::erreur(403, 'Accès refusé.');
        }
        if ($r['etat'] === 'introuvable') {
            self::erreur(404, 'Cette annulation n\'existe pas.');
        }
        // « Annulé. » à la même place que le geste défait (cible postée par le formulaire), sinon sous le titre.
        $cible = Geste::ciblePostee($_POST['cible'] ?? null);
        if ($cible !== null) {
            Geste::retenir($cible, $r['message'], null, $retour);
        } else {
            Session::flash($r['message'], $r['etat'] === 'ok' ? 'succes' : 'info');
        }
        if (wants_json()) {
            json_response(['ok' => $r['etat'] === 'ok', 'message' => $r['message'], 'recharger' => true]);
        }
        throw HttpException::redirect($retour);
    }

    /** GET /suivi/revu/ : « Tu l'as revu ? » sans JavaScript, avant de compter un nouveau passage (F29). */
    public static function revu(): void
    {
        header('Cache-Control: no-store');
        $m = MembreAuth::current();
        if ($m === null) {
            // Retour sur cette question après la connexion, comme les autres pages (chemin local seulement).
            $apres = MembreController::retour($_SERVER['REQUEST_URI'] ?? null);
            throw HttpException::redirect(MembreMails::chemin('connexion/') . ($apres !== null ? '?retour=' . rawurlencode($apres) : ''));
        }
        $retour = self::retour($_GET['retour'] ?? null);
        $d = self::demande(['cle' => Suivi::cle()] + $_GET);
        if ($d === null) {
            throw HttpException::notFound();
        }
        $q = self::sansPanne(static fn (): ?array => Suivi::question((int) $m['id'], $d));
        if ($q === null) {
            throw HttpException::redirect($retour);
        }
        View::render('suivi/revu', [
            'title' => $q['question'] . ' · Kinzo',
            'noindex' => true,
            'styles' => ['/assets/css/oeuvres.css', '/assets/css/suivi.css'],
            'question' => $q,
            'demande' => $d,
            'retour' => $retour,
        ], 'layout');
    }

    // ---------------------------------------------------------------- accueil connecté

    /** Accueil du membre connecté : séries en cours et épisode suivant à cocher, ou état vide. @param array<string, mixed> $membre */
    public static function accueil(array $membre): void
    {
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        $donnees = Suivi::accueil((int) $membre['id']);
        // Haut de page : « Pour toi » (PourToi), ou les tendances pour un compte qui ne suit encore rien.
        $vide = array_sum($donnees['statuts']) === 0;
        View::render('suivi/accueil', [
            'title' => 'Accueil · Kinzo',
            'noindex' => true,
            // Sans oeuvres.css : aucune de ses règles ne sert ici (8 Ko gzip de moins, page sous 100 Ko hors affiches).
            'styles' => ['/assets/css/heros.css', '/assets/css/suivi.css', '/assets/css/accueil-compte.css'],
            'scripts' => ['/assets/js/carrousel.js'],
            'heros' => true,
            'pseudo' => (string) $membre['pseudo'],
            'retour' => '/',
            'pourToi' => $vide
                ? array_map(static fn (array $o): array => ['oeuvre' => $o, 'raison' => 'En tendance cette semaine'], Catalogue::tendancesMelees())
                : PourToi::titres((int) $membre['id']),
            // Premiers pas d'un nouveau membre, et carte « Ajoute un ami » d'« Et aussi » tant qu'il n'a pas d'ami.
            'premiersPas' => PremiersPas::accueil((int) $membre['id']),
            'sansAmi' => \App\Social\Amis::ids((int) $membre['id']) === [],
        ] + $donnees, 'layout');
    }

    // ---------------------------------------------------------------- outils

    /** Chemin de retour sûr : chemin local seulement (un seul « / » en tête), sinon l'accueil. */
    public static function retour(mixed $brut): string
    {
        if (!is_string($brut) || $brut === '' || strlen($brut) > 500 || !is_local_path($brut)) {
            return '/';
        }
        return $brut;
    }

    /** Libellé du bouton qui coche une saison entière. */
    public static function toutCocher(int $saison): string
    {
        return $saison === 0 ? 'Tout cocher les épisodes spéciaux' : 'Tout cocher la saison ' . $saison;
    }

    /** Adresse de la page affichée, comme chemin de retour des formulaires. */
    public static function retourCourant(): string
    {
        return self::retour($_SERVER['REQUEST_URI'] ?? '/');
    }

    /**
     * Demande de coche validée, ou null. Entiers seulement, portée cohérente avec le genre d'œuvre ; jour du visionnage
     * facultatif (le), une vraie date entre 1900 et aujourd'hui.
     * @param array<mixed> $src
     * @return ?array{media: string, tmdb: int, portee: string, saison: ?int, episode: ?int, revu: bool, cle: string, le: ?string, quand: ?string}
     */
    public static function demande(array $src): ?array
    {
        $media = self::champ($src, 'media');
        $id = self::champ($src, 'id');
        $portee = self::champ($src, 'portee');
        $cle = self::champ($src, 'cle');
        $saison = self::champ($src, 'saison');
        $episode = self::champ($src, 'episode');
        if (!in_array($media, ['film', 'serie'], true) || preg_match(self::ID, $id) !== 1 || !in_array($portee, Suivi::PORTEES, true) || preg_match(self::CLE, $cle) !== 1) {
            return null;
        }
        if (($media === 'film') !== ($portee === 'film')) {
            return null;
        }
        $avecSaison = in_array($portee, ['episode', 'saison'], true);
        if ($avecSaison && preg_match(self::NUMERO, $saison) !== 1) {
            return null;
        }
        if ($portee === 'episode' && preg_match(self::NUMERO, $episode) !== 1) {
            return null;
        }
        $le = self::champ($src, 'le');
        if ($le !== '' && !self::jourPasse($le)) {
            return null;
        }
        // « Vu quand ? » (décision du 2026-12-09) : coche en lot et film seulement ; un épisode seul reste daté de maintenant.
        $quand = self::champ($src, 'quand');
        if ($quand !== '' && (!isset(Suivi::QUAND[$quand]) || $portee === 'episode')) {
            return null;
        }
        return [
            'media' => $media,
            'tmdb' => (int) $id,
            'portee' => $portee,
            'saison' => $avecSaison ? (int) $saison : null,
            'episode' => $portee === 'episode' ? (int) $episode : null,
            'revu' => self::champ($src, 'revu') === '1',
            'cle' => $cle,
            'le' => $le !== '' ? $le : null,
            'quand' => $quand !== '' ? $quand : null,
        ];
    }

    /** Vrai pour une date AAAA-MM-JJ qui existe, entre le 1er janvier 1900 et aujourd'hui. */
    public static function jourPasse(string $jour): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $jour, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            && $jour >= '1900-01-01' && $jour <= date('Y-m-d');
    }

    /**
     * @param array<string, mixed> $r résultat de Suivi
     * @param ?array{media: string, tmdb: int, portee: string, saison: ?int, episode: ?int, revu: bool, cle: string} $d
     * @param string $action adresse du formulaire (/suivi/vu/, /suivi/statut/, /suivi/revoir/), pour placer « Annuler »
     */
    private static function repondre(int $membre, array $r, string $retour, ?array $d, string $action): void
    {
        $json = wants_json();
        switch ($r['etat']) {
            case 'introuvable':
                self::erreur(404, 'Ce titre ou cet épisode est introuvable.');
            case 'refuse':
                if ($json) {
                    json_response(['ok' => false, 'message' => $r['message']], 422);
                }
                Session::flash((string) $r['message'], 'info');
                throw HttpException::redirect($retour);
            case 'confirmer':
                if ($json) {
                    json_response(['ok' => false, 'confirmer' => ['question' => $r['question'], 'bouton' => $r['bouton'], 'texte' => $r['texte'], 'retirer' => $r['retirer'] ?? null]]);
                }
                $d ??= [];
                throw HttpException::redirect('/suivi/revu/?' . http_build_query(array_filter([
                    'media' => $d['media'] ?? null, 'id' => $d['tmdb'] ?? null, 'portee' => $d['portee'] ?? null,
                    'saison' => $d['saison'] ?? null, 'episode' => $d['episode'] ?? null, 'le' => $d['le'] ?? null, 'quand' => $d['quand'] ?? null, 'retour' => $retour,
                ], static fn ($v): bool => $v !== null)));
            case 'deja':
                if ($json) {
                    json_response(['ok' => true, 'recharger' => true]);
                }
                throw HttpException::redirect($retour);
        }
        $cible = Geste::cible($action, $_POST, self::champ($_POST, 'suivant') === '1', self::champ($_POST, 'lieu'));
        $noter = $d !== null && $d['media'] === 'film' && empty($d['retire']) ? self::noter($membre, $d['tmdb']) : null;
        $message = (string) $r['message'] . ($noter !== null ? ' Tu lui mets combien ?' : '');
        $contexte = is_string($r['contexte'] ?? null) ? $r['contexte'] : null;
        if ($json && $d !== null) {
            // Sans rechargement : suivi.js pose la phrase et « Annuler » à côté du bouton ; rien n'est gardé pour la page suivante.
            // relire : l'état renvoyé ne suffit pas à une page à zones (statut changé), qui relit ses zones (zones.js).
            $annuler = ['url' => self::ANNULER, 'token' => (string) $r['jeton'], 'back' => $retour, 'cible' => $cible ?? ''];
            json_response(['ok' => true, 'message' => $message, 'contexte' => $contexte, 'annuler' => $annuler, 'noter' => $noter, 'etat' => self::etat($membre, $d), 'relire' => !empty($r['recharger'])]);
        }
        if ($cible !== null) {
            Geste::retenir($cible, $message, (string) $r['jeton'], $retour, $noter, $contexte);
        } else {
            Session::flash((string) $r['message'], 'succes');
        }
        if ($json) {
            json_response(['ok' => true, 'recharger' => true]);
        }
        throw HttpException::redirect($retour);
    }

    /**
     * P10 : film vu et pas encore noté, « Noter » proposé dans la phrase du geste ; il mène au formulaire de la note de sa
     * fiche (#note-<id>, l'avis est juste après), d'où qu'on l'ait coché. Sinon null.
     * @return ?array{href: string, texte: string, detail: string}
     */
    public static function noter(int $membre, int $tmdb): ?array
    {
        $l = Suivi::ligne($membre, 'film', $tmdb);
        if ($l === null || $l['statut'] !== 'vu' || $l['note'] !== null) {
            return null;
        }
        $film = Catalogue::film($tmdb);
        return ['href' => Catalogue::lien('film', $tmdb) . '#note-' . $tmdb, 'texte' => 'Noter', 'detail' => ' ' . (string) ($film['titre'] ?? 'ce film')];
    }

    /**
     * État après une coche, pour mettre la page à jour sans la recharger (textes seulement, jamais de HTML).
     * @param array{media: string, tmdb: int, portee: string, saison: ?int, episode: ?int, revu: bool, cle: string} $d
     * @return array<string, mixed>
     */
    private static function etat(int $membre, array $d): array
    {
        // statut : onglet de Ma liste où le titre se trouve maintenant (lien « Dans Ma liste » posé par suivi.js).
        if ($d['media'] === 'film') {
            $oeuvre = Catalogue::film($d['tmdb']);
            $f = $oeuvre !== null ? Suivi::etatFilm($membre, $oeuvre) : null;
            return ['oeuvre' => 'film:' . $d['tmdb'], 'libelle' => $f['libelle'] ?? 'Vu', 'statut' => $f['statut'] ?? 'vu', 'semaine' => self::semaine($membre)];
        }
        $oeuvre = Catalogue::serie($d['tmdb']);
        if ($oeuvre === null) {
            return ['oeuvre' => 'serie:' . $d['tmdb'], 'semaine' => self::semaine($membre)];
        }
        $e = Suivi::etatSerie($membre, $oeuvre);
        $s = $e['suivant'];
        return [
            'oeuvre' => 'serie:' . $d['tmdb'],
            'libelle' => $e['libelle'],
            'statut' => $e['statut'],
            'vus' => $e['vus'],
            'total' => $e['total'],
            'part' => $e['total'] > 0 ? (int) round(100 * $e['vus'] / $e['total']) : 0,
            'reste' => Suivi::reste($e['reste']),
            // Épisode coché (suivi.js le marque vu) ; rien pour un retrait (Suivi::retirer), relu avec la page.
            'coche' => empty($d['retire']) && $d['saison'] !== null && $d['episode'] !== null ? $d['saison'] . ':' . $d['episode'] : null,
            // Série vue en entier (moment fort de suivi.js) ; une série en cours de diffusion à jour n'en est pas une.
            'complet' => !empty($e['complet']),
            'suivant' => $s === null ? null : [
                'cle' => $s['saison'] . ':' . $s['episode'],
                'saison' => $s['saison'],
                'episode' => $s['episode'],
                'code' => $s['code'],
                'titre' => $s['titre'] ?? '',
                'duree' => Format::duree($s['duree']),
                'nom' => ' : ' . Format::titrePrecis((string) $oeuvre['titre'], (string) $oeuvre['type'], isset($oeuvre['annee']) ? (int) $oeuvre['annee'] : null) . ' ' . $s['code'],
            ],
            'semaine' => self::semaine($membre),
        ];
    }

    /**
     * Chiffres « Tes 7 derniers jours » de l'accueil (data-suivi-semaine), mêmes règles que Suivi::accueil : textes prêts
     * à poser ; actif : le bilan s'affiche (sinon la zone est relue pour le faire apparaître).
     * @return array{actif: bool, regardees: string, episodes: string, films: string, episodesLibelle: string, filmsLibelle: string}
     */
    private static function semaine(int $membre): array
    {
        $s = ['minutes' => 0, 'episodes' => 0, 'films' => 0];
        foreach (Durees::visionnages($membre, date('Y-m-d H:i:s', time() - 7 * 86400)) as $v) {
            $s['minutes'] += $v['duree'];
            $s[$v['episode'] !== null ? 'episodes' : 'films']++;
        }
        return [
            'actif' => $s['minutes'] > 0,
            'regardees' => Format::duree($s['minutes']),
            'episodes' => (string) $s['episodes'],
            'films' => (string) $s['films'],
            'episodesLibelle' => $s['episodes'] > 1 ? 'épisodes cochés' : 'épisode coché',
            'filmsLibelle' => $s['films'] > 1 ? 'films vus' : 'film vu',
        ];
    }

    /** Membre connecté pour un envoi : jeton CSRF et origine vérifiés d'abord, puis session ; sinon 403. */
    private static function membrePost(): int
    {
        header('Cache-Control: no-store');
        if (wants_json() && Csrf::$onReject === null) {
            // Refus lisible par suivi.js : même 403 et même message générique, en JSON au lieu de la page d'erreur.
            Csrf::$onReject = static function (int $statut, string $message): void {
                json_response(['ok' => false, 'message' => $message], $statut);
            };
        }
        Csrf::check();
        $m = MembreAuth::current();
        if ($m === null) {
            self::erreur(403, 'Connecte-toi pour suivre tes titres.');
        }
        return (int) $m['id'];
    }

    /**
     * @template T
     * @param callable(): T $travail
     * @return T
     */
    private static function sansPanne(callable $travail): mixed
    {
        try {
            return $travail();
        } catch (SourceIndisponible $e) {
            error_log('Suivi, TMDB : ' . $e->getMessage());
            header('Retry-After: 60');
            self::erreur(503, 'Les fiches viennent de TMDB, qui ne répond pas pour le moment. Réessaie dans une minute.');
        }
    }

    private static function erreur(int $statut, string $message): never
    {
        if (wants_json()) {
            json_response(['ok' => false, 'message' => $message], $statut);
        }
        throw new HttpException($statut, $message);
    }

    /** @param array<mixed> $src */
    private static function champ(array $src, string $nom): string
    {
        $v = $src[$nom] ?? '';
        return is_string($v) ? $v : '';
    }
}
