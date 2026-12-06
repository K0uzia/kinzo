<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Redirections locales seulement (rule lecons-securite) : php tests/RedirectionTest.php (code de sortie 1 si un cas échoue).
 */
require dirname(__DIR__) . '/app/helpers.php';

$echecs = 0;
$verifier = static function (bool $ok, string $cas) use (&$echecs): void {
    echo ($ok ? 'ok    ' : 'ÉCHEC ') . $cas . PHP_EOL;
    $echecs += $ok ? 0 : 1;
};

foreach (['/', '/film/12/', '/serie/3/saison/1/?vu=1#ep-4', '/recherche/?q=caf%C3%A9'] as $chemin) {
    $verifier(is_local_path($chemin), "chemin local accepté : $chemin");
}
foreach (['//autre-site', '/\\autre-site', '/%5Cautre-site', '/%5cautre-site', '/%2F/autre-site', "/\t/autre-site", '/%09/autre-site', "/page\r\nSet-Cookie: x", 'autre-site', 'https://autre-site/', ''] as $chemin) {
    $verifier(!is_local_path($chemin), 'chemin piégé refusé : ' . json_encode($chemin));
}

exit($echecs > 0 ? 1 : 0);
