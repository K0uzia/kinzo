<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Pages légales après le passage chez Hostinger, derrière Cloudflare (décision du 2026-12-12) : hébergeur nommé avec son
 * adresse (LCEN art. 6), Cloudflare décrit comme mandataire devant le site, plus aucun serveur personnel ni tunnel ;
 * ce que l'administration voit d'un compte (décision du 2026-12-11) ; journal des connexions de l'hébergeur et sa durée.
 * php tests/HebergementTest.php (code de sortie 1 si un cas échoue).
 */
$_ENV['APP_ENV'] = 'production';
$_ENV['APP_KEY'] = str_repeat('d4', 32); // clé de test, jamais une vraie clé
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\View;

$echecs = 0;
$ok = static function (bool $vrai, string $cas) use (&$echecs): void {
    fwrite(STDOUT, ($vrai ? 'ok     ' : 'ÉCHEC  ') . $cas . PHP_EOL);
    $echecs += $vrai ? 0 : 1;
};

$traitements = (array) config('legal.traitements', []);
$mentions = View::capture('legal/mentions', ['page_titre' => 'Mentions légales']);
$confidentialite = View::capture('legal/confidentialite', ['page_titre' => 'Confidentialité', 'traitements' => $traitements]);
$tout = $mentions . $confidentialite;

$ok(str_contains($mentions, 'Hostinger International Limited, 61 Lordou Vironos str., 6023 Larnaca, Chypre'), 'mentions : hébergeur nommé, avec son adresse');
$ok(str_contains($mentions, 'Cloudflare, Inc.') && str_contains($mentions, 'reçoit les requêtes de ton navigateur'), 'mentions : Cloudflare décrit comme placé devant le site');
$ok(preg_match('/serveur personnel|tunnel|Proxmox|KouziaHub/i', $tout) !== 1, 'pages légales : plus de serveur personnel, de tunnel ni de hub');
$ok(str_contains($confidentialite, 'Hostinger, qui héberge le serveur') && str_contains($confidentialite, 'Cloudflare, placé devant le site'), 'confidentialité : les deux prestataires techniques nommés');
$compte = (string) (array_values(array_filter($traitements, static fn (array $t): bool => $t['nom'] === 'Ton compte'))[0]['finalite'] ?? '');
$ok(str_contains($compte, 'ton adresse masquée (a•••@g•••.com)') && str_contains($compte, 'il ne se connecte jamais à ta place') && str_contains($compte, 'si tu le lui demandes par écrit'), 'confidentialité, « Ton compte » : ce que voit l\'administration');
$ok(str_contains($compte, 'les dates exactes de ton inscription, de la confirmation de ton adresse et de ta dernière connexion') && !str_contains($compte, 'le mois de ton inscription'),
    'confidentialité, « Ton compte » : dates exactes d\'inscription, de confirmation et de dernière connexion (liste des membres de l\'administration)');
$emails = (string) (array_values(array_filter($traitements, static fn (array $t): bool => $t['nom'] === 'E-mails envoyés par Kinzo'))[0]['finalite'] ?? '');
$ok(str_contains($emails, 'messagerie de kouzia.com, hébergée par Hostinger (la même société que l\'hébergeur du site), en attendant une boîte propre à Kinzo')
    && str_contains($confidentialite, 'la messagerie de kouzia.com par laquelle partent les e-mails de Kinzo'), 'confidentialité : e-mails envoyés par la messagerie de kouzia.com, chez Hostinger');
$journaux = array_values(array_filter($traitements, static fn (array $t): bool => $t['nom'] === 'Journaux techniques'))[0] ?? [];
$ok(str_contains((string) ($journaux['duree'] ?? ''), '7 jours') && str_contains((string) ($journaux['donnees'] ?? ''), 'Hostinger'), 'confidentialité : journal des connexions de l\'hébergeur et sa durée');
$ok(preg_match('/[\x{2013}\x{2014}]/u', $tout) !== 1, 'pages légales : aucun tiret cadratin ni demi-cadratin');

fwrite(STDOUT, $echecs === 0 ? 'Hébergement : tous les cas passent.' . PHP_EOL : "Hébergement : $echecs cas en échec." . PHP_EOL);
exit($echecs > 0 ? 1 : 0);
