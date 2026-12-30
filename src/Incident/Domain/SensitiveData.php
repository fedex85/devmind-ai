<?php

declare(strict_types=1);

namespace App\Incident\Domain;

/**
 * Oculta datos sensibles en mensajes y trazas antes de guardarlos (OWASP A09).
 *
 * Es un filtro por patrones: reduce el riesgo, pero no puede reconocer cualquier secreto.
 */
final class SensitiveData
{
    private const HIDDEN = '[oculto]';

    // Cada expresión solo empieza a buscar en el inicio de una palabra o en un literal: el tiempo crece en línea con el texto.
    private const RULES = [
        // Argumentos de cada llamada de una traza de PHP: pueden llevar contraseñas sin ninguna pista.
        '/^(#\d+ .*?: [^\s(]+)\(.*\)$/m' => '$1(…)',
        // Usuario y contraseña dentro de una URL.
        '#(?<!\w)(\w++://)[^\s/@]+@#' => '$1[oculto]@',
        // password=…, "api_key": "…", 'token' => '…', Authorization: Bearer …
        '/((?:password|passwd|pwd|secret|token|api[_-]?key|authorization)[\w-]*["\']?\s*(?:=>|[=:])\s*)("[^"]*"|\'[^\']*\'|(?:(?:Bearer|Basic)\s+)?[^\s,;&"\'}]+)/i' => '$1[oculto]',
        '/\bBearer\s+[\w.~+\/=-]+/i' => 'Bearer [oculto]',
        // Claves con prefijo conocido (GitHub, Groq, Anthropic, OpenAI) y JWT.
        '/\b(?:gh[pousr]_|github_pat_|gsk_|sk-)[\w-]{10,}/' => '[oculto]',
        '/\beyJ[\w-]+\.[\w-]+\.[\w-]*/' => '[oculto]',
        '/(?<![\w.+-])[\w.+-]++@[\w-]+(?:\.[\w-]+)+/' => '[correo]',
    ];

    public static function redact(string $text): string
    {
        foreach (self::RULES as $pattern => $replacement) {
            // Si la expresión falla (texto patológico), es preferible perder el texto a guardar un secreto.
            $text = preg_replace($pattern, $replacement, $text) ?? self::HIDDEN;
        }

        return $text;
    }
}
