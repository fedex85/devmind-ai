<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Incident\Domain\ErrorLevel;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * El contrato publicado se escribe a mano: esta prueba evita que se separe del código.
 */
final class OpenApiContractTest extends KernelTestCase
{
    #[Test]
    public function everyDocumentedOperationExists(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $operations = 0;

        foreach (self::contract()['paths'] as $path => $methods) {
            foreach (array_keys($methods) as $method) {
                $matcher = new UrlMatcher($router->getRouteCollection(), new RequestContext(method: strtoupper((string) $method)));

                self::assertArrayHasKey('_controller', $matcher->match((string) $path));
                ++$operations;
            }
        }

        self::assertSame(2, $operations);
    }

    #[Test]
    public function theErrorPayloadMatchesWhatTheApplicationAccepts(): void
    {
        $contract = self::contract();
        $schema = $contract['components']['schemas']['ErrorReport'];

        self::assertSame(['class', 'message'], $schema['required']);
        // `null` equivale a no enviar el nivel.
        self::assertSame([...array_column(ErrorLevel::cases(), 'value'), null], $schema['properties']['level']['enum']);
        self::assertSame(
            ['eventId', 'level', 'class', 'message', 'file', 'line', 'trace', 'environment', 'occurredAt'],
            array_keys($schema['properties']),
        );
        self::assertSame([202, 400, 401, 413, 415, 422, 429, 503], array_keys($contract['paths']['/api/errors']['post']['responses']));
    }

    /**
     * @return array<string, mixed>
     */
    private static function contract(): array
    {
        $contract = Yaml::parseFile(\dirname(__DIR__, 2).'/public/openapi.yaml');
        self::assertIsArray($contract);

        return $contract;
    }
}
