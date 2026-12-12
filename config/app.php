<?php
declare(strict_types=1);

/*
 * Réglages du projet, lus par config('section.cle'). Aucun secret ici (versionné) : les secrets vont dans le .env.
 */
// Règles de préchargement (config/prechargement.php) : écrites par le gabarit, autorisées par leur empreinte dans la CSP.
$prechargement = require __DIR__ . '/prechargement.php';

return [
    'app' => [
        'name' => 'Kinzo',
        // Expéditeur des e-mails (MAIL_FROM et MAIL_FROM_NAME du .env priment) ; nom affiché : name.
        'mail_from' => 'kinzo@kouzia.com',
        'timezone' => 'Europe/Paris',
        // Gabarit de page des écrans publics des modules (gabarits/site-public-php : 'site/layout').
        'layout' => 'layout',
    ],

    'security' => [
        // Domaine public, sans « www » ni protocole (ex. 'exemple.org'). HSTS n'est envoyé que sur cet hôte, en HTTPS.
        'canonical_host' => 'kinzo.kouzia.com',
        'hsts_max_age' => 31536000,
        // true seulement si TOUS les sous-domaines sont en HTTPS : sinon ils deviennent injoignables.
        'hsts_subdomains' => false,

        // Mandataires inverses de confiance, réglés par TRUSTED_PROXIES du .env : « cloudflare » (plages de
        // config/cloudflare.php) et, ou, des IP ou plages CIDR, séparées par des virgules. Vide : REMOTE_ADDR et HTTPS du
        // serveur seuls font foi. Les en-têtes de transfert ne sont lus que d'une connexion venue d'eux (App\Core\Request).
        'trusted_proxies' => (string) ($_ENV['TRUSTED_PROXIES'] ?? ''),
        'cloudflare' => require __DIR__ . '/cloudflare.php',

        // Sources ajoutées à la CSP de base ('self' partout, aucun script ni style en ligne).
        // Paiement hébergé : 'form-action' => ['https://paiement.exemple'] ; carte : 'img-src' => ['https://tuiles.exemple'].
        'csp' => [
            'form-action' => [],
            'connect-src' => [],
            'img-src' => [],
            'frame-src' => [],
            // Empreinte des règles de préchargement du gabarit : elles seules, aucun autre script en ligne.
            'script-src' => ["'sha256-" . base64_encode(hash('sha256', $prechargement, true)) . "'"],
        ],
        'permissions_policy' => 'camera=(), microphone=(), geolocation=(), payment=()',

        // Préfixes de chemins privés : noindex et aucune mise en cache (espace client, back-office, panier).
        'private_prefixes' => ['/admin', '/compte', '/recherche', '/film', '/serie', '/anime', '/liste', '/listes', '/incontournables', '/stats', '/bienvenue', '/reglages', '/amis', '/ce-soir', '/calendrier', '/defis', '/@', '/suivi', '/notifications', '/favoris', '/explorer', '/wrapped', '/recap'],
    ],

    // Module securite-formulaires (cookie de session, anti-robots).
    'session' => [
        'name' => 'kinzo_session',
        'samesite' => 'Lax',
        'lifetime' => 7200,
    ],
    'forms' => [
        'honeypot' => 'site_web',
        'min_seconds' => 3,
        'max_age' => 7200,
    ],
    // Tableau de bord d'administration (contrat des modules, NOTES.md) : garde App\Admin\Garde (rôle du membre et second
    // facteur), durées de la zone, plafond d'envoi, conservation.
    'admin' => require __DIR__ . '/admin.php',

    // Réglages des modules : un fichier par module, inclus ici, lus par config('contact.destinataire').
    'legal' => require __DIR__ . '/legal.php',
    'membres' => require __DIR__ . '/membres.php',
    'prechargement' => $prechargement,
    'tmdb' => require __DIR__ . '/tmdb.php',
    'sauvegarde' => require __DIR__ . '/sauvegarde.php',
    'notifications' => require __DIR__ . '/notifications.php',
    'recap' => require __DIR__ . '/recap.php',
    'defis' => require __DIR__ . '/defis.php',

    // Mention de crédit du prestataire (source unique : .claude/kouzia.json).
    'credit' => json_decode((string) file_get_contents(dirname(__DIR__) . '/.claude/kouzia.json'), true)['credit'] ?? null,
];
