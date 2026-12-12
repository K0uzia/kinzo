<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;
use App\Core\FormGuard;
use App\Membre\Inactifs;
use App\Membre\Jetons;
use App\Membre\MembreAuth;
use App\Membre\MembreMails;
use App\Membre\Profil;

/**
 * Membres de l'administration (décisions du 2026-12-11 et du 2026-12-12) : la liste des comptes et l'aide à un membre
 * qui l'a demandé, sans jamais voir son contenu.
 * - Liste (sections/admin-liste, sections/admin-adherents) : les plus récents d'abord, segments, tri en liste blanche,
 *   pagination ; adresse toujours masquée ; aucun export.
 * - Recherche par début de pseudo (adresse de page, le pseudo est public) ou par adresse entière et exacte (POST, limite
 *   de débit, journal : une adresse n'entre jamais dans une adresse de page).
 * - Fiche : état du compte (dates exactes d'inscription, de confirmation et de dernière connexion, adresse masquée),
 *   jamais son journal, ses notes, ses listes ni ses amis.
 * - Actions : renvoyer le lien de confirmation, envoyer un lien de nouveau mot de passe (le membre choisit son mot de
 *   passe : l'administrateur n'en fixe jamais), supprimer un compte à la demande écrite du membre par le même chemin que
 *   sa propre suppression (MembreAuth::effacer). Liens par la file d'envoi (MembreMails : APP_URL, jamais l'en-tête Host),
 *   un seul par compte et par type à la fois (Jetons::emettreSiLibre : un double clic n'envoie qu'un e-mail).
 * Chaque action est notée au journal (numéro du compte seulement).
 */
final class Membres
{
    public const AUCUN = 'Aucun compte ne correspond.';

    /**
     * Totaux de la page Membres (et du tableau de bord).
     * @return array{confirmes: int, attente: int, actifs7: int, actifs30: int, semaine: int, avertis: ?int, ceMois: ?int}
     */
    public static function chiffres(): array
    {
        $depuis = static fn (int $jours): string => date('Y-m-d H:i:s', time() - $jours * 86400);
        $n = static fn (string $sql, array $p = []): int => (int) Db::run($sql, $p)->fetchColumn();
        $c = [
            'confirmes' => $n('SELECT COUNT(*) FROM membres WHERE confirme_le IS NOT NULL'),
            'attente' => $n('SELECT COUNT(*) FROM membres WHERE confirme_le IS NULL'),
            'actifs7' => $n('SELECT COUNT(*) FROM membres WHERE confirme_le IS NOT NULL AND derniere_connexion >= ?', [$depuis(7)]),
            'actifs30' => $n('SELECT COUNT(*) FROM membres WHERE confirme_le IS NOT NULL AND derniere_connexion >= ?', [$depuis(30)]),
            'semaine' => $n('SELECT COUNT(*) FROM membres WHERE cree_le >= ?', [$depuis(7)]),
            'avertis' => null,
            'ceMois' => null,
        ];
        if (Inactifs::actif()) {
            $avertis = Db::run('SELECT COALESCE(derniere_connexion, cree_le) AS reference, inactif_averti_le FROM membres WHERE confirme_le IS NOT NULL AND inactif_averti_le IS NOT NULL')->fetchAll();
            $c['avertis'] = count($avertis);
            $finMois = date('Y-m-t 23:59:59');
            $c['ceMois'] = count(array_filter($avertis, static fn (array $m): bool => self::suppressionPrevue((string) $m['reference'], (string) $m['inactif_averti_le']) <= $finMois));
        }
        return $c;
    }

    /** Segments de la liste : clé => libellé (moins de 7 : boutons visibles). */
    public const SEGMENTS = ['tous' => 'Tous', 'confirmes' => 'Confirmés', 'attente' => 'En attente', 'avertis' => 'Avertis', 'bloques' => 'Bloqués'];

    /** Colonnes triables (liste blanche) : clé => [colonne SQL, sens par défaut]. */
    public const TRIS = ['inscrit' => ['cree_le', 'desc'], 'pseudo' => ['pseudo', 'asc'], 'confirme' => ['confirme_le', 'desc'], 'connexion' => ['derniere_connexion', 'desc']];

    /** Début de pseudo cherché (« to », « @To ») ramené à sa forme de pseudo, sinon null. */
    public static function prefixe(string $saisie): ?string
    {
        $p = strtolower(ltrim(trim($saisie), '@'));
        return preg_match('/^[a-z0-9_]{1,20}$/', $p) === 1 ? $p : null;
    }

    /**
     * Liste des comptes (sections/admin-liste) : segment, début de pseudo, tri de la liste blanche, page. Jamais l'adresse
     * en clair (masquée ici), ni le contenu du membre. $q null : pas de recherche ; $q faux (saisie illisible) : aucun
     * résultat.
     * @return array{lignes: list<array{id: int, pseudo: string, adresse: string, inscrit: string, confirme: ?string, connexion: ?string, bloque: bool, averti: bool, admin: bool}>, total: int, comptes: array<string, int>, pages: int, page: int}
     */
    public static function lister(string $segment = 'tous', string|false|null $q = null, string $tri = 'inscrit', ?string $sens = null, int $page = 1, int $parPage = 25): array
    {
        $segment = isset(self::SEGMENTS[$segment]) ? $segment : 'tous';
        $tri = isset(self::TRIS[$tri]) ? $tri : 'inscrit';
        $sens = in_array($sens, ['asc', 'desc'], true) ? $sens : self::TRIS[$tri][1];
        $parPage = max(1, min(100, $parPage));
        $averti = Inactifs::actif();
        $maintenant = now();
        $conditions = [
            'tous' => '1 = 1',
            'confirmes' => 'confirme_le IS NOT NULL',
            'attente' => 'confirme_le IS NULL',
            'avertis' => $averti ? 'inactif_averti_le IS NOT NULL' : '1 = 0',
            'bloques' => 'bloque_jusqua IS NOT NULL AND bloque_jusqua > ?',
        ];
        $base = '1 = 1';
        $params = [];
        if ($q === false) {
            $base = '1 = 0';
        } elseif ($q !== null) {
            $base = "pseudo LIKE ? ESCAPE '!'";
            $params[] = strtr($q, ['!' => '!!', '_' => '!_', '%' => '!%']) . '%';
        }
        $comptes = [];
        foreach ($conditions as $cle => $sql) {
            $comptes[$cle] = (int) Db::run("SELECT COUNT(*) FROM membres WHERE $base AND $sql", $cle === 'bloques' ? [...$params, $maintenant] : $params)->fetchColumn();
        }
        $total = $comptes[$segment];
        $pages = max(1, (int) ceil($total / $parPage));
        $page = max(1, min($page, $pages));
        $colonne = self::TRIS[$tri][0];
        $ordre = $colonne . ' ' . strtoupper($sens) . ($tri === 'pseudo' ? '' : ', id ' . strtoupper($sens));
        $champs = 'id, pseudo, email, cree_le, confirme_le, derniere_connexion, bloque_jusqua, admin' . ($averti ? ', inactif_averti_le' : '');
        $rows = Db::run("SELECT $champs FROM membres WHERE $base AND " . $conditions[$segment] . " ORDER BY $ordre LIMIT " . $parPage . ' OFFSET ' . (($page - 1) * $parPage),
            $segment === 'bloques' ? [...$params, $maintenant] : $params)->fetchAll();
        $lignes = array_map(static fn (array $m): array => [
            'id' => (int) $m['id'],
            'pseudo' => (string) $m['pseudo'],
            'adresse' => Masque::email((string) $m['email']),
            'inscrit' => (string) $m['cree_le'],
            'confirme' => $m['confirme_le'] !== null ? (string) $m['confirme_le'] : null,
            'connexion' => $m['derniere_connexion'] !== null ? (string) $m['derniere_connexion'] : null,
            'bloque' => $m['bloque_jusqua'] !== null && (string) $m['bloque_jusqua'] > $maintenant,
            'averti' => isset($m['inactif_averti_le']) && $m['inactif_averti_le'] !== null,
            'admin' => (int) $m['admin'] === 1,
        ], $rows);
        return ['lignes' => $lignes, 'total' => $total, 'comptes' => $comptes, 'pages' => $pages, 'page' => $page];
    }

    /**
     * Compte trouvé par pseudo exact (« tom » ou « @tom ») ou par adresse entière et exacte. Une adresse coûte un passage de
     * la limite de débit et une ligne au journal ; au-delà de la limite, null comme un compte absent, et $limite vrai.
     * @return ?string pseudo du compte trouvé
     */
    public static function chercher(int $admin, string $saisie, bool &$limite = false): ?string
    {
        $saisie = trim($saisie);
        $limite = false;
        if ($saisie === '' || strlen($saisie) > 190) {
            return null;
        }
        // « @tom » est un pseudo ; une arobase après le premier caractère, une adresse.
        if (strpos($saisie, '@', 1) === false) {
            $pseudo = strtolower(ltrim($saisie, '@'));
            if (preg_match('/^[a-z0-9_]{3,20}$/', $pseudo) !== 1) {
                return null;
            }
            $trouve = Db::run('SELECT pseudo FROM membres WHERE pseudo = ?', [$pseudo])->fetchColumn();
            return $trouve !== false ? (string) $trouve : null;
        }
        if (FormGuard::rateLimited('admin-recherche-adresse-' . $admin, (int) config('admin.recherches_adresse', 10), (int) config('admin.recherches_minutes', 15))) {
            $limite = true;
            return null;
        }
        $email = MembreAuth::adresse($saisie);
        $m = $email !== null ? Db::run('SELECT id, pseudo FROM membres WHERE email = ?', [$email])->fetch() : false;
        Journal::ecrire($admin, 'membres.recherche', $m ? 'compte' : null, $m ? (int) $m['id'] : null, $m !== false, $m ? null : 'aucun compte');
        return $m ? (string) $m['pseudo'] : null;
    }

    /**
     * Fiche d'un compte, sans son contenu : rien du journal, des listes, des amis ; adresse masquée.
     * @return ?array{id: int, pseudo: string, avatar: string, adresse: string, inscrit: string, confirme: bool, confirmeLe: ?string, connexion: ?string, bloque: ?string, averti: ?string, suppression: ?string, admin: bool}
     */
    public static function fiche(string $pseudo): ?array
    {
        if (preg_match('/^[a-z0-9_]{3,20}$/', $pseudo) !== 1) {
            return null;
        }
        $colonnes = 'id, pseudo, avatar, email, cree_le, confirme_le, derniere_connexion, bloque_jusqua, admin' . (Inactifs::actif() ? ', inactif_averti_le' : '');
        $m = Db::run("SELECT $colonnes FROM membres WHERE pseudo = ?", [$pseudo])->fetch();
        if ($m === false) {
            return null;
        }
        $averti = isset($m['inactif_averti_le']) ? (string) $m['inactif_averti_le'] : null;
        return [
            'id' => (int) $m['id'],
            'pseudo' => (string) $m['pseudo'],
            'avatar' => Profil::avatar($m['avatar'] ?? null, (int) $m['id']),
            'adresse' => Masque::email((string) $m['email']),
            'inscrit' => (string) $m['cree_le'],
            'confirme' => $m['confirme_le'] !== null,
            'confirmeLe' => $m['confirme_le'] !== null ? (string) $m['confirme_le'] : null,
            'connexion' => $m['derniere_connexion'] !== null ? (string) $m['derniere_connexion'] : null,
            'bloque' => $m['bloque_jusqua'] !== null && (string) $m['bloque_jusqua'] > now() ? (string) $m['bloque_jusqua'] : null,
            'averti' => $averti,
            'suppression' => $averti !== null ? self::suppressionPrevue((string) ($m['derniere_connexion'] ?? $m['cree_le']), $averti) : null,
            'admin' => (int) $m['admin'] === 1,
        ];
    }

    /**
     * Renvoie le lien de confirmation (compte non confirmé) ou envoie un lien de nouveau mot de passe.
     * @param 'confirmation'|'reinitialisation' $type
     * @return 'ok'|'confirme'|'recent'|'sans-adresse'|'introuvable'
     */
    public static function envoyerLien(int $admin, int $id, string $type): string
    {
        $action = $type === 'confirmation' ? 'membres.confirmation' : 'membres.mot-de-passe';
        $m = Db::run('SELECT id, email, pseudo, confirme_le FROM membres WHERE id = ?', [$id])->fetch();
        $r = match (true) {
            $m === false => 'introuvable',
            $type === 'confirmation' && $m['confirme_le'] !== null => 'confirme',
            MembreMails::urlPublique() === null => 'sans-adresse',
            default => null,
        };
        if ($r === null) {
            $minutes = $type === 'confirmation' ? (int) config('membres.confirmation_minutes', 2880) : (int) config('membres.reinitialisation_minutes', 60);
            $jeton = Jetons::emettreSiLibre($id, $type, $minutes, (int) config('admin.lien_secondes', 120));
            if ($jeton === null) {
                $r = 'recent';
            } else {
                $type === 'confirmation'
                    ? MembreMails::confirmation((string) $m['email'], (string) $m['pseudo'], $jeton)
                    : MembreMails::reinitialisation((string) $m['email'], $jeton);
                $r = 'ok';
            }
        }
        Journal::ecrire($admin, $action, 'compte', $m !== false ? $id : null, $r === 'ok', match ($r) {
            'ok' => null,
            'confirme' => 'compte déjà confirmé',
            'recent' => 'un lien de ce type vient de partir',
            'sans-adresse' => 'adresse du site (APP_URL) absente',
            default => 'compte introuvable',
        });
        return $r;
    }

    /**
     * Suppression à la demande écrite du membre : pseudo retapé à l'identique, date de la demande (pas dans le futur, pas
     * avant l'inscription), jamais un compte administrateur, blocages des autres modules respectés ; puis même chemin que la
     * suppression par le membre (effacement en une transaction, e-mail « Ton compte est supprimé »). Une ligne au journal,
     * réussie ou non.
     * @return array{ok: bool, erreurs: array<string, string>}
     */
    public static function supprimer(int $admin, int $id, string $pseudoSaisi, string $demandeLe): array
    {
        $m = Db::run('SELECT id, email, pseudo, cree_le, admin FROM membres WHERE id = ?', [$id])->fetch();
        $erreurs = [];
        if ($m === false) {
            $erreurs['_'] = 'Ce compte n\'existe plus.';
        } elseif ((int) $m['admin'] === 1) {
            $erreurs['_'] = 'Un compte administrateur ne se supprime pas d\'ici.';
        } else {
            if (trim($pseudoSaisi) !== (string) $m['pseudo']) {
                $erreurs['pseudo'] = 'Tape le pseudo exact du compte (' . $m['pseudo'] . ').';
            }
            $jour = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($demandeLe));
            if ($jour === false || $jour->format('Y-m-d') !== trim($demandeLe)) {
                $erreurs['demande_le'] = 'Indique la date de la demande écrite du membre (jour, mois, année).';
            } elseif ($jour->format('Y-m-d') > date('Y-m-d')) {
                $erreurs['demande_le'] = 'Cette date est dans le futur.';
            } elseif ($jour->format('Y-m-d') < substr((string) $m['cree_le'], 0, 10)) {
                $erreurs['demande_le'] = 'Cette date est avant la création du compte.';
            }
            if ($erreurs === []) {
                $raison = MembreAuth::blocage($id);
                if ($raison !== null) {
                    $erreurs['_'] = $raison;
                }
            }
        }
        if ($erreurs !== []) {
            Journal::ecrire($admin, 'membres.suppression', 'compte', $m !== false ? $id : null, false, match (true) {
                $m === false => 'compte introuvable',
                (int) $m['admin'] === 1 => 'compte administrateur',
                isset($erreurs['pseudo']) => 'pseudo retapé différent',
                isset($erreurs['demande_le']) => 'date de la demande invalide',
                default => 'suppression bloquée par un module',
            });
            return ['ok' => false, 'erreurs' => $erreurs];
        }
        // Relu dans la transaction : un compte devenu administrateur entre-temps n'est pas effacé.
        $encore = static fn (): bool => Db::run('SELECT 1 FROM membres WHERE id = ? AND admin = 0', [$id])->fetchColumn() !== false;
        if (!MembreAuth::effacer($id, $encore)) {
            Journal::ecrire($admin, 'membres.suppression', 'compte', $id, false, 'compte déjà supprimé');
            return ['ok' => false, 'erreurs' => ['_' => 'Ce compte n\'existe plus.']];
        }
        MembreMails::suppression((string) $m['email']);
        Journal::ecrire($admin, 'membres.suppression', 'compte', $id, true, 'demande écrite du ' . trim($demandeLe));
        return ['ok' => true, 'erreurs' => []];
    }

    /** Pseudos des comptes encore présents, pour les rappeler à côté de leur numéro (journal). @param list<int> $ids @return array<int, string> */
    public static function pseudos(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $i): bool => $i > 0)));
        if ($ids === []) {
            return [];
        }
        $rows = Db::run('SELECT id, pseudo FROM membres WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids)->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = (string) $r['pseudo'];
        }
        return $out;
    }

    /** Jour de suppression d'un compte averti : fin de l'inactivité permise, et jamais avant la fin du préavis (Inactifs). */
    private static function suppressionPrevue(string $reference, string $averti): string
    {
        $mois = max(1, (int) config('membres.inactifs_mois', 36));
        $preavis = max(1, (int) config('membres.inactifs_preavis_jours', 30));
        $fin = (new \DateTimeImmutable($reference))->modify("+$mois months");
        $finPreavis = (new \DateTimeImmutable($averti))->modify("+$preavis days");
        return max($fin, $finPreavis)->format('Y-m-d H:i:s');
    }
}
