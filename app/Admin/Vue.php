<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;

/**
 * Rendu des pages de l'administration dans la coquille de back-office (décision du 2026-12-12, gabarit
 * templates/admin/coquille.php, maquette docs/maquettes/admin/maquette/) : barre latérale par rubriques avec compteurs,
 * barre du haut (fil d'Ariane, recherche d'un membre, minuteur de la zone, Retour au site, Sortir), onglets du bas au
 * téléphone ; ni menu ni pied de page du site public, admin.css seule (avec charte.css). Messages dans la page.
 */
final class Vue
{
    /**
     * Rubriques de la barre latérale, dans l'ordre : clé => [libellé, adresse, icône, groupe, libellé court des onglets du
     * bas (null : absente des onglets)].
     */
    public const RUBRIQUES = [
        'tableau' => ['Tableau de bord', '/admin/', 'accueil', null, 'Tableau'],
        'systeme' => ['Système', '/admin/systeme/', 'systeme', 'Surveillance', 'Système'],
        'emails' => ['E-mails', '/admin/e-mails/', 'emails', 'Surveillance', null],
        'journal' => ['Journal', '/admin/journal/', 'journal', 'Surveillance', null],
        'membres' => ['Membres', '/admin/membres/', 'membres', 'Communauté', 'Membres'],
        'signalements' => ['Signalements', '/admin/signalements/', 'signalements', 'Communauté', 'Signalés'],
        'securite' => ['Sécurité', '/admin/securite/', 'securite', 'Accès', null],
    ];

    /** Rubrique courante de chaque gabarit. */
    private const COURANTES = [
        'tableau' => 'tableau', 'systeme' => 'systeme', 'emails' => 'emails', 'emails-retirer' => 'emails', 'journal' => 'journal',
        'membres' => 'membres', 'membre' => 'membres', 'membre-supprimer' => 'membres', 'signalements' => 'signalements',
        'securite' => 'securite', 'code' => null,
    ];

    /**
     * $donnees peut porter : 'fil' (list<array{0: string, 1?: string}> : libellé, adresse ; la dernière étape sans adresse),
     * 'fiche' (vrai : page sous une rubrique, marquée aria-current="true"), 'isolee' (vrai : sans barre latérale ni
     * onglets du bas, code d'accès et Sécurité avant l'enrôlement).
     * @param array<string, mixed> $donnees @param array<string, mixed> $membre
     */
    public static function page(string $gabarit, string $titre, array $membre, array $donnees = []): void
    {
        $id = (int) $membre['id'];
        $courant = self::COURANTES[$gabarit] ?? null;
        $isolee = (bool) ($donnees['isolee'] ?? $gabarit === 'code');
        $fil = $donnees['fil'] ?? ($gabarit === 'tableau' ? [['Administration', Garde::BASE], ['Tableau de bord']] : [['Administration', Garde::BASE], [$titre]]);
        View::render('admin/' . $gabarit, $donnees + [
            'title' => ($gabarit === 'tableau' ? 'Tableau de bord' : $titre) . ' · Administration',
            'membre' => $membre,
            'zone' => Zone::etat($id),
            'courant' => $courant,
            'fil' => $fil,
            'fiche' => (bool) ($donnees['fiche'] ?? in_array($gabarit, ['membre', 'membre-supprimer', 'emails-retirer'], true)),
            'isolee' => $isolee,
            'rubriques' => $isolee ? [] : Alertes::rubriques($id),
        ], (string) config('admin.layout', 'admin/coquille'));
    }

    /** Message de la page suivante (sous le titre) puis retour à $chemin. */
    public static function retour(string $chemin, string $message, string $type = 'succes'): never
    {
        Session::flash($message, $type);
        throw HttpException::redirect($chemin);
    }

    /** Entier strictement positif posté, sinon null. */
    public static function entier(string $champ): ?int
    {
        $v = $_POST[$champ] ?? ($_GET[$champ] ?? null);
        return is_string($v) && preg_match('/^[1-9][0-9]{0,9}$/', $v) === 1 ? (int) $v : null;
    }

    /** Valeur gardée en session pour la page suivante (erreur d'un champ), lue une fois. */
    public static function garder(string $cle, mixed $valeur): void
    {
        Session::start();
        $_SESSION['admin_saisie'][$cle] = $valeur;
    }

    public static function reprendre(string $cle): mixed
    {
        Session::resume();
        $v = $_SESSION['admin_saisie'][$cle] ?? null;
        if (!Session::anticipee()) {
            unset($_SESSION['admin_saisie'][$cle]);
        }
        return $v;
    }
}
