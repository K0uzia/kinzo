<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Membre;

use App\Core\Db;

/**
 * Comptes sans connexion (décision du 2026-12-03, promise sur /confidentialite/), par la tâche planifiée :
 * - compte confirmé sans connexion depuis membres.inactifs_mois moins membres.inactifs_preavis_jours : un e-mail
 *   d'avertissement, une seule fois (membres.inactif_averti_le) ;
 * - sans connexion depuis membres.inactifs_mois ET averti depuis le préavis au moins : supprimé par le même chemin que la
 *   suppression demandée par le membre (MembreAuth::effacer : nettoyage des modules, cascade), puis prévenu par e-mail.
 * Référence : derniere_connexion, ou cree_le pour un compte jamais connecté. Une connexion annule tout : la colonne
 * repasse à NULL (reprise), et un avertissement plus ancien que la dernière connexion ne compte jamais.
 * Un compte administrateur est traité comme les autres ; le journal d'erreurs le note (identifiant seul).
 * Horloge injectable ($maintenant, horodatage) pour les tests.
 */
final class Inactifs
{
    public const MIGRATION = '520_inactifs.sql';

    /** Comptes avertis ou supprimés au plus par passage : le reste attend le passage suivant. */
    private const LOT = 50;

    /** Date de référence d'un compte : dernière connexion, sinon création. */
    private const REFERENCE = 'COALESCE(derniere_connexion, cree_le)';

    private const FORMAT = 'Y-m-d H:i:s';

    private static ?bool $actif = null;

    /** Vrai une fois la migration 520 appliquée (colonne inactif_averti_le). */
    public static function actif(): bool
    {
        if (self::$actif === null) {
            try {
                self::$actif = Db::run('SELECT 1 FROM schema_migrations WHERE name = ?', [self::MIGRATION])->fetchColumn() !== false;
            } catch (\PDOException) {
                self::$actif = false;
            }
        }
        return self::$actif;
    }

    /** Connexion du membre (MembreAuth::ouvrirSession) : l'avertissement en cours est annulé. */
    public static function reprise(int $id): void
    {
        if (self::actif()) {
            Db::run('UPDATE membres SET inactif_averti_le = NULL WHERE id = ? AND inactif_averti_le IS NOT NULL', [$id]);
        }
    }

    /** Tâche planifiée : suppressions d'abord, avertissements ensuite. @return string compte rendu court */
    public static function tache(?int $maintenant = null): string
    {
        if (!self::actif()) {
            return 'migration 520 à appliquer';
        }
        // Sans adresse publique, l'e-mail ne partirait pas : ni avertissement, ni donc suppression.
        if (MembreMails::urlPublique() === null) {
            throw new \RuntimeException('APP_URL vide : aucun compte averti ni supprimé.');
        }
        $s = self::seuils($maintenant ?? time());
        $r = self::supprimer($s);
        $avertis = self::avertir($s);
        return $avertis . ' averti(s), ' . $r['supprimes'] . ' supprimé(s)'
            . ($r['admins'] > 0 ? ' dont ' . $r['admins'] . ' administrateur(s)' : '')
            . ($r['bloques'] > 0 ? ', ' . $r['bloques'] . ' gardé(s) (suppression bloquée par un module)' : '');
    }

    /** @param array<string, mixed> $s @return int comptes avertis */
    private static function avertir(array $s): int
    {
        $condition = 'confirme_le IS NOT NULL AND ' . self::REFERENCE . ' <= ? AND (inactif_averti_le IS NULL OR inactif_averti_le < ' . self::REFERENCE . ')';
        $comptes = Db::run("SELECT * FROM membres WHERE $condition ORDER BY id LIMIT " . self::LOT, [$s['avertir']])->fetchAll();
        $avertis = 0;
        foreach ($comptes as $m) {
            $id = (int) $m['id'];
            $reference = (string) ($m['derniere_connexion'] ?? $m['cree_le']);
            // Marque et e-mail ensemble (la file d'envoi est en base) : jamais un compte noté averti sans e-mail en file.
            // Écriture conditionnelle : une connexion entre la lecture et ici, rien n'est envoyé.
            $fait = Db::transaction(static function () use ($m, $id, $condition, $s, $reference): bool {
                if (Db::run("UPDATE membres SET inactif_averti_le = ? WHERE id = ? AND $condition", [$s['maintenant'], $id, $s['avertir']])->rowCount() !== 1) {
                    return false;
                }
                MembreMails::inactif((string) $m['email'], (string) $m['pseudo'], self::dateSuppression($reference, $s));
                return true;
            });
            if (!$fait) {
                continue;
            }
            $avertis++;
            if ((int) ($m['admin'] ?? 0) === 1) {
                error_log("Comptes sans connexion : compte administrateur n° $id averti, suppression prévue le " . self::dateSuppression($reference, $s) . '.');
            }
        }
        return $avertis;
    }

    /** @param array<string, mixed> $s @return array{supprimes: int, admins: int, bloques: int} */
    private static function supprimer(array $s): array
    {
        $condition = 'confirme_le IS NOT NULL AND ' . self::REFERENCE . ' <= ? AND inactif_averti_le IS NOT NULL'
            . ' AND inactif_averti_le >= ' . self::REFERENCE . ' AND inactif_averti_le <= ?';
        $params = [$s['supprimer'], $s['averti_avant']];
        $comptes = Db::run("SELECT * FROM membres WHERE $condition ORDER BY id LIMIT " . self::LOT, $params)->fetchAll();
        $r = ['supprimes' => 0, 'admins' => 0, 'bloques' => 0];
        foreach ($comptes as $m) {
            $id = (int) $m['id'];
            if (MembreAuth::blocage($id) !== null) {
                $r['bloques']++;
                continue;
            }
            // Condition relue en premier dans la transaction de l'effacement (écriture, donc base à jour) : une connexion
            // entre la lecture et ici garde le compte.
            $encore = static fn (): bool => Db::run("UPDATE membres SET maj_le = ? WHERE id = ? AND $condition", [$s['maintenant'], $id, ...$params])->rowCount() === 1;
            if (!MembreAuth::effacer($id, $encore)) {
                continue;
            }
            MembreMails::suppressionInactif((string) $m['email']);
            $r['supprimes']++;
            if ((int) ($m['admin'] ?? 0) === 1) {
                $r['admins']++;
                error_log("Comptes sans connexion : compte administrateur n° $id supprimé après " . $s['mois'] . ' mois sans connexion (averti le ' . $m['inactif_averti_le'] . ').');
            }
        }
        return $r;
    }

    /**
     * Bornes du passage, à l'heure du site (comme now()) : supprimer (référence au plus tard), avertir (référence au plus
     * tard pour l'avertissement), averti_avant (avertissement au plus tard pour supprimer).
     * @return array{ici: \DateTimeImmutable, mois: int, preavis: int, maintenant: string, supprimer: string, avertir: string, averti_avant: string}
     */
    private static function seuils(int $t): array
    {
        $mois = max(1, (int) config('membres.inactifs_mois', 36));
        $preavis = max(1, (int) config('membres.inactifs_preavis_jours', 30));
        $ici = (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $limite = $ici->modify("-$mois months");
        return [
            'ici' => $ici,
            'mois' => $mois,
            'preavis' => $preavis,
            'maintenant' => $ici->format(self::FORMAT),
            'supprimer' => $limite->format(self::FORMAT),
            'avertir' => $limite->modify("+$preavis days")->format(self::FORMAT),
            'averti_avant' => $ici->modify("-$preavis days")->format(self::FORMAT),
        ];
    }

    /** Jour annoncé (AAAA-MM-JJ) : fin de l'inactivité permise, et jamais avant la fin du préavis. @param array<string, mixed> $s */
    private static function dateSuppression(string $reference, array $s): string
    {
        $fuseau = new \DateTimeZone(date_default_timezone_get());
        $fin = (new \DateTimeImmutable($reference, $fuseau))->modify('+' . $s['mois'] . ' months');
        $preavis = $s['ici']->modify('+' . $s['preavis'] . ' days');
        return max($fin, $preavis)->format('Y-m-d');
    }
}
