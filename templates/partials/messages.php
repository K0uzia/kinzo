<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Messages de la page (Session::flash et message global d'un formulaire) : une phrase dans le style du texte, sous le
 * titre de la page ou en tête de sa section ; ni carte, ni ombre, ni bulle flottante (décision du 2026-12-05).
 * Erreur : role="alert" ; sinon role="status". Le ton se lit dans la phrase, la couleur ne fait que doubler.
 * partial('messages', ['messages' => $flashes]); facultatif : string $id (id du premier message d'erreur, pour
 * aria-describedby d'un champ), string $classe, bool $confirmation.
 * $confirmation (envoi d'un avis, d'une réponse, d'un j'aime, d'un vote : décision du 2026-12-08) : la réussite se voit
 * à côté de ce qu'elle confirme, coche et phrase en couleur d'action, et reçoit le focus au chargement (autofocus,
 * tabindex="-1") pour être lue sans JavaScript ; avec, zones.js lui donne le focus après l'envoi. $focus « chargement »
 * (vote) : focus au chargement seulement ; avec JavaScript, le focus reste sur le bouton utilisé et la phrase est
 * annoncée une seule fois, par la région d'annonce de la page (data-sans-focus, zones.js) : elle ne porte donc pas
 * role="status", qui la ferait lire une seconde fois à son insertion.
 * @var list<array{message: string, type: string}> $messages
 */
$messages = isset($messages) && is_array($messages) ? $messages : [];
$classe = isset($classe) && is_string($classe) && $classe !== '' ? ' ' . $classe : '';
$idErreur = isset($id) && is_string($id) && $id !== '' ? $id : null;
$confirmation = !empty($confirmation);
$chargement = isset($focus) && $focus === 'chargement';
foreach ($messages as $m):
    $erreur = in_array($m['type'] ?? '', ['error', 'erreur'], true);
    $attrId = $erreur && $idErreur !== null ? ' id="' . e($idErreur) . '"' : '';
    if ($erreur) {
        $idErreur = null;
    }
    $fait = $confirmation && !$erreur;
?>
<?php if ($fait): ?>
<p class="message message--fait<?= $classe ?>"<?= $chargement ? '' : ' role="status"' ?> tabindex="-1" autofocus<?= $chargement ? ' data-sans-focus' : '' ?>><?= trim(App\Core\View::capture('partials/icone', ['nom' => 'coche'])) ?><?= e((string) $m['message']) ?></p>
<?php else: ?>
<p class="message<?= $erreur ? ' message--erreur' : '' ?><?= $classe ?>"<?= $attrId ?> role="<?= $erreur ? 'alert' : 'status' ?>"><?= e((string) $m['message']) ?></p>
<?php endif ?>
<?php endforeach ?>
