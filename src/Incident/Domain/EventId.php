<?php

declare(strict_types=1);

namespace App\Incident\Domain;

use App\Shared\Domain\Uuid;

/**
 * Identificador de un error enviado, único por proyecto: permite reconocer un envío repetido.
 */
final readonly class EventId extends Uuid
{
}
