<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Core\Db;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Social\Profils;

/**
 * Blocs du contenu des membres posés dans les pages des autres domaines : cœur et « Ajouter à une liste » des fiches,
 * listes et favoris du profil, lien « Signalements » du menu de l'administrateur. Génériques : un objet est une sorte et
 * un identifiant (Objets), les défis (F24) reprendront coeur(), vote() et signaler() tels quels.
 * Tant que la migration 490 n'est pas appliquée (base d'un serveur pas encore migré), les blocs sont absents : la page
 * qui les porte s'affiche comme avant.
 * Message d'une action (poser) : une phrase dans le bloc qui l'a demandée, lue une fois, jamais une bulle flottante ;
 * relu sans rechargement avec JavaScript (zones.js : le bloc est dans une zone).
 */
final class Blocs
{
    private const MIGRATION = '490_communaute.sql';
    private static ?bool $actif = null;
    private static bool $style = false;
    private static bool $styleSignaler = false;
    /** @var array<string, array{message: string, type: string}> */
    private static array $reussites = [];

    /** Vrai si la migration du contenu des membres est appliquée. */
    public static function actif(): bool
    {
        if (self::$actif === null) {
            try {
                self::$actif = Db::run('SELECT 1 FROM schema_migrations WHERE name = ?', [self::MIGRATION])->fetchColumn() !== false;
            } catch (\PDOException) {
                self::$actif = false;
            }
        }
        return self::$actif;
    }

    /** Message pour le bloc $cible de la page suivante. */
    public static function poser(string $message, string $type, string $cible): void
    {
        Session::start();
        $_SESSION['communaute_message'] = ['message' => $message, 'type' => $type, 'cible' => $cible];
    }

    /** Message du bloc $cible, lu une fois (une page demandée d'avance ne le consomme pas). @return ?array{message: string, type: string} */
    public static function message(string $cible): ?array
    {
        Session::resume();
        $m = $_SESSION['communaute_message'] ?? null;
        if (!is_array($m) || !is_string($m['message'] ?? null) || ($m['cible'] ?? null) !== $cible) {
            return null;
        }
        if (!Session::anticipee()) {
            unset($_SESSION['communaute_message']);
        }
        return ['message' => (string) $m['message'], 'type' => (string) ($m['type'] ?? 'succes')];
    }

    /**
     * Message d'un bouton bascule (cœur, vote), lu une fois et rendu seulement s'il dit un refus : une réussite se lit
     * sur le bouton lui-même (état enfoncé, cœur plein, score), et le focus y reste après l'envoi sans rechargement.
     * La réussite lue est gardée pour la même page (reussite) : le vote l'écrit aussi (décision du 2026-12-08).
     * @return ?array{message: string, type: string}
     */
    public static function refus(string $cible): ?array
    {
        $m = self::message($cible);
        if ($m !== null && $m['type'] !== 'erreur') {
            self::$reussites[$cible] = $m;
        }
        return $m !== null && $m['type'] === 'erreur' ? $m : null;
    }

    /**
     * Réussite du bloc $cible lue par refus() sur cette page, rendue une fois (vote : « Ton vote pour est compté. »,
     * phrase annoncée à côté du score, le focus reste sur le bouton). @return ?array{message: string, type: string}
     */
    public static function reussite(string $cible): ?array
    {
        $m = self::$reussites[$cible] ?? null;
        unset(self::$reussites[$cible]);
        return $m;
    }

    /** Cœur d'un objet (formulaire d'un bouton bascule). */
    public static function coeur(int $membre, string $sorte, int $id, string $nom, string $retour, string $classe = ''): string
    {
        return View::capture('communaute/coeur', ['sorte' => $sorte, 'id' => $id, 'nom' => $nom, 'retour' => $retour, 'classe' => $classe,
            'pose' => Favoris::est($membre, $sorte, $id), 'message' => self::refus('favori-' . $sorte . '-' . $id)]);
    }

    /**
     * Fiche d'une œuvre (panneau « Ton suivi ») : cœur et « Ajouter à une liste ». Rien pour un visiteur ni avant la
     * migration. @param array<string, mixed> $oeuvre
     */
    public static function fiche(array $oeuvre, string $retour): string
    {
        $membre = self::actif() ? MembreAuth::current() : null;
        if ($membre === null) {
            return '';
        }
        $id = (int) $membre['id'];
        $media = $oeuvre['type'] === 'film' ? 'film' : 'serie';
        $tmdb = (int) $oeuvre['tmdb_id'];
        // Feuille du bloc posée avec lui (la page de la fiche ne la demande pas), une fois par page.
        return self::style() . View::capture('communaute/fiche', [
            'coeur' => self::coeur($id, $media, $tmdb, (string) $oeuvre['titre'], $retour),
            'media' => $media, 'tmdb' => $tmdb, 'titre' => (string) $oeuvre['titre'], 'retour' => $retour,
            'listes' => ListesPerso::choix($id, $media, $tmdb), 'pseudo' => (string) $membre['pseudo'],
            'message' => self::message('listes-' . $media . '-' . $tmdb),
        ]);
    }

    /**
     * Profil /@pseudo/ : ses listes montrées sur le profil (quatre au plus) et ses favoris, ce que $lecteur peut en voir.
     * L'appelant a déjà vérifié que $lecteur voit le profil. @param array{id: int, pseudo: string} $profil
     */
    public static function profil(array $profil, int $lecteur): string
    {
        if (!self::actif() || !Profils::peutVoir($lecteur, $profil['id'], (string) ($profil['visibilite'] ?? 'prive'))) {
            return '';
        }
        // Chez soi aussi, le profil montre ce que voient les autres : seulement les listes « sur mon profil », non privées.
        $listes = array_values(array_filter(ListesPerso::duMembre($profil['id'], $lecteur), static fn (array $l): bool => $l['sur_profil'] && ($l['visibilite'] !== 'prive' || $profil['id'] !== $lecteur)));
        $ids = array_column($listes, 'id');
        return View::capture('communaute/profil', [
            'profil' => $profil, 'moi' => $profil['id'] === $lecteur,
            'listes' => array_slice($listes, 0, 3), 'nombreListes' => count($listes),
            'nombres' => ListesPerso::nombres($ids), 'apercus' => ListesPerso::apercus($ids), 'progressions' => ListesPerso::progressions($lecteur, $ids),
            'favoris' => Favoris::groupes($profil['id'], $lecteur),
        ]);
    }

    /** Lien vers communaute.css, une fois par page. */
    private static function style(): string
    {
        if (self::$style) {
            return '';
        }
        self::$style = true;
        return '<link rel="stylesheet" href="' . e(asset('/assets/css/communaute.css')) . '">' . PHP_EOL;
    }

    /**
     * Liens vers communaute.css (champs du formulaire) et signaler.css, une fois par page : demandés par le volet
     * « Signaler » (liste, défi, avis publics d'une fiche, saison comprise). Une feuille déjà dans l'en-tête n'est pas
     * reposée (le gabarit remonte et dédoublonne les feuilles du corps).
     */
    public static function styleSignaler(): string
    {
        if (self::$styleSignaler) {
            return '';
        }
        self::$styleSignaler = true;
        return self::style() . '<link rel="stylesheet" href="' . e(asset('/assets/css/signaler.css')) . '">' . PHP_EOL;
    }

    /** Remise à zéro entre deux rendus (tests). */
    public static function oublier(): void
    {
        self::$style = false;
        self::$styleSignaler = false;
        self::$reussites = [];
        self::$actif = null;
    }

    /** Entrées du menu du compte propres au contenu des membres (layout) : Mes favoris, Explorer, et Signalements pour l'administrateur. @param ?array<string, mixed> $compte @return array<string, string> */
    public static function pages(?array $compte): array
    {
        if ($compte === null || !self::actif()) {
            return [];
        }
        return ['/favoris/' => 'Mes favoris'] + (Moderation::estAdmin((int) $compte['id']) ? ['/admin/signalements/' => 'Signalements'] : []);
    }
}
