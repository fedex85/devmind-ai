<?php

declare(strict_types=1);

namespace App\Identity\Domain;

/**
 * Política de contraseñas según NIST SP 800-63B: longitud mínima y sin reglas de composición arbitrarias.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;
    public const MAX_LENGTH = 128;

    private function __construct()
    {
    }

    public static function assertAcceptable(string $plainPassword): void
    {
        $length = mb_strlen($plainPassword);

        if ('' === trim($plainPassword) || $length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('La contraseña debe tener entre %d y %d caracteres.', self::MIN_LENGTH, self::MAX_LENGTH));
        }
    }
}
