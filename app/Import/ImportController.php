<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

use App\Core\Csrf;
use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreAuth;
use App\Membre\MembreController;
use App\Membre\MembreMails;

/**
 * Page d'import (Réglages, Importer mon historique) et ses formulaires : envoi, Continuer, titres à vérifier, Arrêter.
 * Réservée aux comptes, noindex, jamais en cache. Chaque envoi : origine puis session puis jeton CSRF ; limite de débit
 * par compte et par IP ; un membre n'agit que sur son import (aucun identifiant d'import dans un formulaire).
 * Sans JavaScript : redirection 303 vers la page, phrase de compte rendu sous le titre.
 */
final class ImportController
{
    /** Adresse de la page : sous Réglages (/reglages/import/). */
    public static function page(): string
    {
        return rtrim(MembreMails::page(), '/') . '/import/';
    }

    /** GET /reglages/import/ */
    public static function afficher(): void
    {
        $membre = MembreController::membre();
        header('X-Robots-Tag: noindex, nofollow');
        $import = Import::dernier((int) $membre['id']);
        View::render('import/import', [
            'title' => 'Importer mon historique',
            'noindex' => true,
            // Bandeau de la section « Moi », comme Réglages (profil-onglets.css).
            'styles' => ['/assets/css/espace-membre.css', '/assets/css/profil-onglets.css', '/assets/css/import.css'],
            'membre' => $membre,
            'import' => $import,
            'bilan' => $import !== null ? Import::bilan($import) : null,
            'octets' => (int) Import::reglage('octets'),
            'page' => self::page(),
        ], (string) config('app.layout', 'layout'));
    }

    /** POST /reglages/import/ : envoi des fichiers d'export (ZIP, CSV, ou XML de MyAnimeList, gzip ou non). */
    public static function envoyer(): void
    {
        Csrf::checkOrigin();
        // Envoi plus gros que post_max_size : PHP vide $_POST (jeton compris) ; on le dit au lieu d'un refus générique.
        if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            self::retour('Ton envoi dépasse la taille permise (' . self::mo((int) Import::reglage('octets')) . ' au plus).', 'error');
        }
        $membre = self::membrePost();
        $limite = (array) Import::reglage('envois');
        if (FormGuard::rateLimited('import-envoi-' . $membre, (int) $limite['max'], (int) $limite['minutes'])) {
            self::retour('Trop d\'envois en peu de temps : réessaie dans une heure.', 'error');
        }
        try {
            $fichiers = self::fichiers($_FILES['fichiers'] ?? null);
            $id = Import::creer($membre, $fichiers);
        } catch (ErreurImport $e) {
            self::retour($e->getMessage(), 'error');
        }
        unset($fichiers);
        // Premier lot tout de suite : le membre voit déjà des titres reconnus en revenant sur la page.
        $r = Import::avancer($id, self::lotPage());
        $enCours = Import::enCours($membre);
        self::retour(match (true) {
            $r['panne'] => 'Fichier reçu. ' . self::panne($membre),
            $enCours === null => 'Fichier reçu et importé.',
            Import::bilan($enCours, 1)['reste'] === 0 => 'Fichier reçu : il ne reste que tes choix pour les titres à vérifier.',
            default => 'Fichier reçu : l\'import a commencé.',
        }, 'success');
    }

    /** POST /reglages/import/continuer/ : un lot de plus (l'import avance aussi tout seul, par la tâche planifiée). */
    public static function continuer(): void
    {
        $membre = self::membrePost();
        $limite = (array) Import::reglage('continuer');
        if (FormGuard::rateLimited('import-continuer-' . $membre, (int) $limite['max'], (int) $limite['minutes'])) {
            self::retour('Doucement : l\'import avance aussi tout seul. Reviens dans quelques minutes.', 'info');
        }
        $import = Import::enCours($membre);
        if ($import === null) {
            self::retour('Aucun import en cours.', 'info');
        }
        $r = Import::avancer((int) $import['id'], self::lotPage());
        $message = match (true) {
            $r['panne'] => self::panne($membre),
            $r['occupe'] => 'L\'import est déjà en train d\'avancer. Recharge la page dans un moment.',
            default => 'L\'import a avancé.',
        };
        self::retour($message, $r['panne'] || $r['occupe'] ? 'info' : 'success');
    }

    /** POST /reglages/import/verifier/ : choix parmi les candidats des titres à vérifier. */
    public static function verifier(): void
    {
        $membre = self::membrePost();
        $choix = $_POST['choix'] ?? [];
        $n = Import::choisir($membre, is_array($choix) ? $choix : []);
        self::retour($n > 0 ? ($n > 1 ? $n . ' titres vérifiés.' : '1 titre vérifié.') : 'Choisis un titre (ou « Aucun de ceux-là ») avant d\'enregistrer.', $n > 0 ? 'success' : 'error');
    }

    /** POST /reglages/import/arreter/ : arrête l'import en cours ; ce qui est importé reste. */
    public static function arreter(): void
    {
        $membre = self::membrePost();
        $import = Import::enCours($membre);
        $ok = $import !== null && Import::arreter($membre, (int) $import['id']);
        self::retour($ok ? 'Import arrêté. Ce qui était déjà importé reste dans ton suivi.' : 'Aucun import en cours.', $ok ? 'success' : 'info');
    }

    /**
     * Fichiers reçus, lus en mémoire : jamais déplacés ni enregistrés sous le nom fourni. 8 au plus, taille totale plafonnée.
     * @return list<array{nom: string, octets: string}>
     */
    public static function fichiers(mixed $f): array
    {
        $max = (int) Import::reglage('octets');
        if (!is_array($f) || !is_array($f['name'] ?? null) || !is_array($f['tmp_name'] ?? null) || !is_array($f['error'] ?? null) || !is_array($f['size'] ?? null)) {
            throw new ErreurImport('Choisis le fichier d\'export à envoyer.');
        }
        $sortie = [];
        $total = 0;
        foreach (array_keys($f['name']) as $i) {
            $erreur = $f['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            if ($erreur === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (in_array($erreur, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw new ErreurImport('Ce fichier dépasse la taille permise (' . self::mo($max) . ' au plus).');
            }
            $taille = (int) ($f['size'][$i] ?? 0);
            $total += $taille;
            if ($taille > $max || $total > $max) {
                throw new ErreurImport('Ton envoi dépasse la taille permise (' . self::mo($max) . ' au plus).');
            }
            if (count($sortie) >= 8) {
                throw new ErreurImport('Envoie 8 fichiers au plus à la fois.');
            }
            $tmp = $f['tmp_name'][$i] ?? '';
            if ($erreur !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
                throw new ErreurImport('L\'envoi n\'a pas abouti : réessaie.');
            }
            if (filesize($tmp) > $max) {
                throw new ErreurImport('Ton envoi dépasse la taille permise (' . self::mo($max) . ' au plus).');
            }
            $sortie[] = ['nom' => is_string($f['name'][$i] ?? null) ? $f['name'][$i] : '', 'octets' => (string) file_get_contents($tmp, false, null, 0, $max + 1)];
        }
        if ($sortie === []) {
            throw new ErreurImport('Choisis le fichier d\'export à envoyer.');
        }
        return $sortie;
    }

    /** Phrase d'une panne : TMDB, ou aussi la table des anime pour un import de MyAnimeList. */
    private static function panne(int $membre): string
    {
        return ((Import::enCours($membre)['source'] ?? '') === 'mal' ? 'TMDB, ou la liste qui relie les anime de MyAnimeList à TMDB, ne répond pas' : 'TMDB ne répond pas')
            . ' pour le moment : l\'import reprendra tout seul.';
    }

    public static function mo(int $octets): string
    {
        return (string) round($octets / 1048576) . "\u{00A0}Mo";
    }

    /** @return array{titres: int, lignes: int, secondes: int|float} */
    private static function lotPage(): array
    {
        $l = (array) Import::reglage('lot_page');
        return ['titres' => (int) $l['titres'], 'lignes' => (int) $l['lignes'], 'secondes' => (float) $l['secondes']];
    }

    /** Membre connecté pour un envoi : origine et jeton CSRF vérifiés, puis session ; sinon 403. */
    private static function membrePost(): int
    {
        header('Cache-Control: no-store');
        Csrf::check();
        $m = MembreAuth::current();
        if ($m === null) {
            throw HttpException::forbidden('Connecte-toi pour importer ton historique.');
        }
        return (int) $m['id'];
    }

    private static function retour(string $message, string $type): never
    {
        Session::flash($message, $type);
        throw HttpException::redirect(self::page());
    }
}
