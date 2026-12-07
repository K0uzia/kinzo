<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Import;

/** Fichier refusé : le message s'adresse au membre (tutoiement, sans détail technique ni contenu du fichier). */
final class ErreurImport extends \RuntimeException
{
}
