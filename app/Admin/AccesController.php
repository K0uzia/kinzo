<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Csrf;
use App\Core\Db;
use App\Core\HttpException;
use App\Core\QrCode;
use App\Core\Session;

/**
 * Entrée dans l'administration : code d'accès (/admin/code/), sécurité (/admin/securite/ : enrôlement du second facteur,
 * codes de secours, dernières entrées), sortie, et adresses de l'avertissement avant la fermeture de la zone
 * (/admin/session/etat/, passive, et /admin/session/prolonger/), reprises de composants/minuteur-session.
 */
final class AccesController
{
    /** GET /admin/code/ : saisie du code ; zone déjà valable : retour à la page demandée. */
    public static function code(): void
    {
        $m = Garde::administrateur();
        $id = (int) $m['id'];
        if (Garde::codeCoupe()) {
            throw HttpException::redirect(Garde::retour($_GET['retour'] ?? null) ?? Garde::BASE);
        }
        if (!DeuxFacteurs::active($id)) {
            throw HttpException::redirect(Garde::SECURITE);
        }
        $retour = Garde::retour($_GET['retour'] ?? null) ?? Garde::BASE;
        $etat = Zone::etat($id);
        // Échéance constatée par le navigateur (minuteur) : la zone se ferme si elle n'a plus que quelques secondes.
        if (isset($_GET['expiree']) && $etat['statut'] === 'valide' && $etat['restant'] <= 15) {
            Zone::fermer();
            $etat = Zone::etat($id);
        }
        if ($etat['statut'] === 'valide') {
            throw HttpException::redirect($retour);
        }
        $raison = Zone::raisonFermeture($id) ?? (isset($_GET['expiree']) ? 'inactivite' : null);
        Vue::page('code', 'Code d\'accès', $m, [
            'retour' => $retour,
            'secours' => isset($_GET['secours']),
            'erreur' => Vue::reprendre('code'),
            'raison' => $raison,
        ]);
    }

    /** POST /admin/code/ : code de l'application ou code de secours. */
    public static function verifier(): void
    {
        Admin::privateHeaders();
        Csrf::check();
        $m = Garde::administrateur();
        $id = (int) $m['id'];
        if (!DeuxFacteurs::active($id)) {
            throw HttpException::redirect(Garde::SECURITE);
        }
        $retour = Garde::retour($_POST['retour'] ?? null) ?? Garde::BASE;
        $secours = ($_POST['mode'] ?? '') === 'secours';
        $code = is_string($_POST['code'] ?? null) ? mb_substr($_POST['code'], 0, 40) : '';
        $r = DeuxFacteurs::verifier($id, $code);
        if ($r === 'ok' || $r === 'secours') {
            Zone::ouvrir($id);
            Journal::ecrire($id, 'acces.entree');
            Alertes::oublier();
            if ($r === 'secours') {
                $reste = DeuxFacteurs::codesRestants($id);
                Session::flash('Code de secours utilisé : il ne servira plus. Il t\'en reste ' . $reste . '.' . ($reste <= 3 ? ' Crée de nouveaux codes dans Sécurité.' : ''), 'info');
            }
            throw HttpException::redirect($retour);
        }
        Vue::garder('code', $r === 'trop' ? DeuxFacteurs::TROP_ESSAIS : ($secours ? 'Ce code de secours ne marche pas (déjà utilisé, ou mal recopié).' : DeuxFacteurs::CODE_REFUSE));
        throw HttpException::redirect(Garde::CODE . '?' . http_build_query(['retour' => $retour] + ($secours ? ['secours' => '1'] : [])));
    }

    /** POST /admin/sortir/ : la zone se ferme, le compte reste connecté. */
    public static function sortir(): void
    {
        Admin::privateHeaders();
        Csrf::check();
        $m = Garde::administrateur();
        if (Zone::valide((int) $m['id'])) {
            Journal::ecrire((int) $m['id'], 'acces.sortie');
        }
        Zone::fermer();
        Vue::retour('/', 'Tu es sorti de l\'administration. Le code sera demandé à la prochaine entrée.', 'info');
    }

    /** GET /admin/session/etat/ : état de la zone, sans la prolonger (requête passive du minuteur). */
    public static function etat(): void
    {
        $m = Garde::administrateur();
        $e = Zone::etat((int) $m['id']);
        json_response($e['statut'] === 'valide'
            ? ['ok' => true, 'connecte' => true, 'restant' => $e['avant_inactivite'], 'avant_absolue' => $e['avant_absolue'], 'avertir' => (int) config('admin.avertir', 120)]
            : ['ok' => true, 'connecte' => false, 'connexion' => Garde::CODE]);
    }

    /** POST /admin/session/prolonger/ : « Rester dans l'administration ». Zone déjà fermée : 401 en JSON, sinon page du code. */
    public static function prolonger(): void
    {
        Admin::privateHeaders();
        $m = Garde::administrateur();
        $id = (int) $m['id'];
        $retour = Garde::retour($_POST['retour'] ?? null) ?? Garde::BASE;
        if (!Zone::valide($id)) {
            Csrf::checkOrigin();
            if (wants_json()) {
                json_response(['ok' => false, 'expiree' => true, 'connexion' => Garde::CODE . '?retour=' . rawurlencode($retour)], 401);
            }
            throw HttpException::redirect(Garde::CODE . '?retour=' . rawurlencode($retour));
        }
        Csrf::check();
        Zone::toucher($id);
        $e = Zone::etat($id);
        if (wants_json()) {
            json_response(['ok' => true, 'connecte' => true, 'restant' => $e['avant_inactivite'], 'avant_absolue' => $e['avant_absolue']]);
        }
        throw HttpException::redirect($retour);
    }

    // ---------------------------------------------------------------- sécurité

    /** GET /admin/securite/ : ouverte avant l'enrôlement (seule page de l'administration alors), sinon code exigé. */
    public static function securite(): void
    {
        $m = Garde::page(true);
        $id = (int) $m['id'];
        $etat = DeuxFacteurs::etat($id);
        $secret = $etat['active'] ? null : DeuxFacteurs::secretEnCours($id);
        $qr = null;
        if ($secret !== null) {
            $uri = Totp::uri($secret, (string) $m['pseudo'], (string) config('admin.emetteur', 'Kinzo'));
            $qr = (new QrCode($uri, 'M'))->svg('QR code à scanner avec ton application d\'authentification', null, 'qr-enrolement');
        }
        Session::resume();
        $codes = $_SESSION['admin_codes_montres'] ?? null;
        if (!Session::anticipee()) {
            unset($_SESSION['admin_codes_montres']);
        }
        Vue::page('securite', 'Sécurité', $m, [
            'etat' => $etat,
            'secret' => $secret,
            'qr' => $qr,
            'codes' => is_array($codes) ? array_values(array_filter($codes, 'is_string')) : null,
            'entrees' => Db::run('SELECT cree_le, action, resultat, ip FROM admin_journal WHERE admin_id = ? AND action IN (?, ?, ?, ?) ORDER BY cree_le DESC, id DESC LIMIT 5',
                [$id, 'acces.entree', 'acces.code-refuse', 'acces.trop-essais', 'acces.secours'])->fetchAll(),
            'semaine' => [
                'entrees' => (int) Db::run('SELECT COUNT(*) FROM admin_journal WHERE admin_id = ? AND action = ? AND cree_le >= ?', [$id, 'acces.entree', date('Y-m-d H:i:s', time() - 7 * 86400)])->fetchColumn(),
                'refus' => (int) Db::run('SELECT COUNT(*) FROM admin_journal WHERE admin_id = ? AND action IN (?, ?) AND cree_le >= ?', [$id, 'acces.code-refuse', 'acces.trop-essais', date('Y-m-d H:i:s', time() - 7 * 86400)])->fetchColumn(),
            ],
            'isolee' => !$etat['active'] && !Garde::codeCoupe(),
            'erreurMdp' => Vue::reprendre('mdp'),
            'erreurCode' => Vue::reprendre('enrolement'),
        ]);
    }

    /** POST /admin/securite/enroler/ : mot de passe du compte saisi de nouveau, puis QR code. */
    public static function enroler(): void
    {
        $m = Garde::action(true);
        $id = (int) $m['id'];
        if (DeuxFacteurs::active($id)) {
            throw HttpException::redirect(Garde::SECURITE);
        }
        $erreur = DeuxFacteurs::commencer($id, is_string($_POST['password'] ?? null) ? $_POST['password'] : '');
        if ($erreur !== null) {
            Vue::garder('mdp', $erreur);
        }
        throw HttpException::redirect(Garde::SECURITE . '#second-facteur');
    }

    /** POST /admin/securite/confirmer/ : premier code de l'application ; second facteur activé, entrée dans l'administration. */
    public static function confirmer(): void
    {
        $m = Garde::action(true);
        $id = (int) $m['id'];
        $r = DeuxFacteurs::confirmer($id, is_string($_POST['code'] ?? null) ? mb_substr($_POST['code'], 0, 40) : '');
        if (!$r['ok']) {
            Vue::garder('enrolement', $r['erreur'] ?? DeuxFacteurs::CODE_REFUSE);
            throw HttpException::redirect(Garde::SECURITE . '#second-facteur');
        }
        Zone::ouvrir($id);
        Journal::ecrire($id, 'acces.entree');
        Alertes::oublier();
        $_SESSION['admin_codes_montres'] = $r['codes'] ?? [];
        Vue::retour(Garde::SECURITE . '#codes', 'Second facteur activé. Garde tes codes de secours en lieu sûr : ils ne seront plus montrés.');
    }

    /** POST /admin/securite/codes/ : nouveaux codes de secours, les anciens ne marchent plus. */
    public static function codes(): void
    {
        $m = Garde::action();
        $_SESSION['admin_codes_montres'] = DeuxFacteurs::regenererCodes((int) $m['id']);
        Vue::retour(Garde::SECURITE . '#codes', 'Nouveaux codes de secours créés : les anciens ne marchent plus.');
    }
}
