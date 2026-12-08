<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Session;
use App\Membre\MembreAuth;

/**
 * Page de modération /admin/signalements/ (maquette docs/maquettes/admin-signalements.md) et ses décisions.
 * Administrateur seul (membres.admin = 1) : tout autre visiteur, connecté ou non, reçoit la 404 d'une adresse inconnue
 * (rien ne dit que la page existe). Envoi : jeton CSRF et origine d'abord (403 générique), puis rôle (404).
 */
final class ModerationController
{
    public const ADRESSE = '/admin/signalements/';

    /** GET /admin/signalements/ */
    public static function page(): void
    {
        $admin = self::admin();
        Acces::page('communaute/admin', 'Signalements', [
            'ouverts' => Moderation::ouverts($admin),
            'masques' => Moderation::masques($admin),
            'journal' => Moderation::journal(),
            'saisies' => self::saisies(),
            'admin' => $admin,
        ], ['/assets/css/listes.css', '/assets/css/espace-membre.css'], [], ['/assets/css/moderation.css']);
    }

    /** POST /admin/signalements/decider/ : sorte, id, decision (masquer, garder, retablir), raison */
    public static function decider(): void
    {
        Acces::prive();
        Csrf::check();
        $admin = self::admin();
        $o = Objets::poste($_POST, Objets::SIGNALABLES);
        if ($o === null) {
            throw new HttpException(400, Acces::DEMANDE_INVALIDE);
        }
        $r = Moderation::decider($admin, $o[0], $o[1], $_POST['decision'] ?? null, $_POST['raison'] ?? null);
        if ($r['etat'] === 'erreur') {
            Session::start();
            $_SESSION['moderation_saisie'][$o[0] . '-' . $o[1]] = [
                'decision' => is_string($_POST['decision'] ?? null) ? $_POST['decision'] : '',
                'raison' => is_string($_POST['raison'] ?? null) ? mb_substr($_POST['raison'], 0, 2 * Moderation::RAISON_MAX) : '',
                'erreur' => $r['message'],
            ];
            throw HttpException::redirect(self::ADRESSE . '#objet-' . $o[0] . '-' . $o[1]);
        }
        Session::flash($r['message'], $r['etat'] === 'ok' ? 'succes' : 'info');
        throw HttpException::redirect(self::ADRESSE);
    }

    /** Identifiant de l'administrateur connecté ; tout autre cas : 404 d'une adresse inconnue. */
    private static function admin(): int
    {
        Acces::prive();
        $m = MembreAuth::current();
        if ($m === null || !Moderation::estAdmin((int) $m['id'])) {
            throw new HttpException(404);
        }
        return (int) $m['id'];
    }

    /** @return array<string, array<string, string>> saisies gardées après une erreur, lues une fois */
    private static function saisies(): array
    {
        Session::resume();
        $s = $_SESSION['moderation_saisie'] ?? [];
        if (!Session::anticipee()) {
            unset($_SESSION['moderation_saisie']);
        }
        return is_array($s) ? $s : [];
    }
}
