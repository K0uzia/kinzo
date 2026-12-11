<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

/**
 * Ce que l'administration affiche d'une donnée personnelle ou d'un secret (RGPD art. 5, 1, c et 25) : adresse e-mail
 * masquée (« a•••@g•••.com »), IP masquée (« 203.0.x.x »), et tout texte venu d'ailleurs (cause d'un refus SMTP, compte
 * rendu d'une tâche, ligne du journal PHP) passé au crible : adresses, IP et jetons masqués avant affichage.
 */
final class Masque
{
    private const POINTS = "\u{2022}\u{2022}\u{2022}";

    /** « alex@gmail.com » donne « a•••@g•••.com » ; une valeur qui n'est pas une adresse donne « ••• ». */
    public static function email(string $email): string
    {
        $email = trim($email);
        $at = strrpos($email, '@');
        if ($at === false || $at === 0 || $at === strlen($email) - 1) {
            return self::POINTS;
        }
        $local = substr($email, 0, $at);
        $domaine = substr($email, $at + 1);
        $point = strrpos($domaine, '.');
        $nom = $point === false ? $domaine : substr($domaine, 0, $point);
        $tld = $point === false ? '' : substr($domaine, $point);
        return mb_substr($local, 0, 1) . self::POINTS . '@' . mb_substr($nom, 0, 1) . self::POINTS . $tld;
    }

    /** IPv4 : deux premiers octets (« 203.0.x.x ») ; IPv6 : deux premiers groupes ; autre valeur : « ••• ». */
    public static function ip(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $o = explode('.', $ip);
            return $o[0] . '.' . $o[1] . '.x.x';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $g = explode(':', (string) inet_ntop((string) inet_pton($ip)));
            return ($g[0] !== '' ? $g[0] : '0') . ':' . ($g[1] ?? '0') . ':x::';
        }
        return self::POINTS;
    }

    /**
     * Texte libre sans donnée personnelle ni secret : adresses e-mail et IP masquées, jetons (suite hexadécimale ou
     * base64 de 16 caractères ou plus, valeur d'un paramètre jeton, token, key ou code) remplacés, coupé à $max caractères.
     */
    public static function texte(string $texte, int $max = 250): string
    {
        $t = (string) preg_replace_callback('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', static fn (array $m): string => self::email($m[0]), $texte);
        $t = (string) preg_replace('/\b((?:jeton|token|key|cle|code|secret|password|mdp)=)[^&\s"\']+/i', '$1' . self::POINTS, $t);
        $t = (string) preg_replace('/\b[A-Fa-f0-9]{16,}\b/', '[jeton masqué]', $t);
        $t = (string) preg_replace('/(?<![A-Za-z0-9\/])[A-Za-z0-9_-]{24,}(?![A-Za-z0-9\/])/', '[jeton masqué]', $t);
        $t = (string) preg_replace_callback('/\b(\d{1,3})\.(\d{1,3})\.\d{1,3}\.\d{1,3}\b/', static fn (array $m): string => $m[1] . '.' . $m[2] . '.x.x', $t);
        $t = (string) preg_replace_callback('/\b[0-9a-f]{1,4}(?::[0-9a-f]{0,4}){2,7}\b/i', static fn (array $m): string => filter_var($m[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? self::ip($m[0]) : $m[0], $t);
        return preg_match('/^.{0,' . max(1, $max) . '}/su', $t, $c) === 1 ? $c[0] : '';
    }
}
