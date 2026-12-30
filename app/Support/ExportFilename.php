<?php

namespace App\Support;

use DateTimeInterface;

final class ExportFilename
{
    private const PREFIX = 'PUP-PRISM';

    /**
     * Build a standardized, cross-platform-safe export filename:
     * PUP-PRISM_{Document-Name}[_{Context...}]_{YYYY-MM-DD}[_{HHMM}].{ext}
     *
     * @param  list<string|null>  $contextSegments
     */
    public static function make(
        string $documentName,
        string $extension,
        ?DateTimeInterface $timestamp = null,
        array $contextSegments = [],
        bool $includeTime = true,
    ): string {
        $moment = $timestamp ?? now();
        $parts = [
            self::PREFIX,
            self::sanitizeSegment($documentName, 'Document'),
        ];

        foreach ($contextSegments as $segment) {
            if ($segment === null) {
                continue;
            }

            $clean = self::sanitizeSegment($segment);

            if ($clean !== '') {
                $parts[] = $clean;
            }
        }

        $parts[] = $moment->format('Y-m-d');

        if ($includeTime) {
            $parts[] = $moment->format('Hi');
        }

        $cleanExtension = ltrim(strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $extension) ?? ''), '.');

        return implode('_', $parts).'.'.($cleanExtension !== '' ? $cleanExtension : 'dat');
    }

    /**
     * Convert a human-readable title or identifier into a clean hyphenated segment.
     */
    public static function sanitizeSegment(string $value, string $fallback = ''): string
    {
        $normalized = str_replace(['&', '/', '\\', '_'], ' ', $value);
        $cleaned = preg_replace('/[^A-Za-z0-9\s-]+/', '', $normalized) ?? '';
        $hyphenated = preg_replace('/[\s-]+/', '-', trim($cleaned)) ?? '';
        $trimmed = trim($hyphenated, '-');

        return $trimmed !== '' ? $trimmed : $fallback;
    }
}
