<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Core\Outbox;
use App\Membre\MembreMails;

/**
 * E-mails de la modération (DSA art. 16, 5 et art. 17), en texte seul, par la file d'envoi (capturés en développement).
 * - À l'auteur d'un contenu masqué ou rétabli : décision, raison (exposé des motifs), contenu visé, voies de recours.
 * - Au membre qui a signalé : décision prise sur son signalement.
 * Liens absolus depuis l'adresse publique (APP_URL), jamais depuis l'en-tête Host ; objet sur une ligne.
 * Noms de contenus écrits par des membres : retours à la ligne retirés de l'objet (Mailer refuse tout saut de ligne).
 */
final class Mails
{
    /** @var ?array{to: string, subject: string, text: string} dernier message mis en file (tests) */
    public static ?array $dernier = null;

    /** @param array<string, mixed> $objet description d'Objets */
    public static function auteur(string $email, string $pseudo, array $objet, string $decision, ?string $raison): void
    {
        $nom = self::uneLigne((string) $objet['nom']);
        [$ta, $e, $la] = self::accord((string) $objet['sorte']);
        $adresse = self::lien((string) $objet['adresse']);
        $conditions = self::lien('/mentions/#publier');
        $contact = (string) config('legal.email', '');
        $l = "\n";
        if ($decision === 'masquer') {
            $sujet = $ta . ' « ' . self::court($nom) . ' » est masqué' . $e;
            $texte = 'Salut ' . $pseudo . ',' . $l . $l
                . $ta . ' « ' . $nom . ' » a été masqué' . $e . ' par la modération de Kinzo, après un ou plusieurs signalements de membres.' . $l . $l
                . 'Raison :' . $l . (string) $raison . $l . $l
                . 'Ce que ça change : ' . ($objet['sorte'] === 'avis' ? 'personne d\'autre ne le lit plus, ni sur la fiche, ni sur ton profil' : 'les autres membres ne ' . $la . ' voient plus, ni dans les ' . mb_strtolower(\App\Navigation\Navigation::LISTES_MEMBRES) . ', ni sur ton profil') . '. Toi, tu ' . $la
                . ' vois encore, avec cette raison écrite dessus, et tu peux ' . $la . ' modifier ou ' . $la . ' supprimer.' . $l
                . ($adresse !== null ? 'Adresse : ' . $adresse . $l : '') . $l
                . 'La décision a été prise par une personne, pas par un programme, d\'après les conditions de publication de Kinzo'
                . ($conditions !== null ? ' (' . $conditions . ')' : '') . '.' . $l . $l
                . 'Tu n\'es pas d\'accord ? Réponds à cet e-mail' . ($contact !== '' ? ' ou écris à ' . $contact : '') . ' : la décision sera revue. Tu peux aussi saisir le juge.' . $l;
        } else {
            $sujet = $ta . ' « ' . self::court($nom) . ' » est de nouveau visible';
            $texte = 'Salut ' . $pseudo . ',' . $l . $l
                . $ta . ' « ' . $nom . ' » a été rétabli' . $e . ' : les membres qui y ont accès ' . $la . ' voient de nouveau.' . $l
                . ($adresse !== null ? 'Adresse : ' . $adresse . $l : '');
        }
        self::envoyer($email, $sujet, $texte);
    }

    /** @param array<string, mixed> $objet */
    public static function signaleur(string $email, string $pseudo, array $objet, string $decision): void
    {
        $nom = self::uneLigne((string) $objet['nom']);
        [, $e, $la, $elle] = self::accord((string) $objet['sorte']);
        $suite = $decision === 'masquer'
            ? $elle . ' est masqué' . $e . ' : les membres ne ' . $la . ' voient plus, et son auteur a reçu la raison.'
            : $elle . ' reste en ligne : après examen, rien n\'y va contre les conditions de publication de Kinzo.';
        $contact = (string) config('legal.email', '');
        $l = "\n";
        $texte = 'Salut ' . $pseudo . ',' . $l . $l
            . 'Merci pour ton signalement : « ' . $nom . ' ».' . $l . $l . $suite . $l . $l
            . ($contact !== '' ? 'Une question sur cette décision : écris à ' . $contact . '.' . $l : '');
        self::envoyer($email, 'Ton signalement : décision prise', $texte);
    }

    /** « Ta liste », accord (« e » ou rien) et pronom (« la », « le ») selon la sorte. @return array{0: string, 1: string, 2: string, 3: string} */
    private static function accord(string $sorte): array
    {
        return match ($sorte) {
            'liste' => ['Ta liste', 'e', 'la', 'La liste'],
            'defi' => ['Ton défi', '', 'le', 'Le défi'],
            // Le nom d'un avis est le titre commenté : « Ton avis sur « Dune » ».
            'avis' => ['Ton avis sur', '', 'le', 'L\'avis'],
            default => ['Ton contenu', '', 'le', 'Le contenu'],
        };
    }

    private static function envoyer(string $to, string $sujet, string $texte): void
    {
        if (MembreMails::urlPublique() === null) {
            return;
        }
        Outbox::queue($to, $sujet, $texte, null, null, 0, 'moderation');
        Outbox::flushAfterResponse();
        self::$dernier = ['to' => $to, 'subject' => $sujet, 'text' => $texte];
    }

    private static function lien(string $chemin): ?string
    {
        $base = MembreMails::urlPublique();
        return $base !== null ? $base . $chemin : null;
    }

    private static function uneLigne(string $texte): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $texte));
    }

    private static function court(string $texte): string
    {
        return mb_strlen($texte) > 60 ? rtrim(mb_substr($texte, 0, 57)) . '…' : $texte;
    }
}
