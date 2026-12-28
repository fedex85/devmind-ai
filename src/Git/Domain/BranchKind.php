<?php

declare(strict_types=1);

namespace App\Git\Domain;

/**
 * Tipo de rama según Git Flow. Los valores se guardan en MongoDB: no deben cambiar.
 */
enum BranchKind: string
{
    case Main = 'main';
    case Develop = 'develop';
    case Feature = 'feature';
    case Release = 'release';
    case Hotfix = 'hotfix';
    case Other = 'other';

    public static function classify(string $branchName): self
    {
        return match (true) {
            'main' === $branchName, 'master' === $branchName => self::Main,
            'develop' === $branchName => self::Develop,
            self::hasPrefix($branchName, 'feature/') => self::Feature,
            self::hasPrefix($branchName, 'release/') => self::Release,
            self::hasPrefix($branchName, 'hotfix/') => self::Hotfix,
            default => self::Other,
        };
    }

    /** Exige algo después del prefijo: `feature/` a secas no es una rama de funcionalidad. */
    private static function hasPrefix(string $branchName, string $prefix): bool
    {
        return str_starts_with($branchName, $prefix) && \strlen($branchName) > \strlen($prefix);
    }
}
