<?php

declare(strict_types=1);

namespace App\Incident\Domain;

/**
 * Niveles de PSR-3, los que usan los registros de PHP. La gravedad sale de ellos por reglas, sin IA.
 */
enum ErrorLevel: string
{
    case Emergency = 'emergency';
    case Alert = 'alert';
    case Critical = 'critical';
    case Error = 'error';
    case Warning = 'warning';
    case Notice = 'notice';
    case Info = 'info';
    case Debug = 'debug';

    public function severity(): Severity
    {
        return match ($this) {
            self::Emergency, self::Alert, self::Critical => Severity::Critical,
            self::Error => Severity::High,
            self::Warning => Severity::Medium,
            self::Notice, self::Info, self::Debug => Severity::Low,
        };
    }
}
