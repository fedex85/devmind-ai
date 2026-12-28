<?php

declare(strict_types=1);

namespace App\Tests\Unit\Analysis\Infrastructure;

use App\Analysis\Domain\AnalysisJob;
use App\Analysis\Domain\AnalysisNotQueued;
use App\Analysis\Infrastructure\Messaging\AnalyzeFileMessage;
use App\Analysis\Infrastructure\Messaging\MessengerAnalysisQueue;
use App\Identity\Domain\UserId;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

final class MessengerAnalysisQueueTest extends TestCase
{
    #[Test]
    public function dispatchesOnlyIdentifiersWithTheDelayInMilliseconds(): void
    {
        $job = new AnalysisJob(OrganizationId::generate(), ProjectId::generate(), 'src/A.php', UserId::generate(), 2);
        $sent = null;
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturnCallback(static function (object $message, array $stamps) use (&$sent): Envelope {
            $sent = new Envelope($message, $stamps);

            return $sent;
        });

        (new MessengerAnalysisQueue($bus, new NullLogger()))->enqueue($job, 20);

        self::assertInstanceOf(Envelope::class, $sent);
        $message = $sent->getMessage();
        self::assertInstanceOf(AnalyzeFileMessage::class, $message);
        self::assertSame($job->projectId->value, $message->projectId);
        self::assertSame('src/A.php', $message->path);
        self::assertSame(2, $message->attempt);
        self::assertSame(20000, $sent->last(DelayStamp::class)?->getDelay());
    }

    #[Test]
    public function aBrokerFailureBecomesADomainError(): void
    {
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new TransportException('amqp://usuario:secreto@host'));

        $this->expectException(AnalysisNotQueued::class);

        (new MessengerAnalysisQueue($bus, new NullLogger()))
            ->enqueue(new AnalysisJob(OrganizationId::generate(), ProjectId::generate(), 'src/A.php', UserId::generate()));
    }
}
