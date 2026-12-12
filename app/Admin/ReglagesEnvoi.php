<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\Db;
use App\Core\Mailer;

/**
 * Réglages d'envoi des e-mails saisis dans l'administration (décision du 2026-12-12, comme le module envoi-email de la
 * boîte : Mailer::$configProvider, Mailer::seal) : serveur, port, sécurité (SSL sur 465 ou STARTTLS obligatoire),
 * identifiant, mot de passe chiffré au repos (Mailer::seal : XChaCha20-Poly1305, sous-clé HKDF « smtp » d'APP_KEY, un
 * usage), adresse et nom de l'expéditeur. Une seule ligne (table envoi_reglages, migration 610).
 * Priorité d'envoi (Mailer::config) : capteur (MAIL_CATCHER) d'abord, puis ces réglages, puis les variables du .env.
 * En développement (APP_ENV=local), ces réglages ne servent jamais à envoyer (rule lecons-securite : capteur prioritaire,
 * aucun vrai e-mail depuis une version de travail, même sur une copie de la base de production) ; le bouton Tester
 * les essaie quand même, sans rien envoyer.
 * Le mot de passe n'est jamais réaffiché, ni écrit au journal, ni dans un e-mail ; toute valeur portant un retour à la
 * ligne ou un caractère de contrôle est refusée (injection d'en-têtes ou de commandes SMTP).
 */
final class ReglagesEnvoi
{
    public const SECURITES = ['ssl' => 'SSL dès la connexion (port 465)', 'starttls' => 'STARTTLS obligatoire (port 587)'];

    /** @return ?array{hote: string, port: int, securite: string, identifiant: string, mot_de_passe: string, expediteur: string, nom: string, maj_le: string, teste_le: ?string, test_ok: ?bool} */
    public static function lire(): ?array
    {
        try {
            $r = Db::run('SELECT hote, port, securite, identifiant, mot_de_passe, expediteur, nom, maj_le, teste_le, test_ok FROM envoi_reglages WHERE id = 1')->fetch();
        } catch (\Throwable) {
            return null; // base sans la migration 610 : variables du .env seulement
        }
        if ($r === false) {
            return null;
        }
        return [
            'hote' => (string) $r['hote'], 'port' => (int) $r['port'], 'securite' => (string) $r['securite'], 'identifiant' => (string) $r['identifiant'],
            'mot_de_passe' => (string) $r['mot_de_passe'], 'expediteur' => (string) $r['expediteur'], 'nom' => (string) $r['nom'], 'maj_le' => (string) $r['maj_le'],
            'teste_le' => $r['teste_le'] !== null ? (string) $r['teste_le'] : null, 'test_ok' => $r['test_ok'] !== null ? (int) $r['test_ok'] === 1 : null,
        ];
    }

    /**
     * Réglages saisis au format de Mailer, mot de passe déchiffré ; null si rien n'est saisi ou si le mot de passe ne se
     * déchiffre plus (APP_KEY changée : à saisir de nouveau, les variables du .env reprennent la main en attendant).
     * @return ?array{host: string, port: int, user: string, password: string, from: string, from_name: string, secure: bool}
     */
    public static function config(): ?array
    {
        $r = self::lire();
        if ($r === null) {
            return null;
        }
        $mdp = Mailer::reveal($r['mot_de_passe']);
        if ($mdp === '') {
            return null;
        }
        return ['host' => $r['hote'], 'port' => $r['port'], 'user' => $r['identifiant'], 'password' => $mdp, 'from' => $r['expediteur'],
            'from_name' => $r['nom'] !== '' ? $r['nom'] : (string) config('app.name', 'Kinzo'), 'secure' => $r['securite'] === 'ssl'];
    }

    /** Fournisseur branché sur Mailer::$configProvider (app/bootstrap.php) : jamais en développement. */
    public static function fournisseur(): ?array
    {
        return is_local() ? null : self::config();
    }

    /** Mot de passe enregistré mais illisible (autre APP_KEY) : à saisir de nouveau. */
    public static function motDePasseIllisible(): bool
    {
        $r = self::lire();
        return $r !== null && Mailer::reveal($r['mot_de_passe']) === '';
    }

    /**
     * Enregistre les réglages postés. Mot de passe vide : celui déjà enregistré est gardé (obligatoire la première fois).
     * @param array<string, mixed> $saisie champs hote, port, securite, identifiant, mot_de_passe, expediteur, nom
     * @return array{ok: bool, erreurs: array<string, string>, valeurs: array<string, string>}
     */
    public static function enregistrer(array $saisie): array
    {
        $texte = static fn (string $cle): string => is_string($saisie[$cle] ?? null) ? (string) $saisie[$cle] : '';
        $v = [
            'hote' => trim($texte('hote')), 'port' => trim($texte('port')), 'securite' => $texte('securite'), 'identifiant' => trim($texte('identifiant')),
            'expediteur' => trim($texte('expediteur')), 'nom' => trim($texte('nom')),
        ];
        $mdp = $texte('mot_de_passe');
        $controle = static fn (string $s): bool => preg_match('/[\x00-\x1F\x7F]/', $s) === 1;
        $erreurs = [];
        // Contrôle sur la saisie brute, avant trim() : un retour à la ligne final n'est pas effacé en silence.
        foreach (['hote', 'port', 'identifiant', 'expediteur', 'nom'] as $c) {
            if ($controle($texte($c))) {
                $erreurs[$c] = 'Retour à la ligne ou caractère de contrôle refusé.';
            }
        }
        if (!isset($erreurs['hote']) && preg_match('/^(?=.{1,190}$)[A-Za-z0-9](?:[A-Za-z0-9-]{0,62}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,62}[A-Za-z0-9])?)*$/', $v['hote']) !== 1) {
            $erreurs['hote'] = 'Un nom de serveur, par exemple smtp.hostinger.com.';
        }
        if (!isset($erreurs['port']) && (preg_match('/^\d{1,5}$/', $v['port']) !== 1 || (int) $v['port'] < 1 || (int) $v['port'] > 65535)) {
            $erreurs['port'] = 'Un nombre entre 1 et 65535 (465 pour SSL, 587 pour STARTTLS).';
        }
        if (!isset(self::SECURITES[$v['securite']])) {
            $erreurs['securite'] = 'Choisis SSL ou STARTTLS.';
            $v['securite'] = '';
        }
        if (!isset($erreurs['identifiant']) && ($v['identifiant'] === '' || mb_strlen($v['identifiant']) > 190)) {
            $erreurs['identifiant'] = 'L\'identifiant de la boîte d\'envoi, d\'ordinaire son adresse complète.';
        }
        if (!isset($erreurs['expediteur']) && (mb_strlen($v['expediteur']) > 190 || filter_var($v['expediteur'], FILTER_VALIDATE_EMAIL) === false || preg_match('/[<>,;"]/', $v['expediteur']) === 1)) {
            $erreurs['expediteur'] = 'Une adresse e-mail entière, la boîte elle-même ou un alias autorisé.';
        }
        if (!isset($erreurs['nom']) && mb_strlen($v['nom']) > 100) {
            $erreurs['nom'] = '100 caractères au plus.';
        }
        $ancien = self::lire();
        if ($mdp !== '' && ($controle($mdp) || strlen($mdp) > 500)) {
            $erreurs['mot_de_passe'] = 'Retour à la ligne ou caractère de contrôle refusé.';
        } elseif ($mdp === '' && ($ancien === null || Mailer::reveal($ancien['mot_de_passe']) === '')) {
            $erreurs['mot_de_passe'] = $ancien === null ? 'Le mot de passe de la boîte d\'envoi.' : 'Le mot de passe enregistré ne se lit plus : saisis-le de nouveau.';
        }
        if ($erreurs !== []) {
            // Saisie rendue au formulaire sans ses caractères de contrôle (jamais le mot de passe).
            return ['ok' => false, 'erreurs' => $erreurs, 'valeurs' => array_map(static fn (string $s): string => mb_substr((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $s), 0, 200), $v)];
        }
        $scelle = $mdp !== '' ? Mailer::seal($mdp) : (string) $ancien['mot_de_passe'];
        $ligne = [$v['hote'], (int) $v['port'], $v['securite'], $v['identifiant'], $scelle, $v['expediteur'], $v['nom'], now()];
        if (Db::run('UPDATE envoi_reglages SET hote = ?, port = ?, securite = ?, identifiant = ?, mot_de_passe = ?, expediteur = ?, nom = ?, maj_le = ?, teste_le = NULL, test_ok = NULL WHERE id = 1', $ligne)->rowCount() === 0) {
            Db::run('INSERT INTO envoi_reglages (id, hote, port, securite, identifiant, mot_de_passe, expediteur, nom, maj_le) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?)', $ligne);
        }
        return ['ok' => true, 'erreurs' => [], 'valeurs' => []];
    }

    /** Réglages effacés : les variables du .env reprennent la main. */
    public static function effacer(): bool
    {
        return Db::run('DELETE FROM envoi_reglages WHERE id = 1')->rowCount() === 1;
    }

    /** Résultat du dernier test de connexion des réglages saisis. */
    public static function noterTest(bool $ok): void
    {
        Db::run('UPDATE envoi_reglages SET teste_le = ?, test_ok = ? WHERE id = 1', [now(), $ok ? 1 : 0]);
    }
}
