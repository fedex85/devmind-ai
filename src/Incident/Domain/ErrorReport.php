<?php

declare(strict_types=1);

namespace App\Incident\Domain;

/**
 * Un error enviado por una aplicación. No se puede crear sin ocultar antes sus datos sensibles.
 */
final readonly class ErrorReport
{
    private const MAX_CLASS = 255;
    private const MAX_MESSAGE = 1000;
    private const MAX_FILE = 500;
    private const MAX_TRACE = 20_000;
    private const MAX_ENVIRONMENT = 50;
    /** El mayor entero que admite la columna de PostgreSQL. */
    private const MAX_LINE = 2_147_483_647;

    private function __construct(
        public EventId $eventId,
        public ErrorLevel $level,
        public string $exceptionClass,
        public string $message,
        public ?string $file,
        public ?int $line,
        public string $trace,
        public string $environment,
        public \DateTimeImmutable $occurredAt,
    ) {
    }

    /**
     * @throws \InvalidArgumentException si el nivel no es de PSR-3 o falta la clase de la excepción
     */
    public static function create(
        EventId $eventId,
        string $level,
        string $exceptionClass,
        string $message,
        ?string $file,
        ?int $line,
        string $trace,
        string $environment,
        \DateTimeImmutable $occurredAt,
    ): self {
        $exceptionClass = self::clean($exceptionClass, self::MAX_CLASS);
        if ('' === $exceptionClass) {
            throw new \InvalidArgumentException('Falta la clase de la excepción.');
        }

        return new self(
            $eventId,
            ErrorLevel::tryFrom($level) ?? throw new \InvalidArgumentException('El nivel del error no es válido.'),
            $exceptionClass,
            self::clean($message, self::MAX_MESSAGE),
            null === $file ? null : self::clean($file, self::MAX_FILE),
            null !== $line && $line >= 1 && $line <= self::MAX_LINE ? $line : null,
            self::clean($trace, self::MAX_TRACE),
            self::clean($environment, self::MAX_ENVIRONMENT),
            $occurredAt->setTimezone(new \DateTimeZone('UTC')),
        );
    }

    public function severity(): Severity
    {
        return $this->level->severity();
    }

    private static function clean(string $text, int $maxLength): string
    {
        // PostgreSQL no admite el carácter nulo, y PHP lo usa en el nombre de las clases anónimas.
        return mb_substr(trim(SensitiveData::redact(str_replace("\0", ' ', $text))), 0, $maxLength);
    }
}
