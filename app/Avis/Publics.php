<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Avis;

use App\Core\Db;
use App\Communaute\Moderation;
use App\Membre\Profil;
use App\Oeuvres\Catalogue;
use App\Social\Amis;
use App\Social\Profils;

/**
 * Avis publics des fiches (décision du 2026-12-08, « Commentaires publics sur les fiches », migration 530).
 * - Qui lit : un avis public (non masqué) se lit de tout visiteur de la fiche, compte ou non, avec le pseudo de son auteur
 *   (lien vers son profil seulement si le lecteur peut voir ce profil) et sa note de la cible. Un membre en blocage avec
 *   l'auteur, dans un sens ou dans l'autre, ne le lit pas. Un avis « Mes amis » ne sort jamais du cercle d'Avis::peutLire.
 * - Réactions : « j'aime » par tout membre connecté qui lit l'avis (pas l'auteur) ; seul leur nombre se montre. Les
 *   réponses restent entre amis (Avis::repondre) : une conversation publique serait le « fil public » exclu par le cahier
 *   des charges.
 * - Modération : sorte « avis » des objets du contenu des membres (App\Communaute\Objets) ; masqué, l'avis n'est plus lu
 *   que de son auteur (qui lit la raison) et de l'administrateur.
 * Tant que la migration 530 manque (base d'un autre banc), tout se comporte comme avant : aucun avis public.
 */
final class Publics
{
    public const MIGRATION = '530_avis_publics.sql';
    /** Choix du formulaire, dans l'ordre affiché ; le premier est celui d'un nouvel avis (RGPD art. 25, 2). */
    public const VISIBILITES = ['amis' => 'Mes amis', 'public' => 'Public'];
    public const TRIS = ['aimes' => 'Les plus aimés', 'recents' => 'Les plus récents'];
    /** Avis montrés avant « Tout afficher ». */
    public const PREMIERS = 5;

    private static ?bool $actif = null;

    public static function actif(): bool
    {
        if (self::$actif === null) {
            try {
                self::$actif = Db::run('SELECT 1 FROM schema_migrations WHERE name = ?', [self::MIGRATION])->fetchColumn() !== false;
            } catch (\PDOException) {
                self::$actif = false;
            }
        }
        return self::$actif;
    }

    /** Colonnes de la migration 530 à lire avec un avis, ou leurs valeurs d'avant tant qu'elle manque. */
    public static function colonnes(string $alias = 'a'): string
    {
        return self::actif()
            ? "$alias.visibilite, $alias.masque_le, $alias.masque_raison"
            : "'amis' AS visibilite, NULL AS masque_le, NULL AS masque_raison";
    }

    /** Choix posté (« amis » ou « public ») ; null s'il est absent, faux s'il est inconnu. */
    public static function choix(mixed $brut): string|false|null
    {
        if ($brut === null) {
            return null;
        }
        return is_string($brut) && isset(self::VISIBILITES[$brut]) ? $brut : false;
    }

    /**
     * Avis publics d'une cible lus par $lecteur (0 : visiteur), hors $exclus (le lecteur et ses amis lisibles, déjà dans
     * « Notes et avis de tes amis » : aucun avis deux fois). Les plus aimés d'abord (puis les plus récents), ou les plus
     * récents d'abord.
     * @param list<int> $exclus
     * @return list<array{id: int, auteur: array{id: int, pseudo: string, avatar: string}, lienProfil: bool, note: ?int, avis: array{id: int, note: ?int, texte: string, spoiler: bool, ecrit_le: ?string, visibilite: string}, jaime: int, moi: bool}>
     */
    public static function pour(int $lecteur, string $media, int $tmdb, int $saison, array $exclus, string $tri): array
    {
        if (!self::actif()) {
            return [];
        }
        $exclus = array_values(array_unique(array_map('intval', [...$exclus, $lecteur])));
        $place = implode(',', array_fill(0, count($exclus), '?'));
        // Un « j'aime » d'un membre en blocage avec l'auteur ne compte pas (comme Avis::reactions) ; un membre bloqué par
        // le lecteur non plus, pour lui. Chaque « ? » de $sansBlocage apparaît deux fois : le lecteur est passé deux fois.
        $sansBlocage = static fn (string $x, string $y): string => "NOT EXISTS (SELECT 1 FROM blocages b WHERE (b.membre_id = $x AND b.bloque_id = $y) OR (b.membre_id = $y AND b.bloque_id = $x))";
        $lignes = Db::run('SELECT a.id, a.membre_id, a.note, a.texte, a.spoiler, a.ecrit_le, m.pseudo, m.avatar, m.visibilite AS profil, s.note AS note_titre,'
            . ' (SELECT COUNT(*) FROM avis_jaime j WHERE j.avis_id = a.id AND ' . $sansBlocage('j.membre_id', 'a.membre_id') . ' AND ' . $sansBlocage('j.membre_id', '?') . ') AS jaime'
            . ' FROM avis a JOIN membres m ON m.id = a.membre_id'
            . ' LEFT JOIN suivis s ON s.membre_id = a.membre_id AND s.media = a.media AND s.tmdb_id = a.tmdb_id'
            . " WHERE a.media = ? AND a.tmdb_id = ? AND a.saison = ? AND a.visibilite = 'public' AND a.texte IS NOT NULL AND a.masque_le IS NULL"
            . " AND m.confirme_le IS NOT NULL AND a.membre_id NOT IN ($place) AND " . $sansBlocage('a.membre_id', '?')
            . ' ORDER BY ' . ($tri === 'recents' ? 'a.ecrit_le DESC, a.id DESC' : 'jaime DESC, a.ecrit_le DESC, a.id DESC'),
            [$lecteur, $lecteur, $media, $tmdb, $saison, ...$exclus, $lecteur, $lecteur])->fetchAll();
        $mesJaime = [];
        if ($lecteur > 0 && $lignes !== []) {
            $ids = array_map(static fn (array $l): int => (int) $l['id'], $lignes);
            $mesJaime = array_flip(array_map('intval', Db::run('SELECT avis_id FROM avis_jaime WHERE membre_id = ? AND avis_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
                [$lecteur, ...$ids])->fetchAll(\PDO::FETCH_COLUMN)));
        }
        return array_map(static function (array $l) use ($lecteur, $saison, $mesJaime): array {
            $id = (int) $l['membre_id'];
            $note = $saison > 0 ? $l['note'] : $l['note_titre'];
            return [
                'id' => (int) $l['id'],
                'auteur' => ['id' => $id, 'pseudo' => (string) $l['pseudo'], 'avatar' => Profil::avatar($l['avatar'] ?? null, $id)],
                // Les profils sont réservés aux comptes : un visiteur lit le pseudo, sans lien.
                'lienProfil' => $lecteur > 0 && Profils::peutVoir($lecteur, $id, Profil::visibilite($l['profil'] ?? null)),
                'note' => $note !== null ? (int) $note : null,
                'avis' => ['id' => (int) $l['id'], 'note' => null, 'texte' => (string) $l['texte'], 'spoiler' => (int) $l['spoiler'] === 1,
                    'ecrit_le' => is_string($l['ecrit_le']) ? $l['ecrit_le'] : null, 'visibilite' => 'public'],
                'jaime' => (int) $l['jaime'],
                'moi' => isset($mesJaime[(int) $l['id']]),
            ];
        }, $lignes);
    }

    // ---------------------------------------------------------------- objet du contenu des membres (modération)

    /**
     * Ce que $lecteur voit d'un avis pour les signalements et la modération (App\Communaute\Objets) ; null s'il ne le lit
     * pas. L'administrateur lit un avis public, masqué ou signalé (un avis repassé entre amis après un signalement reste
     * à juger).
     * @return ?array<string, mixed>
     */
    public static function decrire(int $id, int $lecteur): ?array
    {
        if (!self::actif()) {
            return null;
        }
        $a = Db::run('SELECT a.id, a.membre_id, a.media, a.tmdb_id, a.saison, a.texte, a.visibilite, a.masque_le, a.masque_raison, m.pseudo, m.visibilite AS profil, o.type, o.titre'
            . ' FROM avis a JOIN membres m ON m.id = a.membre_id LEFT JOIN oeuvres o ON o.media = a.media AND o.tmdb_id = a.tmdb_id'
            . ' WHERE a.id = ? AND a.texte IS NOT NULL AND m.confirme_le IS NOT NULL', [$id])->fetch();
        if (!$a) {
            return null;
        }
        $auteur = (int) $a['membre_id'];
        $public = $a['visibilite'] === 'public';
        $masque = $a['masque_le'] !== null;
        $lit = match (true) {
            $lecteur === $auteur => true,
            $lecteur > 0 && Moderation::estAdmin($lecteur) => $public || $masque
                || Db::run('SELECT 1 FROM signalements WHERE sorte = ? AND objet_id = ?', ['avis', $id])->fetchColumn() !== false,
            $masque => false,
            $public => $lecteur <= 0 || !Amis::bloque($lecteur, $auteur),
            default => $lecteur > 0 && Avis::peutLire($lecteur, $auteur, Profil::visibilite($a['profil'] ?? null)),
        };
        if (!$lit) {
            return null;
        }
        $saison = (int) $a['saison'];
        $type = is_string($a['type']) ? $a['type'] : ((string) $a['media'] === 'film' ? 'film' : 'serie');
        $titre = is_string($a['titre']) ? $a['titre'] : 'titre n° ' . (int) $a['tmdb_id'];
        return [
            'sorte' => 'avis', 'id' => (int) $a['id'], 'nom' => $titre . ($saison > 0 ? ', saison ' . $saison : ''), 'type' => 'avis',
            'adresse' => self::adresse($type, (int) $a['tmdb_id'], $saison, (int) $a['id']),
            'auteur' => $auteur, 'auteur_pseudo' => (string) $a['pseudo'], 'public' => $public, 'masque' => $masque,
            'raison' => $a['masque_raison'], 'texte' => (string) $a['texte'],
        ];
    }

    public static function masquer(int $id, string $raison): bool
    {
        return Db::run("UPDATE avis SET masque_le = ?, masque_raison = ? WHERE id = ? AND masque_le IS NULL AND texte IS NOT NULL AND visibilite = 'public'",
            [now(), $raison, $id])->rowCount() === 1;
    }

    public static function retablir(int $id): bool
    {
        return Db::run('UPDATE avis SET masque_le = NULL, masque_raison = NULL WHERE id = ? AND masque_le IS NOT NULL', [$id])->rowCount() === 1;
    }

    /** @return list<int> avis masqués, le plus récemment masqué d'abord */
    public static function masques(): array
    {
        return self::actif()
            ? array_map('intval', Db::run('SELECT id FROM avis WHERE masque_le IS NOT NULL ORDER BY masque_le DESC, id DESC')->fetchAll(\PDO::FETCH_COLUMN))
            : [];
    }

    /** Adresse d'un avis : sa fiche (ou sa saison), ancre sur l'avis. */
    public static function adresse(string $type, int $tmdb, int $saison, int $id): string
    {
        return ($saison > 0 ? '/serie/' . $tmdb . '/saison/' . $saison . '/' : Catalogue::lien($type, $tmdb)) . '#avis-' . $id;
    }

    /** Remise à zéro entre deux bases (tests). */
    public static function oublier(): void
    {
        self::$actif = null;
    }
}
