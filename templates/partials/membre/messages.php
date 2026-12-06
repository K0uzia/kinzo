<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Messages d'une page du compte : messages de Session::flash() (sans section) et message global d'un formulaire,
 * rendus en phrases dans la page (partials/messages).
 * @var list<array{message: string, type: string, section?: string}> $flashes @var string|null $erreur @var string|null $info
 * Facultatif : string $id (id du message d'erreur, lu par aria-describedby des champs concernés).
 */
$flashes = isset($flashes) && is_array($flashes) ? $flashes : [];
$liste = array_values(array_filter($flashes, static fn (array $f): bool => !isset($f['section'])));
if (isset($erreur) && is_string($erreur) && $erreur !== '') {
    $liste[] = ['message' => $erreur, 'type' => 'error'];
}
if (isset($info) && is_string($info) && $info !== '') {
    $liste[] = ['message' => $info, 'type' => 'info'];
}
partial('messages', ['messages' => $liste, 'id' => isset($id) && is_string($id) ? $id : '', 'classe' => 'mbr-message']);
