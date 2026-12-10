<?php

namespace App\Support\Spreadsheet;

use DateInterval;
use DateTimeInterface;
use Generator;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Comment\TextRun;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Streams the first sheet of a .csv or .xlsx file as associative rows.
 *
 * The first row is the header. Headers are normalised to snake_case
 * ("Kod Sekolah" becomes "kod_sekolah"). Every value is returned as a
 * trimmed string. Blank rows are skipped, and yielded keys are the
 * row numbers as shown in the spreadsheet, so errors can point at them.
 */
final class SpreadsheetReader
{
    /**
     * @return Generator<int, array<string, string>>
     */
    public static function rows(string $path): Generator
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException("File not found or not readable: {$path}");
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $reader = match ($extension) {
            'csv', 'txt' => new CsvReader(new CsvOptions(
                SHOULD_PRESERVE_EMPTY_ROWS: true,
                FIELD_DELIMITER: self::detectDelimiter($path),
            )),
            'xlsx' => new XlsxReader(new XlsxOptions(SHOULD_PRESERVE_EMPTY_ROWS: true)),
            default => throw new InvalidArgumentException("Unsupported file type [.{$extension}]. Use .csv or .xlsx."),
        };

        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $headers = null;
                $line = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $values = array_map(self::stringify(...), $row->toArray());

                    if ($headers === null) {
                        if (implode('', $values) === '') {
                            continue;
                        }

                        $headers = array_map(self::normalizeHeader(...), $values);

                        continue;
                    }

                    if (implode('', $values) === '') {
                        continue;
                    }

                    $assoc = [];

                    foreach ($headers as $index => $header) {
                        if ($header !== '' && ! array_key_exists($header, $assoc)) {
                            $assoc[$header] = $values[$index] ?? '';
                        }
                    }

                    yield $line => $assoc;
                }

                break; // First sheet only.
            }
        } finally {
            $reader->close();
        }
    }

    public static function normalizeHeader(string $header): string
    {
        $header = str_replace("\u{FEFF}", '', $header);
        $header = strtolower(trim($header));

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $header), '_');
    }

    /**
     * @param  array<int, TextRun>|bool|DateInterval|DateTimeInterface|float|int|string|null  $value
     */
    private static function stringify(array|bool|DateInterval|DateTimeInterface|float|int|string|null $value): string
    {
        $string = match (true) {
            $value === null, $value instanceof DateInterval => '',
            is_bool($value) => $value ? '1' : '0',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX => (string) (int) $value,
            is_array($value) => implode('', array_map(fn (TextRun $run): string => $run->text, $value)),
            default => (string) $value,
        };

        return trim((string) preg_replace('/\s+/u', ' ', $string));
    }

    private static function detectDelimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        $firstLine = $handle === false ? '' : (string) fgets($handle);

        if ($handle !== false) {
            fclose($handle);
        }

        return substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    }
}
