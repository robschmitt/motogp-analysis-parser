<?php

namespace RobSchmitt\MotoGpAnalysis\Tests;

use RobSchmitt\MotoGpAnalysis\AnalysisParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AnalysisParserSnapshotTest extends TestCase
{
    protected AnalysisParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new AnalysisParser();
    }

    public static function fixtureProvider(): array
    {
        $fixtures_dir = __DIR__ . '/fixtures/analysis';
        $cases = [];

        foreach (glob($fixtures_dir . '/*_raw.txt') as $raw_file) {
            $name = basename($raw_file, '_raw.txt');
            $expected_file = $fixtures_dir . '/' . $name . '_expected.json';

            if (file_exists($expected_file)) {
                $cases[$name] = [$raw_file, $expected_file];
            }
        }

        return $cases;
    }

    #[DataProvider('fixtureProvider')]
    public function test_parse_matches_snapshot(string $raw_file, string $expected_file): void
    {
        $raw_text = file_get_contents($raw_file);
        $expected = json_decode(file_get_contents($expected_file), true);

        $actual = $this->parser->parse($raw_text);

        // Compare rider count first for a clearer failure message
        $this->assertCount(
            count($expected),
            $actual,
            sprintf('Rider count mismatch: expected %d, got %d', count($expected), count($actual))
        );

        // Compare each rider's data
        foreach ($expected as $i => $expected_rider) {
            $actual_rider = $actual[$i];
            $rider_label = "#{$expected_rider['number']} {$expected_rider['name']}";

            $this->assertEquals(
                $expected_rider['number'],
                $actual_rider['number'],
                "Rider number mismatch at index {$i}"
            );

            $this->assertCount(
                count($expected_rider['runs']),
                $actual_rider['runs'],
                "Run count mismatch for {$rider_label}"
            );

            foreach ($expected_rider['runs'] as $r => $expected_run) {
                $actual_run = $actual_rider['runs'][$r];

                $this->assertCount(
                    count($expected_run['laps']),
                    $actual_run['laps'],
                    "Lap count mismatch for {$rider_label} run " . ($r + 1)
                );

                foreach ($expected_run['laps'] as $l => $expected_lap) {
                    $actual_lap = $actual_run['laps'][$l];
                    $lap_label = "{$rider_label} run " . ($r + 1) . " lap {$expected_lap['lap']}";

                    $this->assertEquals(
                        $expected_lap,
                        $actual_lap,
                        "Lap data mismatch for {$lap_label}"
                    );
                }
            }
        }
    }
}
