<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Avis\Avis;
use App\Core\Db;
use App\Membre\Profil;
use App\Oeuvres\Catalogue;
use App\Oeuvres\SourceIndisponible;
use App\Social\Amis;
use App\Suivi\Suivi;

/**
 * Listes perso (F20, décision du 2026-12-07) : un membre range des titres de TMDB (films, séries, anime) dans des listes
 * nommées, dans l'ordre qu'il veut. Visibilité de chaque liste : prive (lui seul), amis (ses amis), public (tout membre
 * connecté, page Explorer) ; sur_profil : montrée ou non sur son profil. Un blocage, dans un sens ou dans l'autre, cache
 * tout ; une liste masquée par la modération n'est plus visible que de son auteur et de l'administrateur.
 * Une liste invisible répond exactement comme une liste qui n'existe pas (Objets::decrire, ListesPerso::visible : null).
 * Progression du lecteur : règle des Incontournables (App\Listes\Listes::estVu : statut Vu ou un passage terminé).
 * L'identifiant (id) est stable : un défi entre amis pourra s'appuyer dessus (F24). Le slug de l'adresse est fixé à la
 * création (un lien partagé ne casse pas quand le nom change).
 */
final class ListesPerso
{
    public const VISIBILITES = [
        'prive' => ['Toi seul', 'Personne d\'autre ne la voit.'],
        'amis' => ['Tes amis', 'Tes amis la voient.'],
        'public' => ['Tous les membres', 'Tout membre connecté la voit, et elle entre dans les listes des membres.'],
    ];
    /** Libellé de la visibilité vu par un autre que l'auteur. */
    public const VISIBILITES_LECTEUR = ['prive' => 'Liste privée', 'amis' => 'Liste entre amis', 'public' => 'Liste publique'];
    public const NOM_MAX = 80;
    public const DESCRIPTION_MAX = 300;
    public const TITRES_MAX = 300;
    public const LISTES_MAX = 100;
    public const CREATIONS_PAR_HEURE = 20;
    public const SLUG = '/^[a-z0-9]+(-[a-z0-9]+)*$/';
    public const INTROUVABLE = 'Cette liste n\'existe pas, ou elle ne t\'est pas ouverte.';
    public const PAR_PAGE_EXPLORER = 24;

    /** Nombre de pages d'Explorer pour ce total (première page : une liste de plus, la vedette). */
    public static function pagesExplorer(int $total): int
    {
        return 1 + (int) ceil(max(0, $total - self::PAR_PAGE_EXPLORER - 1) / self::PAR_PAGE_EXPLORER);
    }

    // ---------------------------------------------------------------- lecture

    /** @return ?array<string, mixed> liste par son identifiant, avec son auteur (compte confirmé), sans contrôle d'accès */
    public static function parId(int $id): ?array
    {
        $l = Db::run('SELECT l.*, m.pseudo, m.avatar, m.visibilite AS profil_visibilite FROM listes_perso l JOIN membres m ON m.id = l.membre_id'
            . ' WHERE l.id = ? AND m.confirme_le IS NOT NULL', [$id])->fetch();
        return $l ? self::ligne($l) : null;
    }

    /** @return ?array<string, mixed> liste de ce pseudo et de ce slug que $lecteur peut voir, sinon null (même réponse) */
    public static function visible(int $lecteur, string $pseudo, string $slug): ?array
    {
        if (preg_match(Amis::PSEUDO, $pseudo) !== 1 || strlen($slug) > 60 || preg_match(self::SLUG, $slug) !== 1) {
            return null;
        }
        $l = Db::run('SELECT l.*, m.pseudo, m.avatar, m.visibilite AS profil_visibilite FROM listes_perso l JOIN membres m ON m.id = l.membre_id'
            . ' WHERE m.pseudo = ? AND l.slug = ? AND m.confirme_le IS NOT NULL', [$pseudo, $slug])->fetch();
        if (!$l) {
            return null;
        }
        $l = self::ligne($l);
        return self::peutVoir($lecteur, $l) ? $l : null;
    }

    /** @param array<string, mixed> $l ligne de ListesPerso::ligne */
    public static function peutVoir(int $lecteur, array $l): bool
    {
        if ($lecteur === $l['membre_id']) {
            return true;
        }
        if ($l['masquee_le'] !== null) {
            return $l['visibilite'] === 'public' && Moderation::estAdmin($lecteur);
        }
        if (Amis::bloque($lecteur, $l['membre_id'])) {
            return false;
        }
        return match ($l['visibilite']) {
            'public' => true,
            'amis' => Amis::sontAmis($lecteur, $l['membre_id']),
            default => false,
        };
    }

    /** Description pour les favoris, votes et signalements (Objets). @return ?array<string, mixed> */
    public static function decrire(int $id, int $lecteur): ?array
    {
        $l = self::parId($id);
        if ($l === null || !self::peutVoir($lecteur, $l)) {
            return null;
        }
        return [
            'sorte' => 'liste', 'id' => $l['id'], 'nom' => $l['nom'], 'type' => 'liste', 'adresse' => self::adresse($l['pseudo'], $l['slug']),
            'auteur' => $l['membre_id'], 'auteur_pseudo' => $l['pseudo'], 'public' => $l['visibilite'] === 'public', 'masque' => $l['masquee_le'] !== null,
            'raison' => $l['masquee_raison'], 'texte' => $l['description'], 'liste' => $l,
        ];
    }

    /**
     * Listes de $proprietaire que $lecteur peut voir, les plus récemment modifiées d'abord. Pour un autre que l'auteur :
     * seulement celles montrées sur le profil, sauf $toutes (Mes favoris, Explorer passent par leurs propres requêtes).
     * @return list<array<string, mixed>>
     */
    public static function duMembre(int $proprietaire, int $lecteur): array
    {
        $lignes = Db::run('SELECT l.*, m.pseudo, m.avatar, m.visibilite AS profil_visibilite FROM listes_perso l JOIN membres m ON m.id = l.membre_id'
            . ' WHERE l.membre_id = ? AND m.confirme_le IS NOT NULL ORDER BY l.maj_le DESC, l.id DESC', [$proprietaire])->fetchAll();
        $sortie = [];
        foreach ($lignes as $l) {
            $l = self::ligne($l);
            if ($lecteur === $proprietaire || ($l['sur_profil'] && self::peutVoir($lecteur, $l))) {
                $sortie[] = $l;
            }
        }
        return $sortie;
    }

    /** Listes du membre (les siennes), par nom, pour le choix « Ajouter à une liste » d'une fiche. @return list<array{id: int, nom: string, slug: string, contient: bool}> */
    public static function choix(int $membre, string $media, int $tmdb): array
    {
        $lignes = Db::run('SELECT l.id, l.nom, l.slug, (SELECT COUNT(*) FROM listes_perso_titres t WHERE t.liste_id = l.id AND t.media = ? AND t.tmdb_id = ?) AS contient'
            . ' FROM listes_perso l WHERE l.membre_id = ? ORDER BY l.maj_le DESC, l.id DESC', [$media, $tmdb, $membre])->fetchAll();
        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'nom' => (string) $l['nom'], 'slug' => (string) $l['slug'], 'contient' => (int) $l['contient'] > 0], $lignes);
    }

    /**
     * Titres d'une liste dans leur ordre, avec ce que le cache des fiches en dit (oeuvre : null si la fiche est sortie du
     * cache, la ligne reste et sa fiche se relit à la visite).
     * @return list<array{rang: int, media: string, tmdb_id: int, oeuvre: ?array<string, mixed>}>
     */
    public static function titres(int $liste): array
    {
        $lignes = Db::run('SELECT t.rang, t.media, t.tmdb_id, o.id AS oeuvre_id, o.type, o.titre, o.titre_original, o.langue, o.genres, o.annee, o.affiche, o.fond, o.resume'
            . ' FROM listes_perso_titres t LEFT JOIN oeuvres o ON o.media = t.media AND o.tmdb_id = t.tmdb_id WHERE t.liste_id = ? ORDER BY t.rang', [$liste])->fetchAll();
        return array_map(static fn (array $l): array => [
            'rang' => (int) $l['rang'], 'media' => (string) $l['media'], 'tmdb_id' => (int) $l['tmdb_id'],
            'oeuvre' => $l['oeuvre_id'] !== null ? [
                'id' => (int) $l['oeuvre_id'], 'media' => (string) $l['media'], 'tmdb_id' => (int) $l['tmdb_id'], 'type' => (string) $l['type'],
                'titre' => (string) $l['titre'], 'titre_original' => $l['titre_original'], 'langue' => $l['langue'],
                'annee' => $l['annee'] !== null ? (int) $l['annee'] : null, 'affiche' => is_string($l['affiche']) ? $l['affiche'] : null,
                'fond' => is_string($l['fond']) ? $l['fond'] : null, 'resume' => is_string($l['resume']) ? $l['resume'] : null,
                'film_anime' => Catalogue::estFilmAnime($l),
            ] : null,
        ], $lignes);
    }

    /** Nombre de titres de chaque liste. @param list<int> $ids @return array<int, int> */
    public static function nombres(array $ids): array
    {
        $ids = self::ids($ids);
        if ($ids === []) {
            return [];
        }
        $sortie = array_fill_keys($ids, 0);
        foreach (Db::run('SELECT liste_id, COUNT(*) AS n FROM listes_perso_titres WHERE liste_id IN (' . self::marques($ids) . ') GROUP BY liste_id', $ids)->fetchAll() as $l) {
            $sortie[(int) $l['liste_id']] = (int) $l['n'];
        }
        return $sortie;
    }

    /** Quatre premières affiches de chaque liste (mosaïque des cartes). @param list<int> $ids @return array<int, list<array<string, mixed>>> */
    public static function apercus(array $ids): array
    {
        $ids = self::ids($ids);
        if ($ids === []) {
            return [];
        }
        $sortie = array_fill_keys($ids, []);
        $lignes = Db::run('SELECT t.liste_id, o.id, o.type, o.affiche, o.fond FROM listes_perso_titres t JOIN oeuvres o ON o.media = t.media AND o.tmdb_id = t.tmdb_id'
            . ' WHERE t.liste_id IN (' . self::marques($ids) . ') AND t.rang <= 8 ORDER BY t.liste_id, t.rang', $ids)->fetchAll();
        foreach ($lignes as $l) {
            $id = (int) $l['liste_id'];
            if (count($sortie[$id]) < 4) {
                $sortie[$id][] = ['id' => (int) $l['id'], 'type' => (string) $l['type'], 'affiche' => is_string($l['affiche']) ? $l['affiche'] : null, 'fond' => is_string($l['fond']) ? $l['fond'] : null];
            }
        }
        return $sortie;
    }

    /**
     * Progression de $lecteur sur chaque liste : titres vus (statut Vu ou un passage terminé) et total, comme les
     * Incontournables. Seulement ses suivis. @param list<int> $ids @return array<int, array{vus: int, total: int}>
     */
    public static function progressions(int $lecteur, array $ids): array
    {
        $ids = self::ids($ids);
        if ($ids === []) {
            return [];
        }
        $sortie = array_fill_keys($ids, ['vus' => 0, 'total' => 0]);
        $lignes = Db::run('SELECT t.liste_id, COUNT(*) AS total, SUM(CASE WHEN s.statut = ? OR s.fois > 0 THEN 1 ELSE 0 END) AS vus FROM listes_perso_titres t'
            . ' LEFT JOIN suivis s ON s.membre_id = ? AND s.media = t.media AND s.tmdb_id = t.tmdb_id'
            . ' WHERE t.liste_id IN (' . self::marques($ids) . ') GROUP BY t.liste_id', ['vu', $lecteur, ...$ids])->fetchAll();
        foreach ($lignes as $l) {
            $sortie[(int) $l['liste_id']] = ['vus' => (int) $l['vus'], 'total' => (int) $l['total']];
        }
        return $sortie;
    }

    /**
     * Explorer : listes publiques, non masquées, d'au moins un titre, d'un compte confirmé, sans blocage entre l'auteur
     * et le lecteur ; classées par score (puis la plus récente) ou par date. Page 1 : la vedette et 24 autres ; ensuite 24 par page.
     * @return array{listes: list<array<string, mixed>>, total: int}
     */
    public static function publiques(int $lecteur, string $tri, int $page): array
    {
        $depuis = ' FROM listes_perso l JOIN membres m ON m.id = l.membre_id AND m.confirme_le IS NOT NULL'
            . ' JOIN (SELECT liste_id, COUNT(*) AS nb FROM listes_perso_titres GROUP BY liste_id) n ON n.liste_id = l.id'
            . ' LEFT JOIN (SELECT objet_id, SUM(valeur) AS score FROM votes WHERE sorte = ? GROUP BY objet_id) v ON v.objet_id = l.id'
            . ' WHERE l.visibilite = ? AND l.masquee_le IS NULL'
            . ' AND NOT EXISTS (SELECT 1 FROM blocages b WHERE (b.membre_id = ? AND b.bloque_id = l.membre_id) OR (b.membre_id = l.membre_id AND b.bloque_id = ?))';
        $params = ['liste', 'public', $lecteur, $lecteur];
        $total = (int) Db::run('SELECT COUNT(*)' . $depuis, $params)->fetchColumn();
        $ordre = $tri === 'recentes' ? 'l.cree_le DESC, l.id DESC' : 'COALESCE(v.score, 0) DESC, l.maj_le DESC, l.id DESC';
        $lignes = Db::run('SELECT l.*, m.pseudo, m.avatar, m.visibilite AS profil_visibilite, COALESCE(v.score, 0) AS score, n.nb' . $depuis
            . ' ORDER BY ' . $ordre . ' LIMIT ' . ($page <= 1 ? self::PAR_PAGE_EXPLORER + 1 : self::PAR_PAGE_EXPLORER) . ' OFFSET ' . ($page <= 1 ? 0 : self::PAR_PAGE_EXPLORER + 1 + ($page - 2) * self::PAR_PAGE_EXPLORER), $params)->fetchAll();
        return ['listes' => array_map(static fn (array $l): array => self::ligne($l) + ['score' => (int) $l['score'], 'nb' => (int) $l['nb']], $lignes), 'total' => $total];
    }

    // ---------------------------------------------------------------- écriture

    /**
     * Nom, description, visibilité et case « sur mon profil » envoyés, en liste blanche. Une clé absente : la valeur par
     * défaut (création) ; sur_profil : case cochée (« 1 ») ou non.
     * @param array<string, mixed> $saisie @return array{valeurs: array<string, mixed>, erreurs: array<string, string>}
     */
    public static function valider(array $saisie): array
    {
        $erreurs = [];
        $nom = Avis::nettoyer($saisie['nom'] ?? '', self::NOM_MAX, true);
        if ($nom['erreur'] !== null) {
            $erreurs['nom'] = $nom['erreur'];
        } elseif ($nom['texte'] === null) {
            $erreurs['nom'] = 'Donne un nom à ta liste.';
        }
        $description = Avis::nettoyer($saisie['description'] ?? '', self::DESCRIPTION_MAX, false);
        if ($description['erreur'] !== null) {
            $erreurs['description'] = $description['erreur'];
        }
        $visibilite = $saisie['visibilite'] ?? 'prive';
        if (!is_string($visibilite) || !isset(self::VISIBILITES[$visibilite])) {
            $erreurs['visibilite'] = 'Choisis qui voit ta liste.';
            $visibilite = 'prive';
        }
        return ['valeurs' => [
            'nom' => (string) ($nom['texte'] ?? ''), 'description' => $description['texte'], 'visibilite' => $visibilite,
            'sur_profil' => ($saisie['sur_profil'] ?? '') === '1' ? 1 : 0,
        ], 'erreurs' => $erreurs];
    }

    /**
     * Nouvelle liste. Plafonds : LISTES_MAX listes par compte, CREATIONS_PAR_HEURE créations par heure.
     * @param array<string, mixed> $saisie
     * @return array{etat: string, message: string, erreurs: array<string, string>, liste: ?array<string, mixed>}
     */
    public static function creer(int $membre, array $saisie): array
    {
        ['valeurs' => $v, 'erreurs' => $erreurs] = self::valider($saisie);
        if ($erreurs !== []) {
            return ['etat' => 'erreur', 'message' => 'Ta liste n\'est pas encore créée : vérifie ce qui est signalé.', 'erreurs' => $erreurs, 'liste' => null];
        }
        $n = (int) Db::run('SELECT COUNT(*) FROM listes_perso WHERE membre_id = ?', [$membre])->fetchColumn();
        if ($n >= self::LISTES_MAX) {
            return ['etat' => 'erreur', 'message' => 'Tu as déjà ' . self::LISTES_MAX . ' listes : supprimes-en une avant d\'en créer une autre.', 'erreurs' => [], 'liste' => null];
        }
        $recentes = (int) Db::run('SELECT COUNT(*) FROM listes_perso WHERE membre_id = ? AND cree_le >= ?', [$membre, date('Y-m-d H:i:s', time() - 3600)])->fetchColumn();
        if ($recentes >= self::CREATIONS_PAR_HEURE) {
            return ['etat' => 'erreur', 'message' => 'Beaucoup de listes créées d\'un coup : réessaie dans une heure.', 'erreurs' => [], 'liste' => null];
        }
        $id = Db::transaction(static function () use ($membre, $v): int {
            return Db::insert('INSERT INTO listes_perso (membre_id, slug, nom, description, visibilite, sur_profil, cree_le, maj_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$membre, self::slugLibre($membre, $v['nom']), $v['nom'], $v['description'], $v['visibilite'], $v['sur_profil'], now(), now()]);
        });
        return ['etat' => 'ok', 'message' => 'Liste « ' . $v['nom'] . ' » créée.', 'erreurs' => [], 'liste' => self::parId($id)];
    }

    /**
     * Nom, description, visibilité et case du profil d'une liste de $membre (l'adresse ne change pas).
     * @param array<string, mixed> $saisie
     * @return array{etat: string, message: string, erreurs: array<string, string>}
     */
    public static function modifier(int $membre, int $id, array $saisie): array
    {
        $l = self::sienne($membre, $id);
        if ($l === null) {
            return ['etat' => 'introuvable', 'message' => self::INTROUVABLE, 'erreurs' => []];
        }
        ['valeurs' => $v, 'erreurs' => $erreurs] = self::valider($saisie);
        if ($erreurs !== []) {
            return ['etat' => 'erreur', 'message' => 'Rien n\'est changé : vérifie ce qui est signalé.', 'erreurs' => $erreurs];
        }
        Db::run('UPDATE listes_perso SET nom = ?, description = ?, visibilite = ?, sur_profil = ?, maj_le = ? WHERE id = ? AND membre_id = ?',
            [$v['nom'], $v['description'], $v['visibilite'], $v['sur_profil'], now(), $id, $membre]);
        // Plus publique : ses votes n'ont plus d'objet ; les signalements ouverts restent à traiter (la liste a été publique).
        if ($v['visibilite'] !== 'public') {
            Db::run('DELETE FROM votes WHERE sorte = ? AND objet_id = ?', ['liste', $id]);
        }
        return ['etat' => 'ok', 'message' => 'Liste enregistrée.', 'erreurs' => []];
    }

    /** Suppression d'une liste de $membre, avec ses titres, ses favoris, ses votes et ses signalements. */
    public static function supprimer(int $membre, int $id): bool
    {
        return Db::transaction(static function () use ($membre, $id): bool {
            $n = Db::run('DELETE FROM listes_perso WHERE id = ? AND membre_id = ?', [$id, $membre])->rowCount();
            if ($n === 1) {
                Objets::oublier('liste', $id);
            }
            return $n === 1;
        });
    }

    /**
     * Ajoute un titre à la fin d'une liste de $membre. La fiche est lue chez TMDB si besoin (elle reste ensuite rafraîchie
     * par la tâche planifiée, comme toute fiche complète).
     * @return array{etat: string, message: string}
     */
    public static function ajouter(int $membre, int $id, string $media, int $tmdb): array
    {
        $l = self::sienne($membre, $id);
        if ($l === null) {
            return ['etat' => 'introuvable', 'message' => self::INTROUVABLE];
        }
        try {
            $oeuvre = $media === 'film' ? Catalogue::film($tmdb) : Catalogue::serie($tmdb);
        } catch (SourceIndisponible $e) {
            error_log('Liste perso, fiche TMDB : ' . $e->getMessage());
            return ['etat' => 'erreur', 'message' => 'TMDB ne répond pas pour le moment : réessaie dans un instant.'];
        }
        if ($oeuvre === null) {
            return ['etat' => 'introuvable', 'message' => 'Ce titre n\'existe pas chez TMDB.'];
        }
        return Db::transaction(static function () use ($membre, $id, $media, $tmdb, $oeuvre, $l): array {
            $deja = Db::run('SELECT 1 FROM listes_perso_titres WHERE liste_id = ? AND media = ? AND tmdb_id = ?', [$id, $media, $tmdb])->fetchColumn();
            if ($deja !== false) {
                return ['etat' => 'deja', 'message' => '« ' . $oeuvre['titre'] . ' » est déjà dans « ' . $l['nom'] . ' ».'];
            }
            $n = (int) Db::run('SELECT COUNT(*) FROM listes_perso_titres WHERE liste_id = ?', [$id])->fetchColumn();
            if ($n >= self::TITRES_MAX) {
                return ['etat' => 'erreur', 'message' => 'Une liste garde ' . self::TITRES_MAX . ' titres au plus : crée une autre liste.'];
            }
            Db::run('INSERT INTO listes_perso_titres (liste_id, rang, media, tmdb_id, ajoute_le) VALUES (?, ?, ?, ?, ?)', [$id, $n + 1, $media, $tmdb, now()]);
            Db::run('UPDATE listes_perso SET maj_le = ? WHERE id = ? AND membre_id = ?', [now(), $id, $membre]);
            return ['etat' => 'ok', 'message' => '« ' . $oeuvre['titre'] . ' » ajouté à « ' . $l['nom'] . ' ».'];
        });
    }

    /** Retire un titre d'une liste de $membre ; les rangs suivants remontent d'un cran. */
    public static function retirer(int $membre, int $id, string $media, int $tmdb): bool
    {
        if (self::sienne($membre, $id) === null) {
            return false;
        }
        return Db::transaction(static function () use ($membre, $id, $media, $tmdb): bool {
            $rang = Db::run('SELECT rang FROM listes_perso_titres WHERE liste_id = ? AND media = ? AND tmdb_id = ?', [$id, $media, $tmdb])->fetchColumn();
            if ($rang === false) {
                return false;
            }
            Db::run('DELETE FROM listes_perso_titres WHERE liste_id = ? AND media = ? AND tmdb_id = ?', [$id, $media, $tmdb]);
            Db::run('UPDATE listes_perso_titres SET rang = rang - 1 WHERE liste_id = ? AND rang > ?', [$id, (int) $rang]);
            Db::run('UPDATE listes_perso SET maj_le = ? WHERE id = ? AND membre_id = ?', [now(), $id, $membre]);
            return true;
        });
    }

    /** Monte ou descend un titre d'un cran (échange avec son voisin). Faux s'il est déjà au bout ou absent. */
    public static function deplacer(int $membre, int $id, string $media, int $tmdb, string $sens): bool
    {
        if (self::sienne($membre, $id) === null || !in_array($sens, ['haut', 'bas'], true)) {
            return false;
        }
        return Db::transaction(static function () use ($membre, $id, $media, $tmdb, $sens): bool {
            $rang = Db::run('SELECT rang FROM listes_perso_titres WHERE liste_id = ? AND media = ? AND tmdb_id = ?', [$id, $media, $tmdb])->fetchColumn();
            if ($rang === false) {
                return false;
            }
            $voisin = (int) $rang + ($sens === 'haut' ? -1 : 1);
            $v = Db::run('SELECT media, tmdb_id FROM listes_perso_titres WHERE liste_id = ? AND rang = ?', [$id, $voisin])->fetch();
            if (!$v) {
                return false;
            }
            Db::run('UPDATE listes_perso_titres SET rang = ? WHERE liste_id = ? AND media = ? AND tmdb_id = ?', [$voisin, $id, $media, $tmdb]);
            Db::run('UPDATE listes_perso_titres SET rang = ? WHERE liste_id = ? AND media = ? AND tmdb_id = ?', [(int) $rang, $id, $v['media'], (int) $v['tmdb_id']]);
            Db::run('UPDATE listes_perso SET maj_le = ? WHERE id = ? AND membre_id = ?', [now(), $id, $membre]);
            return true;
        });
    }

    // ---------------------------------------------------------------- modération

    public static function masquer(int $id, string $raison): bool
    {
        return Db::run('UPDATE listes_perso SET masquee_le = ?, masquee_raison = ? WHERE id = ? AND masquee_le IS NULL', [now(), $raison, $id])->rowCount() === 1;
    }

    public static function retablir(int $id): bool
    {
        return Db::run('UPDATE listes_perso SET masquee_le = NULL, masquee_raison = NULL WHERE id = ? AND masquee_le IS NOT NULL', [$id])->rowCount() === 1;
    }

    /** @return list<int> listes masquées, la plus récemment masquée d'abord */
    public static function masquees(): array
    {
        return array_map('intval', Db::run('SELECT id FROM listes_perso WHERE masquee_le IS NOT NULL ORDER BY masquee_le DESC, id DESC')->fetchAll(\PDO::FETCH_COLUMN));
    }

    // ---------------------------------------------------------------- compte

    /** Export du compte (RGPD art. 15 et 20) : ses listes et leurs titres. @return list<array<string, mixed>> */
    public static function exporter(int $membre): array
    {
        $sortie = [];
        foreach (Db::run('SELECT * FROM listes_perso WHERE membre_id = ? ORDER BY id', [$membre])->fetchAll() as $l) {
            $titres = Db::run('SELECT t.rang, t.media, t.tmdb_id, t.ajoute_le, o.type, o.titre FROM listes_perso_titres t'
                . ' LEFT JOIN oeuvres o ON o.media = t.media AND o.tmdb_id = t.tmdb_id WHERE t.liste_id = ? ORDER BY t.rang', [(int) $l['id']])->fetchAll();
            $sortie[] = [
                'nom' => (string) $l['nom'], 'adresse' => (string) $l['slug'], 'description' => $l['description'], 'visibilite' => (string) $l['visibilite'],
                'sur_profil' => (int) $l['sur_profil'] === 1, 'cree_le' => (string) $l['cree_le'], 'maj_le' => (string) $l['maj_le'],
                'masquee_le' => $l['masquee_le'], 'masquee_raison' => $l['masquee_raison'],
                'titres' => array_map(static fn (array $t): array => ['rang' => (int) $t['rang'], 'media' => (string) $t['media'], 'tmdb_id' => (int) $t['tmdb_id'],
                    'type' => $t['type'], 'titre' => $t['titre'], 'ajoute_le' => (string) $t['ajoute_le']], $titres),
            ];
        }
        return $sortie;
    }

    /** Avant la suppression du compte : favoris, votes et signalements des autres sur ses listes (sans clé étrangère). */
    public static function avantSuppression(int $membre): void
    {
        foreach (Db::run('SELECT id FROM listes_perso WHERE membre_id = ?', [$membre])->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            Objets::oublier('liste', (int) $id);
        }
    }

    // ---------------------------------------------------------------- outils

    public static function adresse(string $pseudo, string $slug): string
    {
        return '/@' . $pseudo . '/listes/' . $slug . '/';
    }

    /** Slug tiré du nom (minuscules sans accent, mots séparés par « - », 50 caractères), libre chez ce membre. */
    public static function slug(string $nom): string
    {
        $t = mb_strtolower($nom);
        $t = strtr($t, ['à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o', 'œ' => 'oe',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss']);
        $t = trim((string) preg_replace('/[^a-z0-9]+/', '-', $t), '-');
        $t = rtrim(substr($t, 0, 50), '-');
        return $t !== '' ? $t : 'liste';
    }

    private static function slugLibre(int $membre, string $nom): string
    {
        $base = self::slug($nom);
        $slug = $base;
        for ($i = 2; Db::run('SELECT 1 FROM listes_perso WHERE membre_id = ? AND slug = ?', [$membre, $slug])->fetchColumn() !== false; $i++) {
            $slug = $base . '-' . $i;
        }
        return $slug;
    }

    /** @return ?array<string, mixed> liste de $membre, sinon null */
    private static function sienne(int $membre, int $id): ?array
    {
        $l = self::parId($id);
        return $l !== null && $l['membre_id'] === $membre ? $l : null;
    }

    /** @param array<string, mixed> $l @return array<string, mixed> */
    private static function ligne(array $l): array
    {
        return [
            'id' => (int) $l['id'], 'membre_id' => (int) $l['membre_id'], 'slug' => (string) $l['slug'], 'nom' => (string) $l['nom'],
            'description' => is_string($l['description']) ? $l['description'] : null, 'visibilite' => (string) $l['visibilite'],
            'sur_profil' => (int) $l['sur_profil'] === 1, 'masquee_le' => is_string($l['masquee_le']) ? $l['masquee_le'] : null,
            'masquee_raison' => is_string($l['masquee_raison']) ? $l['masquee_raison'] : null,
            'cree_le' => (string) $l['cree_le'], 'maj_le' => (string) $l['maj_le'],
            'pseudo' => (string) $l['pseudo'], 'avatar' => Profil::avatar($l['avatar'] ?? null, (int) $l['membre_id']),
            'profil_visibilite' => Profil::visibilite($l['profil_visibilite'] ?? null),
        ];
    }

    /** @param list<mixed> $ids @return list<int> */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, static fn (mixed $i): bool => is_int($i) && $i > 0)));
    }

    /** @param list<int> $ids */
    private static function marques(array $ids): string
    {
        return implode(', ', array_fill(0, count($ids), '?'));
    }

    /** Vrai si la ligne de suivi compte comme vue pour une liste (règle des Incontournables). @param ?array<string, mixed> $ligne */
    public static function estVu(?array $ligne): bool
    {
        return \App\Listes\Listes::estVu($ligne);
    }

    /** @param list<array<string, mixed>> $oeuvres @return array<string, array{vu: bool, libelle: string, statut: ?string}> */
    public static function etats(int $lecteur, array $oeuvres): array
    {
        $lignes = Suivi::lignes($lecteur, $oeuvres);
        $sortie = [];
        foreach ($oeuvres as $o) {
            $cle = $o['media'] . ':' . $o['tmdb_id'];
            $l = $lignes[$cle] ?? null;
            $sortie[$cle] = ['vu' => self::estVu($l), 'libelle' => Suivi::libelle($l), 'statut' => $l['statut'] ?? null];
        }
        return $sortie;
    }
}
