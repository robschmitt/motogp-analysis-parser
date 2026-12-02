<?php

namespace RobSchmitt\MotoGpAnalysis;

use RuntimeException;
use Spatie\PdfToText\Pdf;

/**
 * Turns an Analysis PDF into the plain text AnalysisParser expects.
 *
 * Runs Poppler's pdftotext with the layout options the parser relies on
 * (`-layout -r 96`), then rejoins lap lines that pdftotext splits in two.
 */
class PdfTextExtractor
{
    private ?string $pdftotext_path;

    /**
     * @param string|null $pdftotext_path Path to the pdftotext binary. Null looks for it on the PATH,
     *                                    then in the usual Homebrew, MacPorts and Linux locations.
     */
    public function __construct(?string $pdftotext_path = null)
    {
        $this->pdftotext_path = $pdftotext_path ?? self::findOnPath('pdftotext');
    }

    /**
     * Extract text from a local PDF file.
     *
     * @throws RuntimeException When the file doesn't exist.
     * @throws \Spatie\PdfToText\Exceptions\BinaryNotFoundException When pdftotext can't be found.
     */
    public function extract(string $path): string
    {
        if (!is_file($path)) {
            throw new RuntimeException("PDF file not found at {$path}");
        }

        $raw_text = (new Pdf($this->pdftotext_path))
            ->setPdf($path)
            ->setOptions(['layout', 'r 96'])
            ->text();

        return $this->fixSplitLapLines($raw_text);
    }

    /**
     * Rejoin lap lines that pdftotext has split in two.
     *
     * pdftotext sometimes puts a lap's time, with its `*` (cancelled) or `P`
     * (pit lane) marker, on a line after the sector times:
     *
     *     "   6                         21.165         25.656       17.009         24.651        333.4"
     *     "          1'28.481"
     *
     * The time is written into the gap it came from, at the column pdftotext
     * printed it in, and the rest of the line is left as it was: sector markers,
     * the speed, and anything in the right-hand column. A time that doesn't sit
     * inside that gap belongs to something else and isn't merged. Lines where
     * the time is followed by rider details (a rider header) are left alone.
     */
    private function fixSplitLapLines(string $text): string
    {
        $lines = explode("\n", $text);
        $fixed_lines = [];
        $line_count = count($lines);

        $sector = "(?:\d+'\d+\.\d+|\d+\.\d+)";
        $lap_line_pattern = '/^(\s*\d+)(\s{20,})(?=' . $sector . '\s*\*?\s+' . $sector . '\s*\*?\s+'
            . $sector . '\s*\*?\s+' . $sector . ')/';

        for ($i = 0; $i < $line_count; $i++) {
            $line = $lines[$i];

            if (!preg_match($lap_line_pattern, $line, $matches)) {
                $fixed_lines[] = $line;
                continue;
            }

            $gap_start = strlen($matches[1]);
            $gap_end = $gap_start + strlen($matches[2]);
            $merged_line = null;
            $skipped_lines = [];

            for ($j = 1; $j <= 3; $j++) {
                if (!isset($lines[$i + $j])) {
                    break;
                }

                $next = $lines[$i + $j];

                if (!preg_match('/^(\s+)(\d+\'\d+\.\d+)(?:\s*([*P]))?\s*$/', $next, $time_match)) {
                    // Look past a line only when it has nothing in this lap's columns
                    // (blank, or right-hand column content), never past another lap.
                    if (trim(substr($next, 0, $gap_end)) !== '') {
                        break;
                    }

                    $skipped_lines[] = $next;
                    continue;
                }

                $time = $time_match[2] . (isset($time_match[3]) && $time_match[3] !== '' ? ' ' . $time_match[3] : '');
                $column = strlen($time_match[1]);

                if ($column > $gap_start && $column + strlen($time) < $gap_end) {
                    $merged_line = substr($line, 0, $column) . $time . substr($line, $column + strlen($time));
                    $i += $j;
                }

                break;
            }

            if ($merged_line === null) {
                $fixed_lines[] = $line;
                continue;
            }

            $fixed_lines[] = $merged_line;
            array_push($fixed_lines, ...$skipped_lines);
        }

        return implode("\n", $fixed_lines);
    }

    /**
     * Find an executable on the PATH, or null when it isn't there.
     */
    private static function findOnPath(string $binary): ?string
    {
        $path = getenv('PATH');

        if ($path === false || $path === '') {
            return null;
        }

        foreach (explode(PATH_SEPARATOR, $path) as $directory) {
            $candidate = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $binary;

            if ($directory !== '' && is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
