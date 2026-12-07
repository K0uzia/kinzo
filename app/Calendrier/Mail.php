<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Calendrier;

use App\Oeuvres\Catalogue;
use App\Oeuvres\Format;

/**
 * Texte et HTML du récap de la semaine. Version texte complète (lecteurs, filtres) ; HTML en tableau de 600 px aux styles
 * en ligne (les messageries ignorent les feuilles de style), couleurs du thème clair de la charte (calendrier.email).
 * Titres venus de TMDB échappés dans le HTML ; objet sur une ligne (Mailer refuse tout retour à la ligne).
 * Liens absolus depuis APP_URL, sinon l'adresse configurée du site (legal.url), jamais depuis l'en-tête Host.
 */
final class Mail
{
    /** Couleurs du thème clair (Jour) de public/assets/css/charte.css, contrastes 4,5:1 vérifiés par la charte. */
    private const COULEURS = [
        'fond' => '#fcfaf6',
        'carte' => '#ffffff',
        'texte' => '#201910',
        'discret' => '#5c5449',
        'ligne' => '#e3ddd5',
        'accent' => '#926200',
        'bouton' => '#f5b03c',
        'bouton_texte' => '#1e1914',
    ];

    /** Adresse publique du site, sans barre finale ; null si rien n'est configuré. */
    public static function site(): ?string
    {
        $url = rtrim((string) (($_ENV['APP_URL'] ?? '') ?: config('legal.url', '')), '/');
        return preg_match('#^https?://[A-Za-z0-9.-]+(:\d{2,5})?$#', $url) === 1 ? $url : null;
    }

    /**
     * @param array{jours: list<array{date: string, sorties: list<array<string, mixed>>}>, debut: string, fin: string} $cal
     * @return array{subject: string, text: string, html: string}|null null sans adresse du site
     */
    public static function recap(string $pseudo, array $cal, string $jeton): ?array
    {
        $site = self::site();
        if ($site === null) {
            return null;
        }
        $c = self::COULEURS;
        $nombre = 0;
        foreach ($cal['jours'] as $j) {
            foreach ($j['sorties'] as $s) {
                $nombre += $s['debut'] !== null ? (int) $s['fin'] - (int) $s['debut'] + 1 : 1;
            }
        }
        $sujet = 'Ta semaine : ' . $nombre . ($nombre > 1 ? ' sorties' : ' sortie') . ' dans tes séries';
        $periode = Calendrier::dateLongue($cal['debut']) . ($cal['fin'] !== $cal['debut'] ? ' au ' . Calendrier::dateLongue($cal['fin']) : '');
        $calendrier = $site . '/calendrier/';
        $desinscription = $site . '/calendrier/desinscription/?jeton=' . $jeton;
        $pourquoi = 'Tu reçois ce récap parce que tu l\'as demandé sur ta page Calendrier de Kinzo.';
        $police = 'font-family:\'Source Sans 3\',system-ui,-apple-system,\'Segoe UI\',Roboto,sans-serif;';

        $texte = 'Salut ' . $pseudo . ",\n\nTes sorties du " . $periode . " :\n";
        $html = '';
        // Chaque jour de la période a sa ligne, comme sur la page : un jour sans sortie le dit.
        $parDate = array_column($cal['jours'], 'sorties', 'date');
        $debut = new \DateTimeImmutable($cal['debut'], Calendrier::fuseau());
        $nombreJours = $debut->diff(new \DateTimeImmutable($cal['fin'], Calendrier::fuseau()))->days + 1;
        foreach (Calendrier::jours($debut, (int) $nombreJours) as $date) {
            $jour = Calendrier::dateLongue($date);
            $sorties = $parDate[$date] ?? [];
            $texte .= "\n" . self::majuscule($jour) . "\n";
            if ($sorties === []) {
                $texte .= "Rien de prévu.\n";
                $html .= '<h2 style="margin:24px 0 4px;font-size:15px;line-height:1.3;color:' . $c['discret'] . ';">' . e(self::majuscule($jour)) . '</h2>'
                    . '<p style="margin:0;color:' . $c['discret'] . ';">Rien de prévu.</p>';
                continue;
            }
            $html .= '<h2 style="margin:24px 0 8px;font-size:17px;line-height:1.3;color:' . $c['accent'] . ';">' . e(self::majuscule($jour)) . '</h2>'
                . '<ul style="margin:0;padding:0;list-style:none;">';
            foreach ($sorties as $s) {
                $o = $s['oeuvre'];
                $lien = $site . Catalogue::lien((string) $o['type'], (int) $o['tmdb_id']);
                $code = Calendrier::code((int) $s['saison'], $s['debut'], $s['fin']);
                $note = self::note($s);
                $texte .= '- ' . $o['titre'] . ($o['type'] === 'anime' ? ' (Anime)' : '') . ' : ' . $code . ($note !== '' ? ', ' . mb_strtolower($note) : '') . "\n  " . $lien . "\n";
                $html .= '<li style="margin:0 0 8px;padding:10px 0;border-bottom:1px solid ' . $c['ligne'] . ';">'
                    . '<a href="' . e($lien) . '" style="font-weight:bold;color:' . $c['texte'] . ';">' . e((string) $o['titre']) . '</a>'
                    . ($o['type'] === 'anime' ? ' <span style="color:' . $c['discret'] . ';">(Anime)</span>' : '') . '<br>'
                    . '<span style="color:' . $c['discret'] . ';">' . e($code) . '</span>'
                    . ($note !== '' ? ' <span style="color:' . $c['discret'] . ';">' . e($note) . '</span>' : '') . '</li>';
            }
            $html .= '</ul>';
        }
        $texte .= "\nTout ton calendrier : " . $calendrier . "\n\n--\n" . $pourquoi . "\nNe plus le recevoir : " . $desinscription . "\n";

        $page = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="color-scheme" content="light"><title>' . e($sujet) . '</title></head>'
            . '<body style="margin:0;padding:0;background:' . $c['fond'] . ';">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $c['fond'] . ';"><tr><td align="center" style="padding:24px 12px;">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:' . $c['carte'] . ';border:1px solid ' . $c['ligne'] . ';border-radius:12px;">'
            . '<tr><td style="padding:24px 32px;border-bottom:1px solid ' . $c['ligne'] . ';' . $police . 'font-size:20px;font-weight:bold;color:' . $c['texte'] . ';">Kinzo</td></tr>'
            . '<tr><td style="padding:28px 32px 0;' . $police . '">'
            . '<h1 style="margin:0 0 8px;font-size:24px;line-height:1.25;color:' . $c['texte'] . ';">Salut ' . e($pseudo) . ',</h1>'
            . '<p style="margin:0;font-size:16px;line-height:1.5;color:' . $c['texte'] . ';">Tes sorties du ' . e($periode) . ' :</p></td></tr>'
            . '<tr><td style="padding:8px 32px 24px;' . $police . 'font-size:16px;line-height:1.5;color:' . $c['texte'] . ';">' . $html . '</td></tr>'
            . '<tr><td style="padding:0 32px 32px;' . $police . '"><a href="' . e($calendrier) . '" style="display:inline-block;padding:12px 22px;border-radius:8px;background:' . $c['bouton'] . ';color:' . $c['bouton_texte'] . ';font-weight:bold;text-decoration:none;">Tout ton calendrier</a></td></tr>'
            . '<tr><td style="padding:20px 32px;border-top:1px solid ' . $c['ligne'] . ';' . $police . 'font-size:14px;line-height:1.5;color:' . $c['discret'] . ';">'
            . e($pourquoi) . ' <a href="' . e($desinscription) . '" style="color:' . $c['discret'] . ';">Ne plus le recevoir</a></td></tr>'
            . '</table></td></tr></table></body></html>';
        return ['subject' => $sujet, 'text' => $texte, 'html' => $page];
    }

    /** « Début de la série », « Nouvelle saison », sinon rien. @param array<string, mixed> $s */
    public static function note(array $s): string
    {
        if (empty($s['nouvelleSaison'])) {
            return '';
        }
        return (int) $s['saison'] === 1 ? 'Début de la série' : 'Nouvelle saison';
    }

    private static function majuscule(string $texte): string
    {
        return mb_strtoupper(mb_substr($texte, 0, 1)) . mb_substr($texte, 1);
    }
}
