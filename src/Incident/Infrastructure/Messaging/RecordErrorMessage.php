<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Messaging;

/**
 * Mensaje de la cola `async`: un error ya limpio de datos sensibles.
 */
final readonly class RecordErrorMessage
{
    public function __construct(
        public string $organizationId,
        public string $projectId,
        public string $eventId,
        public string $level,
        public string $exceptionClass,
        public string $message,
        public ?string $file,
        public ?int $line,
        public string $trace,
        public string $environment,
        public string $occurredAt,
    ) {
    }
}
