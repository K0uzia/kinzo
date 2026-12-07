<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Avis;

use App\Core\Db;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreAuth;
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

    /** Section « Notes et avis » d'une fiche (saison 0) ou d'une saison. @param array<string, mixed> $oeuvre */
    public static function fiche(array $oeuvre, int $saison, string $retour): string
    {
        $m = MembreAuth::current();
        if ($m === null) {
            return '';
        }
        $moi = (int) $m['id'];
        $media = (string) $oeuvre['media'];
        $tmdb = (int) $oeuvre['tmdb_id'];
        $ligne = Suivi::ligne($moi, $media, $tmdb);
        $amis = Avis::desAmis($moi, $media, $tmdb, $saison);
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
        $type = (string) $oeuvre['type'];
        $listes = $saison === 0 && $ligne !== null ? Top::listesPour($type) : [];
        return self::style() . View::capture('avis/fiche', [
            'oeuvre' => $oeuvre,
            'saison' => $saison,
            'retour' => $retour,
            'moi' => ['id' => $moi, 'pseudo' => (string) $m['pseudo'], 'avatar' => \App\Membre\Profil::avatar($m['avatar'] ?? null, $moi), 'visibilite' => \App\Membre\Profil::visibilite($m['visibilite'] ?? null)],
            'dansListe' => $ligne !== null,
            'noteTitre' => $ligne['note'] ?? null,
            'mien' => $mien,
            'amis' => $amis,
            'nbAmis' => count(Avis::amisLisibles($moi)),
            'reactions' => Avis::reactions($moi, $auteurs),
            'toutVu' => Avis::aToutVu($moi, $media, $tmdb, $saison),
            'kinzo' => $saison > 0 ? Avis::kinzoSaison($tmdb, $saison) : null,
            'listes' => $listes,
            'positions' => $listes !== [] ? Top::positions($moi, $media, $tmdb) : [],
            'comptes' => $listes !== [] ? Top::comptes($moi) : [],
            'message' => self::message('fiche'),
            'saisieAvis' => AvisController::saisies('avis')[AvisController::cleCible($media, $tmdb, $saison)] ?? null,
            'saisiesReponses' => AvisController::saisies('reponse'),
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
