<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

use App\Core\Csrf;
use App\Core\Session;
use App\Core\View;

/**
 * Dernier geste de suivi confirmé sur place (décision du 2026-12-05 : aucune bulle flottante).
 * Après la redirection 303 (sans JavaScript, ou action qui recharge la page), la page affiche à côté du bouton utilisé
 * « S01 É03 coché. Annuler », sans délai ; le geste est lu une seule fois : il disparaît au changement de page et
 * à l'action suivante (qui le remplace). Le serveur garde ses règles (10 min, dernier geste du titre : Suivi::annuler).
 *
 * Placement : chaque endroit possible (formulaire, ligne d'un titre, page) pose une marque ; le gabarit de page garde la
 * meilleure (Geste::placer) et retire les autres. Poids : 3 le bouton utilisé, 2 le même geste ailleurs sur la page,
 * 1 la zone du titre, 0 sous le titre de la page.
 * Cible : « film:500|vu:film|0| », « serie:100|vu:episode:1:3|1|barre » (œuvre, geste, bouton de l'épisode suivant, lieu).
 */
final class Geste
{
    private const CIBLE = '/^(film|serie):[1-9][0-9]{0,9}\|((vu|retirer):(film|serie|saison:[0-9]{1,4}|episode:[0-9]{1,4}:[0-9]{1,4})|statut|revoir|note)\|[01]\|[a-z]{0,12}$/';

    private static bool $lu = false;
    /** @var ?array{message: string, cible: string, jeton: ?string, retour: string, lien: ?array{href: string, texte: string, detail: string}, contexte?: ?string} */
    private static ?array $courant = null;
    /** @var list<array{poids: int, focus: bool}> */
    private static array $marques = [];

    /**
     * Cible d'un formulaire de suivi, depuis ses champs (ou ceux d'un POST), ou null si la demande est invalide.
     * @param array<mixed> $champs media, id, portee, saison, episode, statut
     */
    public static function cible(string $action, array $champs, bool $suivant = false, string $lieu = ''): ?string
    {
        $v = static fn (string $k): string => isset($champs[$k]) && (is_string($champs[$k]) || is_int($champs[$k])) ? (string) $champs[$k] : '';
        $media = $v('media') !== '' ? $v('media') : 'serie';
        $geste = match ($action) {
            '/suivi/vu/', '/suivi/retirer/' => ($action === '/suivi/vu/' ? 'vu:' : 'retirer:') . match ($v('portee')) {
                'episode' => 'episode:' . $v('saison') . ':' . $v('episode'),
                'saison' => 'saison:' . $v('saison'),
                default => $v('portee'),
            },
            '/suivi/statut/' => 'statut',
            '/suivi/revoir/' => 'revoir',
            '/suivi/note/' => 'note',
            default => '',
        };
        $cible = $media . ':' . $v('id') . '|' . $geste . '|' . ($suivant ? '1' : '0') . '|' . $lieu;
        return preg_match(self::CIBLE, $cible) === 1 ? $cible : null;
    }

    /**
     * Retient le geste pour la page suivante ; remplace le précédent. $jeton null : simple confirmation (« Annulé. »).
     * $lien : suite proposée dans la phrase (P10 : « Noter » après un film vu, « Écrire ton avis » après la note).
     * $contexte : titre de la série d'un épisode ou d'une saison, lu avant la phrase par un lecteur d'écran (texte masqué).
     * @param ?array{href: string, texte: string, detail: string} $lien
     */
    public static function retenir(string $cible, string $message, ?string $jeton, string $retour, ?array $lien = null, ?string $contexte = null): void
    {
        if (preg_match(self::CIBLE, $cible) !== 1) {
            return;
        }
        Session::start();
        $_SESSION['geste'] = ['message' => $message, 'cible' => $cible, 'jeton' => $jeton, 'retour' => $retour, 'lien' => $lien, 'contexte' => $contexte];
    }

    /** Cible postée par « Annuler » (champ caché), ou null. */
    public static function ciblePostee(mixed $brut): ?string
    {
        return is_string($brut) && preg_match(self::CIBLE, $brut) === 1 ? $brut : null;
    }

    /**
     * Geste à montrer sur cette page : lu une fois, effacé de la session aussitôt (il ne survit pas au changement de page).
     * @return ?array{message: string, cible: string, jeton: ?string, retour: string, lien: ?array{href: string, texte: string, detail: string}}
     */
    public static function courant(): ?array
    {
        if (!self::$lu) {
            self::$lu = true;
            Session::resume();
            $g = $_SESSION['geste'] ?? null;
            unset($_SESSION['geste']);
            self::$courant = is_array($g) && is_string($g['message'] ?? null) && is_string($g['cible'] ?? null) ? $g : null;
            $l = self::$courant['lien'] ?? null;
            if (self::$courant !== null && !(is_array($l) && is_string($l['href'] ?? null) && is_local_path($l['href']) && is_string($l['texte'] ?? null) && is_string($l['detail'] ?? null))) {
                self::$courant['lien'] = null;
            }
            if (self::$courant !== null && !is_string(self::$courant['contexte'] ?? null)) {
                self::$courant['contexte'] = null;
            }
        }
        return self::$courant;
    }

    /** Marque après un formulaire de suivi : vide si le geste ne le concerne pas. */
    public static function apres(string $cible): string
    {
        $g = self::courant();
        if ($g === null || preg_match(self::CIBLE, $cible) !== 1) {
            return '';
        }
        [$oeuvre, $geste, $suivant, $lieu] = explode('|', $cible);
        [$gOeuvre, $gGeste, $gSuivant, $gLieu] = explode('|', $g['cible']);
        if ($oeuvre !== $gOeuvre) {
            return '';
        }
        // Retrait (« Pas vu », « Tout décocher ») : sa phrase se pose aussi après le bouton qui coche la même chose.
        $meme = $geste === $gGeste || str_replace('retirer:', 'vu:', $geste) === str_replace('retirer:', 'vu:', $gGeste);
        $poids = match (true) {
            // Bouton de l'épisode suivant utilisé : le même bouton (même lieu) passe avant la case de l'épisode coché.
            $gSuivant === '1' && $suivant === '1' && $lieu === $gLieu => 3,
            $gSuivant === '0' && $suivant === '0' && $meme => 3,
            $meme => 2,
            default => 0,
        };
        return $poids > 0 ? self::marque($poids, true) : '';
    }

    /** Marque de zone : la ligne ou le panneau d'un titre ($oeuvre « serie:100 »), ou toute la page ($oeuvre null). */
    public static function zone(?string $oeuvre, bool $focus = true): string
    {
        $g = self::courant();
        if ($g === null || ($oeuvre !== null && !str_starts_with($g['cible'], $oeuvre . '|'))) {
            return '';
        }
        return self::marque(1, $focus);
    }

    /**
     * Pose le geste à la meilleure marque des morceaux de page et retire les autres ; sans marque, sous le premier h1.
     * Remet l'état à zéro pour la requête suivante (tests, plusieurs rendus).
     * @param list<string> $morceaux le contenu d'abord
     * @return list<string>
     */
    public static function placer(array $morceaux): array
    {
        $g = self::courant();
        $marques = self::$marques;
        self::$lu = false;
        self::$courant = null;
        self::$marques = [];
        if ($g === null) {
            return $morceaux;
        }
        $choix = null;
        foreach ($marques as $i => $m) {
            if ($choix === null || $m['poids'] > $marques[$choix]['poids']) {
                $choix = $i;
            }
        }
        $trouve = false;
        foreach ($morceaux as $k => $html) {
            $morceaux[$k] = (string) preg_replace_callback('/<!--geste:(\d+)-->/', static function (array $m) use ($choix, $g, $marques, &$trouve): string {
                if ((int) $m[1] !== $choix) {
                    return '';
                }
                $trouve = true;
                return self::html($g, $marques[$choix]['focus']);
            }, $html);
        }
        if (!$trouve && $morceaux !== []) {
            $bloc = self::html($g, true);
            $avec = preg_replace('#</h1>#', '</h1>' . "\n" . $bloc, $morceaux[0], 1, $n);
            $morceaux[0] = $n === 1 ? (string) $avec : $bloc . $morceaux[0];
        }
        return $morceaux;
    }

    private static function marque(int $poids, bool $focus): string
    {
        self::$marques[] = ['poids' => $poids, 'focus' => $focus];
        return '<!--geste:' . (count(self::$marques) - 1) . '-->';
    }

    /**
     * Phrase du geste et bouton « Annuler » (vrai formulaire POST). Le focus passe à « Annuler » au chargement : le bouton
     * utilisé a été rechargé, le focus n'est jamais perdu en haut de page.
     * @param array{message: string, cible: string, jeton: ?string, retour: string, lien?: ?array{href: string, texte: string, detail: string}} $g
     */
    private static function html(array $g, bool $focus): string
    {
        $af = $focus ? ' autofocus' : '';
        $l = $g['lien'] ?? null;
        $lien = $l !== null ? ' <a class="geste__lien" href="' . e($l['href']) . '">' . e($l['texte']) . '<span class="sr">' . e($l['detail']) . '</span></a>' : '';
        $contexte = is_string($g['contexte'] ?? null) && $g['contexte'] !== '' ? '<span class="sr">' . e($g['contexte']) . ' : </span>' : '';
        if ($g['jeton'] === null) {
            // Confirmation sans « Annuler » (note, « Annulé. ») : coche et phrase, comme les autres envois (messages
            // « confirmation ») ; la note ne change pas d'allure sur son bouton, la phrase seule la confirme.
            return '<p class="geste message--fait" data-geste tabindex="-1"' . $af . '>' . trim(View::capture('partials/icone', ['nom' => 'coche']))
                . '<span>' . $contexte . e($g['message']) . $lien . '</span></p>';
        }
        return '<form class="geste" method="post" action="/suivi/annuler/" data-geste>'
            . Csrf::field()
            . '<input type="hidden" name="token" value="' . e($g['jeton']) . '">'
            . '<input type="hidden" name="back" value="' . e($g['retour']) . '">'
            . '<input type="hidden" name="cible" value="' . e($g['cible']) . '">'
            . '<span class="geste__texte" id="geste-texte">' . $contexte . e($g['message']) . '</span>' . $lien . ' '
            . '<button class="geste__annuler" type="submit" aria-describedby="geste-texte"' . $af . '>Annuler</button>'
            . '</form>';
    }
}
