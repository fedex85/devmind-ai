<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Puerto de salida: un modelo de IA que responde con un JSON que sigue un esquema. No sabe para qué se usa:
 * cada módulo aporta sus instrucciones y valida la respuesta, que no es de fiar.
 */
interface LanguageModel
{
    /** Identifica el modelo: otro modelo puede dar otra respuesta. */
    public function name(): string;

    /**
     * @param array<string, mixed> $schema JSON Schema con todas las propiedades obligatorias y sin propiedades extra
     *
     * @return string JSON sin validar
     *
     * @throws LanguageModelUnavailable
     */
    public function ask(string $system, string $user, string $schemaName, array $schema): string;
}
