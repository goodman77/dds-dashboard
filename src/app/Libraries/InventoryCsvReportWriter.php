<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Shared CSV report writer for inventory sync jobs (Shopify, Net32, Sheets, ShipStation).
 */
class InventoryCsvReportWriter
{
    /**
     * @param list<string> $headers
     * @param list<list<string|int|float|null>> $rows
     *
     * @return array{report_file: string|null, report_filename: string|null}
     */
    public function write(
        string $subdir,
        string $filenamePrefix,
        string $reportKey,
        array $headers,
        array $rows,
    ): array {
        $subdir = trim(str_replace(['..', '\\'], ['', '/'], $subdir), '/');

        if ($subdir === '' || ! preg_match('/^[a-z0-9\\/-]+$/i', $subdir)) {
            log_message('error', 'Invalid inventory CSV report subdirectory: {dir}', ['dir' => $subdir]);

            return ['report_file' => null, 'report_filename' => null];
        }

        $dir = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $subdir);

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            log_message('error', 'Unable to create inventory CSV report directory: {dir}', ['dir' => $dir]);

            return ['report_file' => null, 'report_filename' => null];
        }

        $safeKey  = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $reportKey) ?: 'report';
        $filename = sprintf('%s-%s-%s.csv', $filenamePrefix, $safeKey, date('Ymd-His'));
        $path     = $dir . DIRECTORY_SEPARATOR . $filename;
        $handle   = fopen($path, 'wb');

        if ($handle === false) {
            log_message('error', 'Unable to write inventory CSV report: {path}', ['path' => $path]);

            return ['report_file' => null, 'report_filename' => null];
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers);

        foreach ($rows as $row) {
            fputcsv($handle, array_map(
                static fn ($value): string => $value === null ? '' : (string) $value,
                $row,
            ));
        }

        fclose($handle);

        return [
            'report_file'     => 'uploads/' . $subdir . '/' . $filename,
            'report_filename' => $filename,
        ];
    }

    public function resolve(?string $relativePath, string $allowedPrefix): ?string
    {
        $relativePath = str_replace('\\', '/', trim((string) $relativePath));
        $allowedPrefix = trim($allowedPrefix, '/');

        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return null;
        }

        if (! str_starts_with($relativePath, $allowedPrefix . '/')
            && $relativePath !== $allowedPrefix
        ) {
            return null;
        }

        $absolute = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        return is_file($absolute) ? $absolute : null;
    }
}
