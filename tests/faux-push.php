<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Faux service de push pour tests/NotificationsTest.php (routeur de php -S sur 127.0.0.1, lancé et arrêté par le test) :
 * aucun appel à un vrai service. Il vérifie comme un vrai service l'en-tête « Authorization: vapid t=…, k=… » (jeton
 * ES256 signé par la clé k, R||S de 64 octets, non expiré) et répond :
 *   /ok     201 si la signature est bonne, 401 sinon     /parti  410 (appareil désabonné)
 * Chaque requête reçue est notée dans le fichier FAUX_PUSH_JOURNAL (une ligne JSON).
 */
$b64 = static fn (string $t): string|false => base64_decode(strtr($t, '-_', '+/') . str_repeat('=', (4 - strlen($t) % 4) % 4), true);
$entete = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$valide = false;
$charge = null;
if (preg_match('/^vapid t=([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+), k=([A-Za-z0-9_-]+)$/', $entete, $m) === 1) {
    $point = $b64($m[4]);
    $brut = $b64($m[3]);
    $charge = json_decode((string) $b64($m[2]), true);
    if ($point !== false && strlen($point) === 65 && $brut !== false && strlen($brut) === 64 && is_array($charge) && (int) ($charge['exp'] ?? 0) > time()) {
        $der = '';
        foreach ([substr($brut, 0, 32), substr($brut, 32)] as $entier) {
            $entier = ltrim($entier, "\0");
            if ($entier === '' || (ord($entier[0]) & 0x80)) {
                $entier = "\0" . $entier;
            }
            $der .= "\x02" . chr(strlen($entier)) . $entier;
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode((string) hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $valide = openssl_verify($m[1] . '.' . $m[2], "\x30" . chr(strlen($der)) . $der, $pem, OPENSSL_ALGO_SHA256) === 1;
    }
}
$chemin = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$statut = match ($chemin) {
    '/ok' => $valide ? 201 : 401,
    '/parti' => 410,
    default => 404,
};
$journal = getenv('FAUX_PUSH_JOURNAL');
if (is_string($journal) && $journal !== '') {
    file_put_contents($journal, json_encode([
        'methode' => $_SERVER['REQUEST_METHOD'] ?? '',
        'chemin' => $chemin,
        'signature' => $valide,
        'aud' => is_array($charge) ? ($charge['aud'] ?? null) : null,
        'ttl' => $_SERVER['HTTP_TTL'] ?? null,
        'urgency' => $_SERVER['HTTP_URGENCY'] ?? null,
        'topic' => $_SERVER['HTTP_TOPIC'] ?? null,
        'longueur' => $_SERVER['CONTENT_LENGTH'] ?? $_SERVER['HTTP_CONTENT_LENGTH'] ?? null,
        'corps' => (string) file_get_contents('php://input'),
        'statut' => $statut,
    ]) . "\n", FILE_APPEND | LOCK_EX);
}
http_response_code($statut);
