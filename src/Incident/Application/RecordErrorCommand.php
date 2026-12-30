<?php

declare(strict_types=1);

namespace App\Incident\Application;

final readonly class RecordErrorCommand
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
