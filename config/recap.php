<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/*
 * Récap annuel (F19) et stats absurdes (F18). Chaque équivalence a une source vérifiable, écrite ici avec son adresse et
 * la date de lecture ; sans source, pas d'équivalence. Les textes disent « environ » : le calcul ne prétend pas plus.
 * minutes : durée d'une fois, en minutes entières. fois : phrase à partir d'une fois (%s : « 2,6 fois ») ; part :
 * phrase sous une fois (%s : « 40 % »). Montrée seulement à partir de minimum (part de la référence, 0,1 = 10 %).
 */
return [
    // Ouverture du récap de l'année en cours : à partir de ce jour (mois, jour), heure de Paris.
    'ouverture' => [12, 1],
    // Récap de l'année mis en avant (talon du profil, accueil, Mes stats) jusqu'à ce jour de l'année suivante (mois, jour)
    // inclus ; ensuite, ouvert depuis Mes stats (décision du 2026-12-09).
    'mise_en_avant_fin' => [1, 15],
    // Plus gros binge : une journée d'au moins ce nombre de visionnages et de minutes ; une journée de plus de 24 h est
    // une coche en lot (import, Tout cocher), jamais un binge.
    'binge_visionnages' => 2,
    'binge_minutes' => 120,
    // Acteur le plus croisé : les premiers noms de la distribution de chaque fiche (têtes d'affiche), au moins ce nombre de titres.
    'acteur_rang' => 10,
    'acteur_titres' => 2,
    // Année de sortie la plus regardée : au moins ce nombre de titres.
    'annee_titres' => 2,
    // Son du Wrapped (décision du 2026-12-09, revue le 2026-12-10 à la demande de l'humain : ambiance de vieux film, sans
    // effet de jeu vidéo, mais qui avance, au rythme d'un réel ; bruitages revus le 2026-12-11 : « des sfx logiques avec ce
    // qu'ils animent ») : coupé au départ, chargé au premier clic (recap.js). Une musique (100,9 s : la durée d'un Wrapped
    // aux écrans rallongés de 2 s, en boucle au-delà) et des bruitages organiques calés sur la mise en scène (recap.js,
    // REPERES) : le projecteur 35 mm pendant l'amorce, le rideau qui s'ouvre ; au compteur, une bulle de savon qui éclate
    // par billet (de plus en plus aiguë) et la sonnette du guichet, basse, quand le total d'heures clignote ; une carte
    // posée pour chaque affiche, un plop pour chaque grand chiffre, un coup de bois par barre de mois, un remontoir de
    // montre pour l'horloge, un murmure de salle, un interrupteur pour les ampoules, une machine à écrire pour les noms, un
    // tampon pour les notes, des livres posés, une pierre par tombe, le vent et une cloche au loin au cimetière, des
    // confettis de papier, le talon du billet déchiré. Rien aux passages d'écran, sauf le rideau et le déclic du flash.
    // Niveaux harmonisés (RMS maximal sur 50 ms à -18 dBFS), volumes de mixage dans recap.js. Fichiers sous CC0 ou CC BY
    // (décision du 2026-12-10), licence lue sur la page de chaque son (lu_le) ; CC BY : titre, auteur, source, licence et
    // modifications cités (modif). origine : page de l'artiste quand le fichier vient d'ailleurs. Source unique des
    // fichiers servis (templates/recap/recap.php), de /credits/ et de NOTICE (à tenir à jour ensemble).
    // Musique : « Essaouira » d'Amine Maxwell (110 temps par minute, mesure de 2,18 s), fichier d'archive.org (md5
    // 9f586629d271fcac559a77dd5703b214, 106,5 s), CC BY 4.0 lue sur archive.org (champ licenseurl), non confirmée sur le
    // SoundCloud de l'artiste. Montage du 2026-12-10 (Wrapped d'environ 1 min 35 avec l'amorce) : le morceau d'un seul
    // tenant, de la dernière mesure de l'intro (5,56 s, elle part pendant l'amorce) jusqu'à sa fin (106,49 s), sans coupe
    // ni passage répété ; le final, percussions seules, tombe sur les derniers écrans. Fondus de 5 et 25 ms aux bouts : la
    // boucle repart sur l'intro sans claquer. Niveau ramené à -23 LUFS, celui de l'ancienne musique.
    'sons' => [
        'musique' => ['fichier' => '/assets/son/musique.mp3', 'role' => 'Musique', 'titre' => 'Essaouira',
            'auteur' => 'Amine Maxwell', 'source' => 'https://archive.org/details/amine-maxwell-essaouira', 'source_nom' => 'archive.org',
            'origine' => 'https://soundcloud.com/aminemaxwell/essaouira', 'origine_nom' => 'SoundCloud',
            'licence' => 'CC BY 4.0', 'licence_url' => 'https://creativecommons.org/licenses/by/4.0/deed.fr',
            'lu_le' => '2026-12-10', 'modif' => 'passage de 5,56 s à la fin du morceau (100,9 s, d\'un seul tenant), fondus très courts aux bouts, volume baissé de 12,5 dB, mono, MP3 24 kHz à environ 41 kbit/s'],
        'projecteur' => ['fichier' => '/assets/son/projecteur.mp3', 'role' => 'Projecteur qui démarre, pendant l\'amorce', 'titre' => '35mm-film-projector-start.mp3',
            'langue' => 'en', 'auteur' => 'imagery2', 'source' => 'https://freesound.org/people/imagery2/sounds/458569/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-10', 'modif' => '4,5 premières secondes, aigus adoucis au-dessus de 10 kHz, fondu de fin de 2,5 s, mono, MP3 48 kbit/s'],
        'sonnette' => ['fichier' => '/assets/son/sonnette.mp3', 'role' => 'Sonnette du guichet, quand le total d\'heures s\'affiche', 'titre' => 'desk bell center.mp3',
            'langue' => 'en', 'auteur' => 'tonmayster', 'source' => 'https://freesound.org/people/tonmayster/sounds/685111/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-10', 'modif' => 'un seul coup (0,80 à 2,68 s), aigus adoucis au-dessus de 6,5 kHz, fondu de fin de 1,3 s, volume monté de 6 dB, mono, MP3 32 kHz à 56 kbit/s'],
        'vent' => ['fichier' => '/assets/son/vent.mp3', 'role' => 'Vent du cimetière', 'titre' => 'Halloween - Graveyard At Night Howling Wind.mp3',
            'langue' => 'en', 'auteur' => 'mistersherlock', 'source' => 'https://freesound.org/people/mistersherlock/sounds/159509/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-10', 'modif' => '5,5 s (de 20 à 25,5 s), fondus d\'entrée de 0,9 s et de fin de 1,9 s, volume baissé de 4 dB, mono, MP3 24 kHz'],
        'glas' => ['fichier' => '/assets/son/glas.mp3', 'role' => 'Cloche au loin, au cimetière', 'titre' => 'funeral bell-cloche funèbre.wav',
            'auteur' => 'aoristos', 'source' => 'https://freesound.org/people/aoristos/sounds/329324/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-10', 'modif' => 'un seul coup de cloche (de 7,95 à 13,05 s), aigus coupés au-dessus de 3,2 kHz (cloche lointaine, sans les oiseaux), fondu de fin de 1,7 s, mono, MP3 24 kHz'],
        'bulle-1' => ['fichier' => '/assets/son/bulle-1.mp3', 'role' => 'Bulle de savon qui éclate, quand un billet tombe au compteur (1 sur 4)', 'titre' => 'Soap bubbles pop',
            'langue' => 'en', 'auteur' => 'bojan_t95', 'source' => 'https://freesound.org/people/bojan_t95/sounds/507006/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,125 à 0,215 s, graves coupés sous 150 Hz, fondus de 4 et 30 ms, niveau harmonisé (+0,2 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'bulle-2' => ['fichier' => '/assets/son/bulle-2.mp3', 'role' => 'Bulle de savon qui éclate, quand un billet tombe au compteur (2 sur 4)', 'titre' => 'Soap bubbles pop',
            'langue' => 'en', 'auteur' => 'bojan_t95', 'source' => 'https://freesound.org/people/bojan_t95/sounds/507006/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,54 à 0,62 s, graves coupés sous 150 Hz, fondus de 4 et 30 ms, niveau harmonisé (-3,3 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'bulle-3' => ['fichier' => '/assets/son/bulle-3.mp3', 'role' => 'Bulle de savon qui éclate, quand un billet tombe au compteur (3 sur 4)', 'titre' => 'Soap bubbles pop',
            'langue' => 'en', 'auteur' => 'bojan_t95', 'source' => 'https://freesound.org/people/bojan_t95/sounds/507006/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,688 à 0,775 s, graves coupés sous 150 Hz, fondus de 4 et 30 ms, niveau harmonisé (-5,2 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'bulle-4' => ['fichier' => '/assets/son/bulle-4.mp3', 'role' => 'Bulle de savon qui éclate, quand un billet tombe au compteur (4 sur 4)', 'titre' => 'Soap bubbles pop',
            'langue' => 'en', 'auteur' => 'bojan_t95', 'source' => 'https://freesound.org/people/bojan_t95/sounds/507006/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,99 à 1,065 s, graves coupés sous 150 Hz, fondus de 4 et 30 ms, niveau harmonisé (+4,4 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'plop' => ['fichier' => '/assets/son/plop.mp3', 'role' => 'Grand chiffre qui jaillit', 'titre' => 'Plop!',
            'langue' => 'en', 'auteur' => 'Breviceps', 'source' => 'https://freesound.org/people/Breviceps/sounds/447910/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0 à 0,2 s, graves coupés sous 90 Hz, fondus de 2 et 60 ms, niveau harmonisé (-11,2 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'carte-1' => ['fichier' => '/assets/son/carte-1.mp3', 'role' => 'Affiche qui se pose (1 sur 2)', 'titre' => 'Playing Card Deal Variation 1',
            'langue' => 'en', 'auteur' => 'el_boss', 'source' => 'https://freesound.org/people/el_boss/sounds/571577/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,24 à 0,47 s, graves coupés sous 120 Hz, aigus coupés au-dessus de 12 kHz, fondus de 5 et 60 ms, niveau harmonisé (-1,4 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'carte-2' => ['fichier' => '/assets/son/carte-2.mp3', 'role' => 'Affiche qui se pose (2 sur 2)', 'titre' => 'Playing Card Deal Variation 2',
            'langue' => 'en', 'auteur' => 'el_boss', 'source' => 'https://freesound.org/people/el_boss/sounds/571576/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,235 à 0,42 s, graves coupés sous 120 Hz, aigus coupés au-dessus de 12 kHz, fondus de 5 et 60 ms, niveau harmonisé (-2,9 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'glisse' => ['fichier' => '/assets/son/glisse.mp3', 'role' => 'Barre du classement qui glisse, globe qui tourne, fauteuils qui se rapprochent', 'titre' => 'sliding paper on table.wav',
            'langue' => 'en', 'auteur' => '123jorre456', 'source' => 'https://freesound.org/people/123jorre456/sounds/46631/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 12,28 à 12,78 s, graves coupés sous 200 Hz, aigus coupés au-dessus de 11 kHz, fondus de 40 et 150 ms, niveau harmonisé (+29,5 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'bois' => ['fichier' => '/assets/son/bois.mp3', 'role' => 'Barre d\'un mois qui monte', 'titre' => 'wood block',
            'langue' => 'en', 'auteur' => 'thomasjaunism', 'source' => 'https://freesound.org/people/thomasjaunism/sounds/218461/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0 à 0,33 s, graves coupés sous 150 Hz, fondus de 2 et 120 ms, niveau harmonisé (-13,5 dB), mono, MP3 24 kHz à 40 kbit/s'],
        'remontoir' => ['fichier' => '/assets/son/remontoir.mp3', 'role' => 'Horloge du plus gros binge qui tourne', 'titre' => 'Antique Pocket Watch Ticking and Winding',
            'langue' => 'en', 'auteur' => 'apintofmild', 'source' => 'https://freesound.org/people/apintofmild/sounds/847217/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 75 à 75,62 s, graves coupés sous 300 Hz, aigus coupés au-dessus de 11 kHz, fondus de 10 et 80 ms, niveau harmonisé (+6,8 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'rideau' => ['fichier' => '/assets/son/rideau.mp3', 'role' => 'Rideau qui s\'ouvre, au premier écran', 'titre' => 'Curtains Opening or Closing 3 Short.wav',
            'langue' => 'en', 'auteur' => 'RutgerMuller', 'source' => 'https://freesound.org/people/RutgerMuller/sounds/51139/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,17 à 0,75 s, graves coupés sous 120 Hz, aigus coupés au-dessus de 7 kHz, fondus de 20 et 200 ms, niveau harmonisé (-3 dB), mono, MP3 24 kHz à 40 kbit/s'],
        'confettis' => ['fichier' => '/assets/son/confettis.mp3', 'role' => 'Confettis de pellicule', 'titre' => 'Confetti Rustle.wav',
            'langue' => 'en', 'auteur' => 'KalhanRaina', 'source' => 'https://freesound.org/people/KalhanRaina/sounds/416453/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,2 à 1,8 s, graves coupés sous 250 Hz, aigus coupés au-dessus de 11 kHz, fondus de 15 et 600 ms, niveau harmonisé (+1,6 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'tampon' => ['fichier' => '/assets/son/tampon.mp3', 'role' => 'Note tamponnée, au podium', 'titre' => 'traditional stamp.wav',
            'langue' => 'en', 'auteur' => 'I.fekry', 'source' => 'https://freesound.org/people/I.fekry/sounds/470710/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,48 à 0,95 s, graves coupés sous 60 Hz, aigus coupés au-dessus de 9 kHz, fondus de 3 et 150 ms, niveau harmonisé (-10,3 dB), mono, MP3 24 kHz à 40 kbit/s'],
        'frappe' => ['fichier' => '/assets/son/frappe.mp3', 'role' => 'Nom qui s\'écrit lettre à lettre', 'titre' => 'Typewriter snippet 02',
            'langue' => 'en', 'auteur' => 'cabled_mess', 'source' => 'https://freesound.org/people/cabled_mess/sounds/360602/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0 à 0,12 s, graves coupés sous 200 Hz, fondus de 2 et 40 ms, niveau harmonisé (-0,1 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'declic' => ['fichier' => '/assets/son/declic.mp3', 'role' => 'Flash de pellicule entre deux écrans', 'titre' => 'Old SLR film camera film advance lever and shutter button click',
            'langue' => 'en', 'auteur' => 'khenshom', 'source' => 'https://freesound.org/people/khenshom/sounds/516486/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 3,76 à 4,08 s, graves coupés sous 300 Hz, aigus coupés au-dessus de 12 kHz, fondus de 4 et 60 ms, niveau harmonisé (+0,1 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'interrupteur' => ['fichier' => '/assets/son/interrupteur.mp3', 'role' => 'Ampoules de la loge et mois record qui s\'allument', 'titre' => 'light_switch03',
            'langue' => 'en', 'auteur' => 'funkysandwich', 'source' => 'https://freesound.org/people/funkysandwich/sounds/870282/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,05 à 0,2 s, graves coupés sous 150 Hz, fondus de 3 et 50 ms, niveau harmonisé (+2,5 dB), mono, MP3 32 kHz à 48 kbit/s'],
        'livre' => ['fichier' => '/assets/son/livre.mp3', 'role' => 'Livres posés sur l\'étagère', 'titre' => 'Book Drop - 1',
            'langue' => 'en', 'auteur' => 'SpaceJoe', 'source' => 'https://freesound.org/people/SpaceJoe/sounds/484897/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0,29 à 0,75 s, graves coupés sous 60 Hz, aigus coupés au-dessus de 9 kHz, fondus de 3 et 150 ms, niveau harmonisé (-16,8 dB), mono, MP3 24 kHz à 40 kbit/s'],
        'pierre' => ['fichier' => '/assets/son/pierre.mp3', 'role' => 'Tombe qui se lève, au cimetière', 'titre' => 'Stone Sliding',
            'langue' => 'en', 'auteur' => 'qubodup', 'source' => 'https://freesound.org/people/qubodup/sounds/743262/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 0 à 0,39 s, graves coupés sous 120 Hz, aigus coupés au-dessus de 9 kHz, fondus de 20 et 90 ms, niveau harmonisé (-4,3 dB), mono, MP3 24 kHz à 40 kbit/s'],
        'murmure' => ['fichier' => '/assets/son/murmure.mp3', 'role' => 'Salle qui se remplit, au pays', 'titre' => 'Murmur 1.wav',
            'langue' => 'en', 'auteur' => 'jayfrosting', 'source' => 'https://freesound.org/people/jayfrosting/sounds/333395/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 1 à 3 s, graves coupés sous 150 Hz, aigus coupés au-dessus de 7 kHz, fondus de 350 et 700 ms, niveau harmonisé (+13,2 dB), mono, MP3 24 kHz à 40 kbit/s'],
        'dechirure' => ['fichier' => '/assets/son/dechirure.mp3', 'role' => 'Talon du billet de fin, déchiré', 'titre' => 'Tearing paper - 1',
            'langue' => 'en', 'auteur' => 'Valerie-Vivegnis', 'source' => 'https://freesound.org/people/Valerie-Vivegnis/sounds/759317/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-11', 'modif' => 'aperçu MP3 de Freesound, de 1,25 à 1,58 s, graves coupés sous 200 Hz, aigus coupés au-dessus de 12 kHz, fondus de 4 et 80 ms, niveau harmonisé (-5,9 dB), mono, MP3 32 kHz à 48 kbit/s'],
    ],
    'equivalences' => [
        // Le Tour du monde en quatre-vingts jours (Jules Verne, 1873), chapitre III : parti de Londres le mercredi 2 octobre
        // à 20 h 45, Phileas Fogg doit être de retour au Reform-Club « le samedi 21 décembre, à huit heures quarante-cinq du
        // soir » : 80 jours, 80 × 1 440 = 115 200 min ; lu le 2026-12-10 :
        // https://fr.wikisource.org/wiki/Le_Tour_du_monde_en_quatre-vingts_jours/Chapitre_3
        // Équivalence neutre (décision du 2026-12-10 : aucun trajet lié à une personne réelle).
        'tour_du_monde' => [
            'minutes' => 115200,
            'sur' => "Le tour du monde en 80\u{00A0}jours",
            'fois' => "De quoi boucler %s le tour du monde de Phileas\u{00A0}Fogg.",
            'part' => "De quoi faire %s du tour du monde de Phileas\u{00A0}Fogg.",
            'minimum' => 0.05,
        ],
        // Harry Potter à l'école des sorciers, texte original anglais : 76 944 mots (wordcounter.net, « How Many Words Are
        // There in the Harry Potter Book Series? », 2015-11-23, lu le 2026-12-07 :
        // https://wordcounter.net/blog/tag/harry-potter-word-count), lu à 260 mots par minute, vitesse moyenne de lecture
        // silencieuse d'un roman en anglais par un adulte (Brysbaert, « How many words do we read per minute? A review and
        // meta-analysis of reading rate », Journal of Memory and Language 109, 2019, https://doi.org/10.1016/j.jml.2019.104047,
        // lu le 2026-12-07) : 76 944 / 260 = 296 min.
        'harry_potter' => [
            'minutes' => 296,
            'sur' => 'Harry Potter',
            'fois' => 'De quoi lire %s le premier Harry Potter. En entier, sans sauter de page.',
            'part' => 'De quoi lire %s du premier Harry Potter. Le Choixpeau attendra.',
            'minimum' => 0.25,
        ],
    ],
];
