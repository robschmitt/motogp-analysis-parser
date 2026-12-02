<?php

namespace RobSchmitt\MotoGpAnalysis\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RobSchmitt\MotoGpAnalysis\PdfTextExtractor;
use RuntimeException;

class PdfTextExtractorTest extends TestCase
{
    protected PdfTextExtractor $extractor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extractor = new PdfTextExtractor();
    }

    #[Test]
    public function it_throws_for_a_missing_file(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PDF file not found at');

        $this->extractor->extract('/path/to/nonexistent/file.pdf');
    }

    #[Test]
    public function it_fixes_split_lap_lines(): void
    {
        $text = <<<TEXT
   6                         21.165         25.656       17.009         24.651        333.4
          1'28.481
TEXT;

        $fixed = $this->extractor->fixSplitLapLines($text);

        $this->assertSame(
            "   6      1'28.481           21.165         25.656       17.009         24.651        333.4",
            $fixed
        );
    }

    #[Test]
    public function it_does_not_modify_correctly_formatted_lap_lines(): void
    {
        $text = "   6      1'28.481           21.165         25.656       17.009         24.651        333.4";

        $this->assertSame($text, $this->extractor->fixSplitLapLines($text));
    }

    #[Test]
    public function it_handles_multiple_split_lines_in_sequence(): void
    {
        $text = <<<TEXT
   5                         21.000         25.000       17.000         24.000        330.0
          1'27.000
   6                         21.165         25.656       17.009         24.651        333.4
          1'28.481
TEXT;

        $lines = explode("\n", $this->extractor->fixSplitLapLines($text));

        $this->assertCount(2, $lines);
        $this->assertStringContainsString("1'27.000", $lines[0]);
        $this->assertStringContainsString('21.000', $lines[0]);
        $this->assertStringContainsString("1'28.481", $lines[1]);
        $this->assertStringContainsString('21.165', $lines[1]);
    }

    #[Test]
    public function it_handles_lap_lines_without_speed(): void
    {
        $text = <<<TEXT
   1                         35.745         28.749       18.668         26.339
          2'19.817
TEXT;

        $fixed = $this->extractor->fixSplitLapLines($text);

        $this->assertSame(
            "   1      2'19.817           35.745         28.749       18.668         26.339",
            $fixed
        );
    }

    #[Test]
    public function it_looks_ahead_up_to_three_lines_for_lap_time(): void
    {
        $text = <<<TEXT
   6                         21.165         25.656       17.009         24.651        333.4

          1'28.481
TEXT;

        $lines = explode("\n", $this->extractor->fixSplitLapLines($text));

        $this->assertCount(2, $lines);
        $this->assertStringContainsString("1'28.481", $lines[0]);
        $this->assertSame('', $lines[1]);
    }

    #[Test]
    public function it_does_not_look_past_another_lap_line(): void
    {
        $text = <<<TEXT
   6                         21.165         25.656       17.009         24.651        333.4
   7      1'29.000           22.000         26.000       18.000         25.000        330.0
   8                         21.300         25.700       17.100         24.700        334.0
          1'30.000
TEXT;

        $this->assertSame(
            "   6                         21.165         25.656       17.009         24.651        333.4\n"
            . "   7      1'29.000           22.000         26.000       18.000         25.000        330.0\n"
            . "   8      1'30.000           21.300         25.700       17.100         24.700        334.0",
            $this->extractor->fixSplitLapLines($text)
        );
    }

    #[Test]
    public function it_looks_past_right_column_content_and_keeps_it(): void
    {
        $right_only = str_repeat(' ', 95) . "Runs=4";
        $text = "   6                         21.165         25.656       17.009         24.651        333.4\n"
            . $right_only . "\n"
            . "          1'28.481";

        $this->assertSame(
            "   6      1'28.481           21.165         25.656       17.009         24.651        333.4\n"
            . $right_only,
            $this->extractor->fixSplitLapLines($text)
        );
    }

    #[Test]
    public function it_keeps_original_line_when_no_lap_time_follows(): void
    {
        $text = <<<TEXT
   6                         21.165         25.656       17.009         24.651        333.4
   7      1'29.000           22.000         26.000       18.000         25.000        330.0
TEXT;

        $this->assertSame($text, $this->extractor->fixSplitLapLines($text));
    }

    #[Test]
    public function it_leaves_rider_headers_after_a_lap_line_alone(): void
    {
        $text = <<<TEXT
   6                         21.165         25.656       17.009         24.651        333.4
          1'30.515  DUCATI  ITA
TEXT;

        $this->assertSame($text, $this->extractor->fixSplitLapLines($text));
    }

    #[Test]
    public function it_extracts_text_from_a_real_pdf(): void
    {
        $pdftotext = trim((string) shell_exec('command -v pdftotext'));

        if ($pdftotext === '') {
            $this->markTestSkipped('pdftotext (Poppler) is not installed.');
        }

        $path = __DIR__ . '/fixtures/pdf/hello.pdf';

        $this->assertStringContainsString('Hello Analysis', $this->extractor->extract($path));
    }

    #[Test]
    public function it_keeps_a_cancelled_sector_marker_and_the_speed(): void
    {
        $text = <<<TEXT
   6                         21.165         25.656       17.009         24.651 *      333.4
          1'28.481
TEXT;

        $this->assertSame(
            "   6      1'28.481           21.165         25.656       17.009         24.651 *      333.4",
            $this->extractor->fixSplitLapLines($text)
        );
    }

    #[Test]
    public function it_merges_a_lap_with_a_cancelled_marker_on_an_early_sector(): void
    {
        $text = <<<TEXT
   6                         21.165         25.656 *     17.009         24.651        333.4
          1'28.481
TEXT;

        $this->assertSame(
            "   6      1'28.481           21.165         25.656 *     17.009         24.651        333.4",
            $this->extractor->fixSplitLapLines($text)
        );
    }

    #[Test]
    public function it_keeps_the_lap_time_marker(): void
    {
        $text = <<<TEXT
   8                         23.914         28.226       18.337         23.350        337.5
          1'33.827 P
TEXT;

        $this->assertSame(
            "   8      1'33.827 P         23.914         28.226       18.337         23.350        337.5",
            $this->extractor->fixSplitLapLines($text)
        );
    }

    #[Test]
    public function it_keeps_right_column_content_on_the_same_line(): void
    {
        $left = '   1                         35.745         28.749       18.668         26.339';
        $right = '            15       1\'29.866          19.120       25.800       22.300       24.646       335.1';
        $text = $left . $right . "\n          2'19.817";

        $this->assertSame(
            "   1      2'19.817           35.745         28.749       18.668         26.339" . $right,
            $this->extractor->fixSplitLapLines($text)
        );
    }

    #[Test]
    public function it_does_not_merge_a_time_from_another_column(): void
    {
        $text = "   6                         21.165         25.656       17.009         24.651        333.4\n"
            . str_repeat(' ', 100) . "1'28.481";

        $this->assertSame($text, $this->extractor->fixSplitLapLines($text));
    }

    #[Test]
    public function it_finds_pdftotext_on_the_path(): void
    {
        $directory = sys_get_temp_dir() . '/pdftotext-path-' . uniqid();
        mkdir($directory);
        file_put_contents($directory . '/pdftotext', "#!/bin/sh\necho FROM-PATH\n");
        chmod($directory . '/pdftotext', 0755);

        $original_path = getenv('PATH');
        putenv('PATH=' . $directory);

        try {
            $text = (new PdfTextExtractor())->extract(__DIR__ . '/fixtures/pdf/hello.pdf');
        } finally {
            putenv('PATH=' . $original_path);
            unlink($directory . '/pdftotext');
            rmdir($directory);
        }

        $this->assertSame('FROM-PATH', trim($text));
    }
}
