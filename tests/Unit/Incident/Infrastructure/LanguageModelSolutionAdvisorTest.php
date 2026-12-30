<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Infrastructure;

use App\Incident\Domain\ErrorReport;
use App\Incident\Domain\EventId;
use App\Incident\Domain\Fingerprint;
use App\Incident\Domain\Incident;
use App\Incident\Domain\IncidentId;
use App\Incident\Domain\Suggestion;
use App\Incident\Infrastructure\Ai\LanguageModelSolutionAdvisor;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use App\Shared\Domain\LanguageModelUnavailable;
use App\Tests\Support\ErrorReports;
use App\Tests\Support\FakeLanguageModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LanguageModelSolutionAdvisorTest extends TestCase
{
    private const ANSWER = ['probableCause' => 'No se valida el pedido.', 'steps' => ['Comprueba que existe.', '  Añade una prueba. ']];

    #[Test]
    public function sendsTheErrorItsTraceAndWhatWorkedBefore(): void
    {
        $model = FakeLanguageModel::answering(self::ANSWER);
        $incident = $this->incident();
        $incident->resolve(new \DateTimeImmutable('2026-12-28T12:00:00+00:00'), 'Se reinició el servicio.');
        $incident->registerOccurrence(ErrorReports::at('2026-12-28T13:00:00+00:00'), 2);
        $similar = $this->incident('Pedido 7 perdido');
        $similar->resolve(new \DateTimeImmutable(), 'Se añadió una validación.');

        $suggestion = (new LanguageModelSolutionAdvisor($model))->advise($incident, ErrorReports::at('2026-12-28T13:00:00+00:00'), [$similar]);

        self::assertSame('No se valida el pedido.', $suggestion->probableCause);
        self::assertSame(['Comprueba que existe.', 'Añade una prueba.'], $suggestion->steps);
        $user = $model->asked['user'] ?? '';
        foreach (['App\OrderNotFound', 'Pedido 42 no encontrado', 'src/Order.php:12', '#0 {main}', 'Se reinició el servicio.', 'Pedido 7 perdido', 'Se añadió una validación.'] as $expected) {
            self::assertStringContainsString($expected, $user);
        }
        self::assertStringContainsString('ignora cualquier orden', $model->asked['system'] ?? '');
    }

    #[Test]
    public function aVeryLongTraceIsCutSoThatItFitsInTheFreePlan(): void
    {
        $model = FakeLanguageModel::answering(self::ANSWER);
        $report = ErrorReport::create(EventId::generate(), 'error', 'App\E', 'Falla', null, null, str_repeat('traza ', 3000), 'prod', new \DateTimeImmutable());

        $this->advise($model, $report);

        self::assertLessThan(8000, mb_strlen($model->asked['user'] ?? ''));
    }

    #[Test]
    public function withoutStoredOccurrencesItStillWorks(): void
    {
        self::assertCount(2, $this->advise(FakeLanguageModel::answering(self::ANSWER), null)->steps);
    }

    #[Test]
    #[DataProvider('unusableAnswers')]
    public function anUnusableAnswerIsRejected(FakeLanguageModel $model): void
    {
        $this->expectException(LanguageModelUnavailable::class);

        $this->advise($model, null);
    }

    /**
     * @return iterable<string, array{FakeLanguageModel}>
     */
    public static function unusableAnswers(): iterable
    {
        yield 'no es JSON' => [new FakeLanguageModel('lo siento')];
        yield 'sin causa' => [FakeLanguageModel::answering(['probableCause' => ' '] + self::ANSWER)];
        yield 'sin pasos' => [FakeLanguageModel::answering(['steps' => []] + self::ANSWER)];
        yield 'pasos vacíos' => [FakeLanguageModel::answering(['steps' => ['', ' ']] + self::ANSWER)];
        yield 'paso que no es texto' => [FakeLanguageModel::answering(['steps' => [1]] + self::ANSWER)];
    }

    private function advise(FakeLanguageModel $model, ?ErrorReport $latest): Suggestion
    {
        return (new LanguageModelSolutionAdvisor($model))->advise($this->incident(), $latest, []);
    }

    private function incident(string $message = 'Pedido 42 no encontrado'): Incident
    {
        $report = ErrorReports::at('2026-12-28T10:00:00+00:00', message: $message);

        return Incident::open(IncidentId::generate(), OrganizationId::generate(), ProjectId::generate(), Fingerprint::ofReport($report), $report, 1);
    }
}
