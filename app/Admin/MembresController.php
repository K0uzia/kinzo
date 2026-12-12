<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\HttpException;

/**
 * Pages Membres de l'administration (/admin/membres/ et /admin/membres/:pseudo/) : liste des comptes reprise de
 * sections/admin-liste et sections/admin-adherents (segments, tri, recherche, pagination dans l'adresse ; sans
 * JavaScript), fiche reprise de sections/admin-fiche. La recherche part en POST : un début de pseudo (public) revient
 * en adresse de page (?q=), une adresse e-mail n'entre jamais dans une adresse de page (journaux du serveur, historique,
 * référent). Logique et journal : App\Admin\Membres.
 */
final class MembresController
{
    public const ADRESSE = '/admin/membres/';

    /** GET /admin/membres/?etat=&q=&tri=&sens=&page= (valeurs par défaut omises de l'adresse). */
    public static function page(): void
    {
        $m = Garde::page();
        $f = self::filtres($_GET);
        $qBrut = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        if ($qBrut !== '' && strpos($qBrut, '@', 1) !== false) {
            // Une adresse tapée dans l'adresse de la page n'est ni cherchée ni reprise (liens de retour, minuteur).
            throw HttpException::redirect(self::liste($f));
        }
        $q = $qBrut === '' ? null : (Membres::prefixe($qBrut) ?? false);
        $page = is_string($_GET['page'] ?? null) && preg_match('/^[1-9][0-9]{0,4}$/', $_GET['page']) === 1 ? (int) $_GET['page'] : 1;
        $liste = Membres::lister($f['etat'], $q, $f['tri'], $f['sens'], $page, (int) config('admin.membres_par_page', 25));
        if ($page > $liste['pages']) {
            throw new HttpException(404);
        }
        Vue::page('membres', 'Membres', $m, [
            'chiffres' => Membres::chiffres(),
            'liste' => $liste,
            'filtres' => $f + ['q' => is_string($q) ? $q : null, 'qIllisible' => $q === false],
            'recherche' => Vue::reprendre('recherche'),
        ]);
    }

    /**
     * POST /admin/membres/ : un début de pseudo revient à la liste filtrée (?q=) ; une adresse entière et exacte ouvre la
     * fiche du compte ; sinon la même phrase dans tous les cas.
     */
    public static function chercher(): void
    {
        $m = Garde::action();
        $saisie = is_string($_POST['q'] ?? null) ? (string) $_POST['q'] : '';
        $f = self::filtres($_POST);
        $t = trim($saisie);
        if ($t === '' || strpos($t, '@', 1) === false) {
            $p = Membres::prefixe($t);
            if ($t === '' || $p !== null) {
                throw HttpException::redirect(self::liste(['q' => $p] + $f));
            }
            Vue::garder('recherche', ['valeur' => mb_substr($t, 0, 40), 'erreur' => Membres::AUCUN]);
            throw HttpException::redirect(self::liste($f));
        }
        $limite = false;
        $pseudo = Membres::chercher((int) $m['id'], $saisie, $limite);
        if ($pseudo !== null) {
            throw HttpException::redirect(self::fiche($pseudo));
        }
        Vue::garder('recherche', [
            'valeur' => $limite ? '' : mb_substr($t, 0, 190),
            'erreur' => $limite ? 'Beaucoup de recherches par adresse : attends ' . (int) config('admin.recherches_minutes', 15) . ' minutes.' : Membres::AUCUN,
        ]);
        throw HttpException::redirect(self::liste($f));
    }

    /**
     * Segment et tri lus dans une requête (liste blanche), valeurs par défaut sinon.
     * @param array<mixed> $source @return array{etat: string, tri: string, sens: string}
     */
    public static function filtres(array $source): array
    {
        $etat = is_string($source['etat'] ?? null) && isset(Membres::SEGMENTS[$source['etat']]) ? $source['etat'] : 'tous';
        $tri = is_string($source['tri'] ?? null) && isset(Membres::TRIS[$source['tri']]) ? $source['tri'] : 'inscrit';
        $sens = is_string($source['sens'] ?? null) && in_array($source['sens'], ['asc', 'desc'], true) ? $source['sens'] : Membres::TRIS[$tri][1];
        return ['etat' => $etat, 'tri' => $tri, 'sens' => $sens];
    }

    /** Adresse de la liste, valeurs par défaut omises (une seule adresse par vue). @param array<string, mixed> $p */
    public static function liste(array $p): string
    {
        $tri = (string) ($p['tri'] ?? 'inscrit');
        $q = array_filter([
            'etat' => ($p['etat'] ?? 'tous') !== 'tous' ? $p['etat'] : null,
            'q' => $p['q'] ?? null,
            'tri' => $tri !== 'inscrit' ? $tri : null,
            'sens' => isset(Membres::TRIS[$tri]) && ($p['sens'] ?? null) !== null && $p['sens'] !== Membres::TRIS[$tri][1] ? $p['sens'] : null,
            'page' => (int) ($p['page'] ?? 1) > 1 ? (string) (int) $p['page'] : null,
        ], static fn ($v): bool => $v !== null && $v !== '');
        return self::ADRESSE . ($q !== [] ? '?' . http_build_query($q) : '');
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
        // Action rapide depuis la liste : retour à la même vue de la liste (chemin local sous /admin/membres/ seulement).
        $retour = Garde::retour($_POST['retour'] ?? null);
        $retour = $retour !== null && preg_match('#^/admin/membres/(\?[a-z0-9=&_%-]*)?$#', $retour) === 1 ? $retour : null;
        Vue::retour($retour ?? self::fiche($f['pseudo']) . '#actions', match ($r) {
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
