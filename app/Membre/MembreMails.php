<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Membre;

use App\Core\Outbox;
use App\Core\Request;

/**
 * E-mails de l'espace membre, en texte seul, par la file de modules/envoi-email (Outbox) : la page répond aussitôt et
 * l'envoi part après la réponse. La durée de la réponse ne dit donc pas si un compte existe.
 * Liens construits depuis APP_URL, jamais depuis l'en-tête Host (hôte local accepté en développement seulement).
 */
final class MembreMails
{
    /** Dernier message mis en file, pour les tests. @var array{to: string, subject: string, text: string}|null */
    public static ?array $dernier = null;

    public static function confirmation(string $email, string $pseudo, string $jeton): void
    {
        $lien = self::lien('confirmer', $jeton);
        $heures = intdiv((int) config('membres.confirmation_minutes', 2880), 60);
        self::envoyer($email, 'Confirme ton adresse e-mail', self::salut($pseudo)
            . 'Tu viens de créer ton compte sur ' . self::site() . ". Pour l'activer, ouvre ce lien puis tape le mot de passe choisi à l'inscription (lien valable $heures heures, un seul usage) :\n$lien\n\n"
            . "Tu n'as pas créé ce compte ? Ignore ce message : sans confirmation, le compte est supprimé au bout de quelques jours.\n", 'confirmation', $jeton);
    }

    /** Inscription demandée avec une adresse qui a déjà un compte : la page affiche la même réponse, l'e-mail dit la vérité. */
    public static function dejaInscrit(string $email): void
    {
        self::envoyer($email, 'Tu as déjà un compte', self::salut('')
            . 'Quelqu\'un a voulu créer un compte sur ' . self::site() . " avec cette adresse. Elle a déjà un compte, donc rien n'a été créé.\n\n"
            . 'Pour te connecter : ' . self::url('connexion/') . "\n"
            . 'Mot de passe oublié : ' . self::url('mot-de-passe-oublie/') . "\n\n"
            . "Ce n'était pas toi ? Ignore ce message.\n", 'deja-inscrit');
    }

    public static function reinitialisation(string $email, string $jeton): void
    {
        $lien = self::lien('nouveau-mot-de-passe', $jeton);
        $minutes = (int) config('membres.reinitialisation_minutes', 60);
        self::envoyer($email, 'Choisis un nouveau mot de passe', self::salut('')
            . 'Pour choisir un nouveau mot de passe sur ' . self::site() . ", ouvre ce lien (valable $minutes minutes, un seul usage) :\n$lien\n\n"
            . "Ce n'était pas toi ? Ignore ce message : ton mot de passe ne change pas.\n", 'reinitialisation', $jeton);
    }

    public static function nouvelleAdresse(string $nouvelle, string $pseudo, string $jeton): void
    {
        $lien = self::lien('adresse/confirmer', $jeton);
        $heures = intdiv((int) config('membres.adresse_minutes', 1440), 60);
        self::envoyer($nouvelle, 'Confirme ta nouvelle adresse e-mail', self::salut($pseudo)
            . 'Tu veux utiliser cette adresse pour ton compte sur ' . self::site() . ". Pour confirmer, ouvre ce lien (valable $heures heures, un seul usage) :\n$lien\n\n"
            . "Ce n'était pas toi ? Ignore ce message : rien ne change.\n", 'adresse', $jeton);
    }

    /** Nouvelle adresse déjà utilisée par un autre compte : la page affiche la même réponse que d'habitude. */
    public static function adresseDejaPrise(string $nouvelle): void
    {
        self::envoyer($nouvelle, 'Cette adresse a déjà un compte', self::salut('')
            . 'Quelqu\'un a voulu rattacher cette adresse à un compte sur ' . self::site() . ", mais elle sert déjà à un autre compte. Rien n'a changé.\n\n"
            . "Ce n'était pas toi ? Ignore ce message.\n", 'adresse-prise');
    }

    /** Avertit l'ancienne adresse qu'un changement est demandé (compte peut-être utilisé par un tiers). */
    public static function changementDemande(string $ancienne, string $nouvelle): void
    {
        self::envoyer($ancienne, 'Changement d\'adresse demandé', self::salut('')
            . 'Un changement d\'adresse e-mail est demandé pour ton compte sur ' . self::site() . ', vers ' . self::masquer($nouvelle) . ". Il ne compte qu'après confirmation depuis la nouvelle adresse.\n\n"
            . "Ce n'était pas toi ? Change ton mot de passe : " . self::url('mot-de-passe-oublie/') . "\n", 'changement-adresse');
    }

    public static function motDePasseChange(string $email): void
    {
        self::envoyer($email, 'Ton mot de passe a changé', self::salut('')
            . 'Le mot de passe de ton compte sur ' . self::site() . " vient de changer. Tes autres sessions ouvertes sont fermées.\n\n"
            . "Ce n'était pas toi ? Choisis tout de suite un nouveau mot de passe : " . self::url('mot-de-passe-oublie/') . "\n", 'mot-de-passe-change');
    }

    public static function suppression(string $email): void
    {
        self::envoyer($email, 'Ton compte est supprimé', self::salut('')
            . 'Ton compte sur ' . self::site() . " et tout ton historique sont supprimés, comme tu l'as demandé.\n\n"
            . "Merci d'avoir utilisé Kinzo. Bons films.\n", 'suppression');
    }

    /**
     * Compte sans connexion depuis bientôt membres.inactifs_mois (Inactifs) : date de la suppression, comment la
     * éviter (une connexion suffit) et rappel de l'export.
     * @param string $suppression date AAAA-MM-JJ à partir de laquelle le compte est supprimé
     */
    public static function inactif(string $email, string $pseudo, string $suppression): void
    {
        $ans = intdiv(max(12, (int) config('membres.inactifs_mois', 36)), 12);
        $jour = self::jour($suppression);
        self::envoyer($email, 'Ton compte sera supprimé le ' . $jour, self::salut($pseudo)
            . 'Personne ne s\'est connecté à ton compte sur ' . self::site() . " depuis presque $ans ans. Sans connexion de ta part, ton compte et tout ton historique (films, séries et anime cochés, notes, avis, listes, amis, défis) seront supprimés le $jour.\n\n"
            . 'Tu veux garder ton compte ? Connecte-toi une fois avant cette date, ça suffit : ' . self::url('connexion/') . "\n"
            . 'Mot de passe oublié : ' . self::url('mot-de-passe-oublie/') . "\n\n"
            . 'Tu veux garder une copie de ton journal ? Une fois connecté, télécharge tes données dans Réglages, rubrique « Mes données » : '
            . (self::urlPublique() ?? '') . self::page() . "#donnees\n\n"
            . "Tu n'as plus besoin de Kinzo ? Ne fais rien : tout partira à cette date.\n", 'inactif');
    }

    /** Compte supprimé après membres.inactifs_mois sans connexion, l'avertissement envoyé. */
    public static function suppressionInactif(string $email): void
    {
        $ans = intdiv(max(12, (int) config('membres.inactifs_mois', 36)), 12);
        self::envoyer($email, 'Ton compte est supprimé', self::salut('')
            . 'Ton compte sur ' . self::site() . " et tout ton historique sont supprimés : personne ne s'y était connecté depuis $ans ans, comme annoncé dans l'e-mail d'avertissement.\n\n"
            . 'Tu as envie de revenir ? Un nouveau compte se crée en une minute : ' . self::url('inscription/') . "\n\n"
            . "Merci d'avoir utilisé Kinzo. Bons films.\n", 'suppression-inactif');
    }

    /** « 7 janvier 2030 » depuis AAAA-MM-JJ. */
    private static function jour(string $date): string
    {
        $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m) !== 1) {
            return $date;
        }
        $j = (int) $m[3];
        return ($j === 1 ? '1er' : (string) $j) . ' ' . $mois[(int) $m[2] - 1] . ' ' . $m[1];
    }

    /** Adresse d'une page de l'espace membre, chemin local : MembreMails::chemin('connexion/') donne /compte/connexion/. */
    public static function chemin(string $page = ''): string
    {
        return rtrim((string) config('membres.base', '/compte'), '/') . '/' . ltrim($page, '/');
    }

    /** Adresse de la page du compte (Réglages) : config membres.page, sinon la racine de l'espace membre. */
    public static function page(): string
    {
        $page = (string) config('membres.page', '');
        return $page !== '' ? $page : self::chemin();
    }

    /** Adresse publique pour les liens envoyés par e-mail : APP_URL, sinon l'hôte courant en développement seulement. */
    public static function urlPublique(): ?string
    {
        $env = rtrim((string) ($_ENV['APP_URL'] ?? ''), '/');
        if ($env !== '') {
            return $env;
        }
        if (is_local() && Request::host() !== '') {
            return (Request::isHttps() ? 'https://' : 'http://') . Request::host();
        }
        if (is_local() && PHP_SAPI === 'cli') {
            return 'http://localhost';
        }
        error_log('APP_URL vide dans le .env : lien de l\'espace membre non envoyé.');
        return null;
    }

    private static function lien(string $page, string $jeton): string
    {
        return self::url($page) . '?jeton=' . $jeton;
    }

    private static function url(string $page): string
    {
        return (self::urlPublique() ?? '') . self::chemin($page);
    }

    private static function site(): string
    {
        $nom = (string) config('membres.nom', '');
        return $nom !== '' ? $nom : (string) config('app.name', 'le site');
    }

    /** « Salut <pseudo>, » ; sans pseudo connu (message envoyé à une adresse seule), « Salut, ». */
    private static function salut(string $pseudo): string
    {
        return 'Salut' . ($pseudo !== '' ? ' ' . $pseudo : '') . ",\n\n";
    }

    /** n***@exemple.org : l'ancienne adresse n'apprend pas la nouvelle en entier. */
    private static function masquer(string $email): string
    {
        [$local, $domaine] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($local, 0, 1) . '***@' . $domaine;
    }

    /** @param string $sorte clé de Outbox::SORTES @param ?string $jeton jeton du lien que contient le message (relance) */
    private static function envoyer(string $to, string $sujet, string $texte, string $sorte, ?string $jeton = null): void
    {
        if (self::urlPublique() === null) {
            return;
        }
        Outbox::queue($to, $sujet, $texte, null, null, 0, $sorte, $jeton);
        Outbox::flushAfterResponse();
        self::$dernier = ['to' => $to, 'subject' => $sujet, 'text' => $texte];
    }
}
