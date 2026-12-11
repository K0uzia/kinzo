<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;

/**
 * SPF, DKIM et DMARC du domaine de l'expéditeur (kouzia.com pour kinzo@kouzia.com), lus dans le DNS par le serveur, en
 * lecture seule, sans dépendance (dns_get_record de PHP). Lancé par un bouton de la page Système, jamais à l'affichage ;
 * résultat gardé config admin.dns_cache_heures (admin_reglages). Résultat : « présent », « absent » ou « à vérifier »
 * (réponse illisible, plusieurs SPF, DKIM introuvable sous les sélecteurs connus).
 */
final class Dns
{
    /** Lecteur des enregistrements TXT, remplaçable dans les tests. @var (callable(string): ?list<string>)|null */
    public static $resolveur = null;

    /** @return array{domaine: string, date: ?string, spf: string, dkim: string, dmarc: string, selecteur: ?string}|null dernier résultat gardé */
    public static function dernier(): ?array
    {
        $v = Db::run('SELECT valeur FROM admin_reglages WHERE cle = ?', ['dns'])->fetchColumn();
        $d = $v !== false ? json_decode((string) $v, true) : null;
        return is_array($d) && isset($d['spf'], $d['dkim'], $d['dmarc']) ? $d : null;
    }

    /** @return array{domaine: string, date: ?string, spf: string, dkim: string, dmarc: string, selecteur: ?string} */
    public static function verifier(string $domaine): array
    {
        $domaine = strtolower(trim($domaine));
        if (preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domaine) !== 1) {
            throw new \InvalidArgumentException('domaine invalide');
        }
        $spf = self::txt($domaine);
        $nbSpf = $spf === null ? -1 : count(array_filter($spf, static fn (string $t): bool => str_starts_with(strtolower($t), 'v=spf1')));
        $dmarc = self::txt('_dmarc.' . $domaine);
        $okDmarc = $dmarc === null ? null : count(array_filter($dmarc, static fn (string $t): bool => str_starts_with(strtolower($t), 'v=dmarc1'))) > 0;
        $dkim = 'absent';
        $selecteur = null;
        foreach ((array) config('admin.dkim_selecteurs', []) as $s) {
            $s = (string) $s;
            if (preg_match('/^[a-z0-9-]{1,63}$/', $s) !== 1) {
                continue;
            }
            $t = self::txt($s . '._domainkey.' . $domaine);
            if ($t !== null && count(array_filter($t, static fn (string $x): bool => str_contains(strtolower($x), 'p='))) > 0) {
                $dkim = 'present';
                $selecteur = $s;
                break;
            }
        }
        $r = [
            'domaine' => $domaine,
            'date' => now(),
            'spf' => match (true) { $nbSpf === 1 => 'present', $nbSpf === 0 => 'absent', default => 'a-verifier' },
            // Sélecteur DKIM inconnu : rien ne prouve qu'il manque.
            'dkim' => $dkim === 'present' ? 'present' : 'a-verifier',
            'dmarc' => $okDmarc === null ? 'a-verifier' : ($okDmarc ? 'present' : 'absent'),
            'selecteur' => $selecteur,
        ];
        $json = (string) json_encode($r, JSON_UNESCAPED_UNICODE);
        if (Db::run('UPDATE admin_reglages SET valeur = ?, maj_le = ? WHERE cle = ?', [$json, now(), 'dns'])->rowCount() === 0) {
            Db::run('INSERT INTO admin_reglages (cle, valeur, maj_le) VALUES (?, ?, ?)', ['dns', $json, now()]);
        }
        return $r;
    }

    /** @return ?list<string> textes TXT du nom, liste vide si aucun, null si la réponse est illisible */
    private static function txt(string $nom): ?array
    {
        if (self::$resolveur !== null) {
            return (self::$resolveur)($nom);
        }
        set_error_handler(static fn (): bool => true);
        try {
            $r = dns_get_record($nom, DNS_TXT);
        } finally {
            restore_error_handler();
        }
        if ($r === false) {
            return null;
        }
        return array_values(array_map(static fn (array $l): string => (string) ($l['txt'] ?? implode('', (array) ($l['entries'] ?? []))), $r));
    }
}
