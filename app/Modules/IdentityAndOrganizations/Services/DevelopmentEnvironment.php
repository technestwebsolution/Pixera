<?php

namespace App\Modules\IdentityAndOrganizations\Services;

use Dotenv\Dotenv;
use RuntimeException;
use Throwable;

final class DevelopmentEnvironment
{
    public static function disableDebug(string $contents): string
    {
        $before = self::parse($contents);
        $prepared = preg_replace('/^[\t ]*(?:export[\t ]+)?APP_DEBUG[\t ]*=[^\r\n]*(?:\r?\n|$)/m', '', $contents);
        if ($prepared === null) {
            throw new RuntimeException('Development environment preparation failed.');
        }
        $newline = str_contains($contents, "\r\n") ? "\r\n" : "\n";
        $prepared = rtrim($prepared, "\r\n").$newline.'APP_DEBUG=false'.$newline;
        $after = self::parse($prepared);
        self::assertUnchangedExceptDebug($before, $after);
        if (($after['APP_DEBUG'] ?? null) !== 'false') {
            throw new RuntimeException('Development debug mode must be disabled.');
        }

        return $prepared;
    }

    /** @param array<string,string|null> $before @param array<string,string|null> $after */
    public static function assertUnchangedExceptDebug(array $before, array $after): void
    {
        unset($before['APP_DEBUG'], $after['APP_DEBUG']);
        ksort($before);
        ksort($after);
        if ($before !== $after) {
            throw new RuntimeException('Development deployment refuses changes to settings other than APP_DEBUG.');
        }
    }

    /** @return array<string,string|null> */
    private static function parse(string $contents): array
    {
        try {
            return Dotenv::parse($contents);
        } catch (Throwable) {
            throw new RuntimeException('Invalid development environment syntax; contents withheld.');
        }
    }
}
