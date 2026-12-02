<?php

namespace RobSchmitt\MotoGpAnalysis\Tests;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RobSchmitt\MotoGpAnalysis\AnalysisParser;

class AnalysisParserTest extends TestCase
{
    protected AnalysisParser $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AnalysisParser();
    }

    #[Test]
    public function it_parses_rider_header_format_a_correctly()
    {
        // Format A: Position + Number + Name + Manufacturer + Country on one line
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=2
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result);
        $this->assertEquals('Marc MARQUEZ', $result[0]['name']);
        $this->assertEquals(93, $result[0]['number']);
        $this->assertEquals('1st', $result[0]['position']);
        $this->assertEquals(2, $result[0]['total_runs']);
    }

    #[Test]
    public function it_parses_rider_header_format_b_correctly()
    {
        // Format B: Name + Manufacturer + Country, then Position + Number + Team
        $text = <<<TEXT
Francesco BAGNAIA                        DUCATI              ITA
1st 63 Ducati Lenovo Team
Runs=3
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result);
        $this->assertEquals('Francesco BAGNAIA', $result[0]['name']);
        $this->assertEquals(63, $result[0]['number']);
        $this->assertEquals('1st', $result[0]['position']);
    }

    #[Test]
    public function it_parses_rider_header_format_c_correctly()
    {
        // Format C: Position + Number + Name, then Manufacturer + Country, then Team
        $text = <<<TEXT
6th 21 Franco MORBIDELLI
DUCATI ITA
Prima Pramac Racing
Runs=1
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result);
        $this->assertEquals('Franco MORBIDELLI', $result[0]['name']);
        $this->assertEquals(21, $result[0]['number']);
        $this->assertEquals('6th', $result[0]['position']);
    }

    #[Test]
    public function it_parses_rider_header_format_d_correctly()
    {
        // Format D: Position + Number only, then Name + Manufacturer + Country, then Team
        $text = <<<TEXT
4th         5
Johann ZARCO                            HONDA                   FRA
CASTROL Honda LCR
Runs=2
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result);
        $this->assertEquals('Johann ZARCO', $result[0]['name']);
        $this->assertEquals(5, $result[0]['number']);
        $this->assertEquals('4th', $result[0]['position']);
    }

    #[Test]
    public function it_parses_rider_header_format_e_correctly()
    {
        // Format E: Name only, then Position + Number + Team, then Manufacturer + Country
        $text = <<<TEXT
Pedro ACOSTA
9th 37 Red Bull KTM Factory Racing
KTM                 SPA
Runs=1
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result);
        $this->assertEquals('Pedro ACOSTA', $result[0]['name']);
        $this->assertEquals(37, $result[0]['number']);
        $this->assertEquals('9th', $result[0]['position']);
    }

    #[Test]
    public function it_parses_run_header_with_tyre_info()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result[0]['runs']);
        $this->assertEquals(1, $result[0]['runs'][0]['run']);
        $this->assertEquals('Slick-Medium', $result[0]['runs'][0]['front_tyre_compound']);
        $this->assertEquals('Slick-Medium', $result[0]['runs'][0]['rear_tyre_compound']);
        $this->assertEquals('New Tyre', $result[0]['runs'][0]['front_tyre_age']);
        $this->assertEquals('New Tyre', $result[0]['runs'][0]['rear_tyre_age']);
    }

    #[Test]
    public function it_parses_run_header_with_used_tyres()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      2       Front Tyre Slick-Soft            Rear Tyre Slick-Soft
8 Laps at start            10 Laps at start
TEXT;

        $result = $this->service->parse($text);

        $this->assertEquals('8 Laps at start', $result[0]['runs'][0]['front_tyre_age']);
        $this->assertEquals('10 Laps at start', $result[0]['runs'][0]['rear_tyre_age']);
    }

    #[Test]
    public function it_parses_lap_data_correctly()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1       1'49.790          32.122       20.407      29.051       28.210       308.5
  2       1'28.233          21.122       20.345      23.123       23.643       332.1
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(2, $result[0]['runs'][0]['laps']);

        $lap1 = $result[0]['runs'][0]['laps'][0];
        $this->assertEquals(1, $lap1['lap']);
        $this->assertEquals(109.790, $lap1['lap_time']); // 1'49.790 = 109.790 seconds
        $this->assertEquals(32.122, $lap1['t1']);
        $this->assertEquals(20.407, $lap1['t2']);
        $this->assertEquals(29.051, $lap1['t3']);
        $this->assertEquals(28.210, $lap1['t4']);
        $this->assertEquals(308.5, $lap1['speed']);
        $this->assertFalse($lap1['cancelled']);
        $this->assertFalse($lap1['pit_lane']);
    }

    #[Test]
    public function it_parses_cancelled_laps()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1       1'45.032 *        27.222       20.431      29.123 *     28.256       312.1
TEXT;

        $result = $this->service->parse($text);

        $lap = $result[0]['runs'][0]['laps'][0];
        $this->assertTrue($lap['cancelled']);
        $this->assertFalse($lap['pit_lane']);
    }

    #[Test]
    public function it_parses_pit_lane_laps()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  8    1'33.827 P 23.914         28.226             18.337     23.350      337.5
TEXT;

        $result = $this->service->parse($text);

        $lap = $result[0]['runs'][0]['laps'][0];
        $this->assertTrue($lap['pit_lane']);
        $this->assertFalse($lap['cancelled']);
    }

    #[Test]
    public function it_parses_laps_without_speed()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1    2'19.817      35.745      28.749             18.668     26.339
TEXT;

        $result = $this->service->parse($text);

        $lap = $result[0]['runs'][0]['laps'][0];
        $this->assertNull($lap['speed']);
        $this->assertEquals(139.817, $lap['lap_time']); // 2'19.817 = 139.817 seconds
    }

    #[Test]
    public function it_converts_lap_times_to_seconds_correctly()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1       1'31.026          21.000       22.000      23.000       25.026       320.0
  2       2'05.123          30.000       31.000      32.000       32.123       315.0
TEXT;

        $result = $this->service->parse($text);

        $this->assertEquals(91.026, $result[0]['runs'][0]['laps'][0]['lap_time']);
        $this->assertEquals(125.123, $result[0]['runs'][0]['laps'][1]['lap_time']);
    }

    #[Test]
    public function it_converts_hour_format_lap_times()
    {
        $text = <<<TEXT
1st 72 Marco BEZZECCHI
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
 13 1:00'23.884             25.910        28.917     38.065        30.811
TEXT;

        $result = $this->service->parse($text);

        $this->assertEquals(3623.884, $result[0]['runs'][0]['laps'][0]['lap_time']);
    }

    #[Test]
    public function it_handles_multiple_riders()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1       1'28.233          21.122       20.345      23.123       23.643       332.1

Francesco BAGNAIA                        DUCATI              ITA
2nd 63 Ducati Lenovo Team
Runs=1
Run #      1       Front Tyre Slick-Soft            Rear Tyre Slick-Soft
New Tyre                          New Tyre
  1       1'27.999          20.500       20.100      23.000       24.399       335.0
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(2, $result);
        $this->assertEquals('Marc MARQUEZ', $result[0]['name']);
        $this->assertEquals('Francesco BAGNAIA', $result[1]['name']);
        $this->assertEquals(93, $result[0]['number']);
        $this->assertEquals(63, $result[1]['number']);
    }

    #[Test]
    public function it_handles_multiple_runs_per_rider()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=2
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1       1'49.790          32.122       20.407      29.051       28.210       308.5

Run #      2       Front Tyre Slick-Soft            Rear Tyre Slick-Soft
New Tyre                          New Tyre
  1       1'28.233          21.122       20.345      23.123       23.643       332.1
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(2, $result[0]['runs']);
        $this->assertEquals(1, $result[0]['runs'][0]['run']);
        $this->assertEquals(2, $result[0]['runs'][1]['run']);
        $this->assertEquals('Slick-Medium', $result[0]['runs'][0]['front_tyre_compound']);
        $this->assertEquals('Slick-Soft', $result[0]['runs'][1]['front_tyre_compound']);
    }

    #[Test]
    public function it_filters_out_header_lines()
    {
        $text = <<<TEXT
CHRONOLOGICAL ANALYSIS
MOTUL GRAND PRIX
Lap     Lap Time     T1     T2
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
TEXT;

        $result = $this->service->parse($text);

        // Should successfully parse despite header lines
        $this->assertCount(1, $result);
        $this->assertEquals('Marc MARQUEZ', $result[0]['name']);
    }

    #[Test]
    public function it_filters_out_footer_lines()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Fastest Lap: Marc MARQUEZ
© DORNA
Official MotoGP Timing
www.motogp.com
Page 1 of 5
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result);
        $this->assertEquals('Marc MARQUEZ', $result[0]['name']);
    }

    #[Test]
    public function it_handles_multi_page_documents()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1       1'28.233          21.122       20.345      23.123       23.643       332.1
Page 1 of 2

Francesco BAGNAIA                        DUCATI              ITA
2nd 63 Ducati Lenovo Team
Runs=1
Run #      1       Front Tyre Slick-Soft            Rear Tyre Slick-Soft
New Tyre                          New Tyre
  1       1'27.999          20.500       20.100      23.000       24.399       335.0
Page 2 of 2
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(2, $result);
        $this->assertEquals('Marc MARQUEZ', $result[0]['name']);
        $this->assertEquals('Francesco BAGNAIA', $result[1]['name']);
    }

    #[Test]
    public function it_handles_two_column_layout()
    {
        // Simulate a two-column layout where text flows left then right
        $longLine = str_repeat(' ', 92) . '2nd 63 Francesco BAGNAIA      DUCATI    ITA';

        $text = <<<TEXT
1st 93 Marc MARQUEZ   DUCATI   SPA{$longLine}
Gresini Racing MotoGP                   Ducati Lenovo Team
Runs=1                                  Runs=1
TEXT;

        $result = $this->service->parse($text);

        // Should parse both riders from the two-column layout
        $this->assertGreaterThanOrEqual(1, count($result));
    }

    #[Test]
    public function it_handles_rider_names_with_accents()
    {
        $text = <<<TEXT
1st 93 Marc MÁRQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result);
        $this->assertEquals('Marc MÁRQUEZ', $result[0]['name']);
    }

    #[Test]
    public function it_handles_split_run_headers()
    {
        // Tyre info on separate lines
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=2
Run # 4 Front Tyre Slick-Soft
Rear Tyre Slick-Soft
New Tyre
New Tyre
  1       1'28.233          21.122       20.345      23.123       23.643       332.1
TEXT;

        $result = $this->service->parse($text);

        $this->assertEquals('Slick-Soft', $result[0]['runs'][0]['front_tyre_compound']);
        $this->assertEquals('Slick-Soft', $result[0]['runs'][0]['rear_tyre_compound']);
        $this->assertEquals('New Tyre', $result[0]['runs'][0]['front_tyre_age']);
        $this->assertEquals('New Tyre', $result[0]['runs'][0]['rear_tyre_age']);
    }

    #[Test]
    public function it_handles_fully_split_run_headers()
    {
        // Run # on its own line, tyre info on subsequent lines (column split case)
        $text = <<<TEXT
1st 30 Takaaki NAKAGAMI                      HONDA                  JPN
LCR Honda IDEMITSU
Runs=2
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1       1'49.790          32.122       20.407      29.051       28.210       308.5
  2       1'32.100          21.500       20.300      25.800       24.500       330.0
  3       1'31.500          21.300       20.100      25.600       24.500       331.0
  4       1'31.200          21.200       20.000      25.500       24.500       332.0
  5       1'31.000          21.100       19.900      25.500       24.500       333.0
Run #       2
Front Tyre Slick-Soft               Rear Tyre Slick-Soft
5 Laps at start                              New Tyre
  6       2'50.697          18.558       33.327      21.123       31.607       211.3
  7       1'30.500          20.800       19.700      25.500       24.500       334.0
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(2, $result[0]['runs']);
        $this->assertEquals(1, $result[0]['runs'][0]['run']);
        $this->assertEquals(2, $result[0]['runs'][1]['run']);
        $this->assertEquals('Slick-Soft', $result[0]['runs'][1]['front_tyre_compound']);
        $this->assertEquals('Slick-Soft', $result[0]['runs'][1]['rear_tyre_compound']);
        $this->assertEquals('5 Laps at start', $result[0]['runs'][1]['front_tyre_age']);
        $this->assertEquals('New Tyre', $result[0]['runs'][1]['rear_tyre_age']);
        $this->assertCount(5, $result[0]['runs'][0]['laps']);
        $this->assertCount(2, $result[0]['runs'][1]['laps']);
    }

    #[Test]
    public function it_handles_severely_split_run_headers()
    {
        // "Run #" on its own line, number + tyre info on the previous line (column split garble)
        $text = <<<TEXT
11th 42 Alex RINS                  YAMAHA                 SPA
Monster Energy Yamaha MotoGP Team
Runs=2
Run #      1       Front Tyre Slick-Soft            Rear Tyre Slick-Soft
New Tyre                          New Tyre
  1       2'44.556          34.104       27.416      25.180       16.757
  2       2'04.397 P        25.006       33.004      44.003       22.384       310.3
2       Front Tyre Slick-Medium Rear Tyre Slick-Soft
Run #
New Tyre                          New Tyre
  3       6'41.459          30.703       26.734      25.129       16.774
  4       1'29.872          24.604       24.995      23.826       16.447       309.0
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(2, $result[0]['runs']);
        $this->assertEquals(1, $result[0]['runs'][0]['run']);
        $this->assertEquals(2, $result[0]['runs'][1]['run']);
        $this->assertEquals('Slick-Medium', $result[0]['runs'][1]['front_tyre_compound']);
        $this->assertEquals('Slick-Soft', $result[0]['runs'][1]['rear_tyre_compound']);
        $this->assertCount(2, $result[0]['runs'][0]['laps']);
        $this->assertCount(2, $result[0]['runs'][1]['laps']);
    }

    #[Test]
    public function it_returns_empty_array_for_empty_text()
    {
        $result = $this->service->parse('');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    #[Test]
    public function it_fixes_swapped_t4_and_speed()
    {
        // pdftotext can misalign columns so speed ends up in t4 field
        $text = <<<TEXT
1st 73 Alex MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1       1'32.657          26.031       20.577      25.234       297.500       20.815
TEXT;

        $result = $this->service->parse($text);

        $lap = $result[0]['runs'][0]['laps'][0];
        $this->assertEquals(20.815, $lap['t4']);
        $this->assertEquals(297.5, $lap['speed']);
    }

    #[Test]
    public function it_handles_text_with_only_headers_and_footers()
    {
        $text = <<<TEXT
CHRONOLOGICAL ANALYSIS
MOTUL GRAND PRIX
Lap     Lap Time     T1     T2
Fastest Lap: Marc MARQUEZ
© DORNA
Official MotoGP Timing
TEXT;

        $result = $this->service->parse($text);

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    #[Test]
    public function it_excludes_manufacturer_keywords_from_rider_name()
    {
        $manufacturers = ['DUCATI', 'HONDA', 'YAMAHA', 'APRILIA', 'KTM'];

        foreach ($manufacturers as $manufacturer) {
            $text = <<<TEXT
1st 93 Test RIDER                        {$manufacturer}                 ITA
Test Team
Runs=1
TEXT;

            $result = $this->service->parse($text);

            $this->assertEquals('Test RIDER', $result[0]['name'], "Name should not include {$manufacturer}");
        }
    }

    #[Test]
    public function it_parses_sector_times_in_minutes_format()
    {
        // When a rider has a long recovery time (crash, off-track), sector times can exceed
        // 60 seconds and be displayed in minutes'seconds format (e.g., 1'01.843)
        $text = <<<TEXT
1st 43 Jack MILLER                        KTM                 AUS
Red Bull KTM Factory Racing
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
 21       2'27.126 P        24.827       27.448 1'01.843          33.008       332.3
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result[0]['runs'][0]['laps']);

        $lap = $result[0]['runs'][0]['laps'][0];
        $this->assertEquals(21, $lap['lap']);
        $this->assertEquals(147.126, $lap['lap_time']); // 2'27.126 = 147.126 seconds
        $this->assertTrue($lap['pit_lane']);
        $this->assertEquals(24.827, $lap['t1']);
        $this->assertEquals(27.448, $lap['t2']);
        $this->assertEquals(61.843, $lap['t3']); // 1'01.843 = 61.843 seconds
        $this->assertEquals(33.008, $lap['t4']);
        $this->assertEquals(332.3, $lap['speed']);
    }

    #[Test]
    public function it_parses_split_lap_line_without_lap_time()
    {
        // When pdftotext splits a lap line and no lap time is found on subsequent lines
        // (e.g., rider's final incomplete lap), the line has: lap# + large gap + T1 T2 T3 T4 [speed]
        // The parser should sum the sectors to calculate the lap time, NOT treat T1 as the lap time.
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1       1'31.457           18.704       26.153      22.456       24.144       333.3
  2                          18.520       26.125      22.558       24.268       333.3
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(2, $result[0]['runs'][0]['laps']);

        $lap2 = $result[0]['runs'][0]['laps'][1];
        $this->assertEquals(2, $lap2['lap']);
        $this->assertEquals(round(18.520 + 26.125 + 22.558 + 24.268, 3), $lap2['lap_time']);
        $this->assertEquals(18.520, $lap2['t1']);
        $this->assertEquals(26.125, $lap2['t2']);
        $this->assertEquals(22.558, $lap2['t3']);
        $this->assertEquals(24.268, $lap2['t4']);
        $this->assertEquals(333.3, $lap2['speed']);
        $this->assertFalse($lap2['cancelled']);
        $this->assertFalse($lap2['pit_lane']);
    }

    #[Test]
    public function it_parses_split_lap_line_without_lap_time_or_speed()
    {
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium
New Tyre                          New Tyre
  1                          18.704       26.153      22.456       24.144
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result[0]['runs'][0]['laps']);

        $lap = $result[0]['runs'][0]['laps'][0];
        $this->assertEquals(1, $lap['lap']);
        $this->assertEquals(round(18.704 + 26.153 + 22.456 + 24.144, 3), $lap['lap_time']);
        $this->assertEquals(18.704, $lap['t1']);
        $this->assertEquals(26.153, $lap['t2']);
        $this->assertEquals(22.456, $lap['t3']);
        $this->assertEquals(24.144, $lap['t4']);
        $this->assertNull($lap['speed']);
    }

    #[Test]
    public function it_repairs_missing_run_boundaries()
    {
        // Simulate the pdftotext fragmentation issue: Run 2 header is lost,
        // so laps from Run 2 end up in Run 1 with a gap in lap numbers.
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=2
Run #      1       Front Tyre Slick-Soft              Rear Tyre Slick-Medium
                             New Tyre                            New Tyre
  1       1'31.000          18.500       25.700      22.300       24.500       330.2
  2       1'48.285 P        18.641       27.210      23.504       38.930       330.2
  5       9'29.721          15.637       26.619      22.578       24.437       333.3
  6       1'29.882          18.287       25.717      21.980       23.898       336.4
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result);
        $rider = $result[0];
        $this->assertCount(2, $rider['runs'], 'Should have repaired into 2 runs');

        // Run 1 keeps original tyre data and laps 1-2
        $this->assertEquals(1, $rider['runs'][0]['run']);
        $this->assertEquals('Slick-Soft', $rider['runs'][0]['front_tyre_compound']);
        $this->assertCount(2, $rider['runs'][0]['laps']);
        $this->assertEquals(1, $rider['runs'][0]['laps'][0]['lap']);
        $this->assertEquals(2, $rider['runs'][0]['laps'][1]['lap']);

        // Run 2 has null tyre data and laps 5-6
        $this->assertEquals(2, $rider['runs'][1]['run']);
        $this->assertNull($rider['runs'][1]['front_tyre_compound']);
        $this->assertCount(2, $rider['runs'][1]['laps']);
        $this->assertEquals(5, $rider['runs'][1]['laps'][0]['lap']);
        $this->assertEquals(6, $rider['runs'][1]['laps'][1]['lap']);
    }

    #[Test]
    public function it_does_not_repair_when_run_count_matches()
    {
        // When total_runs matches parsed runs, no repair should happen
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #      1       Front Tyre Slick-Soft              Rear Tyre Slick-Medium
                             New Tyre                            New Tyre
  1       1'31.000          18.500       25.700      22.300       24.500       330.2
  2       1'29.882          18.287       25.717      21.980       23.898       336.4
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result[0]['runs']);
        $this->assertCount(2, $result[0]['runs'][0]['laps']);
    }

    #[Test]
    public function it_repairs_multiple_missing_run_boundaries_in_one_run()
    {
        // Two run boundaries lost in the same parsed run
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=3
Run #      1       Front Tyre Slick-Soft              Rear Tyre Slick-Medium
                             New Tyre                            New Tyre
  1       1'31.000          18.500       25.700      22.300       24.500       330.2
  2       1'48.000 P        18.641       27.210      23.504       38.930       330.2
  5       9'29.000          15.637       26.619      22.578       24.437       333.3
  6       1'48.500 P        18.500       26.000      23.000       39.000       330.2
  9       8'00.000          16.000       27.000      22.500       24.500       325.0
 10       1'30.000          18.300       25.600      22.100       23.800       335.0
TEXT;

        $result = $this->service->parse($text);

        $rider = $result[0];
        $this->assertCount(3, $rider['runs'], 'Should split into 3 runs');
        $this->assertCount(2, $rider['runs'][0]['laps']); // laps 1-2
        $this->assertCount(2, $rider['runs'][1]['laps']); // laps 5-6
        $this->assertCount(2, $rider['runs'][2]['laps']); // laps 9-10
        $this->assertEquals('Slick-Soft', $rider['runs'][0]['front_tyre_compound']);
        $this->assertNull($rider['runs'][1]['front_tyre_compound']);
        $this->assertNull($rider['runs'][2]['front_tyre_compound']);
    }

    #[Test]
    public function it_merges_split_lap_time_after_column_splitting()
    {
        // When pdftotext splits a two-column page, a lap's sector times can end up
        // on one line and its lap time on the next line in the sequential stream.
        // The parser should detect this and merge them rather than treating sectors
        // as a complete lap with a calculated lap_time.
        // This simulates the right column output after splitPageIntoColumns:
        // Line 1: lap 18 with sectors only (no lap time)
        // Line 2: standalone lap time "1'31.703"
        // Line 3: lap 19 normal
        $text = <<<TEXT
12th 88 Miguel OLIVEIRA                        APRILIA                POR
Trackhouse Racing
Runs=1
Run #       1       Front Tyre Slick-Medium Rear Tyre Slick-Medium
                                          New Tyre                           New Tyre
  17      1'31.091           24.873         25.574        23.893        16.751        307.6
  18                         25.431         25.672        23.965        16.635        307.6
          1'31.703
  19      1'30.967           24.710         25.678        23.909        16.670        305.0
TEXT;

        $result = $this->service->parse($text);

        $rider = $result[0];
        $laps = $rider['runs'][0]['laps'];

        // Lap 18 should have the merged lap time, not the sector sum
        $lap_18 = $laps[1]; // index 1 (lap 17 is index 0)
        $this->assertEquals(18, $lap_18['lap']);
        $this->assertEquals(91.703, $lap_18['lap_time']);
        $this->assertEquals(25.431, $lap_18['t1']);
        $this->assertEquals(25.672, $lap_18['t2']);
        $this->assertEquals(23.965, $lap_18['t3']);
        $this->assertEquals(16.635, $lap_18['t4']);
        $this->assertEquals(307.6, $lap_18['speed']);

        // Lap 19 should still parse normally
        $lap_19 = $laps[2];
        $this->assertEquals(19, $lap_19['lap']);
        $this->assertEquals(90.967, $lap_19['lap_time']);
    }

    #[Test]
    public function it_detects_rider_by_name_when_position_number_split_by_column_boundary()
    {
        // Simulates what happens after column splitting when position+number is lost.
        // The right column gets: name line, garbage fragment, Runs= line, then lap data.
        $text = <<<TEXT
Brad BINDER                                                         KTM
3 Red Bull KTM Factory Racing
Runs=1
Run #       1       Front Tyre Wet-Medium Rear Tyre Wet-Medium
                                           New Tyre                           New Tyre
   1      1'46.375           20.233         31.579        27.926        26.637       302.5
   2      1'42.128           20.184         29.063        26.359        26.522       306.8
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(1, $result);
        $this->assertEquals('Brad BINDER', $result[0]['name']);
        $this->assertEquals(0, $result[0]['number']); // Number unknown, resolved by enrichment
        $this->assertNull($result[0]['position']);
        $this->assertEquals(1, $result[0]['total_runs']);
        $this->assertCount(1, $result[0]['runs']);
        $this->assertCount(2, $result[0]['runs'][0]['laps']);
    }

    #[Test]
    public function it_does_not_false_positive_on_name_like_text_without_runs_confirmation()
    {
        // A line that looks like a name but isn't a rider header (no Runs= following)
        $text = <<<TEXT
Pedro ACOSTA
Some random text
More random text
Another line here
Yet another line
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(0, $result);
    }

    #[Test]
    public function it_handles_column_split_rider_followed_by_normal_rider()
    {
        // Column-split rider (no position+number) followed by a normal rider
        $text = <<<TEXT
Brad BINDER                                                         KTM
3 Red Bull KTM Factory Racing
Runs=1
Run #       1       Front Tyre Wet-Medium Rear Tyre Wet-Medium
                                           New Tyre                           New Tyre
   1      1'46.375           20.233         31.579        27.926        26.637       302.5

1st 93 Marc MARQUEZ                        DUCATI                 SPA
Gresini Racing MotoGP
Runs=1
Run #       1       Front Tyre Wet-Medium Rear Tyre Wet-Medium
                                           New Tyre                           New Tyre
   1      1'44.123           19.850         30.200        27.100        26.973       310.2
TEXT;

        $result = $this->service->parse($text);

        $this->assertCount(2, $result);

        // First rider: column-split, number unknown
        $this->assertEquals('Brad BINDER', $result[0]['name']);
        $this->assertEquals(0, $result[0]['number']);
        $this->assertCount(1, $result[0]['runs']);
        $this->assertCount(1, $result[0]['runs'][0]['laps']);

        // Second rider: normal parse
        $this->assertEquals('Marc MARQUEZ', $result[1]['name']);
        $this->assertEquals(93, $result[1]['number']);
        $this->assertCount(1, $result[1]['runs']);
        $this->assertCount(1, $result[1]['runs'][0]['laps']);
    }

    #[Test]
    public function it_repairs_missing_run_boundaries_using_pit_laps()
    {
        // When a Run # header is lost AND laps are consecutive (no gap in lap numbers),
        // the repair should use pit_lane flags to find boundaries.
        // This matches the AUS 2023 PR Marc Marquez case: 5 runs expected, 4 parsed,
        // with a pit lap at lap 18 marking the boundary before run 5.
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        HONDA                  SPA
Repsol Honda Team
Runs=2
Run #      1       Front Tyre Slick-Hard              Rear Tyre Slick-Soft
                             New Tyre                            New Tyre
  1       2'12.268          34.227       28.934      18.382       25.966
  2       1'32.398          21.960       26.848      17.890       25.700       337.5
  3       1'30.206          21.463       26.097      17.306       25.340       336.5
  4       1'31.289 P        22.269       28.664      18.246       22.110       336.5
  5       1'41.353          31.991       26.576      17.534       25.252
  6       1'29.444          21.278       25.872      17.235       25.059       342.9
TEXT;

        $result = $this->service->parse($text);

        $rider = $result[0];
        $this->assertCount(2, $rider['runs'], 'Should split into 2 runs using pit lap boundary');

        // Run 1: laps 1-4 (lap 4 is pit)
        $this->assertEquals(1, $rider['runs'][0]['run']);
        $this->assertCount(4, $rider['runs'][0]['laps']);
        $this->assertEquals(4, $rider['runs'][0]['laps'][3]['lap']);
        $this->assertTrue($rider['runs'][0]['laps'][3]['pit_lane']);
        $this->assertEquals('Slick-Hard', $rider['runs'][0]['front_tyre_compound']);

        // Run 2: laps 5-6 (split from pit boundary, no tyre info)
        $this->assertEquals(2, $rider['runs'][1]['run']);
        $this->assertCount(2, $rider['runs'][1]['laps']);
        $this->assertEquals(5, $rider['runs'][1]['laps'][0]['lap']);
        $this->assertNull($rider['runs'][1]['front_tyre_compound']);
    }

    #[Test]
    public function it_repairs_pit_lap_boundaries_only_when_needed()
    {
        // When total_runs matches parsed runs, pit laps should NOT cause extra splits
        $text = <<<TEXT
1st 93 Marc MARQUEZ                        HONDA                  SPA
Repsol Honda Team
Runs=2
Run #      1       Front Tyre Slick-Hard              Rear Tyre Slick-Soft
                             New Tyre                            New Tyre
  1       2'12.268          34.227       28.934      18.382       25.966
  2       1'31.289 P        22.269       28.664      18.246       22.110       336.5
Run #      2       Front Tyre Slick-Hard              Rear Tyre Slick-Soft
                             New Tyre                            New Tyre
  3       1'41.353          31.991       26.576      17.534       25.252
  4       1'29.444          21.278       25.872      17.235       25.059       342.9
TEXT;

        $result = $this->service->parse($text);

        $rider = $result[0];
        $this->assertCount(2, $rider['runs'], 'Should NOT split further when run count already matches');
        $this->assertCount(2, $rider['runs'][0]['laps']);
        $this->assertCount(2, $rider['runs'][1]['laps']);
    }

    #[Test]
    public function it_removes_leaked_laps_from_column_splitting()
    {
        // When pdftotext interleaves columns, a lap from another rider can appear
        // at the start of a run. Detectable because its lap number is less than
        // the previous run's last lap (going backwards in sequence).
        // Example: Mir's run 2 ends at lap 9, then run 3 starts with Bezzecchi's
        // lap 4 leaked from the right column, followed by Mir's real lap 10.
        $text = <<<TEXT
1st 36 Joan MIR                            HONDA                  SPA
Repsol Honda Team
Runs=3
Run #      1       Front Tyre Slick-Soft              Rear Tyre Slick-Medium
                             New Tyre                            New Tyre
  1       3'28.906 P        17.315       46.663      23.791       58.260
Run #      2       Front Tyre Slick-Soft              Rear Tyre Slick-Medium
                             1 Laps at start                            1 Laps at start
  2      13'25.964          13.932       36.097      16.915       34.381
  3       1'44.025 *        21.965       33.483      15.878       32.699       329.2
  4       1'41.366          21.140       32.465      15.442       32.319       329.2
  9       2'04.715 P        22.102       37.059      15.911       49.643       328.2
Run #      3       Front Tyre Slick-Soft              Rear Tyre Slick-Soft
                             New Tyre                            New Tyre
  4       1'49.000          23.151       35.733      16.500       33.616       336.4
 10       9'37.258          13.268       34.205      15.599       32.205
 11       1'40.759          21.223       32.272      15.384       31.880       334.3
TEXT;

        $result = $this->service->parse($text);

        $rider = $result[0];
        $this->assertCount(3, $rider['runs']);

        // Run 2 ends at lap 9
        $run2_laps = array_column($rider['runs'][1]['laps'], 'lap');
        $this->assertEquals([2, 3, 4, 9], $run2_laps);

        // Run 3 should NOT contain the leaked lap 4 — only laps 10-11
        $run3_laps = array_column($rider['runs'][2]['laps'], 'lap');
        $this->assertEquals([10, 11], $run3_laps);
    }
}
