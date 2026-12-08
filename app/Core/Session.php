<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Core;

/**
 * Session PHP posée seulement quand elle sert (compte, panier, formulaire avec erreur) : cookie strictement nécessaire, sans bannière.
 * Cookie HttpOnly, Secure en HTTPS, SameSite (config session.samesite, Lax par défaut), mode strict (identifiant inconnu refusé).
 */
final class Session
{
    public static function name(): string
    {
        return (string) config('session.name', 'app_session');
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $sameSite = ucfirst(strtolower((string) config('session.samesite', 'Lax')));
        session_name(self::name());
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => Request::isHttps(),
            'httponly' => true,
            'samesite' => in_array($sameSite, ['Lax', 'Strict'], true) ? $sameSite : 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) (int) config('session.lifetime', 7200));
        session_start();
    }

    /** Reprend une session existante sans en créer : une page publique ne pose aucun cookie. */
    public static function resume(): void
    {
        if (isset($_COOKIE[self::name()])) {
            self::start();
        }
    }

    /** Nouvel identifiant (connexion, changement de droits) : l'ancien ne vaut plus rien (fixation de session). */
    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /** Fin de session complète : données effacées et cookie retiré. */
    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(self::name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => $p['samesite'] ?: 'Lax']);
        session_destroy();
    }

    /**
     * Message de la page suivante : une phrase dans la page, sous son titre (ou en tête de la section $section,
     * l'ancre de la redirection), jamais une bulle flottante (partials/messages). Lu une seule fois.
     * @param 'success'|'succes'|'error'|'erreur'|'info' $type
     */
    public static function flash(string $message, string $type = 'success', ?string $section = null): void
    {
        self::start();
        $_SESSION['flash'][] = ['message' => $message, 'type' => $type] + ($section !== null ? ['section' => $section] : []);
    }

    /** @return list<array{message: string, type: string, section?: string}> */
    public static function takeFlashes(): array
    {
        if (self::anticipee() || self::relayee()) {
            return [];
        }
        $flashes = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $flashes;
    }

    /**
     * Page demandée d'avance par le navigateur (règles de préchargement : en-tête Sec-Purpose « prefetch », avec
     * « prerender » pour un rendu d'avance) : elle ne consomme ni message ni saisie gardée, qui restent pour la page
     * vraiment ouverte. Le navigateur peut jeter une page préchargée sans jamais l'afficher.
     */
    public static function anticipee(): bool
    {
        return str_contains(strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? '')), 'prefetch');
    }

    /**
     * Page lue par un script d'une autre page (fetch : Sec-Fetch-Mode autre que navigate, Sec-Fetch-Dest empty, page
     * d'origine dans Referer) : après un envoi sans rechargement arrivé ailleurs (liste créée ou supprimée depuis la
     * fenêtre des formulaires, connexion), le script ouvre ensuite cette page pour de bon (avis-fenetre.js, zones.js,
     * fenetre-compte.js). Elle ne consomme pas les messages, lus à cette ouverture. Même page : le script reprend ses
     * zones, messages compris, et les consomme. Sans ces en-têtes : comportement ordinaire.
     */
    public static function relayee(): bool
    {
        $mode = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? ''));
        if ($mode === '' || $mode === 'navigate' || strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '')) !== 'empty') {
            return false;
        }
        $origine = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
        return is_string($origine) && $origine !== '' && $origine !== parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    }

    /**
     * Saisie d'un formulaire gardée pour la page suivante (erreur, formulaire expiré) : rien n'est perdu.
     * Avec $values : enregistre. Sans : lit une seule fois puis efface.
     * @param array<string, mixed>|null $values
     * @return array<string, mixed>
     */
    public static function old(string $form, ?array $values = null): array
    {
        if ($values !== null) {
            self::start();
            $_SESSION['old'][$form] = $values;
            return $values;
        }
        $values = $_SESSION['old'][$form] ?? [];
        if (self::anticipee()) {
            return is_array($values) ? $values : [];
        }
        unset($_SESSION['old'][$form]);
        return is_array($values) ? $values : [];
    }
}
