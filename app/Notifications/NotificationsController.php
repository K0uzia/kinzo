<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Notifications;

use App\Core\FormGuard;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Membre\MembreController;
use App\Membre\MembreMails;

/**
 * Appli installable et notifications. Routes : app/Notifications/routes.php.
 * - /manifest.json, /sw.js, /hors-ligne/ : publics, sans session (aucune donnée de compte).
 * - /notifications/abonnement/ et /notifications/retirer/ : formulaires de Réglages (origine, session, CSRF), réponse
 *   par redirection vers la section, message dans la section ; utilisables sans JavaScript pour « Retirer ».
 * - /notifications/dernieres/ : relue par le service worker à la réception d'un push, no-store, réservée à l'appareil
 *   abonné (adresse d'envoi et secret auth). La session n'est jamais lue ici : un push reçu en arrière-plan ne prolonge
 *   aucune session, et la notification arrive même quand la session de 2 h a expiré.
 */
final class NotificationsController
{
    public static function manifeste(): void
    {
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        echo json_encode(Appli::manifeste(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function serviceWorker(): void
    {
        $corps = Appli::serviceWorker();
        $etiquette = '"' . substr(hash('sha256', $corps), 0, 32) . '"';
        header('Content-Type: text/javascript; charset=utf-8');
        // Revalidé à chaque contrôle de mise à jour : un nouveau texte part dès qu'un fichier gardé change.
        header('Cache-Control: no-cache');
        header('ETag: ' . $etiquette);
        if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etiquette) {
            http_response_code(304);
            return;
        }
        echo $corps;
    }

    /** Page « Pas de réseau ». Demandée avec un cookie de session (ouverte à la main) : personnelle, jamais gardée. */
    public static function horsLigne(): void
    {
        header(isset($_COOKIE[Session::name()]) ? 'Cache-Control: no-store' : 'Cache-Control: no-cache');
        View::render('notifications/hors-ligne', [
            'title' => 'Pas de réseau',
            'noindex' => true,
            'erreur' => true,
            'sansOnglets' => true,
            'styles' => ['/assets/css/legal.css'],
        ], (string) config('app.layout', 'layout'));
    }

    /** « Activer sur cet appareil » : abonnement envoyé par notifications.js (endpoint, p256dh, auth). */
    public static function abonner(): void
    {
        $membre = MembreController::action();
        if (!Vapid::disponible()) {
            self::retour('Les notifications ne sont pas ouvertes sur Kinzo pour le moment.', 'error');
        }
        if (FormGuard::rateLimited('notifications-abonnement', 20, 60)) {
            self::retour('Beaucoup d\'essais d\'un coup : attends quelques minutes, puis réessaie.', 'error');
        }
        $erreur = Abonnements::enregistrer($membre['id'], $_POST, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        self::retour($erreur ?? 'Notifications activées sur cet appareil. La première arrivera le jour de la sortie d\'un épisode d\'une série que tu suis.', $erreur === null ? 'success' : 'error');
    }

    /** « Retirer » (numéro de la liste) ou « Couper sur cet appareil » (adresse d'envoi, notifications.js). */
    public static function retirer(): void
    {
        $membre = MembreController::action();
        $id = (string) ($_POST['id'] ?? '');
        $endpoint = (string) ($_POST['endpoint'] ?? '');
        $fait = ctype_digit($id) && strlen($id) < 12 ? Abonnements::retirer($membre['id'], (int) $id) : ($endpoint !== '' && Abonnements::retirerAdresse($membre['id'], $endpoint));
        self::retour($fait ? 'Appareil retiré : il ne reçoit plus de notifications de Kinzo.' : 'Cet appareil n\'était déjà plus abonné.', $fait ? 'success' : 'info');
    }

    /** Notification à montrer, pour l'appareil abonné qui la demande. */
    public static function dernieres(): void
    {
        Appli::entete('Cache-Control: no-store');
        $membre = Abonnements::membreDe((string) ($_SERVER['HTTP_X_ABONNEMENT'] ?? ''), (string) ($_SERVER['HTTP_X_ABONNEMENT_CLE'] ?? ''));
        if ($membre === null) {
            throw HttpException::forbidden('Appareil inconnu.');
        }
        Appli::entete('Content-Type: application/json; charset=utf-8');
        echo json_encode(Episodes::derniere($membre), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function retour(string $message, string $type): never
    {
        Session::flash($message, $type, 'notifications');
        throw HttpException::redirect(MembreMails::page() . '#notifications');
    }
}
