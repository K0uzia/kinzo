<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

namespace App\Suivi;

/** Fin d'une coche simulée (page « Tu l'as revu ? ») : la transaction est toujours défaite, rien n'est écrit. */
final class Simulation extends \RuntimeException
{
}
