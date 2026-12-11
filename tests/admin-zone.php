<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Aide des tests (pas un test : chargée par require) : pour un compte administrateur déjà connecté, second facteur enrôlé
 * par le vrai chemin (mot de passe du compte, premier code TOTP calculé depuis le secret) s'il ne l'est pas encore, puis
 * zone d'administration ouverte dans cette session. Renvoie vrai si la zone est ouverte.
 */
function ouvrir_zone_admin(int $id, string $motDePasse): bool
{
    if (!App\Admin\DeuxFacteurs::active($id)) {
        App\Core\FormGuard::clear('admin-mot-de-passe');
        if (App\Admin\DeuxFacteurs::commencer($id, $motDePasse) !== null) {
            return false;
        }
        $secret = App\Admin\DeuxFacteurs::secretEnCours($id);
        if ($secret === null) {
            return false;
        }
        $code = App\Admin\Totp::hotp(App\Admin\Totp::base32Decode($secret), intdiv(time(), App\Admin\Totp::PERIOD));
        if (!App\Admin\DeuxFacteurs::confirmer($id, $code)['ok']) {
            return false;
        }
    }
    App\Admin\Zone::ouvrir($id);
    return App\Admin\Zone::valide($id);
}
