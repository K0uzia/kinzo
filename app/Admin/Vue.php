<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Admin;

use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;

/**
 * Rendu des pages de l'administration dans le gabarit du site (décision du 2026-12-11 : un seul style, messages dans la
 * page) : noindex, feuilles de l'espace membre (champs) et de l'administration (admin.css, chargée sous /admin/ seulement),
 * script de l'administration (fenêtres de confirmation, cases du code, avertissement avant la fermeture de la zone).
 */
final class Vue
{
    /** Pages de la sous-navigation, dans l'ordre. */
    public const PAGES = [
        '/admin/' => 'Tableau de bord',
        '/admin/e-mails/' => 'E-mails',
        '/admin/systeme/' => 'Système',
        '/admin/signalements/' => 'Signalements',
        '/admin/membres/' => 'Membres',
        '/admin/journal/' => 'Journal',
        '/admin/securite/' => 'Sécurité',
    ];

    /** @param array<string, mixed> $donnees @param array<string, mixed> $membre */
    public static function page(string $gabarit, string $titre, array $membre, array $donnees = []): void
    {
        View::render('admin/' . $gabarit, $donnees + [
            'title' => $titre === 'Administration' ? 'Administration' : $titre . ' · Administration',
            'noindex' => true,
            'membre' => $membre,
            'zone' => Zone::etat((int) $membre['id']),
            'styles' => ['/assets/css/espace-membre.css', '/assets/css/admin.css'],
            'scripts' => ['/assets/js/admin.js'],
        ], (string) config('admin.layout', 'layout'));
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
