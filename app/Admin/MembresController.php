<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\HttpException;

/**
 * Pages Membres de l'administration (/admin/membres/ et /admin/membres/:pseudo/, maquette docs/maquettes/admin/README.md,
 * « Membres (utile) »). La recherche part en POST : une adresse e-mail n'entre jamais dans une adresse de page (journaux
 * du serveur, historique, référent) ; seul le pseudo, public, y figure. Logique et journal : App\Admin\Membres.
 */
final class MembresController
{
    public const ADRESSE = '/admin/membres/';

    /** GET /admin/membres/ */
    public static function page(): void
    {
        $m = Garde::page();
        Vue::page('membres', 'Membres', $m, [
            'chiffres' => Membres::chiffres(),
            'recherche' => Vue::reprendre('recherche'),
        ]);
    }

    /** POST /admin/membres/ : pseudo exact ou adresse entière ; trouvé, la fiche ; sinon la même phrase dans tous les cas. */
    public static function chercher(): void
    {
        $m = Garde::action();
        $saisie = is_string($_POST['q'] ?? null) ? (string) $_POST['q'] : '';
        $limite = false;
        $pseudo = Membres::chercher((int) $m['id'], $saisie, $limite);
        if ($pseudo !== null) {
            throw HttpException::redirect(self::fiche($pseudo));
        }
        Vue::garder('recherche', [
            'valeur' => $limite ? '' : mb_substr(trim($saisie), 0, 190),
            'erreur' => $limite ? 'Beaucoup de recherches par adresse : attends ' . (int) config('admin.recherches_minutes', 15) . ' minutes.' : (trim($saisie) === '' ? 'Tape un pseudo ou une adresse e-mail entière.' : Membres::AUCUN),
        ]);
        throw HttpException::redirect(self::ADRESSE);
    }

    /** GET /admin/membres/:pseudo/ */
    public static function voir(string $pseudo): void
    {
        $m = Garde::page();
        $f = self::compte($pseudo);
        Vue::page('membre', $f['pseudo'], $m, [
            'fil' => [['Administration', Garde::BASE], ['Membres', self::ADRESSE], [(string) $f['pseudo']]],
            'historique' => Journal::lire('tout', 'tout', 1, 10, null, ['compte', (int) $f['id']])['lignes'],
            'compte' => $f,
            'suppression' => Vue::reprendre('suppression'),
        ]);
    }

    /** POST /admin/membres/:pseudo/confirmation/ */
    public static function confirmation(string $pseudo): void
    {
        self::lien($pseudo, 'confirmation');
    }

    /** POST /admin/membres/:pseudo/mot-de-passe/ */
    public static function motDePasse(string $pseudo): void
    {
        self::lien($pseudo, 'reinitialisation');
    }

    /** GET /admin/membres/:pseudo/supprimer/ : confirmation sans JavaScript (avec, une fenêtre la remplace sur la fiche). */
    public static function confirmerSuppression(string $pseudo): void
    {
        $m = Garde::page();
        $f = self::compte($pseudo);
        if ($f['admin']) {
            Vue::retour(self::fiche($f['pseudo']), 'Un compte administrateur ne se supprime pas d\'ici.', 'erreur');
        }
        Vue::page('membre-supprimer', 'Supprimer un compte', $m, [
            'fil' => [['Administration', Garde::BASE], ['Membres', self::ADRESSE], [(string) $f['pseudo'], self::fiche((string) $f['pseudo'])], ['Supprimer']],
            'compte' => $f,
            'suppression' => Vue::reprendre('suppression'),
        ]);
    }

    /** POST /admin/membres/:pseudo/supprimer/ */
    public static function supprimer(string $pseudo): void
    {
        $m = Garde::action();
        $id = Vue::entier('compte');
        $f = Membres::fiche($pseudo);
        if ($f === null || $id === null || $f['id'] !== $id) {
            Vue::retour(self::ADRESSE, 'Ce compte n\'existe plus, ou son pseudo a changé. Cherche-le de nouveau.', 'erreur');
        }
        $saisi = is_string($_POST['pseudo'] ?? null) ? (string) $_POST['pseudo'] : '';
        $date = is_string($_POST['demande_le'] ?? null) ? (string) $_POST['demande_le'] : '';
        $r = Membres::supprimer((int) $m['id'], $id, $saisi, $date);
        if ($r['ok']) {
            Alertes::oublier();
            Vue::retour(self::ADRESSE, 'Compte ' . $id . ' supprimé avec tout son historique. Un e-mail le confirme au membre.');
        }
        if (isset($r['erreurs']['_'])) {
            Vue::retour(self::fiche($f['pseudo']), $r['erreurs']['_'], 'erreur');
        }
        Vue::garder('suppression', ['pseudo' => mb_substr($saisi, 0, 40), 'demande_le' => mb_substr($date, 0, 20), 'erreurs' => $r['erreurs']]);
        $sansJs = ($_POST['depuis'] ?? '') === 'page';
        // Sans ancre : le champ en erreur prend le focus (autofocus, ignoré par le navigateur quand l'adresse vise une ancre).
        throw HttpException::redirect($sansJs ? self::fiche($f['pseudo']) . 'supprimer/' : self::fiche($f['pseudo']));
    }

    /** Adresse de la fiche d'un compte. */
    public static function fiche(string $pseudo): string
    {
        return self::ADRESSE . rawurlencode($pseudo) . '/';
    }

    /** @param 'confirmation'|'reinitialisation' $type */
    private static function lien(string $pseudo, string $type): void
    {
        $m = Garde::action();
        $id = Vue::entier('compte');
        $f = Membres::fiche($pseudo);
        if ($f === null || $id === null || $f['id'] !== $id) {
            Vue::retour(self::ADRESSE, 'Ce compte n\'existe plus, ou son pseudo a changé. Cherche-le de nouveau.', 'erreur');
        }
        $r = Membres::envoyerLien((int) $m['id'], $id, $type);
        $quoi = $type === 'confirmation' ? 'Lien de confirmation' : 'Lien de nouveau mot de passe';
        Vue::retour(self::fiche($f['pseudo']) . '#actions', match ($r) {
            'ok' => $quoi . ' envoyé à ' . $f['adresse'] . '.',
            'confirme' => 'Ce compte est déjà confirmé : rien à renvoyer.',
            'recent' => 'Un lien de ce type vient de partir pour ce compte : attends ' . Format::duree((int) config('admin.lien_secondes', 120)) . ' avant d\'en renvoyer un.',
            'sans-adresse' => 'Lien non envoyé : l\'adresse du site (APP_URL) manque dans les réglages du serveur.',
            default => 'Ce compte n\'existe plus.',
        }, $r === 'ok' ? 'succes' : 'erreur');
    }

    /** Fiche du compte, ou retour à la recherche avec la même phrase qu'une recherche vaine. @return array<string, mixed> */
    private static function compte(string $pseudo): array
    {
        $f = Membres::fiche($pseudo);
        if ($f === null) {
            Vue::retour(self::ADRESSE, Membres::AUCUN, 'info');
        }
        return $f;
    }
}
