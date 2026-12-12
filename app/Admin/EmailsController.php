<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Mailer;
use App\Core\Outbox;

/**
 * Page E-mails de l'administration (/admin/e-mails/) : mode d'envoi, test de la connexion, e-mail d'essai vers l'adresse
 * de l'administrateur seulement (jamais une adresse saisie : pas de relais de spam), envois comptés, plafond par heure,
 * file en attente et messages abandonnés (relance une fois si le lien vaut encore, retrait). Jamais le corps d'un
 * message (liens à jeton), jamais une adresse entière. Chaque action est notée au journal.
 * Réglages d'envoi (décision du 2026-12-12, App\Admin\ReglagesEnvoi) : serveur, port, sécurité, identifiant, mot de passe
 * chiffré (jamais réaffiché, jamais au journal), expéditeur ; « Tester la connexion » essaie ces réglages s'ils existent.
 */
final class EmailsController
{
    public const ADRESSE = '/admin/e-mails/';

    /** GET /admin/e-mails/ */
    public static function page(): void
    {
        $m = Garde::page();
        $resume = Mailer::resume();
        $abandonnes = array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'sorte' => Outbox::SORTES[(string) $l['sorte']] ?? 'E-mail',
            'destinataire' => Masque::email((string) $l['to_email']),
            'le' => (string) $l['failed_at'],
            'essais' => (int) $l['attempts'],
            'cause' => Masque::texte(Mailer::cause((string) $l['last_error'])),
            'relance' => $l['relance_le'] !== null ? (string) $l['relance_le'] : null,
            'lien' => Outbox::lienValable($l['lien_jeton'] !== null ? (string) $l['lien_jeton'] : null),
        ], Outbox::failed());
        $attente = array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'sorte' => Outbox::SORTES[(string) $l['sorte']] ?? 'E-mail',
            'destinataire' => Masque::email((string) $l['to_email']),
            'prevu' => (string) $l['send_after'],
            'essais' => (int) $l['attempts'],
            'en_cours' => $l['claimed_at'] !== null,
        ], Outbox::enAttente());
        Vue::page('emails', 'E-mails', $m, [
            'resume' => ['identifiant' => $resume['identifiant'] !== null ? Masque::email($resume['identifiant']) : null] + $resume,
            'compteurs' => Outbox::compteurs(),
            'plafond' => Outbox::plafond(),
            'attente' => $attente,
            'abandonnes' => $abandonnes,
            'erreurPlafond' => Vue::reprendre('plafond'),
            'moi' => Masque::email((string) $m['email']),
            'reglages' => ReglagesEnvoi::lire(),
            'illisible' => ReglagesEnvoi::motDePasseIllisible(),
            'saisieReglages' => Vue::reprendre('reglages'),
        ]);
    }

    /** POST /admin/e-mails/reglages/ : réglages d'envoi ; mot de passe vide, celui enregistré est gardé. */
    public static function reglages(): void
    {
        $m = Garde::action();
        if (FormGuard::rateLimited('admin-reglages-envoi', 10, 5)) {
            Vue::retour(self::ADRESSE . '#reglage', 'Beaucoup d\'enregistrements : attends quelques minutes.', 'erreur');
        }
        try {
            $r = ReglagesEnvoi::enregistrer($_POST);
        } catch (\RuntimeException $e) {
            Vue::retour(self::ADRESSE . '#reglage', 'Le mot de passe ne peut pas être chiffré : la clé de l\'application (APP_KEY) doit faire 64 caractères hexadécimaux.', 'erreur');
        }
        if (!$r['ok']) {
            Vue::garder('reglages', ['valeurs' => $r['valeurs'], 'erreurs' => $r['erreurs']]);
            // Sans ancre : le premier champ en erreur prend le focus (autofocus, ignoré quand l'adresse vise une ancre).
            throw HttpException::redirect(self::ADRESSE);
        }
        Journal::ecrire((int) $m['id'], 'emails.reglages', 'reglage');
        Alertes::oublier();
        Vue::retour(self::ADRESSE . '#reglage', 'Réglages d\'envoi enregistrés. Teste la connexion, puis envoie-toi un essai.');
    }

    /** POST /admin/e-mails/reglages/effacer/ : les variables du .env reprennent la main. */
    public static function effacerReglages(): void
    {
        $m = Garde::action();
        $ok = ReglagesEnvoi::effacer();
        Journal::ecrire((int) $m['id'], 'emails.reglages-effaces', 'reglage', null, $ok, $ok ? null : 'rien à effacer');
        Alertes::oublier();
        Vue::retour(self::ADRESSE . '#reglage', $ok ? 'Réglages effacés : les variables du site reprennent la main.' : 'Aucun réglage enregistré.', $ok ? 'succes' : 'erreur');
    }

    /** POST /admin/e-mails/tester/ : connexion et authentification, sans rien envoyer. */
    public static function tester(): void
    {
        $m = Garde::action();
        if (FormGuard::rateLimited('admin-test-envoi', 5, 1)) {
            Vue::retour(self::ADRESSE, 'Beaucoup d\'essais : attends une minute.', 'erreur');
        }
        // Réglages saisis dans l'administration d'abord (ce qu'on vient d'enregistrer), sinon ce qui sert à envoyer.
        if (ReglagesEnvoi::motDePasseIllisible()) {
            Vue::retour(self::ADRESSE . '#reglage', 'Le mot de passe enregistré ne se lit plus (clé de l\'application changée) : saisis-le de nouveau.', 'erreur');
        }
        $saisis = ReglagesEnvoi::config();
        $config = $saisis ?? Mailer::config();
        if ($config === null) {
            Journal::ecrire((int) $m['id'], 'emails.test', null, null, false, 'aucun serveur réglé');
            Vue::retour(self::ADRESSE, 'Rien à tester : aucun serveur d\'envoi réglé.', 'erreur');
        }
        $cause = Mailer::check($config);
        Journal::ecrire((int) $m['id'], 'emails.test', null, null, $cause === null, $cause);
        if ($saisis !== null) {
            ReglagesEnvoi::noterTest($cause === null);
        }
        $quoi = $saisis !== null ? ' (réglages de l\'administration' . (is_local() ? ', qui ne servent pas à envoyer en développement' : '') . ')' : '';
        if ($cause !== null) {
            Vue::retour(self::ADRESSE . ($saisis !== null ? '#reglage' : ''), 'Connexion refusée' . $quoi . '. ' . Masque::texte($cause), 'erreur');
        }
        Vue::retour(self::ADRESSE . ($saisis !== null ? '#reglage' : ''), $saisis === null && Mailer::mode() === 'capteur' ? 'Connexion réussie : le capteur répond.' : 'Connexion réussie' . $quoi . ' : le serveur accepte l\'identifiant et le mot de passe.');
    }

    /** POST /admin/e-mails/essai/ : un e-mail vers l'adresse du compte administrateur, une fois par minute au plus. */
    public static function essai(): void
    {
        $m = Garde::action();
        $id = (int) $m['id'];
        if (FormGuard::rateLimited('admin-essai', 1, max(1, intdiv((int) config('admin.essai_secondes', 60), 60)))) {
            Vue::retour(self::ADRESSE, 'Un essai par minute au plus : attends un peu.', 'erreur');
        }
        if (Outbox::resteHeure() <= 0) {
            Vue::retour(self::ADRESSE, 'Plafond d\'envoi de l\'heure atteint : l\'essai attendra l\'heure suivante.', 'erreur');
        }
        $email = (string) Db::run('SELECT email FROM membres WHERE id = ?', [$id])->fetchColumn();
        $ok = Mailer::send($email, 'Kinzo : e-mail d\'essai', "Salut,\n\nCet e-mail d'essai a été demandé depuis l'administration de Kinzo, le " . Format::moment(now()) . ".\nS'il est arrivé, l'envoi marche.\n");
        if ($ok) {
            Outbox::compter('envoyes');
        }
        $cause = $ok ? null : Mailer::cause((string) Mailer::$lastError);
        Journal::ecrire($id, 'emails.essai', 'compte', $id, $ok, $cause);
        if (!$ok) {
            Vue::retour(self::ADRESSE, 'L\'essai n\'est pas parti. ' . Masque::texte((string) $cause), 'erreur');
        }
        $ou = Mailer::mode() === 'capteur' ? ' (capté : il arrive dans le capteur, pas dans la boîte)' : (Mailer::mode() === 'fichier' ? ' (écrit dans data/mail.log)' : '');
        Vue::retour(self::ADRESSE, 'E-mail d\'essai envoyé à ' . Masque::email($email) . $ou . '.');
    }

    /** POST /admin/e-mails/relancer/ : une seule fois par message, si son lien vaut encore. */
    public static function relancer(): void
    {
        $m = Garde::action();
        $id = Vue::entier('id');
        if ($id === null) {
            Vue::retour(self::ADRESSE . '#abandonnes', 'Demande invalide. Recharge la page et recommence.', 'erreur');
        }
        $r = Outbox::relancer($id);
        Journal::ecrire((int) $m['id'], 'emails.relance', 'message', $id, $r === 'ok', match ($r) {
            'ok' => null, 'perime' => 'lien périmé', 'deja' => 'déjà relancé', default => 'message introuvable',
        });
        Alertes::oublier();
        if ($r === 'ok') {
            Outbox::flushAfterResponse();
        }
        Vue::retour(self::ADRESSE . '#abandonnes', match ($r) {
            'ok' => 'E-mail relancé : il repart dans la file.',
            'perime' => 'Lien périmé : le membre doit redemander un e-mail.',
            'deja' => 'Cet e-mail a déjà été relancé une fois.',
            default => 'Ce message n\'est plus dans la file.',
        }, $r === 'ok' ? 'succes' : 'erreur');
    }

    /** GET /admin/e-mails/retirer/?id= : confirmation sans JavaScript (avec, une fenêtre la remplace). */
    public static function confirmerRetrait(): void
    {
        $m = Garde::page();
        $id = Vue::entier('id');
        $l = $id !== null ? Db::run('SELECT id, to_email, sorte, failed_at FROM outbox WHERE id = ? AND claimed_at IS NULL', [$id])->fetch() : false;
        if ($l === false) {
            Vue::retour(self::ADRESSE, 'Ce message n\'est plus dans la file.', 'info');
        }
        Vue::page('emails-retirer', 'Retirer un e-mail', $m, [
            'fil' => [['Administration', Garde::BASE], ['E-mails', self::ADRESSE], ['Retirer un e-mail']],
            'message' => ['id' => (int) $l['id'], 'sorte' => Outbox::SORTES[(string) $l['sorte']] ?? 'E-mail', 'destinataire' => Masque::email((string) $l['to_email']), 'abandonne' => $l['failed_at'] !== null],
        ]);
    }

    /** POST /admin/e-mails/retirer/ */
    public static function retirer(): void
    {
        $m = Garde::action();
        $id = Vue::entier('id');
        $ok = $id !== null && Outbox::retirer($id);
        Journal::ecrire((int) $m['id'], 'emails.retrait', 'message', $id, $ok, $ok ? null : 'message introuvable ou en cours d\'envoi');
        Alertes::oublier();
        Vue::retour(self::ADRESSE, $ok ? 'E-mail retiré de la file.' : 'Ce message n\'est plus dans la file, ou il part en ce moment.', $ok ? 'succes' : 'erreur');
    }

    /** POST /admin/e-mails/plafond/ : plafond d'envoi par heure, entre les bornes de config/admin.php. */
    public static function plafond(): void
    {
        $m = Garde::action();
        $min = (int) config('admin.plafond_min', 1);
        $max = (int) config('admin.plafond_max', 1000);
        $v = $_POST['plafond'] ?? null;
        if (!is_string($v) || preg_match('/^\d{1,5}$/', trim($v)) !== 1 || (int) $v < $min || (int) $v > $max) {
            Vue::garder('plafond', ['valeur' => is_string($v) ? mb_substr($v, 0, 10) : '', 'erreur' => "Un nombre entier entre $min et $max."]);
            throw HttpException::redirect(self::ADRESSE . '#envois');
        }
        $n = (int) trim($v);
        if (Db::run('UPDATE admin_reglages SET valeur = ?, maj_le = ? WHERE cle = ?', [(string) $n, now(), 'plafond_heure'])->rowCount() === 0) {
            Db::run('INSERT INTO admin_reglages (cle, valeur, maj_le) VALUES (?, ?, ?)', ['plafond_heure', (string) $n, now()]);
        }
        Journal::ecrire((int) $m['id'], 'emails.plafond', 'reglage', null, true, $n . ' par heure');
        Vue::retour(self::ADRESSE . '#envois', 'Plafond réglé : ' . $n . ' e-mails par heure au plus.');
    }
}
