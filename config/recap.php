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
    // effet de jeu vidéo, mais qui avance, au rythme d'un réel) : coupé au départ, chargé au premier clic (recap.js). Une
    // musique (100,9 s : la durée d'un Wrapped aux écrans rallongés de 2 s, en boucle au-delà) et des bruitages organiques
    // calés sur la mise en scène : le projecteur 35 mm qui démarre pendant l'amorce ; au compteur, une touche de caisse
    // enregistreuse par billet qui se pose (de plus en plus aiguë) et la sonnette du guichet quand le total d'heures
    // s'affiche ; au cimetière, le vent et une cloche au loin. Rien aux passages d'écran. Fichiers sous CC0 ou CC BY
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
        'billet' => ['fichier' => '/assets/son/billet.mp3', 'role' => 'Billet qui se pose, au compteur', 'titre' => 'Antique Cash Register',
            'langue' => 'en', 'auteur' => 'sound_and_fury', 'source' => 'https://freesound.org/people/sound_and_fury/sounds/878692/', 'source_nom' => 'Freesound',
            'licence' => 'CC0 1.0', 'licence_url' => 'https://creativecommons.org/publicdomain/zero/1.0/deed.fr',
            'lu_le' => '2026-12-10', 'modif' => 'une seule frappe de touche (2,40 à 2,54 s), graves coupés sous 180 Hz, niveau ajusté, fondu de fin, mono, MP3 32 kHz à 64 kbit/s ; jouée un peu plus vite à chaque billet'],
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
