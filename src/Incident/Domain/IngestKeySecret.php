<?php

declare(strict_types=1);

namespace App\Incident\Domain;

/**
 * Clave en claro con la que una aplicación envía errores. Solo existe en memoria: se guarda su hash.
 *
 * Tiene 256 bits aleatorios, así que un SHA-256 basta: no se puede adivinar como una contraseña y se
 * puede buscar directamente por él.
 */
final readonly class IngestKeySecret
{
    private const PREFIX = 'dmk_';
    private const PATTERN = '/\Admk_[0-9a-f]{64}\z/';

    private function __construct(#[\SensitiveParameter] private string $value)
    {
    }

    public static function generate(): self
    {
        return new self(self::PREFIX.bin2hex(random_bytes(32)));
    }

    /**
     * @throws InvalidIngestKey si no tiene el formato de una clave
     */
    public static function fromString(#[\SensitiveParameter] string $value): self
    {
        return 1 === preg_match(self::PATTERN, $value) ? new self($value) : throw InvalidIngestKey::create();
    }

    /** La clave completa: solo para enseñársela una vez a quien la genera. */
    public function reveal(): string
    {
        return $this->value;
    }

    public function hash(): string
    {
        return hash('sha256', $this->value);
    }

    /** Los últimos caracteres, para reconocer la clave en pantalla. */
    public function hint(): string
    {
        return substr($this->value, -4);
    }
}
