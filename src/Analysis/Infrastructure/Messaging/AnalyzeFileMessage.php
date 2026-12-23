<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure\Messaging;

/**
 * Mensaje de la cola `async`: identificadores y ruta. El código del archivo no viaja por RabbitMQ.
 */
final readonly class AnalyzeFileMessage
{
    public function __construct(
        public string $organizationId,
        public string $projectId,
        public string $path,
        public string $requestedBy,
        public int $attempt,
    ) {
    }
}
