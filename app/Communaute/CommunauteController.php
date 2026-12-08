<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Core\HttpException;
use App\Defis\Defis;
use App\Defis\DefisController;

/**
 * Favoris d'un profil (/@pseudo/favoris/, ancienne adresse /favoris/), Explorer (/explorer/) et les envois génériques du contenu des membres : cœur, vote,
 * signalement (maquettes docs/maquettes/favoris.md, explorer.md, admin-signalements.md). Un objet est une sorte et un
 * identifiant (Objets) : les défis (F24) passent par les mêmes envois.
 */
final class CommunauteController
{
    /** Classements d'Explorer : valeur de l'adresse (?tri=) => libellé. */
    public const TRIS = ['mieux' => 'Les mieux notées', 'recentes' => 'Les plus récentes'];

    /**
     * GET /favoris/ : ancienne adresse de Mes favoris (refonte des parcours, question F) ; un membre part en 301 vers
     * /@<son pseudo>/favoris/ (filtre gardé), un visiteur vers la connexion.
     */
    public static function favoris(): void
    {
        $membre = Acces::membre();
        $q = array_filter(['type' => self::typeFavoris() !== 'tous' ? self::typeFavoris() : null, 'tout' => ($_GET['tout'] ?? null) === '1' ? '1' : null]);
        throw HttpException::redirect('/@' . rawurlencode((string) $membre['pseudo']) . '/favoris/' . ($q !== [] ? '?' . http_build_query($q) : ''), 301);
    }

    /**
     * GET /@{pseudo}/favoris/?type=film|serie|anime|liste|defi&tout=1 : favoris d'un profil, montrés seulement à qui voit
     * ce profil (sinon la même 404 qu'un pseudo inconnu, Profils::visible), et seulement ceux que le lecteur peut voir
     * (Favoris::tous : liste privée ou masquée, auteur bloqué, absents). Tête et onglets du profil.
     */
    public static function favorisProfil(string $pseudo): void
    {
        $membre = Acces::membre();
        $lecteur = (int) $membre['id'];
        $p = preg_match(\App\Social\Amis::PSEUDO, $pseudo) === 1 ? \App\Social\Profils::visible($lecteur, $pseudo) : null;
        if ($p === null) {
            throw HttpException::notFound(\App\Social\Profils::INTROUVABLE);
        }
        $relation = \App\Social\Profils::relation($lecteur, $p['id']);
        $tous = Favoris::tous($p['id'], $lecteur);
        $comptes = array_count_values(array_column($tous, 'groupe'));
        $comptes = array_intersect_key(array_replace(array_fill_keys(array_keys(Favoris::GROUPES), 0), $comptes), $comptes);
        $type = self::typeFavoris();
        $oeuvres = array_values(array_filter($tous, static fn (array $o): bool => in_array($o['groupe'], ['film', 'serie', 'anime'], true) && ($type === 'tous' || $o['groupe'] === $type)));
        $listes = array_values(array_filter($tous, static fn (array $o): bool => $o['groupe'] === 'liste'));
        $ids = array_map(static fn (array $o): int => (int) $o['id'], $listes);
        // Défis en favori (F24) : seulement ceux que Objets::decrire ouvre encore au lecteur (Favoris::tous).
        $defis = array_values(array_map(static fn (array $o): array => $o['defi'], array_filter($tous, static fn (array $o): bool => $o['groupe'] === 'defi' && is_array($o['defi'] ?? null))));
        Acces::page('communaute/favoris', $relation === 'moi' ? 'Mes favoris' : 'Favoris de ' . $p['pseudo'], [
            'profil' => $p,
            'relation' => $relation,
            'compatibilite' => $relation === 'moi' ? null : \App\Social\Amis::compatibilite($lecteur, $p['id']),
            'defis' => $defis,
            'resumes' => array_map(static fn (array $d): array => DefisController::resume($lecteur, $d), $defis),
            'apercusDefis' => array_map(static fn (array $d): array => Defis::apercu($d, $lecteur), $defis),
            'moi' => $lecteur,
            'oeuvres' => $oeuvres,
            'comptes' => $comptes,
            'listes' => $listes,
            'type' => $type,
            'pseudo' => (string) $membre['pseudo'],
            'nombres' => ListesPerso::nombres($ids),
            'apercus' => ListesPerso::apercus($ids),
            'progressions' => ListesPerso::progressions($lecteur, $ids),
            'tout' => ($_GET['tout'] ?? null) === '1',
        ], ['/assets/css/listes.css', '/assets/css/profil.css', '/assets/css/profil-onglets.css', ...($defis !== [] ? ['/assets/css/defis.css'] : [])]);
    }

    /** Filtre des favoris (?type=), « tous » par défaut. */
    private static function typeFavoris(): string
    {
        return is_string($_GET['type'] ?? null) && in_array($_GET['type'], ['film', 'serie', 'anime', 'liste', 'defi'], true) ? $_GET['type'] : 'tous';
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
        Acces::page('communaute/explorer', \App\Navigation\Navigation::LISTES_MEMBRES, [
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
        [$sorte, $id] = self::objet(Objets::SIGNALABLES);
        $r = Moderation::signaler((int) $m['id'], $sorte, $id, $_POST['motif'] ?? null, $_POST['precision'] ?? null);
        if ($r['etat'] === 'introuvable') {
            throw HttpException::notFound($r['message']);
        }
        Blocs::poser($r['message'], $r['etat'] === 'ok' || $r['etat'] === 'deja' ? 'succes' : 'erreur', 'signaler-' . $sorte . '-' . $id);
        // Un avis : plusieurs volets « Signaler » sur la fiche, chacun son ancre.
        throw HttpException::redirect(Acces::retour() . '#signaler' . ($sorte === 'avis' ? '-avis-' . $id : ''));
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
