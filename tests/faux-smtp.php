<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Faux serveur SMTP pour tests/AdminTest.php (lancé et arrêté par le test, par son processus) : écoute sur 127.0.0.1,
 * port choisi par le système, écrit ce port sur la sortie standard, puis répond comme un capteur local (Mailpit) : 220,
 * EHLO sans STARTTLS, MAIL, RCPT, DATA, QUIT. Aucun message ne part plus loin : chaque message reçu est compté dans le
 * fichier FAUX_SMTP_JOURNAL (une ligne par message, sans son contenu). S'arrête seul après 60 secondes.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
$serveur = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($serveur === false) {
    fwrite(STDERR, "écoute impossible : $errstr\n");
    exit(1);
}
$nom = (string) stream_socket_get_name($serveur, false);
fwrite(STDOUT, substr($nom, (int) strrpos($nom, ':') + 1) . "\n");
fflush(STDOUT);
$journal = (string) getenv('FAUX_SMTP_JOURNAL');
$fin = time() + 60;
while (time() < $fin) {
    $c = @stream_socket_accept($serveur, 1);
    if ($c === false) {
        continue;
    }
    stream_set_timeout($c, 5);
    fwrite($c, "220 faux.exemple ESMTP\r\n");
    $donnees = false;
    while (($ligne = fgets($c, 4096)) !== false) {
        if ($donnees) {
            if (rtrim($ligne, "\r\n") === '.') {
                $donnees = false;
                if ($journal !== '') {
                    file_put_contents($journal, "message\n", FILE_APPEND);
                }
                fwrite($c, "250 reçu\r\n");
            }
            continue;
        }
        $commande = strtoupper(substr(trim($ligne), 0, 4));
        match ($commande) {
            'EHLO', 'HELO' => fwrite($c, "250-faux.exemple\r\n250 SIZE 1000000\r\n"),
            'MAIL', 'RCPT' => fwrite($c, "250 ok\r\n"),
            'DATA' => (static function () use ($c, &$donnees): void { $donnees = true; fwrite($c, "354 suite\r\n"); })(),
            'QUIT' => fwrite($c, "221 au revoir\r\n"),
            default => fwrite($c, "502 inconnu\r\n"),
        };
        if ($commande === 'QUIT') {
            break;
        }
    }
    fclose($c);
}
