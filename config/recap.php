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
    // Son du récap (décision du 2026-12-09, revue le même jour à la demande de l'humain : musique plus rythmée, bruitage
    // du rideau retiré, bruitages discrets d'une même famille aux moments clés) : coupé au départ, chargé au premier clic
    // (recap.js). Fichiers sous CC0 1.0 seulement, licence lue sur la page de chaque son (lu_le) ; aperçu MP3 de Freesound
    // réencodé (modif). Bruitages : tous de Qvantor (même synthétiseur, Chisper), plus bas que la musique. Source unique
    // des fichiers servis (templates/recap/recap.php), de /credits/ et de NOTICE (à tenir à jour ensemble).
    'sons' => [
        'musique' => ['fichier' => '/assets/son/musique.mp3', 'role' => 'Musique', 'titre' => 'Wide Open.wav',
            'auteur' => 'BaDoink', 'source' => 'https://freesound.org/people/BaDoink/sounds/585572/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'volume ramené à -20 LUFS, mono, MP3 40 kbit/s'],
        'ouverture' => ['fichier' => '/assets/son/ouverture.mp3', 'role' => 'Ouverture du récap', 'titre' => 'Whoosh Impact',
            'auteur' => 'Qvantor', 'source' => 'https://freesound.org/people/Qvantor/sounds/879270/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'volume baissé, fondu de fin, mono, MP3 48 kbit/s'],
        'transition' => ['fichier' => '/assets/son/transition.mp3', 'role' => 'Passage d\'un écran à l\'autre', 'titre' => 'UI Hover Micro Swish',
            'auteur' => 'Qvantor', 'source' => 'https://freesound.org/people/Qvantor/sounds/878248/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'volume baissé de 6 dB, mono, MP3 48 kbit/s'],
        'compte' => ['fichier' => '/assets/son/compte.mp3', 'role' => 'Chiffre qui finit de compter', 'titre' => 'Success Chime',
            'auteur' => 'Qvantor', 'source' => 'https://freesound.org/people/Qvantor/sounds/878601/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'volume baissé, fondu de fin, mono, MP3 48 kbit/s'],
        'top' => ['fichier' => '/assets/son/top.mp3', 'role' => 'Révélation du titre en tête', 'titre' => 'Shine Chime',
            'auteur' => 'Qvantor', 'source' => 'https://freesound.org/people/Qvantor/sounds/879797/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'volume baissé, fondu de fin, mono, MP3 48 kbit/s'],
        'fin' => ['fichier' => '/assets/son/fin.mp3', 'role' => 'Écran final', 'titre' => 'Achievement Unlocked',
            'auteur' => 'Qvantor', 'source' => 'https://freesound.org/people/Qvantor/sounds/878604/', 'licence' => 'CC0 1.0',
            'lu_le' => '2026-12-09', 'modif' => 'volume baissé, fondu de fin, mono, MP3 48 kbit/s'],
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
