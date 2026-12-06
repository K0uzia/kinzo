<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Test de la politique de mot de passe : php tests/PasswordPolicyTest.php (code de sortie 1 si un cas échoue).
 * Vérifie aussi que la liste des mots courants de mot-de-passe.js est identique à config/mots-de-passe-courants.txt.
 */
require dirname(__DIR__) . '/app/Securite/PasswordPolicy.php';
$script = dirname(__DIR__) . '/public/assets/js/mot-de-passe.js';

use App\Securite\PasswordPolicy;

$echecs = 0;
$verifier = static function (bool $ok, string $cas) use (&$echecs): void {
    echo ($ok ? 'ok    ' : 'ÉCHEC ') . $cas . PHP_EOL;
    $echecs += $ok ? 0 : 1;
};

$p = PasswordPolicy::parDefaut();
$verifier($p->min === 12 && $p->max === 128, 'configuration par défaut : 12 à 128 caractères');
$verifier($p->erreur('') === 'Tape un mot de passe.', 'vide refusé');
$verifier($p->erreur('court') === 'Trop court : 5 caractères sur 12.', 'trop court, message chiffré');
$verifier($p->erreur(str_repeat('mot ', 33)) === 'Trop long : 128 caractères au plus.', 'au-delà de 128 refusé');
$verifier($p->estValide(str_repeat('é', 6) . ' chat bleu'), 'accents et espaces acceptés, longueur en caractères');
$verifier($p->estValide('pluie douce sur le toit'), 'phrase de passe sans majuscule ni chiffre acceptée (pas de règle de composition)');
$verifier(!$p->estValide('Motdepasse2026!'), 'mot courant avec chiffres et symbole autour refusé');
$verifier(!$p->estValide('AZERTYUIOP12'), 'mot courant en majuscules refusé');
$verifier(!$p->estValide('123456789012'), 'suite de chiffres refusée');
$verifier(!$p->estValide('9876543210987'), 'suite décroissante refusée');
$verifier(!$p->estValide('abcdefghijklm'), 'suite de lettres refusée');
$verifier(!$p->estValide('aaaaaaaaaaaaaa'), 'caractère répété refusé');
$verifier($p->estValide('7 cafés serrés le matin'), 'phrase avec chiffre acceptée');
$verifier($p->erreur('prenom.nom2026', 'prenom.nom@exemple.fr') === 'Le mot de passe ne doit pas contenir ton identifiant.', 'identifiant (partie avant @) refusé');
$verifier($p->estValide('pluie douce sur le toit', 'prenom.nom@exemple.fr'), 'identifiant absent : accepté');
$c = $p->criteres('pluie douce', 'nom@exemple.fr');
$verifier(array_column($c, 'id') === ['longueur', 'courant', 'identifiant'] && $c[0]['ok'] === false && $c[1]['ok'] === true, 'critères affichés, dans l\'ordre, cochés');
$verifier(count($p->criteres()) === 2, 'critère identifiant seulement si un identifiant est donné');
$p16 = new PasswordPolicy(16, 256, ['soleil']);
$verifier($p16->erreur('douze carac.') === 'Trop court : 12 caractères sur 16.' && !$p16->estValide('Soleil2026!!!!!!') && $p16->estValide('azerty azerty azerty'), 'configuration sur mesure (longueur, liste propre)');
try {
    new PasswordPolicy(12, 32);
    $verifier(false, 'maximum inférieur à 64 refusé');
} catch (InvalidArgumentException) {
    $verifier(true, 'maximum inférieur à 64 refusé');
}

// Même liste côté navigateur.
preg_match('/const COURANTS = new Set\(\[(.*?)\]\);/s', (string) file_get_contents($script), $m);
preg_match_all("/'([^']*)'/", $m[1] ?? '', $js);
$verifier(($js[1] ?? []) === PasswordPolicy::listeParDefaut() && count($js[1]) > 20, 'liste COURANTS de mot-de-passe.js identique à config/mots-de-passe-courants.txt (' . count($js[1] ?? []) . ' mots)');

echo $echecs === 0 ? "Tout est bon.\n" : "$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
