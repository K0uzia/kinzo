<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Membre;

use App\Core\Db;

/**
 * Préférences d'affichage (brique composants/panneau-accessibilite) : thème, taille du texte, contraste renforcé, liens
 * soulignés, espacement du texte, mouvement réduit, police plus lisible. Un confort de lecture, jamais un argument de
 * conformité (rule web-a11y) : le site est lisible sans elles.
 * Membre : enregistrées avec le compte (membres.preferences, migration 540), posées par le serveur sur <html> avant le
 * premier affichage, sur chacun de ses appareils. Visiteur, ou membre qui n'a encore rien enregistré : gardées dans le
 * navigateur (clé kinzo-affichage, theme.js). Mêmes valeurs et mêmes attributs data-pref-* des deux côtés (affichage.js).
 */
final class Preferences
{
    /** Taille du texte (pour cent de la taille de départ) => libellé. */
    public const TAILLES = ['100' => 'Normale', '115' => 'Grande', '130' => 'Très grande'];

    /** Thème => libellé (thème Salle par défaut, décision du 2026-12-04). */
    public const THEMES = ['dark' => 'Sombre', 'light' => 'Clair'];

    /** Interrupteur => [valeur de data-pref-<nom> sur html, libellé, aide]. */
    public const OPTIONS = [
        'contraste' => ['renforce', 'Contraste renforcé', 'Texte secondaire, filets et contours plus marqués.'],
        'liens' => ['souligne', 'Souligner les liens', 'Chaque lien souligné, pas seulement dans le texte.'],
        'espacement' => ['large', 'Espacer le texte', 'Plus d\'air entre les lignes, les mots et les lettres.'],
        'mouvement' => ['reduit', 'Réduire les animations', 'Ni mouvement ni effet animé, même si ton appareil ne le demande pas.'],
        'police' => ['lisible', 'Police plus lisible', 'Police de ton appareil, aux lettres plus ouvertes, titres compris.'],
    ];

    /** @return array{theme: string, texte: string, contraste: bool, liens: bool, espacement: bool, mouvement: bool, police: bool} */
    public static function defaut(): array
    {
        return ['theme' => 'dark', 'texte' => '100', 'contraste' => false, 'liens' => false, 'espacement' => false, 'mouvement' => false, 'police' => false];
    }

    /**
     * Valeurs en liste blanche : toute clé inconnue est ignorée, toute valeur inconnue revient à celle de départ.
     * @return array{theme: string, texte: string, contraste: bool, liens: bool, espacement: bool, mouvement: bool, police: bool}
     */
    public static function propre(mixed $brut): array
    {
        $p = self::defaut();
        if (!is_array($brut)) {
            return $p;
        }
        if (is_string($brut['theme'] ?? null) && isset(self::THEMES[$brut['theme']])) {
            $p['theme'] = $brut['theme'];
        }
        $texte = $brut['texte'] ?? null;
        if ((is_string($texte) || is_int($texte)) && isset(self::TAILLES[(string) $texte])) {
            $p['texte'] = (string) $texte;
        }
        foreach (array_keys(self::OPTIONS) as $nom) {
            $p[$nom] = ($brut[$nom] ?? false) === true;
        }
        return $p;
    }

    /**
     * Envoi du formulaire (Réglages sans JavaScript, ou affichage.js) : radios theme et texte, cases cochées à « 1 ».
     * Une case absente vaut « non » (case décochée) ; un thème absent garde celui de $actuelles.
     * @param array<string, mixed> $saisie
     * @param array<string, mixed> $actuelles
     * @return array{theme: string, texte: string, contraste: bool, liens: bool, espacement: bool, mouvement: bool, police: bool}
     */
    public static function depuisFormulaire(array $saisie, array $actuelles): array
    {
        $brut = ['theme' => $saisie['theme'] ?? ($actuelles['theme'] ?? null), 'texte' => $saisie['texte'] ?? null];
        foreach (array_keys(self::OPTIONS) as $nom) {
            $brut[$nom] = ($saisie[$nom] ?? '') === '1';
        }
        return self::propre($brut);
    }

    /**
     * Préférences enregistrées avec le compte, null si le membre n'a encore rien enregistré.
     * @return array{theme: string, texte: string, contraste: bool, liens: bool, espacement: bool, mouvement: bool, police: bool}|null
     */
    public static function lire(int $id): ?array
    {
        $json = Db::run('SELECT preferences FROM membres WHERE id = ?', [$id])->fetchColumn();
        if (!is_string($json) || $json === '') {
            return null;
        }
        return self::propre(json_decode($json, true));
    }

    /** @param array<string, mixed> $p */
    public static function enregistrer(int $id, array $p): void
    {
        Db::run('UPDATE membres SET preferences = ? WHERE id = ?', [json_encode(self::propre($p), JSON_THROW_ON_ERROR), $id]);
    }

    /**
     * Attributs de <html> pour des préférences connues du serveur (thème compris), dans l'ordre de affichage.js.
     * @param array<string, mixed> $p
     * @return array<string, string>
     */
    public static function attributs(array $p): array
    {
        $p = self::propre($p);
        $attributs = ['data-theme' => $p['theme']];
        if ($p['texte'] !== '100') {
            $attributs['data-pref-texte'] = $p['texte'];
        }
        foreach (self::OPTIONS as $nom => [$valeur]) {
            if ($p[$nom]) {
                $attributs['data-pref-' . $nom] = $valeur;
            }
        }
        return $attributs;
    }
}
