<?php

declare(strict_types=1);

namespace App\Health\Infrastructure\Probe;

use App\Health\Domain\DependencyProbe;
use App\Health\Domain\ProbeResult;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * Pregunta al broker por la cola `async`, lo que obliga a abrir la conexión. En pruebas el transporte
 * es en memoria y no hay broker que comprobar.
 */
final readonly class RabbitMqProbe implements DependencyProbe
{
    public function __construct(
        #[Autowire(service: 'messenger.transport.async')]
        private TransportInterface $transport,
    ) {
    }

    public function name(): string
    {
        return 'rabbitmq';
    }

    public function check(): ProbeResult
    {
        if ($this->transport instanceof MessageCountAwareInterface) {
            $this->transport->getMessageCount();
        }

        return ProbeResult::up($this->name());
    }
}
