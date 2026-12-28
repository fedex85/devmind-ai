<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\HttpUtils;

/**
 * Qué hacer con quien no ha iniciado sesión: las rutas de API (`_api`) responden 401 en JSON;
 * el resto, que usa un navegador, se redirige al formulario de acceso.
 */
final readonly class ApiAwareEntryPoint implements AuthenticationEntryPointInterface
{
    public function __construct(#[Autowire(service: 'security.http_utils')] private HttpUtils $httpUtils)
    {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        if (true === $request->attributes->get('_api')) {
            return new JsonResponse(['error' => 'No autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        return $this->httpUtils->createRedirectResponse($request, 'app_login');
    }
}
