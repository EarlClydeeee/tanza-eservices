<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

final class Csv
{
    /** Stops spreadsheet programs from running a cell as a formula. */
    public static function safe(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /** @param iterable<array<mixed>> $rows */
    public static function download(string $name, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), $row), escape: '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Reads a CSV with a header row into rows keyed by column name.
     *
     * @param  list<string>  $columns
     * @return list<array<string, string>>|null Null when a column is missing.
     */
    public static function read(string $path, array $columns): ?array
    {
        $in = fopen($path, 'r');
        $header = array_map(fn ($c) => strtolower(trim((string) $c, " \t\n\r\0\x0B\xEF\xBB\xBF")), fgetcsv($in, escape: '') ?: []);
        if (array_diff($columns, $header)) {
            fclose($in);

            return null;
        }
        $rows = [];
        while (($row = fgetcsv($in, escape: '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            $row = array_pad(array_slice($row, 0, count($header)), count($header), '');
            $rows[] = array_map(fn ($v) => trim((string) $v), array_combine($header, $row));
        }
        fclose($in);

        return $rows;
    }
}
