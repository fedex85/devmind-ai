<?php

declare(strict_types=1);

namespace App\Git\Infrastructure\Messaging;

/**
 * Mensaje de la cola `async`: solo identificadores. Nada de objetos ni de datos del repositorio viaja
 * por RabbitMQ; el worker vuelve a leer lo que necesita de las bases de datos.
 */
final readonly class SyncRepositoryMessage
{
    public function __construct(
        public string $organizationId,
        public string $projectId,
        public string $requestedBy,
    ) {
    }
}
