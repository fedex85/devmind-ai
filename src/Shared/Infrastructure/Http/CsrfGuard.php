<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Protege los formularios HTML contra CSRF (OWASP A01). Cada acción tiene su propio identificador de
 * token y el campo se llama `_csrf_token`. Sin token válido no se ejecuta nada.
 */
final readonly class CsrfGuard
{
    public function __construct(private CsrfTokenManagerInterface $tokens)
    {
    }

    public function assertValid(Request $request, string $tokenId): void
    {
        $submitted = $request->request->get('_csrf_token');

        if (!\is_string($submitted) || !$this->tokens->isTokenValid(new CsrfToken($tokenId, $submitted))) {
            throw new AccessDeniedHttpException('Token CSRF no válido.');
        }
    }
}
