<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Messages de la page (Session::flash et message global d'un formulaire) : une phrase dans le style du texte, sous le
 * titre de la page ou en tête de sa section ; ni carte, ni ombre, ni icône de statut, ni bulle flottante (décision du
 * 2026-12-05). Erreur : role="alert" ; sinon role="status". Le ton se lit dans la phrase, la couleur ne fait que doubler.
 * partial('messages', ['messages' => $flashes]); facultatif : string $id (id du premier message d'erreur, pour
 * aria-describedby d'un champ), string $classe.
 * @var list<array{message: string, type: string}> $messages
 */
$messages = isset($messages) && is_array($messages) ? $messages : [];
$classe = isset($classe) && is_string($classe) && $classe !== '' ? ' ' . $classe : '';
$idErreur = isset($id) && is_string($id) && $id !== '' ? $id : null;
foreach ($messages as $m):
    $erreur = in_array($m['type'] ?? '', ['error', 'erreur'], true);
    $attrId = $erreur && $idErreur !== null ? ' id="' . e($idErreur) . '"' : '';
    if ($erreur) {
        $idErreur = null;
    }
?>
<p class="message<?= $erreur ? ' message--erreur' : '' ?><?= $classe ?>"<?= $attrId ?> role="<?= $erreur ? 'alert' : 'status' ?>"><?= e((string) $m['message']) ?></p>
<?php endforeach ?>
