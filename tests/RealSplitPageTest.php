<?php

namespace RobSchmitt\MotoGpAnalysis\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RobSchmitt\MotoGpAnalysis\AnalysisParser;
use RobSchmitt\MotoGpAnalysis\PdfTextExtractor;

/**
 * The 2021 Austrian GP race, as pdftotext 24.02 prints it. Seven of Alex Rins's
 * laps are split across two lines, and on some of those lines the right-hand
 * column holds Pol Espargaro's header, tyre line and first laps.
 */
class RealSplitPageTest extends TestCase
{
    private array $riders;

    protected function setUp(): void
    {
        parent::setUp();

        $raw = file_get_contents(__DIR__ . '/fixtures/split/AUT21_RAC_pdftotext.txt');
        $text = (new PdfTextExtractor())->fixSplitLapLines($raw);

        $this->riders = [];
        foreach ((new AnalysisParser())->parse($text) as $rider) {
            $laps = [];
            foreach ($rider['runs'] as $run) {
                foreach ($run['laps'] as $lap) {
                    $laps[$lap['lap']] = $lap;
                }
            }
            $this->riders[$rider['number']] = ['runs' => count($rider['runs']), 'laps' => $laps];
        }
    }

    #[Test]
    public function it_finds_every_rider(): void
    {
        $this->assertCount(20, $this->riders);
    }

    #[Test]
    public function right_column_laps_on_a_split_line_are_kept(): void
    {
        $espargaro = $this->riders[44];

        $this->assertSame(range(1, 28), array_keys($espargaro['laps']), 'The classification has him on 28 laps');
        $this->assertSame(2, $espargaro['runs']);
        $this->assertEquals(91.471, $espargaro['laps'][1]['lap_time']);
        $this->assertEquals(313.0, $espargaro['laps'][1]['speed']);
    }

    #[Test]
    public function split_laps_keep_their_own_speed(): void
    {
        $laps = $this->riders[42]['laps'];

        $this->assertSame(range(1, 28), array_keys($laps));
        $this->assertEquals(84.711, $laps[13]['lap_time']);
        $this->assertEquals(308.5, $laps[13]['speed']);
        $this->assertEquals(313.0, $laps[16]['speed']);
        $this->assertEquals(311.2, $laps[18]['speed']);
        $this->assertEquals(311.2, $laps[19]['speed']);
        $this->assertEquals(312.1, $laps[20]['speed']);
    }
}
