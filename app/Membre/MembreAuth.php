<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Membre;

use App\Core\Csrf;
use App\Core\Db;
use App\Core\FormGuard;
use App\Core\Key;
use App\Core\Session;
use App\Securite\PasswordPolicy;

/**
 * Comptes des visiteurs publics (table membres), distincts des comptes du back-office (admins) : aucune session de
 * membre n'ouvre le back-office, et inversement (clés de session séparées, tables séparées).
 *
 * - Inscription : compte créé non confirmé, lien signé à usage unique et durée limitée envoyé par e-mail. La confirmation
 *   demande aussi le mot de passe choisi : un tiers qui inscrit l'adresse d'autrui ne récupère jamais le compte.
 * - Connexion : Argon2id, limite par IP et par compte, un seul message d'échec (compte inconnu, mot de passe faux,
 *   compte suspendu), même travail dans tous les cas (hachage factice).
 * - Session régénérée à chaque connexion, empreinte du hachage en session : un nouveau mot de passe ferme les autres sessions.
 *
 * Toutes les méthodes renvoient des valeurs (erreurs par champ, état) : le contrôleur fait les redirections, les tests
 * appellent la classe directement.
 */
final class MembreAuth
{
    /** Hachage d'une valeur aléatoire inconnue : une adresse inconnue coûte autant de calcul qu'un vrai compte. */
    private const HACHAGE_FACTICE = '$argon2id$v=19$m=65536,t=4,p=1$MmdvSVptSXY5VlBsWk0vZA$Diek0/5lQiqj3n4kW0+FeGZJnCDmrmCWIXo/FQ+Clac';

    /** Seul message d'échec de la connexion, quel que soit le motif. */
    public const ECHEC_CONNEXION = 'Connexion refusée : adresse e-mail ou mot de passe incorrect. Après plusieurs essais, la connexion est suspendue quelques minutes.';
    public const TROP_ESSAIS = 'Beaucoup d\'essais depuis cette connexion. Patiente un quart d\'heure puis réessaie.';

    public const PSEUDO_PRIS = 'Ce pseudo est déjà pris.';
    public const AGE_REQUIS = 'Kinzo est réservé aux personnes de 15 ans ou plus.';

    /**
     * Données d'autres modules jointes à l'export (droit d'accès et de portabilité) : nom => fn (int $membreId): array.
     * @var array<string, callable(int): array<mixed>>
     */
    public static array $exports = [];

    /**
     * Raisons d'empêcher une suppression (prêt de matériel en cours...) : fn (int $membreId): ?string, message ou null.
     * @var list<callable(int): ?string>
     */
    public static array $blocages = [];

    /**
     * Nettoyage des autres modules avant la suppression, dans la même transaction : fn (int $membreId): void.
     * @var list<callable(int): void>
     */
    public static array $avantSuppression = [];

    // ---------------------------------------------------------------- session

    /**
     * Membre connecté, sans aucun secret, sinon null.
     * @return array{id: int, email: string, pseudo: string, avatar: string, visibilite: string, cree_le: string, derniere_connexion: ?string}|null
     */
    public static function current(): ?array
    {
        Session::resume();
        $s = $_SESSION['membre'] ?? null;
        if (!is_array($s) || !is_int($s['id'] ?? null)) {
            return null;
        }
        $inactif = time() - (int) ($s['vu'] ?? 0) > (int) config('membres.inactivite', 7200);
        $ancien = time() - (int) ($s['depuis'] ?? 0) > (int) config('membres.duree_absolue', 86400);
        if ($inactif || $ancien) {
            unset($_SESSION['membre']);
            Session::flash('Ta session a expiré. Reconnecte-toi pour continuer.', 'info');
            return null;
        }
        $m = Db::run('SELECT * FROM membres WHERE id = ?', [$s['id']])->fetch();
        if (!$m || $m['confirme_le'] === null || !hash_equals(self::empreinte((string) $m['password_hash']), (string) ($s['empreinte'] ?? ''))) {
            unset($_SESSION['membre']);
            return null;
        }
        $_SESSION['membre']['vu'] = time();
        return self::public($m);
    }

    public static function deconnexion(): void
    {
        Session::resume();
        // Zone d'administration et enrôlement en cours (App\Admin\Zone) fermés avec la connexion.
        unset($_SESSION['membre'], $_SESSION['admin_zone'], $_SESSION['admin_enrolement']);
        Session::regenerate();
        Csrf::rotate();
    }

    // ---------------------------------------------------------------- inscription et confirmation

    /**
     * Inscription. Adresse déjà inscrite : même réponse qu'une inscription nouvelle (l'e-mail envoyé dit la vérité),
     * même travail (hachage calculé dans les deux cas).
     * @param array<string, mixed> $saisie email, password, pseudo, age ('1' si la case « J'ai 15 ans ou plus » est cochée)
     * @return array{ok: bool, erreurs: array<string, string>}
     */
    public static function inscrire(array $saisie): array
    {
        $email = self::adresse((string) ($saisie['email'] ?? ''));
        $mdp = (string) ($saisie['password'] ?? '');
        [$profil, $erreurs] = self::profilValide($saisie);
        if ($email === null) {
            $erreurs['email'] = 'Indique une adresse e-mail valide, par exemple nom@exemple.fr.';
        }
        if ((string) ($saisie['age'] ?? '') !== '1') {
            $erreurs['age'] = self::AGE_REQUIS;
        }
        $erreurMdp = PasswordPolicy::parDefaut()->erreur($mdp, $email);
        if ($erreurMdp !== null) {
            $erreurs['password'] = $erreurMdp;
        }
        if ($erreurs !== []) {
            return ['ok' => false, 'erreurs' => $erreurs];
        }
        if (FormGuard::rateLimited('membre-inscription', (int) config('membres.inscriptions_par_ip', 5), 60)) {
            return ['ok' => false, 'erreurs' => ['_' => 'Beaucoup d\'inscriptions depuis cette connexion. Réessaie dans une heure.']];
        }
        $hachage = password_hash($mdp, self::algo());
        $existant = Db::run('SELECT id, pseudo, confirme_le FROM membres WHERE email = ?', [$email])->fetch();
        if ($existant) {
            if ($existant['confirme_le'] !== null) {
                MembreMails::dejaInscrit($email);
            } else {
                // Compte en attente : rien n'est remplacé (ni mot de passe ni pseudo), le lien est renvoyé dans la limite par compte.
                self::envoyerConfirmation((int) $existant['id'], $email, (string) $existant['pseudo']);
            }
            return ['ok' => true, 'erreurs' => []];
        }
        try {
            $id = Db::insert(
                'INSERT INTO membres (email, pseudo, password_hash, age_confirme_le, cree_le) VALUES (?, ?, ?, ?, ?)',
                [$email, $profil['pseudo'], $hachage, now(), now()]
            );
        } catch (\PDOException) {
            // Deux inscriptions simultanées : la contrainte UNIQUE tranche. Pseudo pris entre-temps : on le dit
            // (un pseudo est public) ; sinon c'est l'adresse, même réponse qu'une inscription nouvelle.
            if (self::pseudoPris($profil['pseudo'])) {
                return ['ok' => false, 'erreurs' => ['pseudo' => self::PSEUDO_PRIS]];
            }
            return ['ok' => true, 'erreurs' => []];
        }
        // Avatar de départ tiré de l'identifiant, connu seulement après l'insertion (visibilité : défaut de la colonne).
        Db::run('UPDATE membres SET avatar = ? WHERE id = ?', [Profil::avatarParDefaut($id), $id]);
        self::envoyerConfirmation($id, $email, $profil['pseudo']);
        return ['ok' => true, 'erreurs' => []];
    }

    /** Lien de confirmation encore valable (page qui demande le mot de passe). */
    public static function confirmationValide(string $jeton): bool
    {
        return Jetons::lire($jeton, 'confirmation') !== null;
    }

    /**
     * Confirmation : le lien (preuve de la boîte aux lettres) ET le mot de passe choisi à l'inscription. Ouvre la session.
     * @return array<string, string> erreurs (jeton, password), vide si le compte est confirmé et connecté
     */
    public static function confirmer(string $jeton, string $mdp): array
    {
        if (FormGuard::rateLimited('membre-confirmation', (int) config('membres.connexion_par_ip', 10), 15)) {
            return ['password' => self::TROP_ESSAIS];
        }
        $lien = Jetons::lire($jeton, 'confirmation');
        if ($lien === null) {
            return ['jeton' => 'Ce lien n\'est plus valable.'];
        }
        $m = Db::run('SELECT * FROM membres WHERE id = ?', [$lien['membre_id']])->fetch();
        if (!$m || self::bloque($m) || !password_verify($mdp, (string) $m['password_hash'])) {
            self::echec($m ? (int) $m['id'] : 0);
            return ['password' => 'Mot de passe incorrect. C\'est celui choisi à l\'inscription.'];
        }
        if (Jetons::consommer($jeton, 'confirmation') === null) {
            return ['jeton' => 'Ce lien n\'est plus valable.'];
        }
        Db::run('UPDATE membres SET confirme_le = ?, maj_le = ? WHERE id = ? AND confirme_le IS NULL', [now(), now(), $m['id']]);
        self::ouvrirSession((int) $m['id'], (string) $m['password_hash']);
        return [];
    }

    // ---------------------------------------------------------------- connexion

    /**
     * @return string 'ok' (session ouverte), 'non-confirme' (bon mot de passe, adresse à confirmer : lien renvoyé)
     *                ou le message d'échec à afficher
     */
    public static function connexion(string $email, string $mdp): string
    {
        if (FormGuard::rateLimited('membre-connexion', (int) config('membres.connexion_par_ip', 10), 15)) {
            return self::TROP_ESSAIS;
        }
        $email = self::adresse($email);
        $m = $email !== null ? Db::run('SELECT * FROM membres WHERE email = ?', [$email])->fetch() : false;
        // Vérification toujours faite (hachage factice sans compte) : même durée dans tous les cas.
        $valide = password_verify($mdp, $m ? (string) $m['password_hash'] : self::HACHAGE_FACTICE);
        if (!$m || !$valide || self::bloque($m)) {
            self::echec($m ? (int) $m['id'] : 0);
            return self::ECHEC_CONNEXION;
        }
        if ($m['confirme_le'] === null) {
            self::envoyerConfirmation((int) $m['id'], (string) $m['email'], (string) $m['pseudo']);
            return 'non-confirme';
        }
        $hachage = (string) $m['password_hash'];
        if (password_needs_rehash($hachage, self::algo())) {
            $hachage = self::definirMotDePasse((int) $m['id'], $mdp);
        }
        self::ouvrirSession((int) $m['id'], $hachage);
        return 'ok';
    }

    // ---------------------------------------------------------------- mot de passe oublié

    /** Même réponse, même délai, que le compte existe ou non (l'e-mail part après la réponse). */
    public static function demanderReinitialisation(string $email): void
    {
        if (FormGuard::rateLimited('membre-lien', (int) config('membres.liens_par_ip', 5), 15)) {
            return;
        }
        $email = self::adresse($email);
        $m = $email !== null ? Db::run('SELECT id, email FROM membres WHERE email = ?', [$email])->fetch() : false;
        if (!$m || Jetons::recents((int) $m['id'], 'reinitialisation', 900) >= (int) config('membres.liens_par_compte', 3)) {
            return;
        }
        $jeton = Jetons::emettre((int) $m['id'], 'reinitialisation', (int) config('membres.reinitialisation_minutes', 60));
        MembreMails::reinitialisation((string) $m['email'], $jeton);
    }

    public static function reinitialisationValide(string $jeton): bool
    {
        return Jetons::lire($jeton, 'reinitialisation') !== null;
    }

    /**
     * Nouveau mot de passe par le lien : toutes les sessions du compte fermées, blocage levé, autres liens annulés.
     * Le lien prouve la boîte aux lettres : un compte pas encore confirmé l'est alors (et le mot de passe d'un tiers
     * qui aurait inscrit cette adresse est remplacé).
     * @return array<string, string> erreurs (jeton, password), vide si le mot de passe est changé
     */
    public static function reinitialiser(string $jeton, string $mdp): array
    {
        $lien = Jetons::lire($jeton, 'reinitialisation');
        if ($lien === null) {
            return ['jeton' => 'Ce lien n\'est plus valable.'];
        }
        $email = (string) Db::run('SELECT email FROM membres WHERE id = ?', [$lien['membre_id']])->fetchColumn();
        $erreur = PasswordPolicy::parDefaut()->erreur($mdp, $email);
        if ($erreur !== null) {
            return ['password' => $erreur];
        }
        if (Jetons::consommer($jeton, 'reinitialisation') === null) {
            return ['jeton' => 'Ce lien n\'est plus valable.'];
        }
        self::definirMotDePasse($lien['membre_id'], $mdp);
        Db::run('UPDATE membres SET confirme_le = ? WHERE id = ? AND confirme_le IS NULL', [now(), $lien['membre_id']]);
        Jetons::annuler($lien['membre_id']);
        return [];
    }

    // ---------------------------------------------------------------- Mon compte

    /**
     * Pseudo exigé ; avatar et visibilité en liste blanche (Profil::valider), inchangés si absents. Rien n'est
     * enregistré tant qu'un champ est refusé.
     * @param array<string, mixed> $saisie pseudo, avatar, visibilite
     * @return array<string, string> erreurs par champ
     */
    public static function majProfil(int $id, array $saisie): array
    {
        [$profil, $erreurs] = self::profilValide($saisie, $id);
        [$choix, $erreursChoix] = Profil::valider($saisie);
        $erreurs += $erreursChoix;
        if ($erreurs !== []) {
            return $erreurs;
        }
        // Noms de colonnes tirés des seules clés de Profil::valider (avatar, visibilite), jamais de la saisie.
        $colonnes = ['pseudo' => $profil['pseudo']] + $choix + ['maj_le' => now()];
        $affectations = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($colonnes)));
        try {
            Db::run("UPDATE membres SET $affectations WHERE id = ?", [...array_values($colonnes), $id]);
        } catch (\PDOException) {
            return ['pseudo' => self::PSEUDO_PRIS];
        }
        return [];
    }

    /**
     * Changement depuis Mon compte : cette session reste ouverte, les autres sont fermées.
     * @return array<string, string> erreurs (actuel, password)
     */
    public static function changerMotDePasse(int $id, string $actuel, string $nouveau): array
    {
        if (FormGuard::rateLimited('membre-mot-de-passe', 5, 15)) {
            return ['actuel' => self::TROP_ESSAIS];
        }
        $m = Db::run('SELECT email, password_hash FROM membres WHERE id = ?', [$id])->fetch();
        if (!$m || !password_verify($actuel, (string) $m['password_hash'])) {
            return ['actuel' => 'Mot de passe actuel incorrect.'];
        }
        $erreur = PasswordPolicy::parDefaut()->erreur($nouveau, (string) $m['email']);
        if ($erreur !== null) {
            return ['password' => $erreur];
        }
        $hachage = self::definirMotDePasse($id, $nouveau);
        Session::regenerate();
        $_SESSION['membre']['empreinte'] = self::empreinte($hachage);
        Jetons::annuler($id, 'reinitialisation');
        FormGuard::clear('membre-mot-de-passe');
        MembreMails::motDePasseChange((string) $m['email']);
        return [];
    }

    /**
     * Nouvelle adresse : rien ne change avant le clic sur le lien envoyé à cette adresse ; l'ancienne est prévenue.
     * Adresse déjà prise par un autre compte : même réponse (le message part à cette adresse).
     * @return array<string, string> erreurs (email, password)
     */
    public static function demanderChangementAdresse(int $id, string $nouvelle, string $mdp): array
    {
        if (FormGuard::rateLimited('membre-adresse', 5, 15)) {
            return ['email' => self::TROP_ESSAIS];
        }
        $m = Db::run('SELECT email, pseudo, password_hash FROM membres WHERE id = ?', [$id])->fetch();
        $adresse = self::adresse($nouvelle);
        $erreurs = [];
        if ($adresse === null) {
            $erreurs['email'] = 'Indique une adresse e-mail valide, par exemple nom@exemple.fr.';
        } elseif ($m && $adresse === $m['email']) {
            $erreurs['email'] = 'C\'est déjà l\'adresse de ton compte.';
        }
        if (!$m || !password_verify($mdp, (string) $m['password_hash'])) {
            $erreurs['password'] = 'Mot de passe incorrect.';
        }
        if ($erreurs !== [] || !$m || $adresse === null) {
            return $erreurs;
        }
        if (Db::run('SELECT 1 FROM membres WHERE email = ?', [$adresse])->fetchColumn()) {
            MembreMails::adresseDejaPrise($adresse);
            return [];
        }
        $jeton = Jetons::emettre($id, 'adresse', (int) config('membres.adresse_minutes', 1440), $adresse);
        MembreMails::nouvelleAdresse($adresse, (string) $m['pseudo'], $jeton);
        MembreMails::changementDemande((string) $m['email'], $adresse);
        return [];
    }

    public static function adresseValide(string $jeton): ?string
    {
        return Jetons::lire($jeton, 'adresse')['donnee'] ?? null;
    }

    /** @return string|null message d'erreur, null si la nouvelle adresse est enregistrée */
    public static function confirmerAdresse(string $jeton): ?string
    {
        $lien = Jetons::consommer($jeton, 'adresse');
        if ($lien === null || $lien['donnee'] === null) {
            return 'Ce lien n\'est plus valable. Refais la demande depuis ton compte.';
        }
        try {
            Db::run('UPDATE membres SET email = ?, maj_le = ? WHERE id = ?', [$lien['donnee'], now(), $lien['membre_id']]);
        } catch (\PDOException) {
            return 'Cette adresse est désormais utilisée par un autre compte : ton adresse n\'a pas changé.';
        }
        return null;
    }

    /**
     * Données du compte (droit d'accès et de portabilité, RGPD art. 15 et 20), sans aucun secret.
     * @return array<string, mixed>
     */
    public static function exporter(int $id): array
    {
        $m = Db::run('SELECT * FROM membres WHERE id = ?', [$id])->fetch();
        if (!$m) {
            return [];
        }
        $donnees = [
            'exporte_le' => date('c'),
            'compte' => [
                'email' => (string) $m['email'],
                'pseudo' => (string) $m['pseudo'],
                'avatar' => Profil::avatar($m['avatar'] ?? null, (int) $m['id']),
                'visibilite' => Profil::visibilite($m['visibilite'] ?? null),
                'liens_de_partage_du_recap' => \App\Recap\Liens::duMembre($id),
                'age_confirme_le' => (string) $m['age_confirme_le'],
                'cree_le' => (string) $m['cree_le'],
                'confirme_le' => $m['confirme_le'] !== null ? (string) $m['confirme_le'] : null,
                'derniere_connexion' => $m['derniere_connexion'] !== null ? (string) $m['derniere_connexion'] : null,
                // Réglages d'affichage enregistrés avec le compte (null : jamais enregistrés, ce navigateur garde les siens).
                'preferences_affichage' => Preferences::lire($id),
            ],
        ];
        foreach (self::$exports as $nom => $export) {
            $donnees[(string) $nom] = $export($id);
        }
        return $donnees;
    }

    /**
     * Suppression définitive (droit à l'effacement, RGPD art. 17) : mot de passe exigé, blocages des autres modules
     * respectés, nettoyage des autres modules et suppression dans une seule transaction, session fermée.
     * @return array<string, string> erreurs (password, _ pour un blocage), vide si le compte est supprimé
     */
    public static function supprimer(int $id, string $mdp): array
    {
        if (FormGuard::rateLimited('membre-suppression', 5, 15)) {
            return ['password' => self::TROP_ESSAIS];
        }
        $m = Db::run('SELECT email, password_hash FROM membres WHERE id = ?', [$id])->fetch();
        if (!$m || !password_verify($mdp, (string) $m['password_hash'])) {
            return ['password' => 'Mot de passe incorrect.'];
        }
        $raison = self::blocage($id);
        if ($raison !== null) {
            return ['_' => $raison];
        }
        self::effacer($id);
        MembreMails::suppression((string) $m['email']);
        self::deconnexion();
        return [];
    }

    /** Première raison d'un autre module d'empêcher la suppression du compte, sinon null. */
    public static function blocage(int $id): ?string
    {
        foreach (self::$blocages as $blocage) {
            $raison = $blocage($id);
            if (is_string($raison) && $raison !== '') {
                return $raison;
            }
        }
        return null;
    }

    /**
     * Effacement du compte et de tout ce qui lui appartient : seul chemin, pour la suppression demandée par le membre
     * comme pour celle d'un compte sans connexion (Inactifs). Nettoyage des autres modules, liens et compte dans une
     * seule transaction ; le reste part par les clés étrangères (cascade). Ni blocage relu, ni e-mail, ni session.
     * @param (callable(): bool)|null $encore relu en premier dans la transaction : faux, rien n'est effacé
     * @return bool vrai si le compte est effacé
     */
    public static function effacer(int $id, ?callable $encore = null): bool
    {
        return Db::transaction(static function () use ($id, $encore): bool {
            if ($encore !== null && !$encore()) {
                return false;
            }
            foreach (self::$avantSuppression as $nettoyage) {
                $nettoyage($id);
            }
            Db::run('DELETE FROM membre_jetons WHERE membre_id = ?', [$id]);
            return Db::run('DELETE FROM membres WHERE id = ?', [$id])->rowCount() === 1;
        });
    }

    /** Tâche planifiée : liens périmés, comptes jamais confirmés. @return int lignes supprimées */
    public static function purger(): int
    {
        $jours = max(1, (int) config('membres.non_confirmes_jours', 7));
        $comptes = Db::run('DELETE FROM membres WHERE confirme_le IS NULL AND cree_le < ?', [date('Y-m-d H:i:s', time() - $jours * 86400)])->rowCount();
        return Jetons::purger() + $comptes;
    }

    // ---------------------------------------------------------------- interne

    private static function envoyerConfirmation(int $id, string $email, string $pseudo): void
    {
        if (Jetons::recents($id, 'confirmation', 900) >= (int) config('membres.liens_par_compte', 3)) {
            return;
        }
        $jeton = Jetons::emettre($id, 'confirmation', (int) config('membres.confirmation_minutes', 2880));
        MembreMails::confirmation($email, $pseudo, $jeton);
    }

    private static function ouvrirSession(int $id, string $hachage): void
    {
        Session::start();
        Session::regenerate();
        Csrf::rotate();
        $_SESSION['membre'] = ['id' => $id, 'depuis' => time(), 'vu' => time(), 'empreinte' => self::empreinte($hachage)];
        unset($_SESSION['admin_zone'], $_SESSION['admin_enrolement']);
        Db::run('UPDATE membres SET echecs = 0, bloque_jusqua = NULL, derniere_connexion = ? WHERE id = ?', [now(), $id]);
        Inactifs::reprise($id);
        FormGuard::clear('membre-connexion');
    }

    /** Empreinte du hachage gardée en session : un nouveau mot de passe invalide les sessions ouvertes avec l'ancien. */
    private static function empreinte(string $hachage): string
    {
        return hash_hmac('sha256', 'membre-session|' . $hachage, Key::derive('membre-session'));
    }

    /** @param array<string, mixed> $m */
    private static function bloque(array $m): bool
    {
        return $m['bloque_jusqua'] !== null && (string) $m['bloque_jusqua'] > now();
    }

    /**
     * Échec compté en une seule écriture portable ; blocage court du compte au seuil (pas de blocage long qu'un tiers
     * pourrait entretenir). Même requête pour un compte inconnu (id 0) : même durée. Seuil écrit dans la requête (entier) :
     * lié en paramètre, PDO SQLite l'enverrait en texte et la comparaison ne serait jamais vraie.
     */
    private static function echec(int $id): void
    {
        $seuil = max(3, (int) config('membres.echecs_avant_blocage', 10));
        $jusqua = date('Y-m-d H:i:s', time() + max(1, (int) config('membres.blocage_minutes', 15)) * 60);
        Db::run(
            "UPDATE membres SET bloque_jusqua = CASE WHEN echecs + 1 >= $seuil THEN ? ELSE bloque_jusqua END,
                echecs = CASE WHEN echecs + 1 >= $seuil THEN 0 ELSE echecs + 1 END
             WHERE id = ? AND (bloque_jusqua IS NULL OR bloque_jusqua <= ?)",
            [$jusqua, $id, now()]
        );
    }

    /** @return string nouveau hachage */
    private static function definirMotDePasse(int $id, string $mdp): string
    {
        $hachage = password_hash($mdp, self::algo());
        Db::run('UPDATE membres SET password_hash = ?, echecs = 0, bloque_jusqua = NULL, maj_le = ? WHERE id = ?', [$hachage, now(), $id]);
        return $hachage;
    }

    /** Adresse normalisée (minuscules, sans espaces autour), null si invalide. */
    public static function adresse(string $email): ?string
    {
        $email = strtolower(trim($email));
        return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    /**
     * Pseudo : minuscules, chiffres et _, 3 à 20 caractères, ni mot réservé ni pseudo d'un autre compte.
     * Le pseudo est public (adresse du profil) : dire qu'il est pris ne révèle aucune adresse e-mail.
     * Contrôlé avant toute recherche de l'adresse, pour que la réponse ne dépende jamais d'un compte existant.
     * @param array<string, mixed> $saisie
     * @return array{0: array{pseudo: string}, 1: array<string, string>}
     */
    private static function profilValide(array $saisie, ?int $sauf = null): array
    {
        $pseudo = strtolower(trim((string) ($saisie['pseudo'] ?? '')));
        $erreurs = [];
        if ($pseudo === '') {
            $erreurs['pseudo'] = 'Choisis un pseudo.';
        } elseif (preg_match('/^[a-z0-9_]{3,20}$/', $pseudo) !== 1) {
            $erreurs['pseudo'] = 'Ton pseudo : 3 à 20 caractères, lettres sans accent, chiffres ou _.';
        } elseif (in_array($pseudo, (array) config('membres.pseudos_reserves', []), true)) {
            $erreurs['pseudo'] = 'Ce pseudo est réservé. Choisis-en un autre.';
        } elseif (self::pseudoPris($pseudo, $sauf)) {
            $erreurs['pseudo'] = self::PSEUDO_PRIS;
        }
        return [['pseudo' => $pseudo], $erreurs];
    }

    private static function pseudoPris(string $pseudo, ?int $sauf = null): bool
    {
        return (bool) Db::run('SELECT 1 FROM membres WHERE pseudo = ? AND id <> ?', [$pseudo, $sauf ?? 0])->fetchColumn();
    }

    /**
     * @param array<string, mixed> $m
     * @return array{id: int, email: string, pseudo: string, avatar: string, visibilite: string, cree_le: string, derniere_connexion: ?string}
     */
    private static function public(array $m): array
    {
        return [
            'id' => (int) $m['id'],
            'email' => (string) $m['email'],
            'pseudo' => (string) $m['pseudo'],
            'avatar' => Profil::avatar($m['avatar'] ?? null, (int) $m['id']),
            'visibilite' => Profil::visibilite($m['visibilite'] ?? null),
            'cree_le' => (string) $m['cree_le'],
            'derniere_connexion' => $m['derniere_connexion'] !== null ? (string) $m['derniere_connexion'] : null,
        ];
    }

    private static function algo(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }
}
