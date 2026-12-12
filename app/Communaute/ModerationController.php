<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Admin\Garde;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\Session;

/**
 * Page de modération /admin/signalements/ (maquette docs/maquettes/admin-signalements.md) et ses décisions.
 * Administrateur seul (membres.admin = 1) : tout autre visiteur, connecté ou non, reçoit la 404 d'une adresse inconnue
 * (rien ne dit que la page existe). Envoi : jeton CSRF et origine d'abord (403 générique), puis rôle (404). Page de
 * l'administration (décision du 2026-12-11) : garde commune App\Admin\Garde, second facteur et code d'accès exigés.
 */
final class ModerationController
{
    public const ADRESSE = '/admin/signalements/';

    /** GET /admin/signalements/?etat=&type=&motif= (coquille de l'administration, templates/admin/signalements.php) */
    public static function page(): void
    {
        Acces::prive();
        $m = Garde::page();
        $admin = (int) $m['id'];
        $ouverts = Moderation::ouverts($admin);
        $masques = Moderation::masques($admin);
        $ids = array_values(array_unique(array_filter(array_map(static fn (array $o): int => (int) ($o['auteur'] ?? 0), [...array_column($ouverts, 'objet'), ...$masques]))));
        $auteurs = [];
        if ($ids !== []) {
            foreach (Db::run('SELECT id, cree_le FROM membres WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids)->fetchAll() as $r) {
                $auteurs[(int) $r['id']] = (string) $r['cree_le'];
            }
        }
        \App\Admin\Vue::page('signalements', 'Signalements', $m, [
            'ouverts' => $ouverts,
            'masques' => $masques,
            'journal' => Moderation::journal(),
            'saisies' => self::saisies(),
            'auteurs' => $auteurs,
            'admin' => $admin,
        ]);
    }

    /** POST /admin/signalements/decider/ : sorte, id, decision (masquer, garder, retablir), raison */
    public static function decider(): void
    {
        $admin = (int) Garde::action()['id'];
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
            throw HttpException::redirect(self::ADRESSE . (($_POST['decision'] ?? '') === 'retablir' ? '?etat=masques' : '') . '#objet-' . $o[0] . '-' . $o[1]);
        }
        \App\Admin\Alertes::oublier();
        Session::flash($r['message'], $r['etat'] === 'ok' ? 'succes' : 'info');
        throw HttpException::redirect(self::ADRESSE);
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
