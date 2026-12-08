<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Core\Db;
use App\Core\Session;
use App\Membre\MembreMails;

/**
 * Geste demandé par un visiteur sur une fiche (Vu, Ajouter, Noter, Écrire un avis), gardé pendant son inscription et
 * appliqué une fois son compte confirmé (décision du 2026-12-08, question H ; maquette refonte-parcours/fiches.md).
 * - Le lien d'inscription porte le geste (?geste=vu) et la fiche d'origine (?retour=/film/27205/) : il ne fait rien par
 *   lui-même (aucune action déclenchée par un GET).
 * - L'envoi du formulaire d'inscription (POST, protections du formulaire) range le geste dans la session de ce navigateur,
 *   48 heures au plus (durée du lien de confirmation), jamais dans l'e-mail.
 * - La confirmation (POST, compte du même navigateur) l'applique : film « Vu », titre ajouté à Ma liste (À voir) avec
 *   « Annuler » à côté du bouton ; « Noter » et « Écrire un avis » mènent à la note de la fiche. La phrase commence par
 *   « C'est noté : ». Ouvert dans un autre navigateur, le lien confirme le compte sans geste.
 * Une série « Vu » devient « Ajouter » : on ne sait pas quels épisodes ont été vus. La case d'un épisode (fiche d'une
 * série, page de saison) garde l'épisode : « episode-1-3 » coche S01 É03. La recherche porte le geste sur la fiche du
 * résultat (retour : sa fiche).
 */
final class GesteAttente
{
    public const GESTES = ['vu', 'ajout', 'note', 'avis'];
    private const SESSION = 'membre-geste';
    private const DUREE = 48 * 3600;
    private const FICHE = '#^/(film|serie|anime)/([1-9][0-9]{0,9})/(?:saison/([0-9]{1,4})/)?$#';
    private const EPISODE = '/^episode-([0-9]{1,4})-([1-9][0-9]{0,3})$/';

    /**
     * Geste valide depuis un paramètre et la page d'où il vient (une fiche ou la page d'une saison), sinon null.
     * @return ?array{geste: string, media: string, tmdb: int, retour: string, saison?: int, episode?: int}
     */
    public static function depuis(mixed $geste, ?string $retour): ?array
    {
        if (!is_string($geste) || $retour === null || preg_match(self::FICHE, $retour, $m) !== 1 || ($m[1] === 'film' && ($m[3] ?? '') !== '')) {
            return null;
        }
        $media = $m[1] === 'film' ? 'film' : 'serie';
        if (preg_match(self::EPISODE, $geste, $ep) === 1) {
            return $media === 'serie' ? ['geste' => 'episode', 'media' => 'serie', 'tmdb' => (int) $m[2], 'retour' => $retour, 'saison' => (int) $ep[1], 'episode' => (int) $ep[2]] : null;
        }
        if (!in_array($geste, self::GESTES, true)) {
            return null;
        }
        if ($geste === 'vu' && $media === 'serie') {
            $geste = 'ajout';
        }
        return ['geste' => $geste, 'media' => $media, 'tmdb' => (int) $m[2], 'retour' => $retour];
    }

    /** Valeur du geste dans un lien ou un champ caché (« vu », « episode-1-3 »). @param array{geste: string, saison?: int, episode?: int} $g */
    public static function valeur(array $g): string
    {
        return $g['geste'] === 'episode' ? 'episode-' . ($g['saison'] ?? 0) . '-' . ($g['episode'] ?? 0) : $g['geste'];
    }

    /**
     * Attributs d'un lien de visiteur qui mène à la création de compte en gardant le geste (href, titre et phrase repris
     * par la fenêtre du compte : data-geste-titre, data-geste-annonce). Geste invalide : simple lien d'inscription.
     * Échappés ici. $titre : nom de l'œuvre.
     */
    public static function invite(string $geste, ?string $retour, string $titre): string
    {
        $d = self::donnees($geste, $retour, $titre);
        return ' href="' . e($d['href']) . '"' . ($d['titre'] !== '' ? ' data-geste-titre="' . e($d['titre']) . '" data-geste-annonce="' . e($d['annonce']) . '"' : '');
    }

    /**
     * Lien, titre et phrase d'un geste de visiteur (invite(), et JSON de la recherche que recherche.js pose sur ses
     * liens). Geste invalide : lien d'inscription seul, titre et phrase vides. @return array{href: string, titre: string, annonce: string}
     */
    public static function donnees(string $geste, ?string $retour, string $titre): array
    {
        $g = self::depuis($geste, $retour);
        if ($g === null) {
            return ['href' => self::lien('', $retour), 'titre' => '', 'annonce' => ''];
        }
        $quoi = $g['geste'] === 'episode' ? Suivi::code((int) $g['saison'], (int) $g['episode']) . ' de ' . $titre : $titre;
        return ['href' => self::lien($geste, $retour), 'titre' => 'Crée ton compte ' . self::pour($g['geste']) . ' ' . $quoi, 'annonce' => self::annonce($g)];
    }

    /** Lien de création de compte qui porte le geste (retour : la fiche affichée, chemin local déjà validé). */
    public static function lien(string $geste, ?string $retour): string
    {
        $q = array_filter(['retour' => $retour, 'geste' => self::depuis($geste, $retour) !== null ? $geste : null]);
        return MembreMails::chemin('inscription/') . ($q !== [] ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
    }

    /** Range le geste posté avec l'inscription (après un envoi accepté, page d'une saison comprise). */
    public static function garder(mixed $geste, ?string $retour): void
    {
        $g = self::depuis($geste, $retour);
        if ($g === null) {
            return;
        }
        Session::start();
        $_SESSION[self::SESSION] = $g + ['expire' => time() + self::DUREE];
    }

    /** Geste en attente dans cette session, sans le consommer (phrase « Regarde tes e-mails »). @return ?array{geste: string, media: string, tmdb: int, retour: string, expire: int} */
    public static function attente(): ?array
    {
        Session::resume();
        $g = $_SESSION[self::SESSION] ?? null;
        if (!is_array($g) || !is_int($g['expire'] ?? null) || $g['expire'] < time() || !is_string($g['geste'] ?? null)
            || self::depuis(self::valeur($g), $g['retour'] ?? null) === null) {
            return null;
        }
        return $g;
    }

    /**
     * Phrase qui annonce le geste à venir : « Ton « Vu » sur Inception sera fait dès que tu auras confirmé ton adresse. »
     * @param array{geste: string, media: string, tmdb: int} $g
     */
    public static function annonce(array $g): string
    {
        $titre = self::titre($g['media'], $g['tmdb']);
        $sur = $titre !== null ? ' ' . $titre : ($g['media'] === 'film' ? ' ce film' : ' ce titre');
        return match ($g['geste']) {
            'vu' => 'Ton « Vu » sur' . $sur . ' sera fait dès que tu auras confirmé ton adresse.',
            'episode' => 'Ton « Vu » sur ' . Suivi::code((int) ($g['saison'] ?? 0), (int) ($g['episode'] ?? 0)) . ($titre !== null ? ' de ' . $titre : '') . ' sera fait dès que tu auras confirmé ton adresse.',
            'ajout' => ($titre ?? 'Ce titre') . ' arrivera dans Ma liste dès que tu auras confirmé ton adresse.',
            default => 'Dès que tu auras confirmé ton adresse, tu reviens sur' . ($titre !== null ? ' ' . $titre : ' la fiche') . ' pour ' . ($g['geste'] === 'note' ? 'le noter.' : 'écrire ton avis.'),
        };
    }

    /** Verbe du titre de la fenêtre : « Crée ton compte pour cocher Inception ». */
    public static function pour(string $geste): string
    {
        return match ($geste) {
            'vu', 'episode' => 'pour cocher',
            'ajout' => 'pour ajouter',
            'note' => 'pour noter',
            default => 'pour donner ton avis sur',
        };
    }

    /**
     * Applique le geste en attente au membre qui vient de confirmer son compte, une seule fois, puis l'oublie ; rend la
     * page où aller (la fiche, ancrée sur la note pour Noter et Écrire un avis), ou null sans geste.
     */
    public static function appliquer(int $membre): ?string
    {
        $g = self::attente();
        unset($_SESSION[self::SESSION]);
        if ($g === null) {
            return null;
        }
        $titre = self::titre($g['media'], $g['tmdb']) ?? ($g['media'] === 'film' ? 'Ce film' : 'Ce titre');
        try {
            if ($g['geste'] === 'vu') {
                $d = ['media' => 'film', 'tmdb' => $g['tmdb'], 'portee' => 'film', 'saison' => null, 'episode' => null, 'revu' => false, 'cle' => Suivi::cle(), 'le' => null];
                $r = Suivi::cocher($membre, $d);
                $cible = Geste::cible('/suivi/vu/', ['media' => 'film', 'id' => $g['tmdb'], 'portee' => 'film']);
            } elseif ($g['geste'] === 'episode') {
                $d = ['media' => 'serie', 'tmdb' => $g['tmdb'], 'portee' => 'episode', 'saison' => (int) $g['saison'], 'episode' => (int) $g['episode'], 'revu' => false, 'cle' => Suivi::cle(), 'le' => null];
                $r = Suivi::cocher($membre, $d);
                $cible = Geste::cible('/suivi/vu/', ['media' => 'serie', 'id' => $g['tmdb'], 'portee' => 'episode', 'saison' => (int) $g['saison'], 'episode' => (int) $g['episode']]);
            } elseif ($g['geste'] === 'ajout') {
                $r = Suivi::changerStatut($membre, $g['media'], $g['tmdb'], 'a_voir', Suivi::cle());
                $cible = Geste::cible('/suivi/statut/', ['media' => $g['media'], 'id' => $g['tmdb']]);
            } else {
                Session::flash('C\'est noté : ton compte est actif. ' . ($g['geste'] === 'note' ? 'Mets ta note à ' . $titre . ' juste ici.' : 'Écris ton avis sur ' . $titre . ' juste ici.'), 'succes');
                return $g['retour'] . '#note-' . $g['tmdb'];
            }
        } catch (\Throwable) {
            $r = ['etat' => 'panne'];
            $cible = null;
        }
        // Titre relu après le geste : la fiche vient d'entrer dans le cache si elle n'y était pas.
        $titre = self::titre($g['media'], $g['tmdb']) ?? $titre;
        $coche = $g['geste'] === 'vu' || $g['geste'] === 'episode';
        // Épisode : « S01 É03 de Severance est coché. »
        $quoi = $g['geste'] === 'episode' ? Suivi::code((int) $g['saison'], (int) $g['episode']) . ' de ' . $titre : $titre;
        if (($r['etat'] ?? '') === 'ok' && $cible !== null && is_string($r['jeton'] ?? null)) {
            // Premier passage : la suite proposée dans la phrase, remplir son historique (Bienvenue).
            Geste::retenir($cible, 'C\'est noté : ' . ($coche ? $quoi . ' est coché.' : $titre . ' est dans Ma liste, dans « À voir ».'), (string) $r['jeton'], $g['retour'],
                ['href' => '/bienvenue/', 'texte' => 'Remplir ton historique en 2 minutes', 'detail' => '']);
        } elseif (($r['etat'] ?? '') === 'deja') {
            Session::flash('C\'est noté : ' . $quoi . ($coche ? ' est déjà coché.' : ' est déjà dans Ma liste.'), 'succes');
        } else {
            Session::flash('Ton compte est actif, mais ' . ($coche ? 'le « Vu »' : 'l\'ajout') . ' n\'a pas pu être fait : refais-le sur cette ' . ($g['geste'] === 'episode' ? 'page.' : 'fiche.'), 'info');
        }
        return $g['retour'];
    }

    /** Titre d'une œuvre déjà en cache (aucun appel à TMDB), sinon null. */
    private static function titre(string $media, int $tmdb): ?string
    {
        $t = Db::run('SELECT titre FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$media, $tmdb])->fetchColumn();
        return is_string($t) && $t !== '' ? $t : null;
    }
}
