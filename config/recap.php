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
    // Son du récap (décision du 2026-12-09) : coupé au départ, chargé au premier clic (recap.js). Fichiers sous CC0 1.0
    // seulement, licence lue sur la page de chaque son (lu_le) ; aperçu MP3 de Freesound réencodé (modif). Source unique
    // des fichiers servis (templates/recap/recap.php), de /credits/ et de NOTICE (à tenir à jour ensemble).
    'sons' => [
        'ambiance' => ['fichier' => '/assets/son/ambiance.mp3', 'role' => 'Musique d\'ambiance', 'titre' => 'Dusty rhodes neo soul loop 75bpm.aif',
            'auteur' => 'modcam.music', 'source' => 'https://freesound.org/people/modcam.music/sounds/676586/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'volume baissé de 5,5 dB, MP3 64 kbit/s'],
        'rideau' => ['fichier' => '/assets/son/rideau.mp3', 'role' => 'Rideau', 'titre' => 'Curtains Opening or Closing 3 Short.wav',
            'auteur' => 'RutgerMuller', 'source' => 'https://freesound.org/people/RutgerMuller/sounds/51139/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'fondu de fin, mono, MP3 48 kbit/s'],
        'projecteur' => ['fichier' => '/assets/son/projecteur.mp3', 'role' => 'Projecteur', 'titre' => 'Cinema-Projector.wav',
            'auteur' => 'Dr. Macak', 'source' => 'https://freesound.org/people/Dr.%20Macak/sounds/253758/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'démarrage seul (3 s), fondus, mono, MP3 48 kbit/s'],
        'billet' => ['fichier' => '/assets/son/billet.mp3', 'role' => 'Billet déchiré', 'titre' => 'tearing paper4.wav',
            'auteur' => 'keweldog', 'source' => 'https://freesound.org/people/keweldog/sounds/181773/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'déchirure seule, fondu, mono, MP3 48 kbit/s'],
    ],
    'equivalences' => [
        // Paris (point zéro, parvis de Notre-Dame, 48.8534, 2.3488) à Huelgoat (place Aristide-Briand, 48.3636, -3.7469)
        // à pied : 527,9 km, 423 735 s de marche (117 h 42), itinéraire piéton d'OpenStreetMap (moteur FOSSGIS OSRM, profil
        // foot), lu le 2026-12-07 :
        // https://www.openstreetmap.org/directions?engine=fossgis_osrm_foot&route=48.8534%2C2.3488%3B48.3636%2C-3.7469
        // https://routing.openstreetmap.de/routed-foot/route/v1/driving/2.3488,48.8534;-3.7469,48.3636?overview=false
        'huelgoat' => [
            'minutes' => 7062,
            // Espaces insécables (\u{00A0}) : « à pied » et le dernier mot ne restent jamais seuls en bout de ligne.
            'sur' => "Paris-Huelgoat à\u{00A0}pied",
            'fois' => "Tu aurais pu faire Paris-Huelgoat à\u{00A0}pied %s. Sans les\u{00A0}pauses.",
            'part' => "Tu aurais fait %s du chemin Paris-Huelgoat à\u{00A0}pied. Courage pour la\u{00A0}suite.",
            'minimum' => 0.1,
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
