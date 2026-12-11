<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;
use App\Core\Outbox;
use App\Membre\MembreMails;

/**
 * Résumé des alertes envoyé à l'administrateur par la tâche planifiée : une fois par jour au plus (config
 * admin.resume_heures), et seulement s'il y a une alerte. Le tableau de bord reste la source : le message ne contient
 * que les phrases des alertes et le lien, aucune donnée d'un membre.
 */
final class Resume
{
    /** Dernier message mis en file, pour les tests. @var array{to: string, subject: string, text: string}|null */
    public static ?array $dernier = null;

    public static function tache(): string
    {
        $alertes = Alertes::lister();
        if ($alertes === []) {
            return 'aucune alerte';
        }
        $dernier = Db::run('SELECT valeur FROM admin_reglages WHERE cle = ?', ['resume_envoye_le'])->fetchColumn();
        if ($dernier !== false && strtotime((string) $dernier) > time() - (int) config('admin.resume_heures', 24) * 3600) {
            return 'déjà envoyé depuis moins de ' . (int) config('admin.resume_heures', 24) . ' h';
        }
        $site = MembreMails::urlPublique();
        if ($site === null) {
            return 'adresse du site inconnue (APP_URL)';
        }
        $admins = Db::run('SELECT id, email FROM membres WHERE admin = 1 AND confirme_le IS NOT NULL')->fetchAll();
        if ($admins === []) {
            return 'aucun administrateur';
        }
        $l = "\n";
        $texte = 'Salut,' . $l . $l . (count($alertes) > 1 ? count($alertes) . ' choses demandent' : 'Une chose demande') . ' ton attention sur Kinzo :' . $l . $l
            . implode('', array_map(static fn (array $a): string => '- ' . ($a['niveau'] === 'erreur' ? 'Erreur' : 'Attention') . ' : ' . $a['texte'] . $l, $alertes))
            . $l . 'Le détail est dans l\'administration : ' . $site . Garde::BASE . $l . $l
            . 'Ce résumé part une fois par jour au plus, seulement quand une alerte est ouverte.' . $l;
        $sujet = 'Kinzo : ' . (count($alertes) > 1 ? count($alertes) . ' alertes' : 'une alerte');
        foreach ($admins as $a) {
            Outbox::queue((string) $a['email'], $sujet, $texte, null, null, 0, 'resume-admin');
            self::$dernier = ['to' => (string) $a['email'], 'subject' => $sujet, 'text' => $texte];
        }
        if (Db::run('UPDATE admin_reglages SET valeur = ?, maj_le = ? WHERE cle = ?', [now(), now(), 'resume_envoye_le'])->rowCount() === 0) {
            Db::run('INSERT INTO admin_reglages (cle, valeur, maj_le) VALUES (?, ?, ?)', ['resume_envoye_le', now(), now()]);
        }
        Journal::ecrire(null, 'emails.resume', null, null, true, count($alertes) . ' alerte(s)', false);
        return count($alertes) . ' alerte(s), résumé mis en file';
    }
}
