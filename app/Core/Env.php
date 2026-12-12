<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Core;

/**
 * Lecture du fichier .env (jamais versionné) dans $_ENV.
 * Une variable déjà définie dans l'environnement du processus (hébergeur, tâche planifiée, tests) prime toujours sur le .env.
 */
final class Env
{
    /** Variables reprises de l'environnement du processus même absentes du .env. Ajouter ici celles du projet. */
    private const KEYS = [
        'APP_ENV', 'APP_URL', 'APP_KEY', 'DB_DSN', 'DB_USER', 'DB_PASSWORD',
        // Envoi : noms de l'ERP Kouzia (SMTP_SECURE, SMTP_PASS, SMTP_FROM), anciens noms gardés en repli (App\Core\Mailer).
        'SMTP_HOST', 'SMTP_PORT', 'SMTP_SECURE', 'SMTP_USER', 'SMTP_PASS', 'SMTP_PASSWORD', 'SMTP_FROM', 'MAIL_FROM', 'MAIL_FROM_NAME', 'MAIL_CATCHER',
        'TMDB_API_READ', 'TMDB_API_KEY', 'BACKUP_KEY', 'BACKUP_REMOTE', 'BACKUP_DIR', 'IMAGES_DIR', 'VAPID_PUBLIC_KEY', 'VAPID_PRIVATE_KEY',
        // Mandataires de confiance (App\Core\Request) : « cloudflare » et, ou, des IP ou plages CIDR.
        'TRUSTED_PROXIES',
        'ADMIN_CODE',
    ];

    public static function load(string $file): void
    {
        foreach (self::KEYS as $key) {
            $real = getenv($key);
            if ($real !== false && !isset($_ENV[$key])) {
                $_ENV[$key] = $real;
            }
        }
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key) !== 1) {
                continue;
            }
            // Valeur entre guillemets : guillemets retirés, contenu gardé tel quel (un « # » y reste littéral).
            if (preg_match('/^(["\'])(.*)\1$/', $value, $m) === 1) {
                $value = $m[2];
            }
            $real = getenv($key);
            $_ENV[$key] ??= $real !== false ? $real : $value;
        }
    }
}
