<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Communaute;

use App\Avis\Avis;
use App\Core\Db;
use App\Core\FormGuard;

/**
 * Signalements et modération du contenu public des membres (règlement sur les services numériques, DSA art. 16 et 17).
 * - Signaler : tout membre qui voit un contenu public d'un autre ; motif en liste blanche, précision facultative
 *   (PRECISION_MAX caractères) ; un signalement par compte et par objet ; limite par compte (PAR_JOUR) et par connexion
 *   (PAR_HEURE_IP, FormGuard).
 * - Décider (administrateur seul : membres.admin = 1, posé par scripts/admin.php) : masquer (raison obligatoire, envoyée
 *   à l'auteur et écrite sur son contenu), garder (signalements classés), rétablir. L'auteur et les membres qui ont
 *   signalé reçoivent la décision par e-mail (Mails).
 * - Journal des décisions en ajout seul (moderation_journal : déclencheurs de la migration 490), identifiants seulement.
 * - Purge (tâche planifiée) : signalements traités 6 mois après la décision, journal après un an.
 */
final class Moderation
{
    public const MOTIFS = [
        'illegal' => 'Contenu illégal',
        'haine' => 'Haine, harcèlement ou menace',
        'choquant' => 'Contenu sexuel ou choquant',
        'spam' => 'Publicité ou spam',
        'personnel' => 'Données personnelles d\'autrui',
        'autre' => 'Autre raison',
    ];
    public const DECISIONS = ['masquer' => 'Masqué', 'garder' => 'Gardé', 'retablir' => 'Rétabli'];
    public const PRECISION_MAX = 300;
    public const RAISON_MAX = 500;
    public const PAR_JOUR = 10;
    public const PAR_HEURE_IP = 10;
    public const TRAITES_JOURS = 183;
    public const JOURNAL_JOURS = 366;

    /** @var array<int, bool> */
    private static array $admins = [];

    /** Vrai si ce compte a le rôle administrateur (colonne membres.admin). */
    public static function estAdmin(int $membre): bool
    {
        if ($membre <= 0) {
            return false;
        }
        return self::$admins[$membre] ??= (int) Db::run('SELECT admin FROM membres WHERE id = ? AND confirme_le IS NOT NULL', [$membre])->fetchColumn() === 1;
    }

    /** Rôle posé ou retiré (scripts/admin.php seulement). Vrai si un compte confirmé de ce pseudo existe. */
    public static function poserAdmin(string $pseudo, bool $admin): bool
    {
        self::$admins = [];
        return Db::run('UPDATE membres SET admin = ? WHERE pseudo = ? AND confirme_le IS NOT NULL', [$admin ? 1 : 0, $pseudo])->rowCount() === 1;
    }

    // ---------------------------------------------------------------- signaler

    public static function dejaSignale(int $membre, string $sorte, int $id): bool
    {
        return Db::run('SELECT 1 FROM signalements WHERE membre_id = ? AND sorte = ? AND objet_id = ?', [$membre, $sorte, $id])->fetchColumn() !== false;
    }

    /** @return array{etat: string, message: string} etat : ok, erreur, deja, limite, refuse, introuvable */
    public static function signaler(int $membre, string $sorte, int $id, mixed $motif, mixed $precision): array
    {
        $objet = Objets::decrire($sorte, $id, $membre);
        if ($objet === null) {
            return ['etat' => 'introuvable', 'message' => 'Ce contenu n\'existe pas, ou il ne t\'est pas ouvert.'];
        }
        if ($objet['auteur'] === $membre || $objet['auteur'] === null || !$objet['public'] || $objet['masque']) {
            return ['etat' => 'refuse', 'message' => 'Seul le contenu public d\'un autre membre se signale.'];
        }
        if (!is_string($motif) || !isset(self::MOTIFS[$motif])) {
            return ['etat' => 'erreur', 'message' => 'Choisis le motif du signalement.'];
        }
        $p = Avis::nettoyer(is_string($precision) ? $precision : '', self::PRECISION_MAX, false);
        if ($p['erreur'] !== null) {
            return ['etat' => 'erreur', 'message' => $p['erreur']];
        }
        if (self::dejaSignale($membre, $sorte, $id)) {
            return ['etat' => 'deja', 'message' => 'Tu as déjà signalé ' . self::ce($sorte) . '. Kinzo s\'en occupe.'];
        }
        $jour = (int) Db::run('SELECT COUNT(*) FROM signalements WHERE membre_id = ? AND cree_le >= ?', [$membre, date('Y-m-d H:i:s', time() - 86400)])->fetchColumn();
        if ($jour >= self::PAR_JOUR || FormGuard::rateLimited('signalement', self::PAR_HEURE_IP, 60)) {
            return ['etat' => 'limite', 'message' => 'Beaucoup de signalements d\'un coup : réessaie plus tard, ou écris à ' . (string) config('legal.email', 'Kinzo') . '.'];
        }
        try {
            Db::insert('INSERT INTO signalements (membre_id, sorte, objet_id, auteur_id, motif, precision_texte, etat, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$membre, $sorte, $id, (int) $objet['auteur'], $motif, $p['texte'], 'ouvert', now()]);
        } catch (\PDOException) {
            // Deux envois simultanés : la contrainte d'unicité a gardé le premier.
            return ['etat' => 'deja', 'message' => 'Tu as déjà signalé ' . self::ce($sorte) . '. Kinzo s\'en occupe.'];
        }
        return ['etat' => 'ok', 'message' => 'Signalement envoyé. Merci : tu recevras la décision par e-mail.'];
    }

    // ---------------------------------------------------------------- administrer

    /**
     * Contenus qui ont des signalements ouverts, le plus anciennement signalé d'abord, avec leurs signalements.
     * Un contenu disparu entre-temps (liste supprimée) n'a plus de signalement (Objets::oublier).
     * @return list<array{objet: array<string, mixed>, signalements: list<array<string, mixed>>}>
     */
    public static function ouverts(int $admin): array
    {
        $lignes = Db::run('SELECT s.*, m.pseudo FROM signalements s JOIN membres m ON m.id = s.membre_id WHERE s.etat = ? ORDER BY s.cree_le, s.id', ['ouvert'])->fetchAll();
        $groupes = [];
        foreach ($lignes as $l) {
            $cle = $l['sorte'] . ':' . $l['objet_id'];
            $groupes[$cle][] = [
                'id' => (int) $l['id'], 'pseudo' => (string) $l['pseudo'], 'motif' => (string) $l['motif'],
                'precision' => is_string($l['precision_texte']) ? $l['precision_texte'] : null, 'cree_le' => (string) $l['cree_le'],
            ];
        }
        $sortie = [];
        foreach ($groupes as $cle => $signalements) {
            [$sorte, $id] = explode(':', $cle);
            $objet = Objets::decrire($sorte, (int) $id, $admin);
            if ($objet !== null) {
                $sortie[] = ['objet' => $objet, 'signalements' => $signalements];
            }
        }
        return $sortie;
    }

    /** @return list<array<string, mixed>> contenus masqués (description vue par l'administrateur) */
    public static function masques(int $admin): array
    {
        $sortie = [];
        foreach (Objets::masques() as $m) {
            $o = Objets::decrire($m['sorte'], $m['id'], $admin);
            if ($o !== null) {
                $sortie[] = $o;
            }
        }
        return $sortie;
    }

    /**
     * Décision de l'administrateur sur un objet. masquer : raison obligatoire (RAISON_MAX), contenu masqué, signalements
     * ouverts notés « masque » ; garder : signalements ouverts notés « garde » ; rétablir : masque levé. Une ligne au
     * journal, puis les e-mails (auteur ; membres qui avaient signalé) mis en file après l'écriture.
     * @return array{etat: string, message: string}
     */
    public static function decider(int $admin, string $sorte, int $id, mixed $decision, mixed $raison): array
    {
        if (!self::estAdmin($admin)) {
            return ['etat' => 'introuvable', 'message' => 'Page introuvable.'];
        }
        if (!is_string($decision) || !isset(self::DECISIONS[$decision])) {
            return ['etat' => 'erreur', 'message' => 'Décision inconnue. Recharge la page.'];
        }
        $r = Avis::nettoyer(is_string($raison) ? $raison : '', self::RAISON_MAX, false);
        if ($r['erreur'] !== null) {
            return ['etat' => 'erreur', 'message' => $r['erreur']];
        }
        if ($decision === 'masquer' && $r['texte'] === null) {
            return ['etat' => 'erreur', 'message' => 'Écris la raison du masquage : elle est envoyée à l\'auteur.'];
        }
        $objet = Objets::decrire($sorte, $id, $admin);
        if ($objet === null || $objet['auteur'] === null) {
            return ['etat' => 'introuvable', 'message' => 'Ce contenu n\'existe plus.'];
        }
        $signaleurs = [];
        $fait = Db::transaction(static function () use ($admin, $sorte, $id, $decision, $r, $objet, &$signaleurs): bool {
            $ouverts = Db::run('SELECT s.id, m.email, m.pseudo FROM signalements s JOIN membres m ON m.id = s.membre_id WHERE s.sorte = ? AND s.objet_id = ? AND s.etat = ?', [$sorte, $id, 'ouvert'])->fetchAll();
            $ok = match ($decision) {
                'masquer' => Objets::masquer($sorte, $id, (string) $r['texte']),
                'retablir' => Objets::retablir($sorte, $id),
                default => $ouverts !== [],
            };
            if (!$ok) {
                return false;
            }
            if ($decision !== 'retablir' && $ouverts !== []) {
                Db::run('UPDATE signalements SET etat = ?, traite_le = ? WHERE sorte = ? AND objet_id = ? AND etat = ?', [$decision === 'masquer' ? 'masque' : 'garde', now(), $sorte, $id, 'ouvert']);
                $signaleurs = $ouverts;
            }
            Db::run('INSERT INTO moderation_journal (cree_le, admin_id, sorte, objet_id, auteur_id, decision, raison, signalements) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [now(), $admin, $sorte, $id, (int) $objet['auteur'], $decision, $r['texte'], count($ouverts)]);
            return true;
        });
        if (!$fait) {
            return ['etat' => 'refuse', 'message' => match ($decision) {
                'masquer' => 'Ce contenu est déjà masqué.',
                'retablir' => 'Ce contenu n\'est pas masqué.',
                default => 'Plus aucun signalement ouvert sur ce contenu.',
            }];
        }
        $auteur = Db::run('SELECT email, pseudo FROM membres WHERE id = ?', [(int) $objet['auteur']])->fetch();
        if ($auteur && $decision !== 'garder') {
            Mails::auteur((string) $auteur['email'], (string) $auteur['pseudo'], $objet, $decision, $r['texte']);
        }
        foreach ($signaleurs as $s) {
            Mails::signaleur((string) $s['email'], (string) $s['pseudo'], $objet, $decision);
        }
        return ['etat' => 'ok', 'message' => match ($decision) {
            'masquer' => '« ' . $objet['nom'] . ' » est masqué. Son auteur a reçu la raison.',
            'retablir' => '« ' . $objet['nom'] . ' » est de nouveau visible. Son auteur est prévenu.',
            default => '« ' . $objet['nom'] . ' » reste en ligne : signalements classés.',
        }];
    }

    /** @return list<array<string, mixed>> dernières décisions, la plus récente d'abord */
    public static function journal(int $nombre = 20): array
    {
        return array_map(static fn (array $l): array => [
            'cree_le' => (string) $l['cree_le'], 'sorte' => (string) $l['sorte'], 'objet_id' => (int) $l['objet_id'], 'auteur_id' => (int) $l['auteur_id'],
            'admin_id' => (int) $l['admin_id'], 'decision' => (string) $l['decision'], 'raison' => $l['raison'], 'signalements' => (int) $l['signalements'],
        ], Db::run('SELECT * FROM moderation_journal ORDER BY cree_le DESC, id DESC LIMIT ' . max(1, $nombre))->fetchAll());
    }

    /** Tâche planifiée : signalements traités depuis plus de 6 mois, journal de plus d'un an. Lignes supprimées. */
    public static function purger(): int
    {
        $n = Db::run('DELETE FROM signalements WHERE etat <> ? AND traite_le < ?', ['ouvert', date('Y-m-d H:i:s', time() - self::TRAITES_JOURS * 86400)])->rowCount();
        return $n + Db::run('DELETE FROM moderation_journal WHERE cree_le < ?', [date('Y-m-d H:i:s', time() - self::JOURNAL_JOURS * 86400)])->rowCount();
    }

    /** @return list<array<string, mixed>> export du compte : ses signalements */
    public static function exporter(int $membre): array
    {
        return array_map(static fn (array $l): array => ['sorte' => (string) $l['sorte'], 'objet_id' => (int) $l['objet_id'], 'motif' => (string) $l['motif'],
            'precision' => $l['precision_texte'], 'etat' => (string) $l['etat'], 'cree_le' => (string) $l['cree_le'], 'traite_le' => $l['traite_le']],
            Db::run('SELECT * FROM signalements WHERE membre_id = ? ORDER BY cree_le', [$membre])->fetchAll());
    }

    /** « cette liste », « ce défi ». */
    public static function ce(string $sorte): string
    {
        return match ($sorte) {
            'liste' => 'cette liste',
            'defi' => 'ce défi',
            'avis' => 'cet avis',
            default => 'ce contenu',
        };
    }
}
