<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Core;

/**
 * File d'e-mails différés (table outbox).
 * - Action annulable : l'e-mail part après UNDO_SECONDS seulement ; cancel() le retient tant qu'il n'est pas parti.
 * - Réponse rapide et identique : la page met le message en file et l'envoi a lieu après la réponse (flushAfterResponse).
 * - Échec passager (serveur injoignable, 4xx) : nouvel essai plus tard, au plus MAX_ATTEMPTS ; échec définitif gardé (failed_at)
 *   30 jours (config admin.abandonnes_jours), puis effacé par la tâche planifiée (purgerAbandonnes).
 * - Sorte du message (SORTES : nom affiché dans l'administration) et empreinte du jeton du lien qu'il contient : une
 *   relance (une seule par message) n'a lieu que si ce lien vaut encore (membre_jetons).
 * - Plafond d'envoi par heure (administration, config admin.plafond_heure) : au-delà, les messages attendent le passage
 *   suivant. Envois réussis et abandonnés comptés par heure (outbox_compteurs), sans adresse.
 * Envoi des messages échus : flushAfterResponse() et la tâche planifiée (Outbox::flush()).
 */
final class Outbox
{
    /** Délai pendant lequel l'action peut être annulée, e-mail compris. */
    public const UNDO_SECONDS = 20;
    public const MAX_ATTEMPTS = 5;
    private const RETRY_SECONDS = 600;
    /** Message pris par un envoi interrompu (processus tué) : repris après ce délai. */
    private const CLAIM_TIMEOUT = 600;

    /** Sortes de message et leur nom dans l'administration. */
    public const SORTES = [
        'confirmation' => 'Confirmation d\'inscription',
        'deja-inscrit' => 'Compte déjà existant',
        'reinitialisation' => 'Lien de nouveau mot de passe',
        'adresse' => 'Confirmation de nouvelle adresse',
        'adresse-prise' => 'Adresse déjà utilisée',
        'changement-adresse' => 'Changement d\'adresse demandé',
        'mot-de-passe-change' => 'Mot de passe changé',
        'suppression' => 'Compte supprimé',
        'inactif' => 'Avertissement d\'inactivité',
        'suppression-inactif' => 'Compte inactif supprimé',
        'recap-semaine' => 'Récap de la semaine',
        'moderation' => 'Décision de modération',
        'resume-admin' => 'Résumé des alertes',
    ];

    /**
     * @param ?string $sorte clé de SORTES (nom affiché, relance) @param ?string $jeton jeton en clair du lien que contient le
     *   message : seule son empreinte SHA-256 est gardée, pour savoir à la relance si le lien vaut encore
     * @return int identifiant, à garder pour cancel()
     */
    public static function queue(string $to, string $subject, string $text, ?string $html = null, ?string $replyTo = null, int $delay = self::UNDO_SECONDS, ?string $sorte = null, ?string $jeton = null): int
    {
        // Validation dès la mise en file : un message invalide échoue tout de suite, pas en silence plus tard.
        Mailer::compose($to, $subject, $text, $html, $replyTo, [], 'controle@exemple.org', '');
        if ($sorte !== null && !isset(self::SORTES[$sorte])) {
            throw new \InvalidArgumentException('sorte d\'e-mail inconnue : ' . $sorte);
        }
        return Db::insert(
            'INSERT INTO outbox (to_email, subject, body_text, body_html, reply_to, send_after, attempts, created_at, sorte, lien_jeton) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?)',
            [$to, $subject, $text, $html, $replyTo, date('Y-m-d H:i:s', time() + max(0, $delay)), now(), $sorte, $jeton !== null ? hash('sha256', $jeton) : null]
        );
    }

    /** Retire un e-mail pas encore parti. @return bool vrai s'il a bien été retenu */
    public static function cancel(int $id): bool
    {
        return Db::run('DELETE FROM outbox WHERE id = ? AND claimed_at IS NULL AND failed_at IS NULL', [$id])->rowCount() === 1;
    }

    /** Envoie les messages échus, dans la limite du plafond de l'heure. @return int nombre envoyé */
    public static function flush(int $limit = 10): int
    {
        $limit = min($limit, self::resteHeure());
        if ($limit <= 0) {
            return 0;
        }
        $stale = date('Y-m-d H:i:s', time() - self::CLAIM_TIMEOUT);
        $due = Db::run(
            'SELECT * FROM outbox WHERE failed_at IS NULL AND send_after <= ? AND (claimed_at IS NULL OR claimed_at < ?) ORDER BY id LIMIT ' . max(1, $limit),
            [now(), $stale]
        )->fetchAll();
        $sent = 0;
        foreach ($due as $m) {
            // Prise conditionnelle : deux pages ou une page et la tâche planifiée n'envoient pas deux fois le même message.
            $claimed = Db::run('UPDATE outbox SET claimed_at = ? WHERE id = ? AND failed_at IS NULL AND (claimed_at IS NULL OR claimed_at < ?)', [now(), $m['id'], $stale])->rowCount() === 1;
            if (!$claimed) {
                continue;
            }
            if (Mailer::send((string) $m['to_email'], (string) $m['subject'], (string) $m['body_text'], $m['body_html'] !== null ? (string) $m['body_html'] : null, $m['reply_to'] !== null ? (string) $m['reply_to'] : null)) {
                Db::run('DELETE FROM outbox WHERE id = ?', [$m['id']]);
                self::compter('envoyes');
                $sent++;
                continue;
            }
            $attempts = (int) $m['attempts'] + 1;
            $error = preg_match('/^.{0,250}/su', (string) Mailer::$lastError, $cut) === 1 ? $cut[0] : 'erreur illisible';
            if (Mailer::temporary() && $attempts < self::MAX_ATTEMPTS) {
                Db::run('UPDATE outbox SET claimed_at = NULL, attempts = ?, last_error = ?, send_after = ? WHERE id = ?',
                    [$attempts, $error, date('Y-m-d H:i:s', time() + self::RETRY_SECONDS * $attempts), $m['id']]);
            } else {
                Db::run('UPDATE outbox SET claimed_at = NULL, attempts = ?, last_error = ?, failed_at = ? WHERE id = ?', [$attempts, $error, now(), $m['id']]);
                self::compter('abandonnes');
                error_log('E-mail abandonné (outbox ' . $m['id'] . ') : ' . $error);
            }
        }
        return $sent;
    }

    /**
     * Envoi des messages échus une fois la réponse partie (PHP-FPM, LiteSpeed) : la page n'attend pas le serveur SMTP,
     * et la durée de la réponse ne dit pas si un e-mail a été envoyé (mot de passe oublié).
     */
    public static function flushAfterResponse(): void
    {
        static $registered = false;
        if ($registered) {
            return;
        }
        $registered = true;
        register_shutdown_function(static function (): void {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            try {
                self::flush();
            } catch (\Throwable $e) {
                error_log('Outbox : ' . $e->getMessage());
            }
        });
    }

    /** Messages abandonnés, pour l'administration (sans le corps). @return list<array<string, mixed>> */
    public static function failed(int $limit = 50): array
    {
        return Db::run('SELECT id, to_email, sorte, attempts, last_error, failed_at, relance_le, lien_jeton FROM outbox WHERE failed_at IS NOT NULL ORDER BY failed_at DESC, id DESC LIMIT ' . max(1, $limit))->fetchAll();
    }

    /** Messages en attente (pas encore partis ni abandonnés), pour l'administration (sans le corps). @return list<array<string, mixed>> */
    public static function enAttente(int $limit = 50): array
    {
        return Db::run('SELECT id, to_email, sorte, attempts, send_after, claimed_at, relance_le FROM outbox WHERE failed_at IS NULL ORDER BY send_after, id LIMIT ' . max(1, $limit))->fetchAll();
    }

    /** @return array{attente: int, abandonnes: int} */
    public static function nombres(): array
    {
        return [
            'attente' => (int) Db::run('SELECT COUNT(*) FROM outbox WHERE failed_at IS NULL')->fetchColumn(),
            'abandonnes' => (int) Db::run('SELECT COUNT(*) FROM outbox WHERE failed_at IS NOT NULL')->fetchColumn(),
        ];
    }

    /** Remet un message abandonné en file (une seule fois par message). Voir relancer(). */
    public static function retry(int $id): bool
    {
        return self::relancer($id) === 'ok';
    }

    /**
     * Relance d'un message abandonné : une seule fois par message (écriture conditionnelle : un double clic ne relance
     * qu'une fois), et seulement si le lien qu'il contient vaut encore.
     * @return 'ok'|'perime'|'deja'|'introuvable'
     */
    public static function relancer(int $id): string
    {
        $m = Db::run('SELECT lien_jeton, relance_le, failed_at FROM outbox WHERE id = ?', [$id])->fetch();
        if ($m === false) {
            return 'introuvable';
        }
        if ($m['relance_le'] !== null) {
            return 'deja';
        }
        if ($m['failed_at'] === null) {
            return 'introuvable';
        }
        if (!self::lienValable($m['lien_jeton'] !== null ? (string) $m['lien_jeton'] : null)) {
            return 'perime';
        }
        $pris = Db::run('UPDATE outbox SET failed_at = NULL, attempts = 0, claimed_at = NULL, send_after = ?, relance_le = ? WHERE id = ? AND failed_at IS NOT NULL AND relance_le IS NULL',
            [now(), now(), $id])->rowCount() === 1;
        return $pris ? 'ok' : 'deja';
    }

    /** Messages abandonnés qu'une relance peut encore faire partir (jamais relancés, lien encore valable). */
    public static function relancables(): int
    {
        $n = 0;
        foreach (Db::run('SELECT lien_jeton FROM outbox WHERE failed_at IS NOT NULL AND relance_le IS NULL LIMIT 200')->fetchAll(\PDO::FETCH_COLUMN) as $jeton) {
            $n += self::lienValable($jeton !== null ? (string) $jeton : null) ? 1 : 0;
        }
        return $n;
    }

    /** Lien du message encore valable : aucun lien, ou jeton présent, inutilisé et pas expiré (membre_jetons). */
    public static function lienValable(?string $empreinte): bool
    {
        if ($empreinte === null) {
            return true;
        }
        return Db::run('SELECT 1 FROM membre_jetons WHERE jeton_hash = ? AND utilise_le IS NULL AND expire_le > ?', [$empreinte, now()])->fetchColumn() !== false;
    }

    /** Retire un message en attente ou abandonné, jamais un message en cours d'envoi. */
    public static function retirer(int $id): bool
    {
        return Db::run('DELETE FROM outbox WHERE id = ? AND claimed_at IS NULL', [$id])->rowCount() === 1;
    }

    /** Messages abandonnés depuis plus de config admin.abandonnes_jours (30) : effacés, adresse et corps compris. @return int */
    public static function purgerAbandonnes(): int
    {
        $jours = max(1, (int) config('admin.abandonnes_jours', 30));
        $n = Db::run('DELETE FROM outbox WHERE failed_at IS NOT NULL AND failed_at < ?', [date('Y-m-d H:i:s', time() - $jours * 86400)])->rowCount();
        $n += Db::run('DELETE FROM outbox_compteurs WHERE heure < ?', [date('Y-m-d H', time() - max(8, (int) config('admin.compteurs_jours', 90)) * 86400)])->rowCount();
        return $n;
    }

    // ---------------------------------------------------------------- compteurs et plafond

    /** Plafond d'envoi par heure : réglage de l'administration, sinon config admin.plafond_heure (50). */
    public static function plafond(): int
    {
        $v = Db::run('SELECT valeur FROM admin_reglages WHERE cle = ?', ['plafond_heure'])->fetchColumn();
        return max(1, $v !== false && ctype_digit((string) $v) ? (int) $v : (int) config('admin.plafond_heure', 50));
    }

    /** Envois réussis de l'heure en cours. */
    public static function envoyesHeure(): int
    {
        return (int) Db::run('SELECT envoyes FROM outbox_compteurs WHERE heure = ?', [date('Y-m-d H')])->fetchColumn();
    }

    public static function resteHeure(): int
    {
        return max(0, self::plafond() - self::envoyesHeure());
    }

    /**
     * Envois réussis et abandonnés : aujourd'hui, 7 derniers jours, heure en cours.
     * @return array{aujourdhui: int, semaine: int, abandonnes_semaine: int, heure: int}
     */
    public static function compteurs(): array
    {
        $jour = Db::run('SELECT COALESCE(SUM(envoyes), 0) FROM outbox_compteurs WHERE heure >= ?', [date('Y-m-d') . ' 00'])->fetchColumn();
        $semaine = Db::run('SELECT COALESCE(SUM(envoyes), 0) AS e, COALESCE(SUM(abandonnes), 0) AS a FROM outbox_compteurs WHERE heure >= ?',
            [date('Y-m-d', time() - 6 * 86400) . ' 00'])->fetch();
        return ['aujourdhui' => (int) $jour, 'semaine' => (int) ($semaine['e'] ?? 0), 'abandonnes_semaine' => (int) ($semaine['a'] ?? 0), 'heure' => self::envoyesHeure()];
    }

    /** Un envoi de plus (« envoyes » ou « abandonnes ») dans l'heure en cours. */
    public static function compter(string $colonne): void
    {
        if (!in_array($colonne, ['envoyes', 'abandonnes'], true)) {
            throw new \InvalidArgumentException('compteur inconnu');
        }
        $heure = date('Y-m-d H');
        if (Db::run("UPDATE outbox_compteurs SET $colonne = $colonne + 1 WHERE heure = ?", [$heure])->rowCount() === 1) {
            return;
        }
        try {
            Db::run("INSERT INTO outbox_compteurs (heure, $colonne) VALUES (?, 1)", [$heure]);
        } catch (\PDOException) {
            // Ligne créée entre-temps par un autre envoi : on l'incrémente.
            Db::run("UPDATE outbox_compteurs SET $colonne = $colonne + 1 WHERE heure = ?", [$heure]);
        }
    }
}
