<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;
use App\Core\Request;

/**
 * Journal de l'administration (table admin_journal, migration 600), en ajout seul : chaque entrée dans l'administration,
 * chaque code refusé, chaque action sur les e-mails, la sécurité ou un compte de membre. Identifiants seulement (compte administrateur,
 * sorte et numéro de l'objet), IP masquée, cause filtrée (Masque::texte) : jamais d'adresse, de pseudo, de jeton ni de
 * corps d'e-mail (RGPD art. 5, 1, c). Lu avec les décisions de modération (moderation_journal), gardé un an.
 * Repris de modules/journal-ajout-seul (déclencheurs, filtre à l'écriture) et de sections/admin-journal (lecture
 * filtrée par l'adresse, une carte par jour).
 */
final class Journal
{
    /** Actions et leur libellé ; la catégorie est le préfixe avant le point. */
    public const ACTIONS = [
        'acces.entree' => 'Entrée dans l\'administration',
        'acces.code-refuse' => 'Code refusé',
        'acces.trop-essais' => 'Trop d\'essais de code',
        'acces.secours' => 'Code de secours utilisé',
        'acces.sortie' => 'Sortie de l\'administration',
        'securite.mot-de-passe-refuse' => 'Mot de passe refusé',
        'securite.enrolement' => 'Second facteur activé',
        'securite.codes' => 'Nouveaux codes de secours',
        'securite.remise-a-zero' => 'Second facteur remis à zéro',
        'emails.test' => 'Connexion d\'envoi testée',
        'emails.essai' => 'E-mail d\'essai',
        'emails.relance' => 'E-mail relancé',
        'emails.retrait' => 'E-mail retiré',
        'emails.plafond' => 'Plafond d\'envoi changé',
        'emails.reglages' => 'Réglages d\'envoi enregistrés',
        'emails.reglages-effaces' => 'Réglages d\'envoi effacés',
        'emails.resume' => 'Résumé des alertes envoyé',
        'membres.recherche' => 'Compte cherché par adresse',
        'membres.confirmation' => 'Lien de confirmation renvoyé',
        'membres.mot-de-passe' => 'Lien de mot de passe envoyé',
        'membres.suppression' => 'Suppression d\'un compte à sa demande',
        'systeme.sauvegarde' => 'Sauvegarde faite à la main',
        'systeme.verification' => 'Sauvegarde vérifiée à la main',
        'systeme.tache' => 'Tâche planifiée lancée à la main',
        'systeme.tmdb' => 'Fiches TMDB rafraîchies à la main',
        'systeme.imports' => 'Imports bloqués repris',
        'systeme.dns' => 'DNS de la messagerie relu',
        'systeme.cles' => 'Clés des notifications créées',
        'systeme.mandataires' => 'Mandataires de confiance changés',
        'systeme.migrations' => 'Migrations appliquées',
    ];

    /** Filtres de la page (moins de 7 : boutons visibles). */
    public const FILTRES = ['tout' => 'Tout', 'acces' => 'Accès', 'emails' => 'E-mails', 'membres' => 'Membres', 'systeme' => 'Système', 'moderation' => 'Modération'];
    public const PERIODES = ['7' => '7 jours', '30' => '30 jours', 'tout' => 'Tout'];

    /** Sortes d'objet permises (liste blanche). */
    public const SORTES = ['message', 'compte', 'reglage', 'liste', 'defi', 'avis'];

    private const MODERATION = ['masquer' => 'Contenu masqué', 'garder' => 'Contenu gardé', 'retablir' => 'Contenu rétabli'];

    /**
     * Une ligne de plus. Une écriture qui échoue lève une exception (jamais avalée : une action non journalisée ne passe pas).
     * @param ?int $admin compte administrateur (null : tâche planifiée)
     */
    public static function ecrire(?int $admin, string $action, ?string $sorte = null, ?int $objet = null, bool $reussi = true, ?string $cause = null, bool $avecIp = true): void
    {
        if (!isset(self::ACTIONS[$action])) {
            throw new \InvalidArgumentException('Action de journal inconnue : ' . $action);
        }
        if ($sorte !== null && !in_array($sorte, self::SORTES, true)) {
            throw new \InvalidArgumentException('Sorte d\'objet inconnue : ' . $sorte);
        }
        Db::run(
            'INSERT INTO admin_journal (cree_le, admin_id, action, objet_sorte, objet_id, resultat, cause, ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [now(), $admin, $action, $sorte, $objet, $reussi ? 'reussi' : 'echec', $cause !== null && $cause !== '' ? Masque::texte($cause) : null,
                $avecIp && (string) ($_SERVER['REMOTE_ADDR'] ?? '') !== '' ? Masque::ip(Request::ip()) : null]
        );
    }

    /**
     * Entrées filtrées, les plus récentes d'abord, décisions de modération comprises. $resultat : « reussi » ou « echec » ;
     * $objet : [sorte, numéro] (« compte 9 »), sorte de la liste blanche SORTES seulement.
     * @param ?array{0: string, 1: int} $objet
     * @return array{lignes: list<array{date: string, action: string, libelle: string, categorie: string, sorte: ?string, objet: ?int, reussi: bool, cause: ?string, ip: ?string}>, total: int}
     */
    public static function lire(string $filtre = 'tout', string $periode = '30', int $page = 1, ?int $parPage = null, ?string $resultat = null, ?array $objet = null): array
    {
        $parPage ??= (int) config('admin.journal_par_page', 50);
        $filtre = isset(self::FILTRES[$filtre]) ? $filtre : 'tout';
        $depuis = $periode === 'tout' || !isset(self::PERIODES[$periode]) ? '0000-00-00 00:00:00' : date('Y-m-d H:i:s', time() - (int) $periode * 86400);
        $parties = [];
        $params = [];
        if ($filtre !== 'moderation') {
            $sql = 'SELECT cree_le, action, objet_sorte AS sorte, objet_id AS objet, resultat, cause, ip, id, 0 AS moderation FROM admin_journal WHERE cree_le >= ?';
            $params[] = $depuis;
            if ($filtre === 'acces') {
                $sql .= ' AND (action LIKE ? OR action LIKE ?)';
                array_push($params, 'acces.%', 'securite.%');
            } elseif (in_array($filtre, ['emails', 'membres', 'systeme'], true)) {
                $sql .= ' AND action LIKE ?';
                $params[] = $filtre . '.%';
            }
            if ($resultat !== null) {
                $sql .= ' AND resultat = ?';
                $params[] = $resultat;
            }
            if ($objet !== null) {
                $sql .= ' AND objet_sorte = ? AND objet_id = ?';
                array_push($params, $objet[0], $objet[1]);
            }
            $parties[] = $sql;
        }
        if (in_array($filtre, ['tout', 'moderation'], true) && $resultat !== 'echec' && ($objet === null || in_array($objet[0], ['liste', 'defi', 'avis'], true)) && \App\Communaute\Blocs::actif()) {
            $sql = 'SELECT cree_le, decision AS action, sorte, objet_id AS objet, ? AS resultat, NULL AS cause, NULL AS ip, id, 1 AS moderation FROM moderation_journal WHERE cree_le >= ?';
            array_push($params, 'reussi', $depuis);
            if ($objet !== null) {
                $sql .= ' AND sorte = ? AND objet_id = ?';
                array_push($params, $objet[0], $objet[1]);
            }
            $parties[] = $sql;
        }
        if ($parties === []) {
            return ['lignes' => [], 'total' => 0];
        }
        $union = implode(' UNION ALL ', $parties);
        $total = (int) Db::run('SELECT COUNT(*) FROM (' . $union . ') j', $params)->fetchColumn();
        $offset = max(0, ($page - 1) * $parPage);
        $rows = Db::run('SELECT * FROM (' . $union . ') j ORDER BY cree_le DESC, id DESC LIMIT ' . (int) $parPage . ' OFFSET ' . (int) $offset, $params)->fetchAll();
        $lignes = [];
        foreach ($rows as $r) {
            $moderation = (int) $r['moderation'] === 1;
            $action = (string) $r['action'];
            $lignes[] = [
                'date' => (string) $r['cree_le'],
                'action' => $moderation ? 'moderation.' . $action : $action,
                'libelle' => $moderation ? (self::MODERATION[$action] ?? 'Décision de modération') : (self::ACTIONS[$action] ?? $action),
                'categorie' => $moderation ? 'moderation' : match (strstr($action, '.', true)) {
                    'emails' => 'emails', 'membres' => 'membres', 'systeme' => 'systeme', default => 'acces',
                },
                'sorte' => $r['sorte'] !== null ? (string) $r['sorte'] : null,
                'objet' => $r['objet'] !== null ? (int) $r['objet'] : null,
                'reussi' => $r['resultat'] === 'reussi',
                'cause' => $r['cause'] !== null ? (string) $r['cause'] : null,
                'ip' => $r['ip'] !== null ? (string) $r['ip'] : null,
            ];
        }
        return ['lignes' => $lignes, 'total' => $total];
    }

    /** @return list<array<string, mixed>> les $n dernières entrées (accueil, Sécurité) */
    public static function dernieres(int $n = 5, string $filtre = 'tout'): array
    {
        return self::lire($filtre, 'tout', 1, $n)['lignes'];
    }

    /** Dernières entrées dans l'administration d'un compte (date, IP masquée). @return list<array{cree_le: string, ip: ?string}> */
    public static function entrees(int $admin, int $n = 5): array
    {
        return Db::run('SELECT cree_le, ip FROM admin_journal WHERE admin_id = ? AND action = ? ORDER BY cree_le DESC, id DESC LIMIT ' . max(1, $n), [$admin, 'acces.entree'])->fetchAll();
    }

    /** Entrées de plus d'un an (config admin.journal_jours) : seule suppression permise par le déclencheur. @return int lignes */
    public static function purger(): int
    {
        $jours = max(366, (int) config('admin.journal_jours', 365) + 1);
        return Db::run('DELETE FROM admin_journal WHERE cree_le < ?', [date('Y-m-d H:i:s', time() - $jours * 86400)])->rowCount();
    }
}
