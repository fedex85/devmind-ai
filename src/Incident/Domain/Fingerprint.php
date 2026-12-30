<?php

declare(strict_types=1);

namespace App\Incident\Domain;

/**
 * Huella de un error: dos errores con la misma huella son el mismo problema.
 *
 * Cuentan la clase, el archivo y el mensaje sin números ni identificadores. La línea no, porque cambia
 * entre versiones.
 */
final readonly class Fingerprint
{
    private function __construct(public string $value)
    {
    }

    public static function of(string $exceptionClass, string $message, ?string $file): self
    {
        return new self(hash('sha256', implode("\n", [
            self::normalize($exceptionClass),
            self::normalize($message),
            null === $file ? '' : self::normalize($file),
        ])));
    }

    public static function ofReport(ErrorReport $report): self
    {
        return self::of($report->exceptionClass, $report->message, $report->file);
    }

    /** Recupera una huella ya calculada, por ejemplo la que guarda una incidencia. */
    public static function fromHash(string $hash): self
    {
        return new self($hash);
    }

    private static function normalize(string $text): string
    {
        $text = (string) preg_replace(
            ['/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}/i', '/\b(?:0x[0-9a-f]+|(?=[a-f]*\d)[0-9a-f]{8,})\b/i', '/\d+/', '/\s+/'],
            ['#', '#', '#', ' '],
            $text,
        );

        return trim($text);
    }
}
