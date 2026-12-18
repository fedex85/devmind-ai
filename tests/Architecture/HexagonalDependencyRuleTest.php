<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Regla de dependencia de la arquitectura hexagonal, ejecutable como test.
 *
 * Infrastructure depende de Application y esta de Domain, nunca al revés. Así la arquitectura no depende de la disciplina del equipo: el CI falla si alguien la rompe.
 */
final class HexagonalDependencyRuleTest extends TestCase
{
    private const SRC = __DIR__.'/../../src';

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function layers(): iterable
    {
        yield 'Domain no conoce frameworks ni otras capas' => [
            'Domain',
            ['Symfony\\', 'Doctrine\\', 'App\\*\\Application\\', 'App\\*\\Infrastructure\\'],
        ];

        yield 'Application no conoce persistencia, HTTP ni Infrastructure' => [
            'Application',
            ['Doctrine\\', 'Symfony\\Component\\HttpFoundation\\', 'Symfony\\Component\\HttpKernel\\', 'App\\*\\Infrastructure\\'],
        ];
    }

    /**
     * @param list<string> $forbiddenImports
     */
    #[Test]
    #[DataProvider('layers')]
    public function layerDoesNotImportForbiddenNamespaces(string $layer, array $forbiddenImports): void
    {
        $files = $this->phpFilesOfLayer($layer);
        self::assertNotEmpty($files, \sprintf('No se encontraron clases en la capa %s: el test no estaría protegiendo nada.', $layer));

        $violations = [];
        foreach ($files as $file) {
            foreach ($this->importsOf($file) as $import) {
                foreach ($forbiddenImports as $forbidden) {
                    if (1 === preg_match($this->toRegex($forbidden), $import)) {
                        $violations[] = \sprintf('%s importa %s', $this->relative($file), $import);
                    }
                }
            }
        }

        self::assertSame([], $violations, "Violación de la regla de dependencia:\n".implode("\n", $violations));
    }

    /**
     * @return list<string>
     */
    private function phpFilesOfLayer(string $layer): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC, \FilesystemIterator::SKIP_DOTS));

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if ('php' === $file->getExtension() && str_contains($path, '/'.$layer.'/')) {
                $files[] = $path;
            }
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private function importsOf(string $file): array
    {
        preg_match_all('/^use\s+([^;\s]+)/m', (string) file_get_contents($file), $matches);

        return $matches[1];
    }

    private function toRegex(string $pattern): string
    {
        $quoted = preg_quote($pattern, '/');

        return '/^'.str_replace('\\*', '[^\\\\]+', $quoted).'/';
    }

    private function relative(string $file): string
    {
        return ltrim(str_replace(str_replace('\\', '/', (string) realpath(self::SRC)), '', (string) realpath($file)), '/\\');
    }
}
