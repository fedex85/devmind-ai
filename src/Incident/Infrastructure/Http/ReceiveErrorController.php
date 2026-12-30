<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\Http;

use App\Incident\Application\ReceiveErrorCommand;
use App\Incident\Application\ReceiveErrorHandler;
use App\Incident\Domain\InvalidIngestKey;
use App\Shared\Infrastructure\Http\JsonRequestBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Entrada para otras aplicaciones: `Authorization: Bearer <clave de envío>`. No usa sesión.
 */
#[Route(
    '/api/errors',
    name: 'api_errors_receive',
    defaults: ['_api' => true, '_format' => 'json'],
    methods: ['POST'],
)]
final readonly class ReceiveErrorController
{
    private const MAX_BYTES = 65_536;

    public function __construct(private ReceiveErrorHandler $handler)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $secret = self::bearer($request);

        if (\strlen($request->getContent()) > self::MAX_BYTES) {
            throw new HttpException(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'El error ocupa más de 64 KB.');
        }

        $body = JsonRequestBody::decode($request);

        $eventId = ($this->handler)(new ReceiveErrorCommand(
            $secret,
            JsonRequestBody::optionalString($body, 'eventId'),
            JsonRequestBody::optionalString($body, 'level') ?? 'error',
            JsonRequestBody::string($body, 'class'),
            JsonRequestBody::string($body, 'message'),
            JsonRequestBody::optionalString($body, 'file'),
            JsonRequestBody::optionalInt($body, 'line'),
            JsonRequestBody::optionalString($body, 'trace') ?? '',
            JsonRequestBody::optionalString($body, 'environment') ?? 'production',
            JsonRequestBody::optionalString($body, 'occurredAt'),
        ));

        return new JsonResponse(['eventId' => $eventId], Response::HTTP_ACCEPTED);
    }

    private static function bearer(Request $request): string
    {
        $header = $request->headers->get('Authorization', '');

        return 1 === preg_match('/\ABearer +(\S+)\z/i', (string) $header, $match) ? $match[1] : throw InvalidIngestKey::create();
    }
}
