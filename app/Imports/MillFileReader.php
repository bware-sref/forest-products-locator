<?php

namespace App\Imports;

use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Reads a state's mill spreadsheet (CSV or Excel) into rows keyed by the header row, exactly as the headers are
 * written: the mappers read columns like "Contact Phone #" by name.
 *
 * Excel's plain "CSV" format saves Windows-1252, not UTF-8, so CSV text that isn't valid UTF-8 is converted.
 * Non-breaking spaces (common in pasted spreadsheet text) become plain spaces, so trimming works on them.
 */
class MillFileReader
{
    public const array EXTENSIONS = ['csv', 'txt', 'xlsx', 'xls'];

    /**
     * @return list<array<string, string>>
     */
    public function rows(string $path, ?string $extension = null): array
    {
        $extension = strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION));

        $table = match ($extension) {
            'csv', 'txt' => $this->readCsv($path),
            'xlsx', 'xls' => $this->readSpreadsheet($path),
            default => throw new RuntimeException("Can't read .{$extension} files: upload a CSV or Excel file."),
        };

        $headers = array_map(fn ($header): string => $this->text($header), array_shift($table) ?? []);

        if (array_filter($headers) === []) {
            throw new RuntimeException('The file has no header row.');
        }

        $rows = [];

        foreach ($table as $cells) {
            $cells = array_map(fn ($cell): string => $this->text($cell), $cells);

            // skip blank lines, common at the end of exported spreadsheets
            if (implode('', $cells) === '') {
                continue;
            }

            $row = [];
            foreach ($headers as $i => $header) {
                if ($header !== '') {
                    $row[$header] = $cells[$i] ?? '';
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return list<list<string|null>>
     */
    private function readCsv(string $path): array
    {
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Can't read {$path}.");
        }

        // UTF-8 byte order mark, which Excel's "CSV UTF-8" format adds
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);

        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        $table = [];
        while (($cells = fgetcsv($stream, escape: '')) !== false) {
            $table[] = $cells;
        }
        fclose($stream);

        return $table;
    }

    /**
     * @return list<list<mixed>>
     */
    private function readSpreadsheet(string $path): array
    {
        // raw cell values, not display formatting: coordinates keep all their decimal places
        return IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
    }

    private function text(mixed $value): string
    {
        return trim(str_replace("\u{00A0}", ' ', (string) $value));
    }
}
