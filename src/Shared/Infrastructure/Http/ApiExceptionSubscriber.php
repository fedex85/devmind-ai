<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Incident\Domain\ErrorNotQueued;
use App\Incident\Domain\IngestLimitExceeded;
use App\Incident\Domain\InvalidIngestKey;
use App\Organization\Domain\AccessDenied;
use App\Organization\Domain\AlreadyMember;
use App\Organization\Domain\LastAdminRequired;
use App\Organization\Domain\OrganizationAlreadyExists;
use App\Project\Domain\ProjectAlreadyRegistered;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Traduce las excepciones del dominio a respuestas JSON, solo en las rutas marcadas con `_api`.
 * Cualquier excepción no prevista sigue su curso normal (500) sin exponer detalles.
 */
final readonly class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => 'onException'];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (true !== $event->getRequest()->attributes->get('_api')) {
            return;
        }

        $error = $event->getThrowable();

        $mapped = match (true) {
            $error instanceof InvalidIngestKey => [401, $error->getMessage()],
            $error instanceof AccessDenied => [403, $error->getMessage()],
            $error instanceof IngestLimitExceeded => [429, $error->getMessage()],
            $error instanceof ErrorNotQueued => [503, $error->getMessage()],
            $error instanceof OrganizationAlreadyExists,
            $error instanceof ProjectAlreadyRegistered,
            $error instanceof AlreadyMember,
            $error instanceof LastAdminRequired => [409, $error->getMessage()],
            // Validación del dominio: los mensajes están escritos para el usuario final.
            $error instanceof \InvalidArgumentException => [422, $error->getMessage()],
            $error instanceof HttpExceptionInterface => [$error->getStatusCode(), $error->getMessage()],
            default => null,
        };

        if (null === $mapped) {
            return;
        }

        $headers = match (true) {
            $error instanceof InvalidIngestKey => ['WWW-Authenticate' => 'Bearer'],
            $error instanceof IngestLimitExceeded => ['Retry-After' => (string) $error->retryAfterSeconds],
            default => [],
        };

        $event->setResponse(new JsonResponse(['error' => $mapped[1]], $mapped[0], $headers));
    }
}
