<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Session;
use App\Oeuvres\Catalogue;
use App\Oeuvres\SourceIndisponible;
use App\Social\Amis;
use App\Social\Profils;
use App\Suivi\Suivi;

/**
 * Pages et envois des listes perso (F20 ; maquettes docs/maquettes/@pseudo-listes.md et @pseudo-listes-fiche.md).
 * /@pseudo/listes/ : listes d'un profil (création chez soi). /@pseudo/listes/{slug}/ : une liste (titres à cocher,
 * progression, cœur, vote et signalement d'une liste publique ; chez soi, modifier, ranger, ajouter, supprimer).
 * Visibilité vérifiée à chaque requête (ListesPerso::visible, Profils::visible) : une liste qui n'existe pas ou qui
 * n'est pas ouverte répond la même 404. Envois sous /suivi/ (noindex, jamais en cache), redirection 303.
 */
final class ListesPersoController
{
    private const FORM_NOUVELLE = 'liste-nouvelle';
    private const FORM_MODIFIER = 'liste-modifier';
    /** Titres montrés avant « Tout afficher ». */
    public const AFFICHES = 60;
    public const FILTRES = ['tous' => 'Tous', 'pas-vus' => 'Pas vus', 'vus' => 'Vus'];
    /** Tris des listes d'un profil (?tri=), à partir de 6 listes. */
    public const TRIS = ['recentes' => 'Récentes', 'avancees' => 'Plus avancées', 'nom' => 'Par nom'];

    // ---------------------------------------------------------------- pages

    /** GET /@{pseudo}/listes/ */
    public static function index(string $pseudo): void
    {
        $membre = Acces::membre();
        $lecteur = (int) $membre['id'];
        $p = preg_match(Amis::PSEUDO, $pseudo) === 1 ? Profils::visible($lecteur, $pseudo) : null;
        if ($p === null) {
            throw HttpException::notFound(Profils::INTROUVABLE);
        }
        $moi = $p['id'] === $lecteur;
        $listes = ListesPerso::duMembre($p['id'], $lecteur);
        $ids = array_column($listes, 'id');
        $progressions = ListesPerso::progressions($lecteur, $ids);
        $tri = is_string($_GET['tri'] ?? null) && isset(self::TRIS[$_GET['tri']]) ? $_GET['tri'] : 'recentes';
        $part = static fn (array $l): float => ($progressions[$l['id']]['vus'] ?? 0) / max(1, $progressions[$l['id']]['total'] ?? 0);
        if ($tri === 'avancees') {
            usort($listes, static fn (array $a, array $b): int => [$part($b), $b['maj_le']] <=> [$part($a), $a['maj_le']]);
        } elseif ($tri === 'nom') {
            usort($listes, static fn (array $a, array $b): int => strnatcasecmp(ListesPerso::slug($a['nom']), ListesPerso::slug($b['nom'])));
        }
        $saisie = $moi ? Session::old(self::FORM_NOUVELLE) : [];
        Acces::page('communaute/listes', $moi ? 'Mes listes' : 'Listes de ' . $p['pseudo'], [
            'profil' => $p,
            'moi' => $moi,
            'relation' => $moi ? 'moi' : Profils::relation($lecteur, $p['id']),
            'compatibilite' => $moi ? null : Amis::compatibilite($lecteur, $p['id']),
            'listes' => $listes,
            'tri' => $tri,
            'nombres' => ListesPerso::nombres($ids),
            'apercus' => ListesPerso::apercus($ids),
            'progressions' => $progressions,
            'scores' => Votes::scores('liste', $ids),
            'tout' => ($_GET['tout'] ?? null) === '1',
            'saisie' => $saisie,
        ], ['/assets/css/listes.css', '/assets/css/profil-onglets.css', ...($moi ? ['/assets/css/espace-membre.css'] : [])]);
    }

    /** GET /@{pseudo}/listes/{slug}/?filtre=&tout=1&ranger=1&q= */
    public static function liste(string $pseudo, string $slug): void
    {
        $membre = Acces::membre();
        $lecteur = (int) $membre['id'];
        $l = ListesPerso::visible($lecteur, $pseudo, $slug);
        if ($l === null) {
            throw HttpException::notFound(ListesPerso::INTROUVABLE);
        }
        $moi = $l['membre_id'] === $lecteur;
        $titres = ListesPerso::titres($l['id']);
        $oeuvres = array_values(array_filter(array_column($titres, 'oeuvre')));
        $etats = ListesPerso::etats($lecteur, $oeuvres);
        $vus = count(array_filter($titres, static fn (array $t): bool => $etats[$t['media'] . ':' . $t['tmdb_id']]['vu'] ?? false));
        $total = count($titres);
        $filtre = is_string($_GET['filtre'] ?? null) && isset(self::FILTRES[$_GET['filtre']]) ? $_GET['filtre'] : 'tous';
        $montres = array_values(array_filter($titres, static function (array $t) use ($etats, $filtre): bool {
            $vu = $etats[$t['media'] . ':' . $t['tmdb_id']]['vu'] ?? false;
            return $filtre === 'tous' || ($filtre === 'vus') === $vu;
        }));
        $tout = ($_GET['tout'] ?? null) === '1';
        $ranger = $moi && ($_GET['ranger'] ?? null) === '1' && $total > 1;
        $recherche = $moi ? self::recherche($lecteur, $l['id']) : null;
        $public = $l['visibilite'] === 'public' && $l['masquee_le'] === null;
        $retour = \App\Suivi\SuiviController::retourCourant();
        Acces::page('communaute/liste', $l['nom'], [
            'liste' => $l,
            'moi' => $moi,
            'auteurVisible' => Profils::peutVoir($lecteur, $l['membre_id'], $l['profil_visibilite']),
            'titres' => $ranger || $tout ? $montres : array_slice($montres, 0, self::AFFICHES),
            'nombre' => count($montres),
            'total' => $total,
            'vus' => $vus,
            'etats' => $etats,
            'filtre' => $filtre,
            'tout' => $tout,
            'ranger' => $ranger,
            'recherche' => $recherche,
            'retour' => $retour,
            'coeur' => Blocs::coeur($lecteur, 'liste', $l['id'], $l['nom'], $retour),
            'vote' => $public && !$moi ? ['mien' => Votes::mien($lecteur, 'liste', $l['id']), 'score' => Votes::score('liste', $l['id']), 'message' => Blocs::refus('vote-liste-' . $l['id'])] : null,
            'score' => $public ? Votes::score('liste', $l['id']) : null,
            'signaler' => $public && !$moi ? ['deja' => Moderation::dejaSignale($lecteur, 'liste', $l['id']), 'message' => Blocs::message('signaler-liste-' . $l['id'])] : null,
            'messageTitres' => Blocs::message('titres-' . $l['id']),
            'messageAjout' => Blocs::message('ajout-' . $l['id']),
            'saisie' => $moi ? Session::old(self::FORM_MODIFIER) : [],
        ], ['/assets/css/listes.css', ...($moi ? ['/assets/css/espace-membre.css'] : []), '/assets/css/suivi.css'], ['/assets/js/listes.js', '/assets/js/zones.js']);
    }

    // ---------------------------------------------------------------- envois

    /** POST /suivi/listes/creer/ */
    public static function creer(): void
    {
        $m = Acces::membrePost();
        $r = ListesPerso::creer((int) $m['id'], $_POST);
        if ($r['etat'] !== 'ok' || $r['liste'] === null) {
            Session::old(self::FORM_NOUVELLE, ['valeurs' => self::saisie(), 'erreurs' => $r['erreurs'], 'message' => $r['message']]);
            throw HttpException::redirect('/@' . $m['pseudo'] . '/listes/#nouvelle');
        }
        Session::flash($r['message'] . ' Ajoute des titres ci-dessous, ou depuis la fiche d\'un titre.', 'succes');
        throw HttpException::redirect(ListesPerso::adresse((string) $m['pseudo'], (string) $r['liste']['slug']));
    }

    /** POST /suivi/listes/modifier/ : liste, nom, description, visibilite, sur_profil */
    public static function modifier(): void
    {
        $m = Acces::membrePost();
        $id = Acces::entier('liste');
        $l = self::sienne($m, $id);
        $r = ListesPerso::modifier((int) $m['id'], $id, $_POST);
        if ($r['etat'] === 'erreur') {
            Session::old(self::FORM_MODIFIER, ['valeurs' => self::saisie(), 'erreurs' => $r['erreurs'], 'message' => $r['message']]);
            throw HttpException::redirect(ListesPerso::adresse((string) $m['pseudo'], $l['slug']) . '#modifier');
        }
        Session::flash($r['message'], 'succes');
        throw HttpException::redirect(ListesPerso::adresse((string) $m['pseudo'], $l['slug']));
    }

    /** POST /suivi/listes/supprimer/ : liste */
    public static function supprimer(): void
    {
        $m = Acces::membrePost();
        $id = Acces::entier('liste');
        $l = self::sienne($m, $id);
        ListesPerso::supprimer((int) $m['id'], $id);
        Session::flash('Liste « ' . $l['nom'] . ' » supprimée.', 'succes');
        throw HttpException::redirect('/@' . $m['pseudo'] . '/listes/');
    }

    /** POST /suivi/listes/ajouter/ : liste, media, tmdb, retour (la liste et sa recherche) */
    public static function ajouter(): void
    {
        $m = Acces::membrePost();
        $id = Acces::entier('liste');
        [$media, $tmdb] = Acces::titre();
        $l = self::sienne($m, $id);
        $r = ListesPerso::ajouter((int) $m['id'], $id, $media, $tmdb);
        if ($r['etat'] === 'introuvable') {
            throw HttpException::notFound($r['message']);
        }
        Blocs::poser($r['message'], $r['etat'] === 'ok' ? 'succes' : 'info', 'ajout-' . $id);
        throw HttpException::redirect(self::retourListe($m, $l) . '#ajout');
    }

    /** POST /suivi/listes/retirer/ : liste, media, tmdb */
    public static function retirer(): void
    {
        $m = Acces::membrePost();
        $id = Acces::entier('liste');
        [$media, $tmdb] = Acces::titre();
        $l = self::sienne($m, $id);
        $ok = ListesPerso::retirer((int) $m['id'], $id, $media, $tmdb);
        Blocs::poser($ok ? 'Titre retiré de la liste.' : 'Ce titre n\'est plus dans la liste. Recharge la page.', $ok ? 'succes' : 'info', 'titres-' . $id);
        throw HttpException::redirect(self::retourListe($m, $l) . '#titres');
    }

    /** POST /suivi/listes/deplacer/ : liste, media, tmdb, sens (haut, bas) */
    public static function deplacer(): void
    {
        $m = Acces::membrePost();
        $id = Acces::entier('liste');
        [$media, $tmdb] = Acces::titre();
        $sens = $_POST['sens'] ?? null;
        if (!in_array($sens, ['haut', 'bas'], true)) {
            throw new HttpException(400, Acces::DEMANDE_INVALIDE);
        }
        $l = self::sienne($m, $id);
        $ok = ListesPerso::deplacer((int) $m['id'], $id, $media, $tmdb, $sens);
        Blocs::poser($ok ? ($sens === 'haut' ? 'Titre monté d\'un rang.' : 'Titre descendu d\'un rang.') : 'Ce titre est déjà au bout, ou la liste a changé.', $ok ? 'succes' : 'info', 'titres-' . $id);
        throw HttpException::redirect(self::retourListe($m, $l) . '#rang-' . $media . '-' . $tmdb);
    }

    /**
     * POST /suivi/listes/titre/ (fiche, « Ajouter à une liste ») : media, tmdb, montrees[] (listes affichées), listes[]
     * (cochées), nouvelle (nom d'une liste à créer, facultatif), retour. Chaque liste affichée et cochée reçoit le titre,
     * chaque liste affichée et décochée le perd ; seules ses listes comptent.
     */
    public static function titre(): void
    {
        $m = Acces::membrePost();
        $membre = (int) $m['id'];
        [$media, $tmdb] = Acces::titre();
        $retour = Acces::retour();
        $montrees = self::ids($_POST['montrees'] ?? []);
        $cochees = self::ids($_POST['listes'] ?? []);
        $cible = 'listes-' . $media . '-' . $tmdb;
        $phrases = [];
        $nouvelle = is_string($_POST['nouvelle'] ?? null) ? $_POST['nouvelle'] : '';
        if (trim($nouvelle) !== '') {
            $r = ListesPerso::creer($membre, ['nom' => $nouvelle, 'visibilite' => 'prive', 'sur_profil' => '1']);
            if ($r['etat'] !== 'ok' || $r['liste'] === null) {
                Blocs::poser($r['erreurs']['nom'] ?? $r['message'], 'erreur', $cible);
                throw HttpException::redirect($retour . '#t-suivi');
            }
            $cochees[] = $r['liste']['id'];
            $montrees[] = $r['liste']['id'];
            $phrases[] = 'Liste « ' . $r['liste']['nom'] . ' » créée (toi seul la vois).';
        }
        $ajouts = 0;
        $retraits = 0;
        $erreur = null;
        foreach (ListesPerso::choix($membre, $media, $tmdb) as $l) {
            if (!in_array($l['id'], $montrees, true)) {
                continue;
            }
            $voulu = in_array($l['id'], $cochees, true);
            if ($voulu && !$l['contient']) {
                $r = ListesPerso::ajouter($membre, $l['id'], $media, $tmdb);
                if ($r['etat'] === 'ok') {
                    $ajouts++;
                } else {
                    $erreur ??= $r['message'];
                }
            } elseif (!$voulu && $l['contient'] && ListesPerso::retirer($membre, $l['id'], $media, $tmdb)) {
                $retraits++;
            }
        }
        if ($ajouts > 0) {
            $phrases[] = 'Ajouté à ' . $ajouts . ($ajouts > 1 ? ' listes.' : ' liste.');
        }
        if ($retraits > 0) {
            $phrases[] = 'Retiré de ' . $retraits . ($retraits > 1 ? ' listes.' : ' liste.');
        }
        if ($erreur !== null) {
            $phrases[] = $erreur;
        }
        Blocs::poser($phrases !== [] ? implode(' ', $phrases) : 'Rien n\'a changé.', $erreur !== null ? 'erreur' : 'succes', $cible);
        throw HttpException::redirect($retour . '#t-suivi');
    }

    // ---------------------------------------------------------------- outils

    /**
     * Recherche de titres à ajouter (propriétaire, ?q=) : même source et mêmes limites que la recherche du site (réponse
     * gardée, limite de débit par adresse sur les demandes qui appellent TMDB). Dix résultats.
     * @return array{texte: string, resultats: list<array<string, mixed>>, dans: array<string, bool>, erreur: ?string}
     */
    private static function recherche(int $membre, int $liste): array
    {
        $q = is_string($_GET['q'] ?? null) ? trim(mb_substr($_GET['q'], 0, 100)) : '';
        $sortie = ['texte' => $q, 'resultats' => [], 'dans' => [], 'erreur' => null];
        if (mb_strlen($q) < 2) {
            return $sortie;
        }
        try {
            if (!Catalogue::rechercheEnCache($q, 'tout', null, 'pertinence', 1)
                && FormGuard::rateLimited('recherche', (int) config('tmdb.recherche_limite', 120), (int) config('tmdb.recherche_limite_minutes', 10))) {
                $sortie['erreur'] = 'Beaucoup de recherches d\'un coup : attends une minute.';
                return $sortie;
            }
            $r = Catalogue::chercher($q, 'tout', null, 'pertinence', 1);
        } catch (SourceIndisponible $e) {
            error_log('Recherche TMDB (liste perso) : ' . $e->getMessage());
            $sortie['erreur'] = 'La recherche passe par TMDB, qui ne répond pas pour le moment.';
            return $sortie;
        }
        $sortie['resultats'] = array_slice($r['resultats'], 0, 10);
        foreach (ListesPerso::titres($liste) as $t) {
            $sortie['dans'][$t['media'] . ':' . $t['tmdb_id']] = true;
        }
        if ($sortie['resultats'] === []) {
            $sortie['erreur'] = 'Aucun titre trouvé pour « ' . $q . ' ».';
        }
        return $sortie;
    }

    /** @param array<string, mixed> $m @return array<string, mixed> liste du membre connecté, sinon 404 */
    private static function sienne(array $m, int $id): array
    {
        $l = ListesPerso::parId($id);
        if ($l === null || $l['membre_id'] !== (int) $m['id']) {
            throw HttpException::notFound(ListesPerso::INTROUVABLE);
        }
        return $l;
    }

    /** Retour posté s'il mène à cette liste (recherche, rangement gardés), sinon l'adresse de la liste. @param array<string, mixed> $m @param array<string, mixed> $l */
    private static function retourListe(array $m, array $l): string
    {
        $adresse = ListesPerso::adresse((string) $m['pseudo'], (string) $l['slug']);
        $r = Acces::retour($adresse);
        return str_starts_with($r, $adresse) ? $r : $adresse;
    }

    /** @return list<int> identifiants postés valides (au plus 200) */
    private static function ids(mixed $brut): array
    {
        if (!is_array($brut) || count($brut) > 200) {
            throw new HttpException(400, Acces::DEMANDE_INVALIDE);
        }
        $ids = [];
        foreach ($brut as $v) {
            if (!is_string($v) || preg_match(Objets::ID, $v) !== 1) {
                throw new HttpException(400, Acces::DEMANDE_INVALIDE);
            }
            $ids[] = (int) $v;
        }
        return array_values(array_unique($ids));
    }

    /** Saisie rendue au formulaire (textes seuls, bornés). @return array<string, string> */
    private static function saisie(): array
    {
        $s = [];
        foreach (['nom' => ListesPerso::NOM_MAX, 'description' => ListesPerso::DESCRIPTION_MAX, 'visibilite' => 10, 'sur_profil' => 1] as $champ => $max) {
            $s[$champ] = is_string($_POST[$champ] ?? null) ? mb_substr($_POST[$champ], 0, 2 * $max) : '';
        }
        return $s;
    }

    /** État écrit d'un titre pour le lecteur. @param array<string, array<string, mixed>> $etats */
    public static function etat(array $etats, string $media, int $tmdb): array
    {
        return $etats[$media . ':' . $tmdb] ?? ['vu' => false, 'libelle' => Suivi::libelle(null), 'statut' => null];
    }

    /** Adresse de la liste avec ses filtres ; valeurs par défaut omises. @param array<string, mixed> $l */
    public static function adresse(array $l, string $filtre = 'tous', bool $tout = false, bool $ranger = false): string
    {
        $q = array_filter(['filtre' => $filtre !== 'tous' ? $filtre : null, 'tout' => $tout ? '1' : null, 'ranger' => $ranger ? '1' : null]);
        return ListesPerso::adresse((string) $l['pseudo'], (string) $l['slug']) . ($q !== [] ? '?' . http_build_query($q) : '');
    }
}
