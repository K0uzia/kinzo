<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Oeuvres;

/** Mise en forme des données des œuvres pour l'affichage, en français (sans l'extension intl). */
final class Format
{
    private const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    private const LANGUES = [
        'fr' => 'français', 'en' => 'anglais', 'ja' => 'japonais', 'ko' => 'coréen', 'zh' => 'chinois', 'cn' => 'cantonais',
        'es' => 'espagnol', 'de' => 'allemand', 'it' => 'italien', 'pt' => 'portugais', 'ru' => 'russe', 'hi' => 'hindi',
        'sv' => 'suédois', 'da' => 'danois', 'no' => 'norvégien', 'fi' => 'finnois', 'nl' => 'néerlandais', 'pl' => 'polonais',
        'tr' => 'turc', 'th' => 'thaï', 'ar' => 'arabe', 'he' => 'hébreu', 'fa' => 'persan', 'el' => 'grec', 'is' => 'islandais',
    ];

    private const PAYS = [
        'FR' => 'France', 'US' => 'États-Unis', 'GB' => 'Royaume-Uni', 'JP' => 'Japon', 'KR' => 'Corée du Sud', 'CN' => 'Chine',
        'CA' => 'Canada', 'BE' => 'Belgique', 'CH' => 'Suisse', 'DE' => 'Allemagne', 'ES' => 'Espagne', 'IT' => 'Italie',
        'IE' => 'Irlande', 'AU' => 'Australie', 'NZ' => 'Nouvelle-Zélande', 'IN' => 'Inde', 'MX' => 'Mexique', 'BR' => 'Brésil',
        'DK' => 'Danemark', 'SE' => 'Suède', 'NO' => 'Norvège', 'FI' => 'Finlande', 'IS' => 'Islande', 'NL' => 'Pays-Bas',
        'PL' => 'Pologne', 'TW' => 'Taïwan', 'HK' => 'Hong Kong', 'TR' => 'Turquie', 'HU' => 'Hongrie', 'CZ' => 'Tchéquie',
        'AT' => 'Autriche', 'IL' => 'Israël', 'AR' => 'Argentine', 'ZA' => 'Afrique du Sud', 'RU' => 'Russie', 'TH' => 'Thaïlande',
    ];

    private const STATUTS = [
        'Returning Series' => 'En cours de diffusion', 'Ended' => 'Terminée', 'Canceled' => 'Arrêtée',
        'In Production' => 'En production', 'Planned' => 'Annoncée', 'Pilot' => 'Pilote',
    ];

    /**
     * Genres simples en français : chaque nom de TMDB passe par la table config tmdb.genres (« Action & Adventure »
     * donne Action et Aventure), sans doublon, dans l'ordre reçu. @param list<string> $noms @return list<string>
     */
    public static function genres(array $noms): array
    {
        $table = (array) config('tmdb.genres', []);
        $sortie = [];
        foreach ($noms as $nom) {
            foreach (is_array($table[$nom] ?? null) ? $table[$nom] : [$nom] as $simple) {
                if (is_string($simple) && $simple !== '' && !in_array($simple, $sortie, true)) {
                    $sortie[] = $simple;
                }
            }
        }
        return $sortie;
    }

    /** 52 min, 2 h, 2 h 35, avec des espaces insécables (une durée ne se coupe jamais en fin de ligne). */
    public static function duree(?int $minutes): string
    {
        if ($minutes === null || $minutes < 1) {
            return '';
        }
        if ($minutes < 60) {
            return $minutes . "\u{00A0}min";
        }
        $reste = $minutes % 60;
        return intdiv($minutes, 60) . "\u{00A0}h" . ($reste > 0 ? "\u{00A0}" . str_pad((string) $reste, 2, '0', STR_PAD_LEFT) : '');
    }

    /** 17 janv. 2025 (date AAAA-MM-JJ). */
    public static function date(?string $date): string
    {
        if ($date === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1 || (int) $m[2] < 1 || (int) $m[2] > 12) {
            return '';
        }
        return (int) $m[3] . ' ' . self::MOIS[(int) $m[2] - 1] . ' ' . $m[1];
    }

    public static function langue(?string $code): string
    {
        if ($code === null || $code === '') {
            return '';
        }
        $nom = self::LANGUES[$code] ?? strtoupper($code);
        return mb_strtoupper(mb_substr($nom, 0, 1)) . mb_substr($nom, 1);
    }

    public static function pays(string $code): string
    {
        return self::PAYS[$code] ?? $code;
    }

    public static function statut(?string $statut): string
    {
        return $statut === null ? '' : (self::STATUTS[$statut] ?? '');
    }

    /**
     * Titre suivi de son type et de son année, pour le nom lu d'un bouton : deux titres homonymes d'une même liste (Dune
     * de 1984 et de 2021) ne donnent jamais deux boutons au même nom. « Dune (film, 2021) », « Dune (série) » sans année.
     */
    public static function titrePrecis(string $titre, string $type, ?int $annee): string
    {
        return $titre . ' (' . mb_strtolower(self::type($type)) . ($annee !== null ? ', ' . $annee : '') . ')';
    }

    public static function type(string $type): string
    {
        return match ($type) {
            'serie' => 'Série',
            'anime' => 'Anime',
            default => 'Film',
        };
    }

    /** Type écrit sous une carte : « Film », ou « Film · Anime » pour un film d'animation japonaise (Catalogue::estFilmAnime). */
    public static function types(string $type, bool $filmAnime = false): string
    {
        return self::type($type) . ($filmAnime ? ' · Anime' : '');
    }

    /**
     * Pastilles de type d'une carte : celle du type, plus « Anime » pour un film d'animation japonaise ; posée sur une
     * affiche, la seconde se range sous la première (site.css). $classe : classe ajoutée à chaque pastille.
     */
    public static function pastilles(string $type, bool $filmAnime = false, string $classe = ''): string
    {
        $c = $classe !== '' ? ' ' . e($classe) : '';
        return '<span class="pastille' . ($type !== 'film' ? ' pastille--' . e($type) : '') . $c . '">' . e(self::type($type)) . '</span>'
            . ($filmAnime ? '<span class="pastille pastille--anime' . $c . '">Anime</span>' : '');
    }

    /** Années de diffusion : 2022, 2008 à 2013, ou vide. */
    public static function annees(?int $debut, ?int $fin): string
    {
        if ($debut === null) {
            return '';
        }
        return $fin !== null && $fin !== $debut ? $debut . ' à ' . $fin : (string) $debut;
    }

    /**
     * Titre en mots (HTML échappé) : chaque mot dans un span.mot, espaces gardés entre eux, pour l'entrée mot à mot des
     * hauts de page (site.css, docs/maquettes/animations.md). Le texte lu reste le même ; une espace insécable reste dans
     * son mot.
     */
    public static function mots(string $texte): string
    {
        $mots = preg_split('/[ \t\n]+/', trim($texte)) ?: [];
        return implode(' ', array_map(static fn (string $m): string => '<span class="mot">' . e($m) . '</span>', array_filter($mots, static fn (string $m): bool => $m !== '')));
    }

    /** Liste lisible : « a, b et c ». @param list<string> $liste */
    public static function liste(array $liste): string
    {
        if (count($liste) < 2) {
            return implode('', $liste);
        }
        $dernier = array_pop($liste);
        return implode(', ', $liste) . ' et ' . $dernier;
    }

    /** Montant en dollars (budget, recettes donnés par TMDB) : « 165 millions de dollars », « 1,2 milliard de dollars ». */
    public static function dollars(?int $montant): string
    {
        if ($montant === null || $montant <= 0) {
            return '';
        }
        foreach ([[1_000_000_000, 'milliard'], [1_000_000, 'million']] as [$unite, $nom]) {
            if ($montant >= $unite) {
                $v = round($montant / $unite, $montant >= 10 * $unite ? 0 : 1);
                return str_replace('.', ',', (string) $v) . ' ' . $nom . ($v >= 2 ? 's' : '') . ' de dollars';
            }
        }
        return number_format($montant, 0, ',', "\u{202F}") . ' dollars';
    }

    /** Classification française (TMDB) : « Tous publics », « Interdit aux moins de 12 ans », ou vide. */
    public static function classification(?string $code): string
    {
        $c = trim((string) $code);
        if ($c === '') {
            return '';
        }
        if (in_array(mb_strtoupper($c), ['U', 'TP', 'TOUS PUBLICS', '0', 'NR'], true)) {
            return mb_strtoupper($c) === 'NR' ? '' : 'Tous publics';
        }
        return preg_match('/^-?(10|12|16|18)$/', $c, $m) === 1 ? 'Déconseillé aux moins de ' . $m[1] . ' ans' : $c;
    }
}
