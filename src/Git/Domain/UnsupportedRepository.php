<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * La URL del proyecto no es de un repositorio de GitHub que sepamos leer. El mensaje está escrito
 * para el usuario y no repite la URL recibida.
 */
final class UnsupportedRepository extends \InvalidArgumentException
{
    public static function create(): self
    {
        return new self('Solo se admiten repositorios de GitHub con una URL como https://github.com/propietario/repositorio.');
    }
}
