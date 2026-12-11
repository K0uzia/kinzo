<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Session;

/**
 * Zone d'administration : l'état « code vérifié » porté par la session (rule lecons-securite), avec deux dates : entrée
 * (saisie du code) et dernière action dans l'administration. Fermée après config admin.inactivite sans action (15 min)
 * et au plus tard config admin.duree_absolue après l'entrée (1 h) : le code est alors redemandé. Liée à la connexion du
 * membre (date d'ouverture et empreinte du mot de passe gardées en session par MembreAuth) : se déconnecter, se
 * reconnecter ou changer de mot de passe ferme la zone. Repris de composants/minuteur-session (état pur, requêtes
 * passives qui ne prolongent rien), sans table.
 */
final class Zone
{
    /** Heure courante, remplaçable dans les tests. @var (callable(): int)|null */
    public static $horloge = null;

    public static function maintenant(): int
    {
        return self::$horloge !== null ? (int) (self::$horloge)() : time();
    }

    /** Après un code accepté : nouvel identifiant de session, horloges qui partent. */
    public static function ouvrir(int $membre): void
    {
        Session::start();
        Session::regenerate();
        $t = self::maintenant();
        $_SESSION['admin_zone'] = ['membre' => $membre, 'lien' => self::lien(), 'entree' => $t, 'vu' => $t];
    }

    public static function fermer(): void
    {
        Session::resume();
        unset($_SESSION['admin_zone']);
    }

    /**
     * État de la zone pour ce membre, sans effet.
     * @return array{statut: 'absente'|'valide'|'inactivite'|'absolue', avant_inactivite: int, avant_absolue: int, restant: int}
     */
    public static function etat(int $membre): array
    {
        Session::resume();
        $z = $_SESSION['admin_zone'] ?? null;
        if (!is_array($z) || ($z['membre'] ?? null) !== $membre || !hash_equals((string) ($z['lien'] ?? ''), self::lien())) {
            return ['statut' => 'absente', 'avant_inactivite' => 0, 'avant_absolue' => 0, 'restant' => 0];
        }
        $t = self::maintenant();
        $avantInactivite = (int) $z['vu'] + (int) config('admin.inactivite', 900) - $t;
        $avantAbsolue = (int) $z['entree'] + (int) config('admin.duree_absolue', 3600) - $t;
        $statut = $avantAbsolue <= 0 ? 'absolue' : ($avantInactivite <= 0 ? 'inactivite' : 'valide');
        return ['statut' => $statut, 'avant_inactivite' => max(0, $avantInactivite), 'avant_absolue' => max(0, $avantAbsolue),
            'restant' => max(0, min($avantInactivite, $avantAbsolue))];
    }

    public static function valide(int $membre): bool
    {
        return self::etat($membre)['statut'] === 'valide';
    }

    /** Une action dans l'administration : la dernière activité avance (jamais pour une page demandée d'avance). */
    public static function toucher(int $membre): void
    {
        if (Session::anticipee() || !self::valide($membre)) {
            return;
        }
        $_SESSION['admin_zone']['vu'] = self::maintenant();
    }

    /** Raison de la dernière fermeture, pour la page du code (« après 15 minutes sans action »), lue une fois. */
    public static function raisonFermeture(int $membre): ?string
    {
        $statut = self::etat($membre)['statut'];
        if (in_array($statut, ['inactivite', 'absolue'], true)) {
            self::fermer();
            return $statut;
        }
        return null;
    }

    /** Lien avec la connexion du membre : date d'ouverture de sa session et empreinte de son mot de passe. */
    private static function lien(): string
    {
        $m = $_SESSION['membre'] ?? null;
        return is_array($m) ? hash('sha256', (string) ($m['id'] ?? '') . '|' . (string) ($m['depuis'] ?? '') . '|' . (string) ($m['empreinte'] ?? '')) : '';
    }
}
