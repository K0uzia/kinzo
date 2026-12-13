<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Avis;

use App\Core\Db;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Oeuvres\Catalogue;
use App\Suivi\Suivi;

/**
 * Morceaux de pages des notes, avis et top 10, posés dans les gabarits des autres domaines par une seule ligne :
 * fiches (templates/oeuvres/film.php, serie.php, saison.php), profil (templates/social/profil.php), Mes stats
 * (templates/suivi/stats.php). Rien pour un visiteur sans compte.
 * La feuille avis.css est demandée par le bloc lui-même (lien dans le corps de la page, permis par HTML) : les
 * contrôleurs des fiches et du profil ne changent pas. Une seule fois par page.
 */
final class Blocs
{
    private static bool $style = false;
    /** @var array{message: string, type: string, zone: string, cible: string}|null|false false : pas encore lu */
    private static array|null|false $message = false;

    /**
     * Section « Notes et avis » d'une fiche (saison 0) ou d'une saison, pour un membre, puis « Avis des membres » (avis
     * publics, Publics) pour tous, visiteur compris. Aucun avis public : rien de plus, ni section ni feuille de style.
     * @param array<string, mixed> $oeuvre
     */
    public static function fiche(array $oeuvre, int $saison, string $retour): string
    {
        $m = MembreAuth::current();
        $media = (string) $oeuvre['media'];
        $tmdb = (int) $oeuvre['tmdb_id'];
        $tri = ($_GET['avis'] ?? null) === 'recents' ? 'recents' : 'aimes';
        if ($m === null) {
            $publics = Publics::pour(0, $media, $tmdb, $saison, [], $tri);
            return $publics === [] ? '' : self::style() . self::publics($oeuvre, $saison, $retour, $publics, $tri, null, false);
        }
        $moi = (int) $m['id'];
        $ligne = Suivi::ligne($moi, $media, $tmdb);
        $amis = Avis::desAmis($moi, $media, $tmdb, $saison);
        $lisibles = Avis::amisLisibles($moi);
        $publics = Publics::pour($moi, $media, $tmdb, $saison, array_keys($lisibles), $tri);
        $signaler = self::signaleur($moi, $retour);
        $mien = Avis::mien($moi, $media, $tmdb, $saison);
        $auteurs = [];
        foreach ($amis as $a) {
            if ($a['avis'] !== null) {
                $auteurs[$a['avis']['id']] = $a['ami']['id'];
            }
        }
        if ($mien !== null && $mien['texte'] !== null) {
            $auteurs[$mien['id']] = $moi;
        }
        // Tops proposés d'après le rangement : un film d'animation japonaise va dans le top anime (décision du 2026-12-13).
        $listes = $saison === 0 && $ligne !== null ? Top::listesPour(Catalogue::rangement($oeuvre)) : [];
        $message = self::message('fiche');
        // Fenêtre des formulaires (écrire, modifier, signaler) : posée par le gabarit (partials/fenetre-formulaire).
        return self::style() . View::capture('avis/fiche', [
            'oeuvre' => $oeuvre,
            'saison' => $saison,
            'retour' => $retour,
            'moi' => ['id' => $moi, 'pseudo' => (string) $m['pseudo'], 'avatar' => \App\Membre\Profil::avatar($m['avatar'] ?? null, $moi), 'visibilite' => \App\Membre\Profil::visibilite($m['visibilite'] ?? null)],
            'dansListe' => $ligne !== null,
            'noteTitre' => $ligne['note'] ?? null,
            'mien' => $mien,
            'amis' => $amis,
            'nbAmis' => count($lisibles),
            'reactions' => Avis::reactions($moi, $auteurs),
            'choix' => Publics::actif(),
            'signaler' => $signaler,
            'ancresPubliques' => array_map(static fn (array $p): string => 'avis-' . $p['id'], $publics),
            'toutVu' => Avis::aToutVu($moi, $media, $tmdb, $saison),
            'kinzo' => $saison > 0 ? Avis::kinzoSaison($tmdb, $saison) : null,
            'listes' => $listes,
            'positions' => $listes !== [] ? Top::positions($moi, $media, $tmdb) : [],
            'comptes' => $listes !== [] ? Top::comptes($moi) : [],
            'message' => $message,
            'saisieAvis' => AvisController::saisies('avis')[AvisController::cleCible($media, $tmdb, $saison)] ?? null,
            'saisiesReponses' => AvisController::saisies('reponse'),
        ]) . ($publics !== [] ? self::publics($oeuvre, $saison, $retour, $publics, $tri, $message, true, $signaler) : '');
    }

    /**
     * « Avis des membres » : avis publics d'une cible, les PREMIERS d'abord (« Tout afficher » : ?tous-avis=1), triés par
     * ?avis=recents ou par « j'aime ». Feuille avis-publics.css demandée ici, seulement quand la section existe.
     * @param array<string, mixed> $oeuvre @param list<array<string, mixed>> $publics @param ?array{message: string, type: string, zone: string, cible: string} $message
     * @param ?callable(int, string): string $signaler volet « Signaler » d'un avis (membre), null pour un visiteur
     */
    private static function publics(array $oeuvre, int $saison, string $retour, array $publics, string $tri, ?array $message, bool $membre, ?callable $signaler = null): string
    {
        $tous = ($_GET['tous-avis'] ?? null) === '1';
        $entrees = \App\Oeuvres\OeuvresController::entrees($retour);
        return '<link rel="stylesheet" href="' . e(asset('/assets/css/avis-publics.css')) . '">' . PHP_EOL . View::capture('avis/publics', [
            'oeuvre' => $oeuvre,
            'saison' => $saison,
            'retour' => $retour,
            'publics' => $tous ? $publics : array_slice($publics, 0, Publics::PREMIERS),
            'total' => count($publics),
            'tous' => $tous,
            'tri' => $tri,
            'membre' => $membre,
            'message' => $message,
            'signaler' => $signaler,
            // « Écrire un avis » d'un visiteur : la création de compte garde le geste (App\Suivi\GesteAttente, décision H).
            'inscription' => $entrees['gestes']['avis'] ?? $entrees['inscription'],
            'connexion' => $entrees['connexion'],
            'toutVu' => $membre && ($m = MembreAuth::current()) !== null && Avis::aToutVu((int) $m['id'], (string) $oeuvre['media'], (int) $oeuvre['tmdb_id'], $saison),
            'contact' => (string) config('legal.email', ''),
            'base' => (string) (\App\Membre\MembreMails::urlPublique() ?? ''),
        ]);
    }

    /** @return ?callable(int, string): string volet « Signaler » d'un avis public lu par $membre (null sans la modération) */
    private static function signaleur(int $membre, string $retour): ?callable
    {
        if (!Publics::actif() || !\App\Communaute\Blocs::actif()) {
            return null;
        }
        return static fn (int $avis, string $nom): string => View::capture('communaute/signaler', [
            'sorte' => 'avis', 'id' => $avis, 'nom' => $nom, 'retour' => $retour,
            'deja' => \App\Communaute\Moderation::dejaSignale($membre, 'avis', $avis),
            'message' => \App\Communaute\Blocs::message('signaler-avis-' . $avis),
        ]);
    }

    /**
     * Profil /@pseudo/ : top 10 (aperçu, lien vers la page) et derniers avis (amis seulement). Le contrôleur du profil a
     * déjà vérifié que le lecteur voit ce profil. $partie : « top », « avis » ou « tout » (les deux, dans cet ordre) ; le
     * profil pose le top en tête et les avis en fin de page.
     * @param array{id: int, pseudo: string, avatar: string, visibilite: string} $profil
     */
    public static function profil(array $profil, string $partie = 'tout'): string
    {
        $m = MembreAuth::current();
        if ($m === null) {
            return '';
        }
        $lecteur = (int) $m['id'];
        $moi = $lecteur === $profil['id'];
        $comptes = Top::comptes($profil['id']);
        $liste = Top::parDefaut($comptes);
        $titres = $partie !== 'avis' ? array_values(array_filter(Top::lire($profil['id'], $liste), static fn (array $t): bool => $t['oeuvre'] !== null)) : [];
        $avis = $partie !== 'top' ? Avis::derniers($lecteur, $profil) : [];
        // Affiche de chaque titre commenté (petite vignette à côté de l'avis), lue dans le cache des fiches.
        foreach ($avis as $i => $a) {
            $o = \App\Core\Db::run('SELECT id, affiche FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$a['media'], $a['tmdb_id']])->fetch();
            $avis[$i]['oeuvre_id'] = $o ? (int) $o['id'] : null;
            $avis[$i]['affiche'] = $o && is_string($o['affiche']) ? $o['affiche'] : null;
        }
        // Rien à montrer : un autre que le propriétaire ne voit pas la section ; le propriétaire voit l'invitation du top.
        if ($titres === [] && $avis === [] && ($partie === 'avis' || !$moi)) {
            return '';
        }
        return ($partie === 'tout' ? self::style() : '') . View::capture('avis/profil', [
            'profil' => $profil,
            'moi' => $moi,
            'partie' => $partie,
            'liste' => $liste,
            'comptes' => $comptes,
            'titres' => $titres,
            'avis' => $avis,
        ]);
    }

    /**
     * Mes stats : répartition des notes, note moyenne par genre et « toi vs tes amis » (F38). Rien sans note.
     * Styles dans stats.css (classes propres à la page) : avis.css n'est pas demandé ici.
     */
    public static function stats(): string
    {
        $m = MembreAuth::current();
        if ($m === null) {
            return '';
        }
        $id = (int) $m['id'];
        $genres = Avis::moyennesParGenre($id);
        if ($genres === []) {
            return '';
        }
        return View::capture('avis/stats', ['genres' => $genres, 'versus' => Avis::versusAmis($id), 'repartition' => self::repartition($id)]);
    }

    /**
     * Nombre de titres par note, de 1 (0,5 sur 5) à 10 (5 sur 5), notes absentes à 0 : l'histogramme de Mes stats.
     * @return array<int, int>
     */
    public static function repartition(int $membre): array
    {
        $sortie = array_fill(1, 10, 0);
        foreach (Db::run('SELECT note, COUNT(*) AS n FROM suivis WHERE membre_id = ? AND note BETWEEN 1 AND 10 GROUP BY note', [$membre])->fetchAll() as $l) {
            $sortie[(int) $l['note']] = (int) $l['n'];
        }
        return $sortie;
    }

    /**
     * Message du dernier envoi des notes, avis ou du top, lu une seule fois par page et seulement par sa zone.
     * @return ?array{message: string, type: string, zone: string, cible: string}
     */
    public static function message(string $zone): ?array
    {
        if (self::$message === false) {
            Session::resume();
            $m = $_SESSION['avis_message'] ?? null;
            self::$message = is_array($m) && is_string($m['message'] ?? null) ? [
                'message' => $m['message'],
                'type' => (string) ($m['type'] ?? 'succes'),
                'zone' => (string) ($m['zone'] ?? 'fiche'),
                'cible' => (string) ($m['cible'] ?? ''),
            ] : null;
        }
        if (self::$message === null || self::$message['zone'] !== $zone) {
            return null;
        }
        $m = self::$message;
        self::$message = null;
        unset($_SESSION['avis_message']);
        return $m;
    }

    /** Lien vers avis.css, une fois par page (une page qui l'a déjà dans son en-tête le repose sans effet). */
    private static function style(): string
    {
        if (self::$style) {
            return '';
        }
        self::$style = true;
        return '<link rel="stylesheet" href="' . e(asset('/assets/css/avis.css')) . '">' . PHP_EOL;
    }

    /** Remise à zéro entre deux rendus (tests). */
    public static function oublier(): void
    {
        self::$style = false;
        self::$message = false;
    }
}
