<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Membre;

use App\Core\Csrf;
use App\Core\FormGuard;
use App\Core\Session;
use App\Core\View;

/**
 * Pages de l'espace membre (vraies pages, utilisables sans JavaScript). Routes : app/Membre/routes.php.
 * Formulaires publics (connexion, inscription, liens) : origine, pot de miel, page expirée (modules/securite-formulaires).
 * Formulaires de Mon compte : origine, session de membre, jeton CSRF.
 */
final class MembreController
{
    /**
     * Liens ajoutés au sommaire de Mon compte par d'autres modules (« Mes réservations »...).
     * @var list<array{url: string, libelle: string, description?: string}>
     */
    public static array $liens = [];

    // ---------------------------------------------------------------- connexion

    /** Page ouverte après la connexion sans page de retour : le tableau de bord (config membres.apres_connexion), sinon Réglages. */
    private static function apresConnexion(): string
    {
        $page = (string) config('membres.apres_connexion', '');
        return $page !== '' && is_local_path($page) ? $page : MembreMails::page();
    }

    public static function connexion(): void
    {
        $retour = self::retour($_GET['retour'] ?? null);
        if (MembreAuth::current() !== null) {
            redirect($retour ?? self::apresConnexion());
        }
        $ancien = Session::old('membre-connexion');
        self::page('connexion', 'Connexion', ['ancien' => $ancien, 'retour' => $retour]);
    }

    public static function seConnecter(): void
    {
        Csrf::checkOrigin();
        $email = (string) ($_POST['email'] ?? '');
        $retour = self::retour($_POST['retour'] ?? null);
        $revenir = static function (string $cle, string $message) use ($email, $retour): never {
            Session::old('membre-connexion', ['email' => $email, $cle => $message]);
            redirect(MembreMails::chemin('connexion/') . ($retour !== null ? '?retour=' . rawurlencode($retour) : ''));
        };
        if (FormGuard::isBot()) {
            $revenir('_error', MembreAuth::ECHEC_CONNEXION);
        }
        if (FormGuard::expired()) {
            $revenir('_error', 'La page est restée ouverte longtemps : tape de nouveau ton mot de passe.');
        }
        $resultat = MembreAuth::connexion($email, (string) ($_POST['password'] ?? ''));
        if ($resultat === 'ok') {
            redirect($retour ?? self::apresConnexion());
        }
        if ($resultat === 'non-confirme') {
            $revenir('_info', 'Ton adresse n\'est pas encore confirmée. Un nouveau lien vient de partir : ouvre-le pour activer ton compte (pense aux indésirables).');
        }
        $revenir('_error', $resultat);
    }

    public static function deconnexion(): void
    {
        Csrf::check();
        // Abonnement aux notifications de cet appareil (adresse d'envoi jointe par site.js) retiré côté serveur.
        $membre = MembreAuth::current();
        if ($membre !== null && is_string($_POST['endpoint'] ?? null) && $_POST['endpoint'] !== '') {
            \App\Notifications\Abonnements::retirerAdresse($membre['id'], $_POST['endpoint']);
        }
        MembreAuth::deconnexion();
        // Cache du navigateur effacé ; Cache Storage et service worker retirés par la page qui suit (Appli::effacerNavigateur).
        \App\Notifications\Appli::effacerNavigateur();
        Session::flash('Tu es déconnecté. À bientôt.', 'info');
        redirect('/');
    }

    // ---------------------------------------------------------------- inscription

    public static function inscription(): void
    {
        // Page d'où vient le visiteur (fiche, recherche) : il y revient après la confirmation, ou par « Se connecter ».
        $retour = self::retour($_GET['retour'] ?? null);
        if (MembreAuth::current() !== null) {
            redirect($retour ?? MembreMails::page());
        }
        $ancien = Session::old('membre-inscription');
        // Geste demandé sur une fiche (Vu, Ajouter, Noter, Écrire un avis : \App\Suivi\GesteAttente) : gardé dans le
        // formulaire, puis annoncé dans « Regarde tes e-mails » s'il attend dans la session.
        $geste = \App\Suivi\GesteAttente::depuis($_GET['geste'] ?? null, $retour);
        self::page('inscription', isset($_GET['envoye']) ? 'Regarde tes e-mails' : 'Créer ton compte', [
            'ancien' => $ancien,
            'erreurs' => is_array($ancien['_errors'] ?? null) ? $ancien['_errors'] : [],
            'envoye' => isset($_GET['envoye']),
            'retour' => $retour,
            'geste' => $geste,
            'annonce' => ($a = isset($_GET['envoye']) ? \App\Suivi\GesteAttente::attente() : $geste) !== null ? \App\Suivi\GesteAttente::annonce($a) : null,
        ]);
    }

    /** Adresse avec la page de retour en paramètre (chemin local déjà validé par retour()), telle quelle sans retour. */
    private static function avecRetour(string $adresse, ?string $retour): string
    {
        return $retour === null ? $adresse : $adresse . (str_contains($adresse, '?') ? '&' : '?') . 'retour=' . rawurlencode($retour);
    }

    public static function inscrire(): void
    {
        Csrf::checkOrigin();
        $saisie = FormGuard::keepable($_POST);
        $retour = self::retour($_POST['retour'] ?? null);
        // Le geste posté reste dans l'adresse quand le formulaire revient en erreur.
        $geste = \App\Suivi\GesteAttente::depuis($_POST['geste'] ?? null, $retour);
        $page = MembreMails::chemin('inscription/') . ($geste !== null ? '?geste=' . rawurlencode((string) $_POST['geste']) : '');
        $envoye = self::avecRetour(MembreMails::chemin('inscription/') . '?envoye=1', $retour);
        // Robot (pot de miel, envoi trop rapide) : même réponse qu'une inscription réussie, sans effet.
        if (FormGuard::isBot()) {
            redirect($envoye);
        }
        if (FormGuard::expired()) {
            Session::old('membre-inscription', $saisie + ['_error' => 'La page est restée ouverte longtemps. Ta saisie est gardée : vérifie-la, tape de nouveau le mot de passe puis envoie.']);
            redirect(self::avecRetour($page, $retour));
        }
        if (!FormGuard::passes()) {
            redirect($envoye);
        }
        $resultat = MembreAuth::inscrire($_POST);
        if (!$resultat['ok']) {
            $erreurs = $resultat['erreurs'];
            Session::old('membre-inscription', $saisie + ['_errors' => $erreurs] + (isset($erreurs['_']) ? ['_error' => $erreurs['_']] : []));
            redirect(self::avecRetour($page, $retour));
        }
        // Confirmation ouverte dans ce même navigateur : retour sur la page d'origine (gardée en session, jamais dans l'e-mail).
        if ($retour !== null) {
            Session::start();
            $_SESSION['membre-retour'] = $retour;
        }
        \App\Suivi\GesteAttente::garder($_POST['geste'] ?? null, $retour);
        redirect($envoye);
    }

    public static function confirmation(): void
    {
        self::pageAJeton();
        $jeton = (string) ($_GET['jeton'] ?? '');
        $ancien = Session::old('membre-confirmation');
        self::page('confirmer', 'Confirme ton adresse', [
            'jeton' => $jeton,
            'valide' => MembreAuth::confirmationValide($jeton) && !isset($ancien['_errors']['jeton']),
            'erreurs' => is_array($ancien['_errors'] ?? null) ? $ancien['_errors'] : [],
        ]);
    }

    public static function confirmer(): void
    {
        Csrf::checkOrigin();
        $jeton = (string) ($_POST['jeton'] ?? '');
        if (FormGuard::isBot()) {
            redirect(MembreMails::chemin('confirmer') . '?jeton=' . rawurlencode($jeton));
        }
        Session::resume();
        $retour = self::retour($_SESSION['membre-retour'] ?? null);
        $erreurs = MembreAuth::confirmer($jeton, (string) ($_POST['password'] ?? ''));
        if ($erreurs !== []) {
            Session::old('membre-confirmation', ['_errors' => $erreurs]);
            redirect(MembreMails::chemin('confirmer') . '?jeton=' . rawurlencode($jeton));
        }
        unset($_SESSION['membre-retour']);
        Session::flash('Adresse confirmée : ton compte est actif et tu es connecté.');
        // Geste demandé avant l'inscription, dans ce même navigateur (Vu, Ajouter…) : fait maintenant, sur sa fiche.
        $membre = MembreAuth::current();
        $fiche = $membre !== null ? \App\Suivi\GesteAttente::appliquer((int) $membre['id']) : null;
        // Page d'où venait l'inscription (fiche, recherche), sinon premier passage (config membres.apres_confirmation,
        // Bienvenue chez Kinzo), sinon Mon compte.
        $suite = (string) config('membres.apres_confirmation', '');
        redirect($fiche ?? $retour ?? ($suite !== '' && is_local_path($suite) ? $suite : MembreMails::page()));
    }

    // ---------------------------------------------------------------- mot de passe oublié

    public static function oubli(): void
    {
        $ancien = Session::old('membre-oubli');
        self::page('oubli', 'Mot de passe oublié', ['envoye' => isset($_GET['envoye']), 'ancien' => $ancien]);
    }

    public static function demanderLien(): void
    {
        Csrf::checkOrigin();
        $page = MembreMails::chemin('mot-de-passe-oublie/');
        if (FormGuard::expired()) {
            Session::old('membre-oubli', FormGuard::keepable($_POST) + ['_error' => 'La page est restée ouverte longtemps : envoie de nouveau le formulaire.']);
            redirect($page);
        }
        if (!FormGuard::isBot()) {
            MembreAuth::demanderReinitialisation((string) ($_POST['email'] ?? ''));
        }
        redirect($page . '?envoye=1');
    }

    public static function nouveauMotDePasse(): void
    {
        self::pageAJeton();
        $jeton = (string) ($_GET['jeton'] ?? '');
        $ancien = Session::old('membre-reinitialisation');
        $erreurs = is_array($ancien['_errors'] ?? null) ? $ancien['_errors'] : [];
        self::page('nouveau-mot-de-passe', 'Nouveau mot de passe', [
            'jeton' => $jeton,
            'valide' => MembreAuth::reinitialisationValide($jeton) && !isset($erreurs['jeton']),
            'erreurs' => $erreurs,
        ]);
    }

    public static function enregistrerMotDePasse(): void
    {
        Csrf::checkOrigin();
        $jeton = (string) ($_POST['jeton'] ?? '');
        $erreurs = FormGuard::isBot() ? ['jeton' => 'Ce lien n\'est plus valable.'] : MembreAuth::reinitialiser($jeton, (string) ($_POST['password'] ?? ''));
        if ($erreurs !== []) {
            Session::old('membre-reinitialisation', ['_errors' => $erreurs]);
            redirect(MembreMails::chemin('nouveau-mot-de-passe') . '?jeton=' . rawurlencode($jeton));
        }
        Session::flash('Mot de passe enregistré : connecte-toi avec lui. Tes sessions ouvertes ailleurs sont fermées.');
        redirect(MembreMails::chemin('connexion/'));
    }

    // ---------------------------------------------------------------- Mon compte

    public static function compte(): void
    {
        $membre = self::membre();
        $suppression = Session::old('membre-suppression');
        $notifications = \App\Notifications\Vapid::disponible();
        self::page('compte', 'Réglages', [
            'membre' => $membre,
            'profil' => Session::old('membre-profil'),
            'adresse' => Session::old('membre-adresse'),
            'motDePasse' => Session::old('membre-mot-de-passe'),
            'suppression' => is_array($suppression['_errors'] ?? null) ? $suppression['_errors'] : [],
            'liens' => self::$liens,
            'affichage' => Preferences::lire($membre['id']),
            // Bandeau de la section « Moi » (profil-onglets.css) ; rubrique Préférences au dessin du panneau de l'en-tête
            // (affichage.css), appliquée et enregistrée à chaque choix (affichage.js) ; lignes du compte relues après
            // l'envoi d'une fenêtre (zones.js) ; rubrique en vue dans le sommaire (reglages.js). Aucun formulaire de
            // suivi : suivi.js n'est pas chargé. Notifications, seulement avec des clés VAPID réglées : feuille et script.
            'suiviAuGeste' => true,
            'styles' => ['/assets/css/espace-membre.css', '/assets/css/profil-onglets.css', '/assets/css/affichage.css', ...($notifications ? ['/assets/css/notifications.css'] : [])],
            'scripts' => ['/assets/js/mot-de-passe.js', ...($notifications ? ['/assets/js/notifications.js'] : []), '/assets/js/affichage.js', '/assets/js/zones.js', '/assets/js/reglages.js'],
        ]);
    }

    public static function profil(): void
    {
        $membre = self::action();
        $erreurs = MembreAuth::majProfil($membre['id'], $_POST);
        if ($erreurs !== []) {
            Session::old('membre-profil', FormGuard::keepable($_POST) + ['_errors' => $erreurs]);
        } else {
            Session::flash('Ton profil est enregistré.', 'success', 'profil');
        }
        redirect(self::apresEnvoi('profil', $erreurs));
    }

    public static function motDePasse(): void
    {
        $membre = self::action();
        $erreurs = MembreAuth::changerMotDePasse($membre['id'], (string) ($_POST['actuel'] ?? ''), (string) ($_POST['password'] ?? ''));
        if ($erreurs !== []) {
            Session::old('membre-mot-de-passe', ['_errors' => $erreurs]);
        } else {
            Session::flash('Mot de passe changé. Tes autres sessions ouvertes sont fermées.', 'success', 'mot-de-passe');
        }
        redirect(self::apresEnvoi('mot-de-passe', $erreurs));
    }

    /**
     * Réglages d'affichage (Preferences) : formulaire de Réglages sans JavaScript (retour sur la rubrique), ou panneau
     * de l'en-tête (affichage.js, réponse JSON). Toujours l'ensemble des réglages : une case absente vaut « non ».
     */
    public static function affichage(): void
    {
        if (wants_json() && Csrf::$onReject === null) {
            Csrf::$onReject = static function (int $statut, string $message): never { json_response(['ok' => false, 'message' => $message], $statut); };
        }
        $membre = self::action();
        $p = Preferences::depuisFormulaire($_POST, Preferences::lire($membre['id']) ?? Preferences::defaut());
        Preferences::enregistrer($membre['id'], $p);
        if (wants_json()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'preferences' => $p], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            return;
        }
        Session::flash('Réglages d\'affichage enregistrés, pour tous tes appareils.', 'success', 'preferences');
        throw \App\Core\HttpException::redirect(MembreMails::page() . '#preferences');
    }

    public static function adresse(): void
    {
        $membre = self::action();
        $nouvelle = (string) ($_POST['email'] ?? '');
        $erreurs = MembreAuth::demanderChangementAdresse($membre['id'], $nouvelle, (string) ($_POST['password'] ?? ''));
        if ($erreurs !== []) {
            Session::old('membre-adresse', ['email' => $nouvelle, '_errors' => $erreurs]);
        } else {
            Session::flash('Un lien de confirmation part vers la nouvelle adresse. Ton adresse actuelle reste valable jusqu\'au clic sur ce lien.', 'info', 'adresse');
        }
        redirect(self::apresEnvoi('adresse', $erreurs));
    }

    /**
     * Retour sur Réglages après un envoi : réussite, sur la rubrique (ancre) où l'attend sa phrase ; refus, sans ancre,
     * pour que le navigateur donne le focus au premier champ en erreur (autofocus, ignoré quand l'adresse vise une ancre).
     * @param array<string, string> $erreurs
     */
    private static function apresEnvoi(string $rubrique, array $erreurs): string
    {
        return MembreMails::page() . ($erreurs === [] ? '#' . $rubrique : '');
    }

    public static function adresseConfirmation(): void
    {
        self::pageAJeton();
        $jeton = (string) ($_GET['jeton'] ?? '');
        self::page('adresse', 'Confirmer la nouvelle adresse', ['jeton' => $jeton, 'nouvelle' => MembreAuth::adresseValide($jeton)]);
    }

    public static function confirmerAdresse(): void
    {
        Csrf::checkOrigin();
        $erreur = FormGuard::isBot() ? 'Ce lien n\'est plus valable.' : MembreAuth::confirmerAdresse((string) ($_POST['jeton'] ?? ''));
        Session::flash($erreur ?? 'Nouvelle adresse enregistrée : utilise-la pour te connecter.', $erreur === null ? 'success' : 'error');
        redirect(MembreAuth::current() !== null ? MembreMails::page() : MembreMails::chemin('connexion/'));
    }

    /** Téléchargement des données du compte (JSON lisible), jamais mis en cache. */
    public static function export(): void
    {
        $membre = self::membre();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="mes-donnees-' . date('Y-m-d') . '.json"');
        header('Cache-Control: no-store');
        echo json_encode(MembreAuth::exporter($membre['id']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function suppression(): void
    {
        $membre = self::membre();
        $ancien = Session::old('membre-suppression');
        self::page('suppression', 'Supprimer mon compte', [
            'membre' => $membre,
            'erreurs' => is_array($ancien['_errors'] ?? null) ? $ancien['_errors'] : [],
        ]);
    }

    public static function supprimer(): void
    {
        $membre = self::action();
        $erreurs = ($_POST['confirmer'] ?? '') !== '1'
            ? ['confirmer' => 'Coche la case pour confirmer la suppression définitive.']
            : MembreAuth::supprimer($membre['id'], (string) ($_POST['password'] ?? ''));
        if ($erreurs !== []) {
            Session::old('membre-suppression', ['_errors' => $erreurs]);
            // Envoyée depuis Réglages (volet de Mes données) : retour sur Réglages, volet ouvert, focus sur le champ en
            // erreur (sans ancre : voir apresEnvoi) ; sinon sa page.
            redirect(($_POST['depuis'] ?? '') === 'reglages' ? self::apresEnvoi('suppression', $erreurs) : MembreMails::chemin('suppression/'));
        }
        \App\Notifications\Appli::effacerNavigateur();
        Session::flash('Ton compte et ton historique sont supprimés. Un e-mail de confirmation part vers ton adresse.', 'info');
        redirect('/');
    }

    // ---------------------------------------------------------------- outils

    /**
     * Membre connecté, sinon redirection vers la connexion (retour à la page demandée, en GET seulement).
     * @return array{id: int, email: string, pseudo: string, avatar: string, visibilite: string, cree_le: string, derniere_connexion: ?string}
     */
    public static function membre(): array
    {
        header('Cache-Control: no-store');
        $membre = MembreAuth::current();
        if ($membre !== null) {
            return $membre;
        }
        if (wants_json()) {
            json_response(['ok' => false, 'message' => 'Connecte-toi pour continuer.'], 401);
        }
        $get = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET';
        $retour = $get ? self::retour($_SERVER['REQUEST_URI'] ?? null) : null;
        redirect(MembreMails::chemin('connexion/') . ($retour !== null ? '?retour=' . rawurlencode($retour) : ''));
    }

    /**
     * Envoi d'un formulaire de Mon compte : origine (403 pour un autre site), session de membre, puis jeton CSRF.
     * @return array{id: int, email: string, pseudo: string, avatar: string, visibilite: string, cree_le: string, derniere_connexion: ?string}
     */
    public static function action(): array
    {
        Csrf::checkOrigin();
        $membre = self::membre();
        Csrf::check();
        return $membre;
    }

    /**
     * Page où revenir après la connexion : chemin local du site seulement (un seul « / » en tête, ni « // », ni barre
     * oblique inverse, ni caractère de contrôle, ni retour vers la connexion elle-même). Null sinon.
     */
    public static function retour(mixed $valeur): ?string
    {
        if (!is_string($valeur) || $valeur === '' || strlen($valeur) > 2000) {
            return null;
        }
        $decode = rawurldecode($valeur);
        if (!is_local_path($valeur) || str_starts_with($decode, '//') || str_contains($decode, '\\')
            || preg_match('/[[:cntrl:]]/', $decode) === 1 || str_starts_with($valeur, MembreMails::chemin('connexion'))) {
            return null;
        }
        return $valeur;
    }

    /**
     * Page ouverte par un lien à jeton : le jeton ne part jamais vers un autre site par le Referer, rien en cache.
     * « same-origin » et non « no-referrer » : avec no-referrer, le navigateur envoie « Origin: null » avec le formulaire
     * de la page et Csrf::checkOrigin le refuse (constaté dans Chromium le 2026-12-06).
     */
    private static function pageAJeton(): void
    {
        header('Referrer-Policy: same-origin');
        header('Cache-Control: no-store');
    }

    /** @param array<string, mixed> $donnees */
    private static function page(string $gabarit, string $titre, array $donnees): void
    {
        Session::resume();
        header('X-Robots-Tag: noindex, nofollow');
        View::render('membre/' . $gabarit, $donnees + [
            'title' => $titre,
            'noindex' => true,
            'styles' => ['/assets/css/espace-membre.css'],
            'scripts' => ['/assets/js/mot-de-passe.js'],
            'flashes' => Session::takeFlashes(),
        ], (string) config('membres.layout', config('app.layout', 'layout')));
    }
}
