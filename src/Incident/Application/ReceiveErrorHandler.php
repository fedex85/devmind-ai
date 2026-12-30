<?php

declare(strict_types=1);

namespace App\Incident\Application;

use App\Incident\Domain\ErrorNotQueued;
use App\Incident\Domain\ErrorQueue;
use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\EventId;
use App\Incident\Domain\IngestKeyRepository;
use App\Incident\Domain\IngestKeySecret;
use App\Incident\Domain\IngestLimiter;
use App\Incident\Domain\IngestLimitExceeded;
use App\Incident\Domain\InvalidIngestKey;
use App\Shared\Domain\Clock;

/**
 * Caso de uso (command): acepta un error enviado por una aplicación y lo deja en cola.
 *
 * Quien autoriza es la clave de envío, que también dice de qué proyecto es el error. Los datos sensibles
 * se ocultan aquí, antes de que el error entre en la cola.
 */
final readonly class ReceiveErrorHandler
{
    private const MAX_AGE = '-30 days';

    public function __construct(
        private IngestKeyRepository $keys,
        private IngestLimiter $limiter,
        private ErrorQueue $queue,
        private Clock $clock,
    ) {
    }

    /**
     * @return string identificador del evento aceptado
     *
     * @throws InvalidIngestKey
     * @throws IngestLimitExceeded
     * @throws \InvalidArgumentException si los datos del error no son válidos
     * @throws ErrorNotQueued
     */
    public function __invoke(ReceiveErrorCommand $command): string
    {
        $key = $this->keys->ofSecret(IngestKeySecret::fromString($command->secret)) ?? throw InvalidIngestKey::create();
        // Antes de validar: un envío incorrecto también gasta límite.
        $this->limiter->consume($key->id());

        $eventId = null === $command->eventId ? EventId::generate() : EventId::fromString($command->eventId);

        $this->queue->enqueue($key->organizationId(), $key->projectId(), ErrorReport::create(
            $eventId,
            $command->level,
            $command->exceptionClass,
            $command->message,
            $command->file,
            $command->line,
            $command->trace,
            $command->environment,
            $this->moment($command->occurredAt),
        ));

        return $eventId->value;
    }

    private function moment(?string $occurredAt): \DateTimeImmutable
    {
        $now = $this->clock->now();
        if (null === $occurredAt) {
            return $now;
        }

        // Formato estricto: `new DateTimeImmutable()` aceptaría textos como «yesterday».
        $moment = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $occurredAt);
        if (false === $moment) {
            $moment = \DateTimeImmutable::createFromFormat(\DATE_RFC3339_EXTENDED, $occurredAt);
        }

        // PHP «corrige» las fechas imposibles (el 45 de diciembre pasa a enero) y solo deja un aviso.
        if (false === $moment || false !== \DateTimeImmutable::getLastErrors()) {
            throw new \InvalidArgumentException('La fecha del error debe ser ISO 8601 con zona horaria, como 2026-12-28T10:00:00+01:00.');
        }

        if ($moment < $now->modify(self::MAX_AGE)) {
            throw new \InvalidArgumentException('El error ocurrió hace más de 30 días.');
        }

        return $moment;
    }
}
