<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Organization\Domain\AccessDenied;
use App\Project\Domain\ProjectNotFound;
use App\Shared\Infrastructure\Http\WebExceptionSubscriber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class WebExceptionSubscriberTest extends TestCase
{
    private WebExceptionSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->subscriber = new WebExceptionSubscriber(new Environment(new ArrayLoader([
            'error/forbidden.html.twig' => 'prohibido',
            'error/not_found.html.twig' => 'no encontrado',
        ])));
    }

    #[Test]
    public function aDomainAccessDeniedBecomesTheForbiddenPage(): void
    {
        $event = $this->eventFor(AccessDenied::create());

        $this->subscriber->onException($event);

        self::assertSame(403, $event->getResponse()?->getStatusCode());
        self::assertSame('prohibido', $event->getResponse()->getContent());
    }

    #[Test]
    public function aForbiddenHttpExceptionLooksExactlyLikeADomainAccessDenied(): void
    {
        $domain = $this->eventFor(AccessDenied::create());
        $http = $this->eventFor(new AccessDeniedHttpException('Token CSRF no válido.'));

        $this->subscriber->onException($domain);
        $this->subscriber->onException($http);

        self::assertSame($domain->getResponse()?->getContent(), $http->getResponse()?->getContent());
        self::assertSame(403, $http->getResponse()?->getStatusCode());
    }

    #[Test]
    public function aMissingRouteBecomesTheNotFoundPage(): void
    {
        $event = $this->eventFor(new NotFoundHttpException());

        $this->subscriber->onException($event);

        self::assertSame(404, $event->getResponse()?->getStatusCode());
        self::assertSame('no encontrado', $event->getResponse()->getContent());
    }

    #[Test]
    public function aMissingProjectBecomesTheNotFoundPage(): void
    {
        $event = $this->eventFor(ProjectNotFound::create());

        $this->subscriber->onException($event);

        self::assertSame(404, $event->getResponse()?->getStatusCode());
        self::assertSame('no encontrado', $event->getResponse()->getContent());
    }

    #[Test]
    public function apiRoutesAreLeftToTheApiSubscriber(): void
    {
        $event = $this->eventFor(AccessDenied::create(), ['_api' => true]);

        $this->subscriber->onException($event);

        self::assertNull($event->getResponse());
    }

    #[Test]
    public function otherErrorsKeepTheirNormalCourse(): void
    {
        foreach ([new \RuntimeException('fallo interno'), new MethodNotAllowedHttpException(['GET'])] as $error) {
            $event = $this->eventFor($error);

            $this->subscriber->onException($event);

            self::assertNull($event->getResponse(), $error::class);
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function eventFor(\Throwable $error, array $attributes = []): ExceptionEvent
    {
        return new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            new Request(attributes: $attributes),
            HttpKernelInterface::MAIN_REQUEST,
            $error,
        );
    }
}
