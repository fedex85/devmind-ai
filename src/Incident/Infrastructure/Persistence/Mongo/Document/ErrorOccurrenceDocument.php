<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Persistence\Mongo\Document;

/**
 * Modelo de persistencia de MongoDB (mapeado por XML): una aparición de un error, con su traza.
 */
class ErrorOccurrenceDocument
{
    public ?string $id = null;

    public function __construct(
        public string $organizationId,
        public string $projectId,
        public string $eventId,
        public string $fingerprint,
        public string $level,
        public string $exceptionClass,
        public string $message,
        public ?string $file,
        public ?int $line,
        public string $trace,
        public string $environment,
        public \DateTimeImmutable $occurredAt,
    ) {
    }
}
