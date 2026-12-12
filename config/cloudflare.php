<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Plages d'adresses de Cloudflare, lues quand TRUSTED_PROXIES contient « cloudflare » (App\Core\Request).
 * Relevées le 2026-12-12 sur https://www.cloudflare.com/ips-v4 et https://www.cloudflare.com/ips-v6 (listes officielles).
 * Cloudflare les change rarement : à relire avant chaque mise en ligne (procédure de mise en ligne, § 2). Une plage
 * absente d'ici fait seulement voir l'adresse de Cloudflare au lieu de celle du visiteur, jamais l'inverse.
 */
return [
    // IPv4
    '173.245.48.0/20',
    '103.21.244.0/22',
    '103.22.200.0/22',
    '103.31.4.0/22',
    '141.101.64.0/18',
    '108.162.192.0/18',
    '190.93.240.0/20',
    '188.114.96.0/20',
    '197.234.240.0/22',
    '198.41.128.0/17',
    '162.158.0.0/15',
    '104.16.0.0/13',
    '104.24.0.0/14',
    '172.64.0.0/13',
    '131.0.72.0/22',
    // IPv6
    '2400:cb00::/32',
    '2606:4700::/32',
    '2803:f800::/32',
    '2405:b500::/32',
    '2405:8100::/32',
    '2a06:98c0::/29',
    '2c0f:f248::/32',
];
