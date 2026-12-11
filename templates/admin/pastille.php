<?php
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Pastille de statut (brique composants/pastille-statut) : icône et libellé écrit, jamais la couleur seule.
 * View::capture('admin/pastille', ['ton' => 'erreur', 'texte' => 'Erreur']) ; tons : erreur, attention, succes, neutre.
 * @var string $ton @var string $texte
 */
$traces = [
    'erreur' => 'M12 3a9 9 0 1 0 0 18a9 9 0 0 0 0-18z M12 7.5v5.5 M12 16.2v.3',
    'attention' => 'M12 3.5 L21.5 20 H2.5 Z M12 9.5v4.5 M12 17v.3',
    'succes' => 'M5 12.5 L10 17.5 L19 7',
    'neutre' => 'M12 3a9 9 0 1 0 0 18a9 9 0 0 0 0-18z M12 11v5.5 M12 7.7v.3',
];
$ton = isset($traces[$ton]) ? $ton : 'neutre';
?>
<span class="pastille pastille--<?= e($ton) ?>"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="<?= $traces[$ton] ?>"/></svg><?= e($texte) ?></span>
