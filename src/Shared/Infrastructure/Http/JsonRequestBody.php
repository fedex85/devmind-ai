<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * Lectura estricta del cuerpo JSON. Exigir `application/json` es también una defensa CSRF: un formulario HTML
 * de otro sitio no puede enviar ese tipo de contenido sin una petición previa de comprobación (CORS).
 */
final class JsonRequestBody
{
    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(Request $request): array
    {
        if ('json' !== $request->getContentTypeFormat()) {
            throw new UnsupportedMediaTypeHttpException('El cuerpo debe enviarse como application/json.');
        }

        try {
            $data = json_decode($request->getContent(), true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BadRequestHttpException('El cuerpo no es un JSON válido.');
        }

        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            throw new BadRequestHttpException('El cuerpo debe ser un objeto JSON.');
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;

        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('El campo "%s" es obligatorio y debe ser texto.', $field));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function optionalString(array $data, string $field): ?string
    {
        return null === ($data[$field] ?? null) ? null : self::string($data, $field);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function optionalInt(array $data, string $field): ?int
    {
        $value = $data[$field] ?? null;

        if (null !== $value && !\is_int($value)) {
            throw new \InvalidArgumentException(\sprintf('El campo "%s" debe ser un número entero.', $field));
        }

        return $value;
    }
}
