<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Core\HttpException;
use App\Defis\Defis;
use App\Defis\DefisController;

/**
 * Mes favoris (/favoris/), Explorer (/explorer/) et les envois génériques du contenu des membres : cœur, vote,
 * signalement (maquettes docs/maquettes/favoris.md, explorer.md, admin-signalements.md). Un objet est une sorte et un
 * identifiant (Objets) : les défis (F24) passent par les mêmes envois.
 */
final class CommunauteController
{
    /** Classements d'Explorer : valeur de l'adresse (?tri=) => libellé. */
    public const TRIS = ['mieux' => 'Les mieux notées', 'recentes' => 'Les plus récentes'];

    /** GET /favoris/?type=film|serie|anime|liste|defi&tout=1 */
    public static function favoris(): void
    {
        $membre = Acces::membre();
        $id = (int) $membre['id'];
        $tous = Favoris::tous($id, $id);
        $comptes = array_count_values(array_column($tous, 'groupe'));
        $comptes = array_intersect_key(array_replace(array_fill_keys(array_keys(Favoris::GROUPES), 0), $comptes), $comptes);
        $type = is_string($_GET['type'] ?? null) && in_array($_GET['type'], ['film', 'serie', 'anime', 'liste', 'defi'], true) ? $_GET['type'] : 'tous';
        $oeuvres = array_values(array_filter($tous, static fn (array $o): bool => in_array($o['groupe'], ['film', 'serie', 'anime'], true) && ($type === 'tous' || $o['groupe'] === $type)));
        $listes = array_values(array_filter($tous, static fn (array $o): bool => $o['groupe'] === 'liste'));
        $ids = array_map(static fn (array $o): int => (int) $o['id'], $listes);
        // Défis en favori (F24) : seulement ceux que Objets::decrire ouvre encore au membre (Favoris::tous).
        $defis = array_values(array_map(static fn (array $o): array => $o['defi'], array_filter($tous, static fn (array $o): bool => $o['groupe'] === 'defi' && is_array($o['defi'] ?? null))));
        Acces::page('communaute/favoris', 'Mes favoris', [
            'defis' => $defis,
            'resumes' => array_map(static fn (array $d): array => DefisController::resume($id, $d), $defis),
            'apercusDefis' => array_map(static fn (array $d): array => Defis::apercu($d, $id), $defis),
            'moi' => $id,
            'oeuvres' => $oeuvres,
            'comptes' => $comptes,
            'listes' => $listes,
            'type' => $type,
            'pseudo' => (string) $membre['pseudo'],
            'nombres' => ListesPerso::nombres($ids),
            'apercus' => ListesPerso::apercus($ids),
            'progressions' => ListesPerso::progressions($id, $ids),
            'tout' => ($_GET['tout'] ?? null) === '1',
        ], ['/assets/css/listes.css', '/assets/css/profil.css', ...($defis !== [] ? ['/assets/css/defis.css'] : [])]);
    }

    /** GET /explorer/?tri=mieux|recentes&page=n */
    public static function explorer(): void
    {
        $membre = Acces::membre();
        $id = (int) $membre['id'];
        $tri = is_string($_GET['tri'] ?? null) && isset(self::TRIS[$_GET['tri']]) ? $_GET['tri'] : 'mieux';
        $page = is_string($_GET['page'] ?? null) && preg_match('/^[1-9][0-9]{0,3}$/', $_GET['page']) === 1 ? (int) $_GET['page'] : 1;
        $r = ListesPerso::publiques($id, $tri, $page);
        $pages = ListesPerso::pagesExplorer($r['total']);
        if ($page > $pages) {
            throw HttpException::notFound();
        }
        $ids = array_column($r['listes'], 'id');
        // Défis publics (F24) : page 1 seulement, les mieux votés d'abord, mêmes exclusions que les listes (Defis::publics).
        $defis = $page === 1 && Defis::actif() ? Defis::publics($id, (int) config('defis.publics_montres', 12)) : [];
        Acces::page('communaute/explorer', 'Explorer', [
            'defis' => $defis,
            'participants' => DefisController::nombres($defis),
            'apercusDefis' => array_map(static fn (array $d): array => Defis::apercu($d, $id), $defis),
            'listes' => $r['listes'],
            'total' => $r['total'],
            'tri' => $tri,
            'page' => $page,
            'pages' => $pages,
            'moi' => $id,
            'pseudo' => (string) $membre['pseudo'],
            'apercus' => ListesPerso::apercus($ids),
            'progressions' => ListesPerso::progressions($id, $ids),
        ], ['/assets/css/listes.css', ...($defis !== [] ? ['/assets/css/defis.css'] : [])]);
    }

    /** Adresse d'Explorer ; valeurs par défaut omises. */
    public static function adresse(string $tri = 'mieux', int $page = 1): string
    {
        $q = array_filter(['tri' => $tri !== 'mieux' ? $tri : null, 'page' => $page > 1 ? (string) $page : null]);
        return '/explorer/' . ($q !== [] ? '?' . http_build_query($q) : '');
    }

    /** POST /suivi/favori/ : sorte, id, etat (1 poser, 0 retirer), retour */
    public static function favori(): void
    {
        $m = Acces::membrePost();
        [$sorte, $id] = self::objet(Objets::FAVORIS);
        $etat = $_POST['etat'] ?? null;
        if (!in_array($etat, ['0', '1'], true)) {
            throw new HttpException(400, Acces::DEMANDE_INVALIDE);
        }
        $r = Favoris::basculer((int) $m['id'], $sorte, $id, $etat === '1');
        if ($r['etat'] === 'introuvable') {
            throw HttpException::notFound($r['message']);
        }
        Blocs::poser($r['message'], $r['etat'] === 'ok' ? 'succes' : 'erreur', 'favori-' . $sorte . '-' . $id);
        throw HttpException::redirect(Acces::retour());
    }

    /** POST /suivi/vote/ : sorte, id, valeur (1 pour, -1 contre, 0 retirer), retour */
    public static function vote(): void
    {
        $m = Acces::membrePost();
        [$sorte, $id] = self::objet(Objets::PUBLICS);
        $valeur = $_POST['valeur'] ?? null;
        if (!in_array($valeur, ['-1', '0', '1'], true)) {
            throw new HttpException(400, Acces::DEMANDE_INVALIDE);
        }
        $r = Votes::voter((int) $m['id'], $sorte, $id, (int) $valeur);
        if ($r['etat'] === 'introuvable') {
            throw HttpException::notFound($r['message']);
        }
        Blocs::poser($r['message'], $r['etat'] === 'ok' ? 'succes' : 'erreur', 'vote-' . $sorte . '-' . $id);
        throw HttpException::redirect(Acces::retour());
    }

    /** POST /suivi/signaler/ : sorte, id, motif, precision, retour */
    public static function signaler(): void
    {
        $m = Acces::membrePost();
        [$sorte, $id] = self::objet(Objets::PUBLICS);
        $r = Moderation::signaler((int) $m['id'], $sorte, $id, $_POST['motif'] ?? null, $_POST['precision'] ?? null);
        if ($r['etat'] === 'introuvable') {
            throw HttpException::notFound($r['message']);
        }
        Blocs::poser($r['message'], $r['etat'] === 'ok' || $r['etat'] === 'deja' ? 'succes' : 'erreur', 'signaler-' . $sorte . '-' . $id);
        throw HttpException::redirect(Acces::retour() . '#signaler');
    }

    /** @param list<string> $sortes @return array{0: string, 1: int} */
    private static function objet(array $sortes): array
    {
        $o = Objets::poste($_POST, $sortes);
        if ($o === null) {
            throw new HttpException(400, Acces::DEMANDE_INVALIDE);
        }
        return $o;
    }
}
