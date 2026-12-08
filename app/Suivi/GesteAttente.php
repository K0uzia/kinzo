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
 * Une série « Vu » devient « Ajouter » : on ne sait pas quels épisodes ont été vus.
 */
final class GesteAttente
{
    public const GESTES = ['vu', 'ajout', 'note', 'avis'];
    private const SESSION = 'membre-geste';
    private const DUREE = 48 * 3600;
    private const FICHE = '#^/(film|serie|anime)/([1-9][0-9]{0,9})/$#';

    /**
     * Geste valide depuis un paramètre et la page d'où il vient (une fiche), sinon null.
     * @return ?array{geste: string, media: string, tmdb: int, retour: string}
     */
    public static function depuis(mixed $geste, ?string $retour): ?array
    {
        if (!is_string($geste) || !in_array($geste, self::GESTES, true) || $retour === null || preg_match(self::FICHE, $retour, $m) !== 1) {
            return null;
        }
        $media = $m[1] === 'film' ? 'film' : 'serie';
        if ($geste === 'vu' && $media === 'serie') {
            $geste = 'ajout';
        }
        return ['geste' => $geste, 'media' => $media, 'tmdb' => (int) $m[2], 'retour' => $retour];
    }

    /** Lien de création de compte qui porte le geste (retour : la fiche affichée, chemin local déjà validé). */
    public static function lien(string $geste, ?string $retour): string
    {
        $q = array_filter(['retour' => $retour, 'geste' => self::depuis($geste, $retour) !== null ? $geste : null]);
        return MembreMails::chemin('inscription/') . ($q !== [] ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
    }

    /** Range le geste posté avec l'inscription (après un envoi accepté). */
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
        if (!is_array($g) || !is_int($g['expire'] ?? null) || $g['expire'] < time() || self::depuis($g['geste'] ?? null, $g['retour'] ?? null) === null) {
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
            'ajout' => ($titre ?? 'Ce titre') . ' arrivera dans Ma liste dès que tu auras confirmé ton adresse.',
            default => 'Dès que tu auras confirmé ton adresse, tu reviens sur' . ($titre !== null ? ' ' . $titre : ' la fiche') . ' pour ' . ($g['geste'] === 'note' ? 'le noter.' : 'écrire ton avis.'),
        };
    }

    /** Verbe du titre de la fenêtre : « Crée ton compte pour cocher Inception ». */
    public static function pour(string $geste): string
    {
        return match ($geste) {
            'vu' => 'pour cocher',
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
        if (($r['etat'] ?? '') === 'ok' && $cible !== null && is_string($r['jeton'] ?? null)) {
            // Premier passage : la suite proposée dans la phrase, remplir son historique (Bienvenue).
            Geste::retenir($cible, 'C\'est noté : ' . ($g['geste'] === 'vu' ? $titre . ' est coché.' : $titre . ' est dans Ma liste, dans « À voir ».'), (string) $r['jeton'], $g['retour'],
                ['href' => '/bienvenue/', 'texte' => 'Remplir ton historique en 2 minutes', 'detail' => '']);
        } elseif (($r['etat'] ?? '') === 'deja') {
            Session::flash('C\'est noté : ' . $titre . ($g['geste'] === 'vu' ? ' est déjà coché.' : ' est déjà dans Ma liste.'), 'succes');
        } else {
            Session::flash('Ton compte est actif, mais ' . ($g['geste'] === 'vu' ? 'le « Vu »' : 'l\'ajout') . ' n\'a pas pu être fait : refais-le sur cette fiche.', 'info');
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
