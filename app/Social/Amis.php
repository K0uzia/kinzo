<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Social;

use App\Core\Db;
use App\Oeuvres\Catalogue;
use App\Core\FormGuard;
use App\Membre\Profil;

/**
 * Amis réciproques (F11) : demande puis acceptation, refus, retrait ; blocage d'un membre (F40).
 * Une demande reçoit la même réponse que le pseudo existe ou non, qu'il ait bloqué le demandeur ou refusé une demande
 * récente : rien ne dit à l'auteur si un compte se trouve derrière ce pseudo. Seuls les comptes confirmés comptent.
 * Exceptions qui ne révèlent rien qu'il ne sache déjà : son propre pseudo, un ami, un membre qu'il a bloqué, un membre
 * qui lui a déjà demandé d'être ami (la demande devient alors une acceptation).
 * Une paire de membres a au plus une ligne dans amities (membre_a < membre_b).
 */
final class Amis
{
    public const PSEUDO = '/^[a-z0-9_]{3,20}$/';
    /** Une demande refusée : celles de son auteur sont ignorées pendant ce délai. */
    public const DELAI_REFUS_JOURS = 30;
    /** Demandes par heure : par compte et par adresse IP (règle lecons-securite). */
    public const DEMANDES_PAR_HEURE = 20;

    public const ENVOYEE = 'Demande envoyée. Si « %s » a un compte sur Kinzo, elle l\'attend dans sa page Amis.';
    public const TROP = 'Beaucoup de demandes d\'un coup : réessaie dans une heure.';
    public const PSEUDO_INVALIDE = 'Un pseudo : 3 à 20 caractères, lettres sans accent, chiffres ou _.';
    public const INTROUVABLE = 'Cette demande n\'existe plus. Recharge la page.';

    /** Pseudo saisi, ramené aux minuscules ; null s'il ne peut pas être un pseudo. */
    public static function pseudo(mixed $brut): ?string
    {
        if (!is_string($brut)) {
            return null;
        }
        $p = strtolower(trim(ltrim(trim($brut), '@')));
        return preg_match(self::PSEUDO, $p) === 1 ? $p : null;
    }

    /** @return ?array{id: int, pseudo: string, avatar: string, visibilite: string} compte confirmé de ce pseudo */
    public static function membre(string $pseudo): ?array
    {
        $m = Db::run('SELECT id, pseudo, avatar, visibilite FROM membres WHERE pseudo = ? AND confirme_le IS NOT NULL', [$pseudo])->fetch();
        if (!$m) {
            return null;
        }
        return [
            'id' => (int) $m['id'],
            'pseudo' => (string) $m['pseudo'],
            'avatar' => Profil::avatar($m['avatar'] ?? null, (int) $m['id']),
            'visibilite' => Profil::visibilite($m['visibilite'] ?? null),
        ];
    }

    // ---------------------------------------------------------------- lecture

    /** @return ?array{id: int, membre_a: int, membre_b: int, demandeur_id: int, etat: string, maj_le: string} */
    public static function lien(int $x, int $y): ?array
    {
        $l = Db::run('SELECT id, membre_a, membre_b, demandeur_id, etat, maj_le FROM amities WHERE membre_a = ? AND membre_b = ?', [min($x, $y), max($x, $y)])->fetch();
        if (!$l) {
            return null;
        }
        return ['id' => (int) $l['id'], 'membre_a' => (int) $l['membre_a'], 'membre_b' => (int) $l['membre_b'],
            'demandeur_id' => (int) $l['demandeur_id'], 'etat' => (string) $l['etat'], 'maj_le' => (string) $l['maj_le']];
    }

    public static function sontAmis(int $x, int $y): bool
    {
        return $x !== $y && (self::lien($x, $y)['etat'] ?? null) === 'acceptee';
    }

    /** Vrai si l'un des deux a bloqué l'autre. */
    public static function bloque(int $x, int $y): bool
    {
        return Db::run('SELECT 1 FROM blocages WHERE (membre_id = ? AND bloque_id = ?) OR (membre_id = ? AND bloque_id = ?) LIMIT 1', [$x, $y, $y, $x])->fetchColumn() !== false;
    }

    /** Vrai si $membre a bloqué $autre (lui seul peut le débloquer). */
    public static function aBloque(int $membre, int $autre): bool
    {
        return Db::run('SELECT 1 FROM blocages WHERE membre_id = ? AND bloque_id = ?', [$membre, $autre])->fetchColumn() !== false;
    }

    /**
     * Amis du membre, par pseudo.
     * @return list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}>
     */
    public static function liste(int $membre): array
    {
        $lignes = Db::run('SELECT m.id, m.pseudo, m.avatar, m.visibilite, a.maj_le FROM amities a'
            . ' JOIN membres m ON m.id = CASE WHEN a.membre_a = ? THEN a.membre_b ELSE a.membre_a END'
            . ' WHERE (a.membre_a = ? OR a.membre_b = ?) AND a.etat = ? AND m.confirme_le IS NOT NULL ORDER BY m.pseudo', [$membre, $membre, $membre, 'acceptee'])->fetchAll();
        return array_map(self::carte(...), $lignes);
    }

    /** @return list<int> identifiants des amis */
    public static function ids(int $membre): array
    {
        return array_column(self::liste($membre), 'id');
    }

    /**
     * Demandes reçues en attente, les plus récentes d'abord. Une demande refusée n'y revient pas.
     * @return list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}>
     */
    public static function recues(int $membre): array
    {
        $lignes = Db::run('SELECT m.id, m.pseudo, m.avatar, m.visibilite, a.maj_le FROM amities a JOIN membres m ON m.id = a.demandeur_id'
            . ' WHERE (a.membre_a = ? OR a.membre_b = ?) AND a.demandeur_id <> ? AND a.etat = ? AND m.confirme_le IS NOT NULL ORDER BY a.maj_le DESC, a.id DESC',
            [$membre, $membre, $membre, 'attente'])->fetchAll();
        return array_map(self::carte(...), $lignes);
    }

    /** @return list<array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}> membres bloqués par lui */
    public static function bloques(int $membre): array
    {
        $lignes = Db::run('SELECT m.id, m.pseudo, m.avatar, m.visibilite, b.cree_le AS maj_le FROM blocages b JOIN membres m ON m.id = b.bloque_id'
            . ' WHERE b.membre_id = ? ORDER BY m.pseudo', [$membre])->fetchAll();
        return array_map(self::carte(...), $lignes);
    }

    /**
     * Compatibilité (cahier des charges, section 8) : titres vus par les deux ÷ titres vus par au moins l'un, en %.
     * Un titre compte une fois, revu ou non ; une série compte dès un épisode coché (comme « séries regardées »).
     * null si aucun des deux n'a rien vu.
     */
    public static function compatibilite(int $x, int $y): ?int
    {
        $a = self::titresVus($x);
        $b = self::titresVus($y);
        $union = count($a + $b);
        return $union === 0 ? null : (int) round(100 * count(array_intersect_key($a, $b)) / $union);
    }

    /**
     * Compatibilité et nombre de titres vus par les deux, à partir des titres vus de chacun (Amis::titresVus) : même
     * calcul que compatibilite(), sans relire deux fois l'historique du membre pour chacun de ses amis.
     * @param array<string, true> $a @param array<string, true> $b @return array{pourcent: ?int, nombre: int}
     */
    public static function chiffres(array $a, array $b): array
    {
        $union = count($a + $b);
        $nombre = count(array_intersect_key($a, $b));
        return ['pourcent' => $union === 0 ? null : (int) round(100 * $nombre / $union), 'nombre' => $nombre];
    }

    /**
     * Titres vus par les deux, du plus récemment vu par $x au plus ancien, avec ce que le cache des fiches en dit
     * (un titre sorti du cache est passé). Appelé seulement quand le profil de $y est visible de $x.
     * @return list<array{id: int, type: string, filmAnime: bool, tmdb_id: int, titre: string, affiche: ?string}>
     */
    public static function enCommun(int $x, int $y, int $nombre = 3): array
    {
        $autre = self::titresVus($y);
        if ($autre === []) {
            return [];
        }
        $sortie = [];
        $lignes = Db::run('SELECT media, tmdb_id, MAX(vu_le) AS dernier FROM visionnages WHERE membre_id = ? GROUP BY media, tmdb_id ORDER BY dernier DESC', [$x]);
        foreach ($lignes as $l) {
            if (!isset($autre[$l['media'] . ':' . (int) $l['tmdb_id']])) {
                continue;
            }
            $o = Db::run('SELECT id, media, type, titre, affiche, langue, genres FROM oeuvres WHERE media = ? AND tmdb_id = ?', [$l['media'], (int) $l['tmdb_id']])->fetch();
            if ($o) {
                $sortie[] = ['id' => (int) $o['id'], 'type' => (string) $o['type'], 'filmAnime' => Catalogue::estFilmAnime($o), 'tmdb_id' => (int) $l['tmdb_id'], 'titre' => (string) $o['titre'], 'affiche' => is_string($o['affiche']) ? $o['affiche'] : null];
            }
            if (count($sortie) === $nombre) {
                break;
            }
        }
        return $sortie;
    }

    /** @return array<string, true> « media:tmdb_id » des titres dont au moins un visionnage est coché */
    public static function titresVus(int $membre): array
    {
        $vus = [];
        foreach (Db::run('SELECT DISTINCT media, tmdb_id FROM visionnages WHERE membre_id = ?', [$membre]) as $l) {
            $vus[$l['media'] . ':' . (int) $l['tmdb_id']] = true;
        }
        return $vus;
    }

    // ---------------------------------------------------------------- écriture

    /**
     * Demande d'ami vers un pseudo.
     * @return array{etat: string, message: string} etat : envoyee (réponse identique, quoi qu'il se passe derrière),
     *   amis (sa demande attendait : acceptée), refuse (soi-même, déjà amis, bloqué par soi, trop de demandes)
     */
    public static function demander(int $membre, string $pseudo): array
    {
        $generique = ['etat' => 'envoyee', 'message' => sprintf(self::ENVOYEE, $pseudo)];
        // Limite comptée avant de chercher le pseudo : même réponse et même coût pour un pseudo qui n'existe pas.
        if (FormGuard::rateLimited('amis-demande', self::DEMANDES_PAR_HEURE * 2, 60) || self::tropParCompte($membre)) {
            return ['etat' => 'refuse', 'message' => self::TROP];
        }
        $autre = self::membre($pseudo);
        if ($autre === null) {
            return $generique;
        }
        $id = $autre['id'];
        if ($id === $membre) {
            return ['etat' => 'refuse', 'message' => 'C\'est ton propre pseudo.'];
        }
        if (self::aBloque($membre, $id)) {
            return ['etat' => 'refuse', 'message' => 'Tu as bloqué ' . $pseudo . '. Débloque-le d\'abord, en bas de cette page.'];
        }
        if (self::aBloque($id, $membre)) {
            return $generique;
        }
        return Db::transaction(static function () use ($membre, $id, $pseudo, $generique): array {
            $lien = self::lien($membre, $id);
            if ($lien === null) {
                try {
                    Db::run('INSERT INTO amities (membre_a, membre_b, demandeur_id, etat, cree_le, maj_le) VALUES (?, ?, ?, ?, ?, ?)',
                        [min($membre, $id), max($membre, $id), $membre, 'attente', now(), now()]);
                } catch (\PDOException) {
                    // Demande croisée au même instant : la ligne existe, rien à ajouter.
                }
                return $generique;
            }
            if ($lien['etat'] === 'acceptee') {
                return ['etat' => 'refuse', 'message' => 'Vous êtes déjà amis, ' . $pseudo . ' et toi.'];
            }
            if ($lien['demandeur_id'] === $id) {
                // Sa demande attendait (ou je l'avais refusée) : la mienne vaut acceptation de mon côté.
                if ($lien['etat'] === 'attente') {
                    Db::run('UPDATE amities SET etat = ?, maj_le = ? WHERE id = ?', ['acceptee', now(), $lien['id']]);
                    return ['etat' => 'amis', 'message' => $pseudo . ' t\'avait déjà demandé : vous êtes amis.'];
                }
                Db::run('UPDATE amities SET demandeur_id = ?, etat = ?, maj_le = ? WHERE id = ?', [$membre, 'attente', now(), $lien['id']]);
                return $generique;
            }
            // Ma demande attend encore, ou elle a été refusée : rien ne change avant le délai, réponse identique.
            if ($lien['etat'] === 'refusee' && $lien['maj_le'] < date('Y-m-d H:i:s', time() - self::DELAI_REFUS_JOURS * 86400)) {
                Db::run('UPDATE amities SET etat = ?, maj_le = ? WHERE id = ?', ['attente', now(), $lien['id']]);
            }
            return $generique;
        });
    }

    /** Accepter ou refuser une demande reçue de $de. @return bool faux si aucune demande de lui n'attend */
    public static function repondre(int $membre, int $de, bool $accepter): bool
    {
        $n = Db::run('UPDATE amities SET etat = ?, maj_le = ? WHERE membre_a = ? AND membre_b = ? AND demandeur_id = ? AND etat = ?',
            [$accepter ? 'acceptee' : 'refusee', now(), min($membre, $de), max($membre, $de), $de, 'attente'])->rowCount();
        return $n === 1;
    }

    /** Retirer un ami : la ligne et les « vu avec » entre vous partent. @return bool faux si vous n'étiez pas amis */
    public static function retirer(int $membre, int $ami): bool
    {
        return Db::transaction(static function () use ($membre, $ami): bool {
            $n = Db::run('DELETE FROM amities WHERE membre_a = ? AND membre_b = ? AND etat = ?', [min($membre, $ami), max($membre, $ami), 'acceptee'])->rowCount();
            if ($n === 1) {
                VuAvec::effacerEntre($membre, $ami);
            }
            return $n === 1;
        });
    }

    /** Bloquer : plus d'amitié ni de demande dans un sens ou dans l'autre, plus de « vu avec », profil invisible. */
    public static function bloquer(int $membre, int $autre): void
    {
        if ($membre === $autre) {
            return;
        }
        Db::transaction(static function () use ($membre, $autre): void {
            Db::run('DELETE FROM amities WHERE membre_a = ? AND membre_b = ?', [min($membre, $autre), max($membre, $autre)]);
            VuAvec::effacerEntre($membre, $autre);
            if (!self::aBloque($membre, $autre)) {
                Db::run('INSERT INTO blocages (membre_id, bloque_id, cree_le) VALUES (?, ?, ?)', [$membre, $autre, now()]);
            }
        });
    }

    /** @return bool faux s'il n'était pas bloqué par ce membre */
    public static function debloquer(int $membre, int $autre): bool
    {
        return Db::run('DELETE FROM blocages WHERE membre_id = ? AND bloque_id = ?', [$membre, $autre])->rowCount() === 1;
    }

    /**
     * Données sociales du membre pour l'export du compte (RGPD art. 15 et 20). Demande envoyée : sans dire si elle a
     * été refusée (son auteur ne l'apprend jamais).
     * @return array<string, mixed>
     */
    public static function exporter(int $membre): array
    {
        $envoyees = Db::run('SELECT m.pseudo, a.cree_le FROM amities a JOIN membres m ON m.id = CASE WHEN a.membre_a = ? THEN a.membre_b ELSE a.membre_a END'
            . ' WHERE (a.membre_a = ? OR a.membre_b = ?) AND a.demandeur_id = ? AND a.etat <> ? ORDER BY a.cree_le', [$membre, $membre, $membre, $membre, 'acceptee'])->fetchAll();
        return [
            'amis' => array_map(static fn (array $a): array => ['pseudo' => $a['pseudo'], 'depuis' => $a['depuis']], self::liste($membre)),
            'demandes_recues' => array_map(static fn (array $a): array => ['pseudo' => $a['pseudo'], 'le' => $a['depuis']], self::recues($membre)),
            'demandes_envoyees' => array_map(static fn (array $l): array => ['pseudo' => (string) $l['pseudo'], 'le' => (string) $l['cree_le']], $envoyees),
            'bloques' => array_map(static fn (array $a): array => ['pseudo' => $a['pseudo'], 'le' => $a['depuis']], self::bloques($membre)),
            'vu_avec' => VuAvec::exporter($membre),
        ];
    }

    // ---------------------------------------------------------------- outils

    /** Limite par compte : passages comptés sous une clé propre au compte, dans la même table que la limite par IP. */
    private static function tropParCompte(int $membre): bool
    {
        $cle = 'compte:' . $membre;
        $n = (int) Db::run('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND ip = ? AND created_at >= ?',
            ['amis-demande-compte', $cle, date('Y-m-d H:i:s', time() - 3600)])->fetchColumn();
        if ($n >= self::DEMANDES_PAR_HEURE) {
            return true;
        }
        Db::run('INSERT INTO rate_limits (bucket, ip, created_at) VALUES (?, ?, ?)', ['amis-demande-compte', $cle, now()]);
        return false;
    }

    /** @param array<string, mixed> $l @return array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string} */
    private static function carte(array $l): array
    {
        return [
            'id' => (int) $l['id'],
            'pseudo' => (string) $l['pseudo'],
            'avatar' => Profil::avatar($l['avatar'] ?? null, (int) $l['id']),
            'visibilite' => Profil::visibilite($l['visibilite'] ?? null),
            'depuis' => (string) $l['maj_le'],
        ];
    }
}
