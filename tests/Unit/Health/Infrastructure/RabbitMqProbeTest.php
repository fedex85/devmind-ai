<?php

declare(strict_types=1);

namespace App\Tests\Unit\Health\Infrastructure;

use App\Health\Domain\Status;
use App\Health\Infrastructure\Probe\RabbitMqProbe;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/** Como el transporte AMQP real: además de enviar y recibir, sabe contar los mensajes. */
interface CountableTransport extends TransportInterface, MessageCountAwareInterface
{
}

final class RabbitMqProbeTest extends TestCase
{
    #[Test]
    public function asksTheBrokerForTheQueueAndReportsItUp(): void
    {
        $transport = $this->createMock(CountableTransport::class);
        $transport->expects(self::once())->method('getMessageCount')->willReturn(0);

        $result = (new RabbitMqProbe($transport))->check();

        self::assertSame('rabbitmq', $result->name);
        self::assertSame(Status::Up, $result->status);
    }

    #[Test]
    public function aBrokerFailureIsNotHiddenFromTheReport(): void
    {
        $transport = self::createStub(CountableTransport::class);
        $transport->method('getMessageCount')->willThrowException(new TransportException('broker caído'));

        // GetHealthReport convierte la excepción en «down» sin exponer su mensaje.
        $this->expectException(TransportException::class);

        (new RabbitMqProbe($transport))->check();
    }
}
