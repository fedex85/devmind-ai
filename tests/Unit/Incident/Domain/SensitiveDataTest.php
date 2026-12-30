<?php

declare(strict_types=1);

namespace App\Tests\Unit\Incident\Domain;

use App\Incident\Domain\SensitiveData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SensitiveDataTest extends TestCase
{
    #[Test]
    #[DataProvider('secrets')]
    public function secretsAreHidden(string $text, string $secret): void
    {
        self::assertStringNotContainsString($secret, SensitiveData::redact($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function secrets(): iterable
    {
        yield 'asignación' => ['Fallo con password=hunter2 en login', 'hunter2'];
        yield 'JSON' => ['{"api_key": "abc123def"}', 'abc123def'];
        yield 'array de PHP' => ["['db_password' => 's3cr3t']", 's3cr3t'];
        yield 'cabecera' => ['Authorization: Bearer abc.def.ghi', 'abc.def.ghi'];
        yield 'URL con credenciales' => ['postgresql://devmind:clave@postgres:5432/app', 'clave'];
        yield 'correo' => ['Usuario ana@example.com no existe', 'ana@example.com'];
        yield 'clave conocida' => ['Rechazada ghp_abcdefghijklmnopqrstuvwxyz0123456789', 'ghp_abcdefghijklmnopqrstuvwxyz0123456789'];
        yield 'argumentos de la traza' => ["#0 src/Auth.php(12): App\\Auth->login('ana', 'hunter2')\n#1 {main}", 'hunter2'];
    }

    #[Test]
    public function theRestOfTheTextIsKept(): void
    {
        self::assertSame('Pedido 42 no encontrado', SensitiveData::redact('Pedido 42 no encontrado'));

        $trace = SensitiveData::redact("#0 src/Auth.php(12): App\\Auth->login('ana')\n#1 {main}");
        self::assertStringContainsString('#0 src/Auth.php(12): App\Auth->login(', $trace);
        self::assertStringContainsString('#1 {main}', $trace);
    }
}
