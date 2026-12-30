<?php

declare(strict_types=1);

namespace App\Incident\Application;

final readonly class ReceiveErrorCommand
{
    /**
     * @param string|null $eventId    si falta, se genera uno; enviarlo permite reintentar sin duplicar
     * @param string|null $occurredAt fecha ISO 8601 con zona horaria; si falta, el momento actual
     */
    public function __construct(
        #[\SensitiveParameter]
        public string $secret,
        public ?string $eventId,
        public string $level,
        public string $exceptionClass,
        public string $message,
        public ?string $file,
        public ?int $line,
        public string $trace,
        public string $environment,
        public ?string $occurredAt,
    ) {
    }
}
