<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Avis;

use App\Core\Db;
use App\Core\FormGuard;
use App\Membre\Profil;
use App\Oeuvres\Format;
use App\Social\Amis;

/**
 * Notes et avis entre amis (F38 à F40).
 * Qui lit quoi (peutLire) : l'auteur, et ses amis (amitié acceptée, aucun blocage dans un sens ni dans l'autre), sauf si
 * son profil est privé (Profil::VISIBILITES : « même tes amis ne le voient pas »). Un non-ami ne lit rien, même d'un
 * profil public : le cahier des charges dit « visible des amis ». Une ressource qu'on ne peut pas lire répond comme
 * une ressource qui n'existe pas (INTROUVABLE).
 * Cible : (media, tmdb_id, saison), saison 0 pour le titre entier, comme la table avis. La note d'un titre reste
 * suivis.note (F8, une seule source) ; la note d'une saison est avis.note.
 * Avis public (choix de l'auteur, décision du 2026-12-08 ; Publics) : lu aussi de tout visiteur de la fiche, hors blocage ;
 * masqué par la modération, il n'est plus lu que de son auteur. Les règles ci-dessus restent celles d'un avis « Mes amis ».
 * Réactions (F40) : « j'aime » (pas sur son propre avis) par qui lit l'avis ; réponses d'une ligne entre amis seulement,
 * même sous un avis public (Publics). Une réaction d'un membre bloqué par l'auteur de l'avis, ou en blocage avec le
 * lecteur, n'est montrée à personne de concerné.
 * Toutes les écritures portent le membre connecté ; les textes sont nettoyés et plafonnés ici, échappés à l'affichage.
 */
final class Avis
{
    public const TEXTE_MAX = 500;
    public const REPONSE_MAX = 200;
    /** Écritures par heure et par compte (le double par adresse IP) : avis, réponses, « j'aime ». */
    public const ECRITURES_PAR_HEURE = 30;
    public const REPONSES_PAR_HEURE = 60;
    public const JAIME_PAR_HEURE = 200;
    /** Une réponse identique du même membre sur le même avis dans ce délai est un double envoi : ignorée. */
    public const DOUBLON_SECONDES = 120;
    /** Moyenne des amis affichée à partir de ce nombre de notes (en dessous, chaque note se lit déjà dans la liste). */
    public const SEUIL_AMIS = 2;

    public const INTROUVABLE = 'Cet avis n\'existe plus, ou tu ne peux pas le voir. Recharge la page.';
    public const TROP = 'Beaucoup d\'envois d\'un coup : réessaie dans une heure.';
    public const HORS_LISTE = 'Ajoute d\'abord ce titre à ta liste pour le noter ou écrire un avis.';

    // ---------------------------------------------------------------- visibilité

    public static function peutLire(int $lecteur, int $auteur, string $visibiliteAuteur): bool
    {
        if ($lecteur === $auteur) {
            return true;
        }
        return $visibiliteAuteur !== 'prive' && Amis::sontAmis($lecteur, $auteur) && !Amis::bloque($lecteur, $auteur);
    }

    /**
     * Amis dont $membre lit les notes et les avis, indexés par identifiant.
     * @return array<int, array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}>
     */
    public static function amisLisibles(int $membre): array
    {
        $sortie = [];
        foreach (Amis::liste($membre) as $a) {
            if (self::peutLire($membre, $a['id'], $a['visibilite'])) {
                $sortie[$a['id']] = $a;
            }
        }
        return $sortie;
    }

    /** Mention courte sous « Ta note » (panneau « Ton suivi ») pour le membre connecté. */
    public static function visibleDe(): string
    {
        $m = \App\Membre\MembreAuth::current();
        return $m !== null && Profil::visibilite($m['visibilite'] ?? null) === 'prive' ? 'visible de toi seul' : 'visible de tes amis';
    }

    /** Phrase qui dit au membre qui verra sa note et son avis ($visibilite : celle de son profil ; $avis : amis ou public). */
    public static function portee(string $visibilite, string $avis = 'amis'): string
    {
        if ($avis === 'public') {
            return 'Public : tout visiteur de la fiche le lit, avec ton pseudo et ta note.';
        }
        return $visibilite === 'prive' ? 'Ton profil est privé : toi seul le vois.' : 'Visible de tes amis.';
    }

    // ---------------------------------------------------------------- saisie

    /**
     * Texte saisi, nettoyé : retours à la ligne unifiés (ou remplacés par une espace pour une ligne), caractères de
     * contrôle et de direction refusés, espaces de bord retirées, trois lignes vides ou plus ramenées à une.
     * @return array{texte: ?string, erreur: ?string} texte null si vide ; erreur si refusé
     */
    public static function nettoyer(mixed $brut, int $max, bool $uneLigne): array
    {
        if (!is_string($brut) || strlen($brut) > $max * 8 || preg_match('//u', $brut) !== 1) {
            return ['texte' => null, 'erreur' => 'Ce texte ne peut pas être enregistré. Recharge la page et recommence.'];
        }
        $t = str_replace(["\r\n", "\r"], "\n", $brut);
        $t = str_replace("\t", ' ', $t);
        if ($uneLigne) {
            $t = str_replace("\n", ' ', $t);
        }
        // Caractères de contrôle et de direction (U+202A à U+202E, U+2066 à U+2069) : jamais dans un texte montré à d'autres.
        if (preg_match('/[\x00-\x09\x0B-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $t) === 1) {
            return ['texte' => null, 'erreur' => 'Ce texte contient un caractère invisible refusé. Retape-le sans copier-coller.'];
        }
        $t = (string) preg_replace('/[ \x{00A0}]+\n/u', "\n", $t);
        $t = (string) preg_replace("/\n{3,}/", "\n\n", $t);
        if ($uneLigne) {
            $t = (string) preg_replace('/ {2,}/', ' ', $t);
        }
        $t = (string) preg_replace('/^[ \n\x{00A0}]+|[ \n\x{00A0}]+$/u', '', $t);
        if ($t === '') {
            return ['texte' => null, 'erreur' => null];
        }
        $n = mb_strlen($t);
        if ($n > $max) {
            return ['texte' => null, 'erreur' => $max . ' caractères au plus : ton texte en compte ' . $n . '.'];
        }
        return ['texte' => $t, 'erreur' => null];
    }

    /** Cible postée valide (titre de la liste, saison connue) ; message de refus sinon, null si elle va. */
    public static function refusCible(int $membre, string $media, int $tmdb, int $saison): ?string
    {
        if (!in_array($media, ['film', 'serie'], true) || $tmdb < 1 || $saison < 0 || ($media === 'film' && $saison !== 0)) {
            return 'Demande invalide. Recharge la page et recommence.';
        }
        if (Db::run('SELECT 1 FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb])->fetchColumn() === false) {
            return self::HORS_LISTE;
        }
        if ($saison > 0 && Db::run('SELECT 1 FROM saisons s JOIN oeuvres o ON o.id = s.oeuvre_id WHERE o.media = ? AND o.tmdb_id = ? AND s.numero = ?',
            ['serie', $tmdb, $saison])->fetchColumn() === false) {
            return 'Cette saison n\'existe pas. Recharge la page.';
        }
        return null;
    }

    /** Limite de débit d'un usage : par compte et par adresse IP (le double). Chaque appel compte un passage. */
    public static function trop(string $usage, int $membre, int $max): bool
    {
        $cle = 'compte:' . $membre;
        $n = (int) Db::run('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND ip = ? AND created_at >= ?',
            ['avis-' . $usage, $cle, date('Y-m-d H:i:s', time() - 3600)])->fetchColumn();
        if ($n >= $max || FormGuard::rateLimited('avis-' . $usage . '-ip', 2 * $max, 60)) {
            return true;
        }
        Db::run('INSERT INTO rate_limits (bucket, ip, created_at) VALUES (?, ?, ?)', ['avis-' . $usage, $cle, now()]);
        return false;
    }

    // ---------------------------------------------------------------- écriture

    /**
     * Publier ou modifier son avis sur une cible (F39). $visibilite : « amis » ou « public » (Publics::VISIBILITES) ; null
     * garde celle de l'avis existant (« amis » pour un nouvel avis). Repassé entre amis, l'avis perd les « j'aime » des
     * membres qui ne sont pas des amis de l'auteur (ils ne le lisent plus).
     * @return array{etat: string, message: string} etat : ok, refuse, erreur (erreur de saisie, le texte est rendu)
     */
    public static function ecrire(int $membre, string $media, int $tmdb, int $saison, mixed $brut, bool $spoiler, ?string $visibilite = null): array
    {
        if ($visibilite !== null && (!isset(Publics::VISIBILITES[$visibilite]) || !Publics::actif())) {
            $visibilite = null;
        }
        $refus = self::refusCible($membre, $media, $tmdb, $saison);
        if ($refus !== null) {
            return ['etat' => 'refuse', 'message' => $refus];
        }
        $n = self::nettoyer($brut, self::TEXTE_MAX, false);
        if ($n['erreur'] !== null || $n['texte'] === null) {
            return ['etat' => 'erreur', 'message' => $n['erreur'] ?? 'Écris ton avis avant de le publier.'];
        }
        if (self::trop('ecrire', $membre, self::ECRITURES_PAR_HEURE)) {
            return ['etat' => 'refuse', 'message' => self::TROP];
        }
        return Db::transaction(static function () use ($membre, $media, $tmdb, $saison, $n, $spoiler, $visibilite): array {
            $l = Db::run('SELECT id, texte, ' . Publics::colonnes('avis') . ' FROM avis WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND saison = ?', [$membre, $media, $tmdb, $saison])->fetch();
            $avant = $l && $l['texte'] !== null ? (string) $l['visibilite'] : null;
            $apres = $visibilite ?? ($l ? (string) $l['visibilite'] : 'amis');
            if ($l) {
                Db::run('UPDATE avis SET texte = ?, spoiler = ?, ecrit_le = ? WHERE id = ?', [$n['texte'], $spoiler ? 1 : 0, now(), (int) $l['id']]);
                $id = (int) $l['id'];
            } else {
                $id = Db::insert('INSERT INTO avis (membre_id, media, tmdb_id, saison, texte, spoiler, ecrit_le, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$membre, $media, $tmdb, $saison, $n['texte'], $spoiler ? 1 : 0, now(), now()]);
            }
            if (Publics::actif() && (!$l || (string) $l['visibilite'] !== $apres)) {
                Db::run('UPDATE avis SET visibilite = ? WHERE id = ?', [$apres, $id]);
                if ($apres === 'amis') {
                    $amis = Amis::ids($membre);
                    Db::run('DELETE FROM avis_jaime WHERE avis_id = ?' . ($amis !== [] ? ' AND membre_id NOT IN (' . implode(',', array_fill(0, count($amis), '?')) . ')' : ''), [$id, ...$amis]);
                }
            }
            if ($avant === null) {
                return ['etat' => 'ok', 'message' => $apres === 'public' ? 'Avis publié pour tous.' : 'Avis publié.'];
            }
            return ['etat' => 'ok', 'message' => match (true) {
                $avant === $apres => 'Avis modifié.',
                $apres === 'public' => 'Avis modifié : il est public maintenant.',
                default => 'Avis modifié : il n\'est plus public.',
            }];
        });
    }

    /** Supprimer son avis : le texte et ses réactions partent ; la note d'une saison reste. @return bool faux s'il n'y avait pas d'avis */
    public static function supprimer(int $membre, string $media, int $tmdb, int $saison): bool
    {
        return Db::transaction(static function () use ($membre, $media, $tmdb, $saison): bool {
            $l = Db::run('SELECT id, note FROM avis WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND saison = ? AND texte IS NOT NULL',
                [$membre, $media, $tmdb, $saison])->fetch();
            if (!$l) {
                return false;
            }
            $id = (int) $l['id'];
            Db::run('DELETE FROM avis_jaime WHERE avis_id = ?', [$id]);
            Db::run('DELETE FROM avis_reponses WHERE avis_id = ?', [$id]);
            if ($l['note'] === null) {
                Db::run('DELETE FROM avis WHERE id = ?', [$id]);
            } else {
                Db::run('UPDATE avis SET texte = NULL, spoiler = 0, ecrit_le = NULL WHERE id = ?', [$id]);
                if (Publics::actif()) {
                    Db::run('UPDATE avis SET visibilite = ?, masque_le = NULL, masque_raison = NULL WHERE id = ?', ['amis', $id]);
                }
            }
            // Ses signalements partent avec le texte (le journal de modération reste).
            if (Publics::actif()) {
                \App\Communaute\Objets::oublier('avis', $id);
            }
            return true;
        });
    }

    /**
     * Note d'une saison (F38), en demi-points (1 à 10), null pour l'effacer. La note du titre passe par /suivi/note/.
     * @return array{etat: string, message: string}
     */
    public static function noterSaison(int $membre, int $tmdb, int $saison, ?int $note): array
    {
        if ($saison < 1 || ($note !== null && ($note < 1 || $note > 10))) {
            return ['etat' => 'refuse', 'message' => 'Cette note n\'existe pas.'];
        }
        $refus = self::refusCible($membre, 'serie', $tmdb, $saison);
        if ($refus !== null) {
            return ['etat' => 'refuse', 'message' => $refus];
        }
        Db::transaction(static function () use ($membre, $tmdb, $saison, $note): void {
            $l = Db::run('SELECT id, texte FROM avis WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND saison = ?', [$membre, 'serie', $tmdb, $saison])->fetch();
            if (!$l && $note !== null) {
                Db::run('INSERT INTO avis (membre_id, media, tmdb_id, saison, note, cree_le) VALUES (?, ?, ?, ?, ?, ?)', [$membre, 'serie', $tmdb, $saison, $note, now()]);
            } elseif ($l && $note === null && $l['texte'] === null) {
                Db::run('DELETE FROM avis WHERE id = ?', [(int) $l['id']]);
            } elseif ($l) {
                Db::run('UPDATE avis SET note = ? WHERE id = ?', [$note, (int) $l['id']]);
            }
        });
        return ['etat' => 'ok', 'message' => $note === null ? 'Note de la saison effacée.' : 'Saison notée ' . self::chiffre($note) . ' sur 5.'];
    }

    /**
     * « J'aime » sur l'avis d'un ami (F40) : $aime vrai pose, faux retire (même envoi deux fois, même résultat).
     * @return array{etat: string, message: string} etat : ok, refuse, introuvable
     */
    public static function aimer(int $membre, int $avisId, bool $aime): array
    {
        $a = self::lisible($membre, $avisId);
        if ($a === null) {
            return ['etat' => 'introuvable', 'message' => self::INTROUVABLE];
        }
        if ($a['membre_id'] === $membre) {
            return ['etat' => 'refuse', 'message' => 'C\'est ton avis : les autres peuvent l\'aimer, pas toi.'];
        }
        if (self::trop('jaime', $membre, self::JAIME_PAR_HEURE)) {
            return ['etat' => 'refuse', 'message' => self::TROP];
        }
        if ($aime) {
            if (Db::run('SELECT 1 FROM avis_jaime WHERE avis_id = ? AND membre_id = ?', [$avisId, $membre])->fetchColumn() === false) {
                try {
                    Db::run('INSERT INTO avis_jaime (avis_id, membre_id, cree_le) VALUES (?, ?, ?)', [$avisId, $membre, now()]);
                } catch (\PDOException) {
                    // Deux envois simultanés : la clé primaire garde un seul « j'aime ».
                }
            }
            return ['etat' => 'ok', 'message' => 'Tu aimes l\'avis de ' . $a['pseudo'] . '.'];
        }
        Db::run('DELETE FROM avis_jaime WHERE avis_id = ? AND membre_id = ?', [$avisId, $membre]);
        return ['etat' => 'ok', 'message' => '« J\'aime » retiré.'];
    }

    /**
     * Réponse d'une ligne sur un avis lisible (F40), par un ami ou par l'auteur lui-même.
     * @return array{etat: string, message: string} etat : ok, refuse, erreur, introuvable
     */
    public static function repondre(int $membre, int $avisId, mixed $brut): array
    {
        $a = self::lisible($membre, $avisId);
        // Réponses entre amis seulement, même sous un avis public (Publics) : un avis lu sans être ami se répond comme un
        // avis introuvable.
        if ($a === null || ($a['membre_id'] !== $membre && !$a['ami'])) {
            return ['etat' => 'introuvable', 'message' => self::INTROUVABLE];
        }
        // On ne se répond pas à soi-même : sous son avis, on lit les réponses des amis, on modifie son texte.
        if ((int) $a['membre_id'] === $membre) {
            return ['etat' => 'refuse', 'message' => 'Pas de réponse sous ton propre avis : modifie-le plutôt.'];
        }
        $n = self::nettoyer($brut, self::REPONSE_MAX, true);
        if ($n['erreur'] !== null || $n['texte'] === null) {
            return ['etat' => 'erreur', 'message' => $n['erreur'] ?? 'Écris ta réponse avant de l\'envoyer.'];
        }
        $dernier = Db::run('SELECT texte, cree_le FROM avis_reponses WHERE avis_id = ? AND membre_id = ? ORDER BY id DESC LIMIT 1', [$avisId, $membre])->fetch();
        if ($dernier && $dernier['texte'] === $n['texte'] && strtotime((string) $dernier['cree_le']) >= time() - self::DOUBLON_SECONDES) {
            return ['etat' => 'ok', 'message' => 'Réponse envoyée.'];
        }
        if (self::trop('repondre', $membre, self::REPONSES_PAR_HEURE)) {
            return ['etat' => 'refuse', 'message' => self::TROP];
        }
        Db::run('INSERT INTO avis_reponses (avis_id, membre_id, texte, cree_le) VALUES (?, ?, ?, ?)', [$avisId, $membre, $n['texte'], now()]);
        return ['etat' => 'ok', 'message' => 'Réponse envoyée.'];
    }

    /** Supprimer une réponse : la sienne, ou n'importe quelle réponse sur son propre avis. @return bool faux sinon */
    public static function supprimerReponse(int $membre, int $reponseId): bool
    {
        $r = Db::run('SELECT r.membre_id, a.membre_id AS auteur FROM avis_reponses r JOIN avis a ON a.id = r.avis_id WHERE r.id = ?', [$reponseId])->fetch();
        if (!$r || ((int) $r['membre_id'] !== $membre && (int) $r['auteur'] !== $membre)) {
            return false;
        }
        return Db::run('DELETE FROM avis_reponses WHERE id = ?', [$reponseId])->rowCount() === 1;
    }

    // ---------------------------------------------------------------- lecture

    /**
     * Avis (avec texte) lisible par $lecteur, ou null : inexistant, sans texte, masqué (pour un autre que l'auteur), ou ni
     * public ni d'un auteur qu'il lit entre amis. ami : vrai si $lecteur le lit comme ami (ou l'a écrit).
     * @return ?array{id: int, membre_id: int, pseudo: string, media: string, tmdb_id: int, saison: int, ami: bool}
     */
    public static function lisible(int $lecteur, int $avisId): ?array
    {
        $a = Db::run('SELECT a.id, a.membre_id, a.media, a.tmdb_id, a.saison, m.pseudo, m.visibilite AS profil, ' . Publics::colonnes() . ' FROM avis a JOIN membres m ON m.id = a.membre_id'
            . ' WHERE a.id = ? AND a.texte IS NOT NULL AND m.confirme_le IS NOT NULL', [$avisId])->fetch();
        if (!$a) {
            return null;
        }
        $auteur = (int) $a['membre_id'];
        $ami = self::peutLire($lecteur, $auteur, Profil::visibilite($a['profil'] ?? null));
        $lit = $lecteur === $auteur || ($a['masque_le'] === null && ($ami || ($a['visibilite'] === 'public' && !Amis::bloque($lecteur, $auteur))));
        if (!$lit) {
            return null;
        }
        return ['id' => (int) $a['id'], 'membre_id' => $auteur, 'pseudo' => (string) $a['pseudo'],
            'media' => (string) $a['media'], 'tmdb_id' => (int) $a['tmdb_id'], 'saison' => (int) $a['saison'], 'ami' => $ami];
    }

    /** @return ?array{id: int, note: ?int, texte: ?string, spoiler: bool, ecrit_le: ?string, visibilite: string, masque: ?string} ligne du membre sur la cible */
    public static function mien(int $membre, string $media, int $tmdb, int $saison): ?array
    {
        $l = Db::run('SELECT a.id, a.note, a.texte, a.spoiler, a.ecrit_le, ' . Publics::colonnes() . ' FROM avis a WHERE a.membre_id = ? AND a.media = ? AND a.tmdb_id = ? AND a.saison = ?', [$membre, $media, $tmdb, $saison])->fetch();
        return $l ? self::ligneAvis($l) : null;
    }

    /**
     * Notes et avis des amis lisibles sur une cible : ceux qui ont un avis d'abord (le plus récent en tête), puis ceux
     * qui ont seulement noté (meilleure note en tête).
     * @return list<array{ami: array{id: int, pseudo: string, avatar: string, visibilite: string, depuis: string}, note: ?int, avis: ?array{id: int, note: ?int, texte: ?string, spoiler: bool, ecrit_le: ?string}}>
     */
    public static function desAmis(int $lecteur, string $media, int $tmdb, int $saison): array
    {
        $amis = self::amisLisibles($lecteur);
        if ($amis === []) {
            return [];
        }
        $ids = array_keys($amis);
        $place = implode(',', array_fill(0, count($ids), '?'));
        $notes = [];
        if ($saison === 0) {
            foreach (Db::run("SELECT membre_id, note FROM suivis WHERE media = ? AND tmdb_id = ? AND note IS NOT NULL AND membre_id IN ($place)", [$media, $tmdb, ...$ids])->fetchAll() as $l) {
                $notes[(int) $l['membre_id']] = (int) $l['note'];
            }
        }
        $avis = [];
        foreach (Db::run('SELECT a.id, a.membre_id, a.note, a.texte, a.spoiler, a.ecrit_le, ' . Publics::colonnes() . " FROM avis a WHERE a.media = ? AND a.tmdb_id = ? AND a.saison = ? AND a.membre_id IN ($place)", [$media, $tmdb, $saison, ...$ids])->fetchAll() as $l) {
            // Avis masqué par la modération : plus lu de personne d'autre que son auteur ; la note reste.
            if ($l['masque_le'] !== null) {
                $l['texte'] = null;
            }
            $avis[(int) $l['membre_id']] = self::ligneAvis($l);
            if ($saison > 0 && $l['note'] !== null) {
                $notes[(int) $l['membre_id']] = (int) $l['note'];
            }
        }
        $sortie = [];
        foreach ($amis as $id => $ami) {
            $a = isset($avis[$id]) && $avis[$id]['texte'] !== null ? $avis[$id] : null;
            if ($a === null && !isset($notes[$id])) {
                continue;
            }
            $sortie[] = ['ami' => $ami, 'note' => $notes[$id] ?? null, 'avis' => $a];
        }
        usort($sortie, static fn (array $x, array $y): int => [$y['avis'] !== null, (string) ($y['avis']['ecrit_le'] ?? ''), $y['note'] ?? 0, $x['ami']['pseudo']]
            <=> [$x['avis'] !== null, (string) ($x['avis']['ecrit_le'] ?? ''), $x['note'] ?? 0, $y['ami']['pseudo']]);
        return $sortie;
    }

    /** @param list<?int> $notes demi-points @return ?float moyenne sur 5 à une décimale, null sous SEUIL_AMIS notes */
    public static function moyenne(array $notes): ?float
    {
        $notes = array_values(array_filter($notes, 'is_int'));
        return count($notes) >= self::SEUIL_AMIS ? round(array_sum($notes) / count($notes) / 2, 1) : null;
    }

    /**
     * Moyenne de Kinzo pour une saison : à partir de App\Suivi\Notes::SEUIL notes (dès la première depuis le 2026-12-08),
     * jamais qui a noté.
     * @return array{nombre: int, moyenne: ?float}
     */
    public static function kinzoSaison(int $tmdb, int $saison): array
    {
        $r = Db::run('SELECT COUNT(note) AS n, AVG(note) AS m FROM avis WHERE media = ? AND tmdb_id = ? AND saison = ? AND note IS NOT NULL', ['serie', $tmdb, $saison])->fetch();
        $n = (int) ($r['n'] ?? 0);
        return ['nombre' => $n, 'moyenne' => $n >= \App\Suivi\Notes::SEUIL ? round((float) $r['m'] / 2, 1) : null];
    }

    /**
     * Réactions des avis lus par $lecteur. $auteurs : identifiant d'avis => identifiant de son auteur.
     * @param array<int, int> $auteurs
     * @return array<int, array{jaime: int, moi: bool, reponses: list<array{id: int, pseudo: string, avatar: string, texte: string, cree_le: string, supprimable: bool, moi: bool}>}>
     */
    public static function reactions(int $lecteur, array $auteurs): array
    {
        $sortie = [];
        foreach ($auteurs as $id => $_) {
            $sortie[$id] = ['jaime' => 0, 'moi' => false, 'reponses' => []];
        }
        if ($auteurs === []) {
            return $sortie;
        }
        $ids = array_keys($auteurs);
        $place = implode(',', array_fill(0, count($ids), '?'));
        $jaime = Db::run("SELECT avis_id, membre_id FROM avis_jaime WHERE avis_id IN ($place)", $ids)->fetchAll();
        $reponses = Db::run("SELECT r.id, r.avis_id, r.membre_id, r.texte, r.cree_le, m.pseudo, m.avatar FROM avis_reponses r JOIN membres m ON m.id = r.membre_id"
            . " WHERE r.avis_id IN ($place) ORDER BY r.cree_le, r.id", $ids)->fetchAll();
        $bloques = self::blocages([$lecteur, ...array_values($auteurs), ...array_map('intval', array_column($jaime, 'membre_id')), ...array_map('intval', array_column($reponses, 'membre_id'))]);
        $cache = static fn (int $x, int $y): bool => isset($bloques[$x . ':' . $y]);
        foreach ($jaime as $j) {
            $avis = (int) $j['avis_id'];
            $qui = (int) $j['membre_id'];
            if ($cache($qui, $auteurs[$avis]) || ($qui !== $lecteur && $cache($qui, $lecteur))) {
                continue;
            }
            $sortie[$avis]['jaime']++;
            $sortie[$avis]['moi'] = $sortie[$avis]['moi'] || $qui === $lecteur;
        }
        foreach ($reponses as $r) {
            $avis = (int) $r['avis_id'];
            $qui = (int) $r['membre_id'];
            if ($cache($qui, $auteurs[$avis]) || ($qui !== $lecteur && $cache($qui, $lecteur))) {
                continue;
            }
            $sortie[$avis]['reponses'][] = [
                'id' => (int) $r['id'],
                'pseudo' => (string) $r['pseudo'],
                'avatar' => Profil::avatar($r['avatar'] ?? null, $qui),
                'texte' => (string) $r['texte'],
                'cree_le' => (string) $r['cree_le'],
                'supprimable' => $qui === $lecteur || $auteurs[$avis] === $lecteur,
                'moi' => $qui === $lecteur,
            ];
        }
        return $sortie;
    }

    /**
     * Vrai si le membre a tout vu de la cible : le titre fini au moins une fois (passage terminé, film vu), ou pour une
     * saison, chacun de ses épisodes connus coché au moins une fois. Un avis à spoilers n'est alors plus replié (F26).
     */
    public static function aToutVu(int $membre, string $media, int $tmdb, int $saison): bool
    {
        $fois = Db::run('SELECT fois FROM suivis WHERE membre_id = ? AND media = ? AND tmdb_id = ?', [$membre, $media, $tmdb])->fetchColumn();
        if ($fois !== false && (int) $fois >= 1) {
            return true;
        }
        if ($saison < 1) {
            return false;
        }
        $total = (int) Db::run('SELECT COUNT(*) FROM episodes e JOIN saisons s ON s.id = e.saison_id JOIN oeuvres o ON o.id = s.oeuvre_id'
            . ' WHERE o.media = ? AND o.tmdb_id = ? AND s.numero = ?', ['serie', $tmdb, $saison])->fetchColumn();
        $vus = (int) Db::run('SELECT COUNT(DISTINCT episode) FROM visionnages WHERE membre_id = ? AND media = ? AND tmdb_id = ? AND saison = ?',
            [$membre, 'serie', $tmdb, $saison])->fetchColumn();
        return $total > 0 && $vus >= $total;
    }

    /**
     * Derniers avis écrits par $auteur, lus par $lecteur (profil) ; rien s'il ne peut pas les lire.
     * @param array{id: int, visibilite: string} $auteur
     * @return list<array{id: int, media: string, tmdb_id: int, saison: int, type: string, titre: string, note: ?int, texte: string, spoiler: bool, ecrit_le: string, vu: bool}>
     */
    public static function derniers(int $lecteur, array $auteur, int $nombre = 3): array
    {
        if (!self::peutLire($lecteur, $auteur['id'], $auteur['visibilite'])) {
            return [];
        }
        $lignes = Db::run('SELECT a.id, a.media, a.tmdb_id, a.saison, a.note, a.texte, a.spoiler, a.ecrit_le, o.type, o.titre, s.note AS note_titre'
            . ' FROM avis a JOIN oeuvres o ON o.media = a.media AND o.tmdb_id = a.tmdb_id'
            . ' LEFT JOIN suivis s ON s.membre_id = a.membre_id AND s.media = a.media AND s.tmdb_id = a.tmdb_id'
            . ' WHERE a.membre_id = ? AND a.texte IS NOT NULL' . ($lecteur !== $auteur['id'] && Publics::actif() ? ' AND a.masque_le IS NULL' : '')
            . ' ORDER BY a.ecrit_le DESC, a.id DESC LIMIT ' . max(1, min(20, $nombre)), [$auteur['id']])->fetchAll();
        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'media' => (string) $l['media'],
            'tmdb_id' => (int) $l['tmdb_id'],
            'saison' => (int) $l['saison'],
            'type' => (string) $l['type'],
            'titre' => (string) $l['titre'],
            'note' => (int) $l['saison'] > 0 ? ($l['note'] !== null ? (int) $l['note'] : null) : ($l['note_titre'] !== null ? (int) $l['note_titre'] : null),
            'texte' => (string) $l['texte'],
            'spoiler' => (int) $l['spoiler'] === 1,
            'ecrit_le' => (string) $l['ecrit_le'],
            'vu' => $lecteur === $auteur['id'] || self::aToutVu($lecteur, (string) $l['media'], (int) $l['tmdb_id'], (int) $l['saison']),
        ], $lignes);
    }

    // ---------------------------------------------------------------- stats (F38)

    /**
     * Ta note moyenne par genre : notes des titres (suivis.note), un titre compte dans chacun de ses genres.
     * @return list<array{genre: string, moyenne: float, nombre: int}> les $max genres les plus notés, du mieux noté au moins bien
     */
    public static function moyennesParGenre(int $membre, int $max = 10): array
    {
        $parGenre = [];
        foreach (Db::run('SELECT s.note, o.genres FROM suivis s JOIN oeuvres o ON o.media = s.media AND o.tmdb_id = s.tmdb_id WHERE s.membre_id = ? AND s.note IS NOT NULL', [$membre])->fetchAll() as $l) {
            $genres = is_string($l['genres']) ? json_decode($l['genres'], true) : null;
            foreach (Format::genres(is_array($genres) ? array_values(array_filter($genres, 'is_string')) : []) as $g) {
                $parGenre[$g][] = (int) $l['note'];
            }
        }
        $sortie = [];
        foreach ($parGenre as $g => $notes) {
            $sortie[] = ['genre' => (string) $g, 'moyenne' => round(array_sum($notes) / count($notes) / 2, 1), 'nombre' => count($notes)];
        }
        // Les genres les plus notés gardés, puis rangés du mieux noté au moins bien noté.
        usort($sortie, static fn (array $a, array $b): int => [$b['nombre'], $a['genre']] <=> [$a['nombre'], $b['genre']]);
        $sortie = array_slice($sortie, 0, $max);
        usort($sortie, static fn (array $a, array $b): int => [$b['moyenne'], $b['nombre'], $a['genre']] <=> [$a['moyenne'], $a['nombre'], $b['genre']]);
        return $sortie;
    }

    /**
     * Toi vs tes amis : ta moyenne, celle de tes amis lisibles, et ami par ami, sur les titres que vous avez notés tous
     * les deux.
     * @return array{moi: array{nombre: int, moyenne: ?float}, amis: array{nombre: int, moyenne: ?float}, duos: list<array{ami: array{id: int, pseudo: string, avatar: string}, communs: int, moi: float, lui: float}>, nbAmis: int}
     */
    public static function versusAmis(int $membre): array
    {
        $mes = [];
        foreach (Db::run('SELECT media, tmdb_id, note FROM suivis WHERE membre_id = ? AND note IS NOT NULL', [$membre])->fetchAll() as $l) {
            $mes[$l['media'] . ':' . $l['tmdb_id']] = (int) $l['note'];
        }
        $amis = self::amisLisibles($membre);
        $leurs = [];
        if ($amis !== []) {
            $ids = array_keys($amis);
            $place = implode(',', array_fill(0, count($ids), '?'));
            foreach (Db::run("SELECT membre_id, media, tmdb_id, note FROM suivis WHERE note IS NOT NULL AND membre_id IN ($place)", $ids)->fetchAll() as $l) {
                $leurs[(int) $l['membre_id']][$l['media'] . ':' . $l['tmdb_id']] = (int) $l['note'];
            }
        }
        $duos = [];
        $toutes = [];
        foreach ($leurs as $id => $notes) {
            array_push($toutes, ...array_values($notes));
            $communs = array_intersect_key($notes, $mes);
            if ($communs === []) {
                continue;
            }
            $duos[] = [
                'ami' => ['id' => $id, 'pseudo' => $amis[$id]['pseudo'], 'avatar' => $amis[$id]['avatar']],
                'communs' => count($communs),
                'moi' => round(array_sum(array_intersect_key($mes, $communs)) / count($communs) / 2, 1),
                'lui' => round(array_sum($communs) / count($communs) / 2, 1),
            ];
        }
        usort($duos, static fn (array $a, array $b): int => [$b['communs'], $a['ami']['pseudo']] <=> [$a['communs'], $b['ami']['pseudo']]);
        $moy = static fn (array $n): ?float => $n === [] ? null : round(array_sum($n) / count($n) / 2, 1);
        return [
            'moi' => ['nombre' => count($mes), 'moyenne' => $moy(array_values($mes))],
            'amis' => ['nombre' => count($toutes), 'moyenne' => $moy($toutes)],
            'duos' => $duos,
            'nbAmis' => count($amis),
        ];
    }

    // ---------------------------------------------------------------- export (RGPD art. 15 et 20)

    /** @return array<string, mixed> */
    public static function exporter(int $membre): array
    {
        $avis = Db::run('SELECT a.media, a.tmdb_id, a.saison, a.note, a.texte, a.spoiler, a.ecrit_le, a.cree_le, ' . Publics::colonnes() . ' FROM avis a WHERE a.membre_id = ? ORDER BY a.id', [$membre])->fetchAll();
        $reponses = Db::run('SELECT a.media, a.tmdb_id, a.saison, r.texte, r.cree_le FROM avis_reponses r JOIN avis a ON a.id = r.avis_id WHERE r.membre_id = ? ORDER BY r.id', [$membre])->fetchAll();
        $jaime = Db::run('SELECT a.media, a.tmdb_id, a.saison, j.cree_le FROM avis_jaime j JOIN avis a ON a.id = j.avis_id WHERE j.membre_id = ? ORDER BY j.cree_le', [$membre])->fetchAll();
        return [
            'avis' => array_map(static fn (array $l): array => [
                'media' => $l['media'], 'tmdb_id' => (int) $l['tmdb_id'], 'saison' => (int) $l['saison'] ?: null,
                'note_saison' => $l['note'] !== null ? (int) $l['note'] / 2 : null, 'texte' => $l['texte'], 'spoiler' => (int) $l['spoiler'] === 1,
                // Qui lit l'avis (« amis » ou « public ») ; masqué par la modération : date et raison.
                'visibilite' => $l['texte'] !== null ? (string) $l['visibilite'] : null,
                'masque_le' => $l['masque_le'], 'masque_raison' => $l['masque_raison'],
                'ecrit_le' => $l['ecrit_le'], 'cree_le' => $l['cree_le'],
            ], $avis),
            // Réponses et « j'aime » sur les avis des autres : le titre visé seulement, sans l'auteur de l'avis (sa donnée).
            'reponses' => array_map(static fn (array $l): array => ['media' => $l['media'], 'tmdb_id' => (int) $l['tmdb_id'], 'saison' => (int) $l['saison'] ?: null, 'texte' => $l['texte'], 'le' => $l['cree_le']], $reponses),
            'jaime' => array_map(static fn (array $l): array => ['media' => $l['media'], 'tmdb_id' => (int) $l['tmdb_id'], 'saison' => (int) $l['saison'] ?: null, 'le' => $l['cree_le']], $jaime),
            'top' => Top::exporter($membre),
        ];
    }

    // ---------------------------------------------------------------- outils

    /** Note en demi-points écrite pour un humain : 7 => « 3,5 ». */
    public static function chiffre(int $demiPoints): string
    {
        return str_replace('.', ',', (string) ($demiPoints / 2));
    }

    /** Moyenne sur 5 écrite : 4.0 => « 4 », 3.7 => « 3,7 ». */
    public static function moyenneTexte(float $m): string
    {
        return \App\Suivi\Notes::chiffre($m);
    }

    /**
     * @param array<string, mixed> $l
     * @return array{id: int, note: ?int, texte: ?string, spoiler: bool, ecrit_le: ?string, visibilite: string, masque: ?string} masque : raison du masquage
     */
    private static function ligneAvis(array $l): array
    {
        return [
            'id' => (int) $l['id'],
            'note' => $l['note'] !== null ? (int) $l['note'] : null,
            'texte' => is_string($l['texte']) ? $l['texte'] : null,
            'spoiler' => (int) $l['spoiler'] === 1,
            'ecrit_le' => is_string($l['ecrit_le']) ? $l['ecrit_le'] : null,
            'visibilite' => ($l['visibilite'] ?? 'amis') === 'public' ? 'public' : 'amis',
            'masque' => ($l['masque_le'] ?? null) !== null ? (string) $l['masque_raison'] : null,
        ];
    }

    /**
     * Blocages entre ces membres, dans les deux sens : clés « x:y » et « y:x ».
     * @param list<int> $membres @return array<string, true>
     */
    private static function blocages(array $membres): array
    {
        $membres = array_values(array_unique($membres));
        $place = implode(',', array_fill(0, count($membres), '?'));
        $sortie = [];
        foreach (Db::run("SELECT membre_id, bloque_id FROM blocages WHERE membre_id IN ($place) AND bloque_id IN ($place)", [...$membres, ...$membres])->fetchAll() as $b) {
            $sortie[$b['membre_id'] . ':' . $b['bloque_id']] = true;
            $sortie[$b['bloque_id'] . ':' . $b['membre_id']] = true;
        }
        return $sortie;
    }
}
