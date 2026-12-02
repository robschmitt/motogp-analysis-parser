<?php

namespace RobSchmitt\MotoGpAnalysis\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RobSchmitt\MotoGpAnalysis\AnalysisParser;
use RobSchmitt\MotoGpAnalysis\PdfTextExtractor;

/**
 * Split lap lines, rejoined by PdfTextExtractor, then read by AnalysisParser.
 */
class MergedLapLinesTest extends TestCase
{
    private function parseLaps(string $lap_lines): array
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre

TEXT;

        $fixed = (new PdfTextExtractor())->fixSplitLapLines($text . $lap_lines);
        $result = (new AnalysisParser())->parse($fixed);

        return $result[0]['runs'][0]['laps'];
    }

    #[Test]
    public function a_cancelled_sector_keeps_its_speed(): void
    {
        $laps = $this->parseLaps(<<<TEXT
   6                         21.165         25.656       17.009         24.651 *      333.4
          1'28.481
TEXT);

        $this->assertCount(1, $laps);
        $this->assertSame(6, $laps[0]['lap']);
        $this->assertEquals(88.481, $laps[0]['lap_time']);
        $this->assertArrayNotHasKey('lap_time_computed', $laps[0]);
        $this->assertEquals(24.651, $laps[0]['t4']);
        $this->assertEquals(333.4, $laps[0]['speed']);
    }

    #[Test]
    public function a_pit_lap_keeps_its_pit_marker(): void
    {
        $laps = $this->parseLaps(<<<TEXT
   8                         23.914         28.226       18.337         23.350        337.5
          1'33.827 P
TEXT);

        $this->assertTrue($laps[0]['pit_lane']);
        $this->assertFalse($laps[0]['cancelled']);
        $this->assertEquals(93.827, $laps[0]['lap_time']);
        $this->assertEquals(337.5, $laps[0]['speed']);
    }

    #[Test]
    public function a_cancelled_lap_keeps_its_cancelled_marker(): void
    {
        $laps = $this->parseLaps(<<<TEXT
   5                         27.222         20.431       29.123         28.256        312.1
          1'45.032 *
TEXT);

        $this->assertTrue($laps[0]['cancelled']);
        $this->assertEquals(105.032, $laps[0]['lap_time']);
    }

    #[Test]
    public function a_lap_with_no_speed_has_a_null_speed(): void
    {
        $laps = $this->parseLaps(<<<TEXT
   1                         35.745         28.749       18.668         26.339
          2'19.817
TEXT);

        $this->assertEquals(139.817, $laps[0]['lap_time']);
        $this->assertEquals(26.339, $laps[0]['t4']);
        $this->assertNull($laps[0]['speed']);
    }
}
