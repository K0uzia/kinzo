<?php
declare(strict_types=1);

// SQLite en mode WAL (décision du 2026-12-03) : data/dev.sqlite en local (make db), data/kinzo.sqlite ailleurs
// (dossier data/ hors de la racine web). DB_DSN du .env prime s'il est rempli (repli MySQL si la charge l'exige).
return [
    'dsn' => ($_ENV['DB_DSN'] ?? '') !== '' ? $_ENV['DB_DSN'] : 'sqlite:' . ROOT . '/data/' . (is_local() ? 'dev' : 'kinzo') . '.sqlite',
    'user' => ($_ENV['DB_USER'] ?? '') !== '' ? $_ENV['DB_USER'] : null,
    'password' => ($_ENV['DB_PASSWORD'] ?? '') !== '' ? $_ENV['DB_PASSWORD'] : null,
];
