<?php

declare(strict_types=1);

namespace App\Tests\Functional\Health;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthControllerTest extends WebTestCase
{
    #[Test]
    public function healthEndpointReportsTheSystemAsUp(): void
    {
        $client = self::createClient();

        $client->request('GET', '/health');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/json');

        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        self::assertSame('up', $payload['status']);
        self::assertArrayHasKey('php', $payload['checks']);
        self::assertArrayHasKey('postgres', $payload['checks']);
        self::assertArrayHasKey('mongo', $payload['checks']);
        self::assertArrayHasKey('rabbitmq', $payload['checks']);
        self::assertArrayHasKey('redis', $payload['checks']);
    }

    #[Test]
    public function healthEndpointOnlyAcceptsGet(): void
    {
        $client = self::createClient();

        $client->request('POST', '/health');

        self::assertResponseStatusCodeSame(405);
    }
}
