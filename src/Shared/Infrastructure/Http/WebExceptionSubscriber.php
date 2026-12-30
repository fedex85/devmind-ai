<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Git\Domain\SourceFileNotFound;
use App\Incident\Domain\IncidentNotFound;
use App\Organization\Domain\AccessDenied;
use App\Project\Domain\ProjectNotFound;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

/**
 * Páginas de error HTML para las rutas web (las de API las traduce `ApiExceptionSubscriber`).
 *
 * Solo cubre 403 y 404. Un recurso ajeno y uno inexistente producen exactamente la misma página 403:
 * no se revela qué organizaciones existen (OWASP A01). Cualquier otro error sigue su curso normal.
 */
final readonly class WebExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(private Environment $twig)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // Prioridad menor que la del subscriber de API, que decide primero en las rutas `_api`.
        return [KernelEvents::EXCEPTION => ['onException', -10]];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (true === $event->getRequest()->attributes->get('_api')) {
            return;
        }

        $error = $event->getThrowable();
        $status = match (true) {
            $error instanceof AccessDenied => Response::HTTP_FORBIDDEN,
            $error instanceof ProjectNotFound,
            $error instanceof SourceFileNotFound,
            $error instanceof IncidentNotFound => Response::HTTP_NOT_FOUND,
            $error instanceof HttpExceptionInterface => $error->getStatusCode(),
            default => null,
        };

        $template = match ($status) {
            Response::HTTP_FORBIDDEN => 'error/forbidden.html.twig',
            Response::HTTP_NOT_FOUND => 'error/not_found.html.twig',
            default => null,
        };

        if (null === $status || null === $template) {
            return;
        }

        $event->setResponse(new Response($this->twig->render($template), $status));
    }
}
