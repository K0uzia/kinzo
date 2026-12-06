<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

/** « Tu l'as revu ? » (F29) : coche arrêtée avant d'écrire, en attente de confirmation. Message : la question. */
final class Confirmer extends \RuntimeException
{
    public function __construct(string $question, public readonly string $bouton, public readonly string $texte)
    {
        parent::__construct($question);
    }
}
