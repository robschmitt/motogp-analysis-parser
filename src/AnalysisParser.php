<?php

namespace RobSchmitt\MotoGpAnalysis;

class AnalysisParser
{
    /**
     * Parse the analysis PDF text into structured data
     *
     * The PDF has a two-column layout that flows sequentially:
     * 1. Left column of page 1 (riders begin here)
     * 2. Right column of page 1 (continuation from left column)
     * 3. Left column of page 2 (continuation from right column of page 1)
     * 4. Right column of page 2 (continuation from left column of page 2)
     * ... and so on
     *
     * A rider's data may start in a left column and their laps continue in the
     * right column. The next rider might start in the right column and continue
     * into the left column of the next page.
     *
     * @param string $text
     * @return array
     */
    public function parse(string $text): array
    {
        $lines = explode("\n", $text);

        // Split into pages based on "Page X of Y" footer
        $pages = $this->splitIntoPages($lines);

        // Build a single sequential stream from all pages: left1, right1, left2, right2, etc.
        $sequential_lines = [];

        foreach ($pages as $page_lines) {
            // Remove headers/footers
            $cleaned_lines = [];
            foreach ($page_lines as $line) {
                if (!$this->isFooterLine($line) && !$this->isHeaderLine($line)) {
                    $cleaned_lines[] = $line;
                }
            }

            // Split this page into columns - returns ['left' => [...], 'right' => [...]]
            $columns = $this->splitPageIntoColumns($cleaned_lines);

            // Add left column, then right column for THIS page (maintaining sequential flow)
            $sequential_lines = array_merge($sequential_lines, $columns['left']);
            $sequential_lines = array_merge($sequential_lines, $columns['right']);
        }

        // Parse the complete sequential stream
        return $this->parseSequentialLines($sequential_lines);
    }

    /**
     * Split a page into left and right columns, returning them separately
     *
     * @param array $lines
     * @return array ['left' => [...], 'right' => [...]]
     */
    protected function splitPageIntoColumns(array $lines): array
    {
        // Build left and right columns - keep them synchronized
        $left_column = [];
        $right_column = [];

        foreach ($lines as $line) {
            $split_pos = $this->findColumnSplitPosition($line);

            if ($split_pos !== null) {
                $left = rtrim(substr($line, 0, $split_pos));
                $right = ltrim(substr($line, $split_pos));

                $left_column[] = $left;
                $right_column[] = $right;
            } else {
                // Line is only in left column
                $left = rtrim($line);
                $left_column[] = $left;
                $right_column[] = ''; // Keep synchronized
            }
        }

        // Filter out empty strings from right column (these are placeholders for left-only lines)
        $right_column_filtered = array_filter($right_column, function($line) {
            return trim($line) !== '';
        });

        return [
            'left' => $left_column,
            'right' => array_values($right_column_filtered)
        ];
    }

    /**
     * Find the column split position for a line.
     *
     * Returns the position to split at, or null if the line is single-column.
     *
     * Uses position 92 as the baseline (matching the typical PDF column layout), but adjusts
     * when that position falls mid-word to avoid splitting names or numbers. Scans left from
     * position 92 to find the nearest whitespace boundary.
     */
    protected function findColumnSplitPosition(string $line): ?int
    {
        $default_split = 92;
        $line_length = strlen($line);

        if ($line_length <= $default_split) {
            return null;
        }

        // Check if there's meaningful content on the right side
        $potential_right = substr($line, $default_split);
        $right_trimmed = trim($potential_right);

        if (strlen($right_trimmed) < 8) {
            return null;
        }

        // If position 92 is in a substantial whitespace gap (>= 6 consecutive spaces),
        // it's likely in the column boundary. Use it directly.
        // A single space (e.g., between "Pedro" and "ACOSTA") is NOT a column boundary.
        if ($line[$default_split] === ' ') {
            $gap_size = 0;
            for ($j = $default_split; $j >= max(0, $default_split - 10); $j--) {
                if ($line[$j] === ' ') {
                    $gap_size++;
                } else {
                    break;
                }
            }
            for ($j = $default_split + 1; $j < min($line_length, $default_split + 10); $j++) {
                if ($line[$j] === ' ') {
                    $gap_size++;
                } else {
                    break;
                }
            }
            if ($gap_size >= 6) {
                return $default_split;
            }
        }

        // Position 92 falls mid-word. Scan left to find the start of the whitespace gap
        // that precedes this word. The column gap is typically 10+ spaces, so we look for
        // the end of a substantial gap rather than just the nearest single space.
        // This handles cases like "...LCR                Joan MIR..." where position 92 is
        // in "MIR" but the real column boundary is the 48-char gap before "Joan".
        $best_split = null;

        // Look left for whitespace gaps, up to 40 chars back
        $search_limit = max(0, $default_split - 40);
        $i = $default_split - 1;

        while ($i >= $search_limit) {
            if ($line[$i] === ' ') {
                // Found whitespace — measure the gap
                $gap_end = $i + 1;
                while ($i >= $search_limit && $line[$i] === ' ') {
                    $i--;
                }
                $gap_start = $i + 1;
                $gap_length = $gap_end - $gap_start;

                if ($gap_length >= 6) {
                    // Substantial gap found — this is likely the column boundary
                    $right_content = trim(substr($line, $gap_end));
                    if (strlen($right_content) >= 8) {
                        return $gap_end;
                    }
                }

                // Small gap (< 6 chars) — likely a word boundary within a column.
                // Keep looking left for a bigger gap.
                if ($best_split === null) {
                    $best_split = $gap_end; // Remember as fallback
                }
            }
            $i--;
        }

        // No substantial gap found. Use the small gap fallback if available.
        if ($best_split !== null) {
            $right_content = trim(substr($line, $best_split));
            if (strlen($right_content) >= 8) {
                return $best_split;
            }
        }

        // Couldn't find a better split point — use the default
        return $default_split;
    }

    /**
     * Split lines into pages
     *
     * @param array $lines
     * @return array
     */
    protected function splitIntoPages(array $lines): array
    {
        $pages = [];
        $current_page = [];

        foreach ($lines as $line) {
            $current_page[] = $line;

            // Check if this line marks the end of a page
            if (preg_match('/Page \d+ of \d+/', $line)) {
                $pages[] = $current_page;
                $current_page = [];
            }
        }

        // Don't forget the last page if it doesn't have a footer
        if (!empty($current_page)) {
            $pages[] = $current_page;
        }

        return $pages;
    }

    /**
     * Parse a sequential list of lines (already processed from columns)
     *
     * @param array $lines
     * @return array
     */
    protected function parseSequentialLines(array $lines): array
    {
        $riders = [];
        $current_rider = null;

        for ($i = 0; $i < count($lines); $i++) {
            $line = $lines[$i];

            // Skip empty lines
            if (trim($line) === '') {
                continue;
            }

            // Check if this is a rider header line
            $lines_consumed = 0;
            $rider_data = $this->parseRiderHeaderSingleLine($line, $lines, $i, $lines_consumed);
            if ($rider_data) {
                $i += $lines_consumed;
                // Save previous rider
                if ($current_rider) {
                    $riders[] = $this->finalizeRider($current_rider);
                }

                // Start new rider
                $current_rider = $rider_data;
                continue;
            }

            // Check if this is a runs summary line
            if ($current_rider && preg_match('/Runs=(\d+)/', $line, $runs_matches)) {
                $current_rider['total_runs'] = (int)$runs_matches[1];
                $current_rider['runs'] = [];
                continue;
            }

            // Check if this is a run header with tyre info
            // Example: "Run #      1       Front Tyre Slick-Medium            Rear Tyre Slick-Medium"
            // OR split across lines: "Run # 4 Front Tyre Slick-Soft" (line 1) and "Rear Tyre Slick-Soft" (line 2+)
            // OR fully split: "Run #       2" alone (column split case), with tyre info on adjacent lines
            // OR severely split: "Run #" on one line, number on the previous line (e.g., "2  Front Tyre...")
            $run_number = null;
            if ($current_rider && preg_match('/Run\s+#\s+(\d+)/', $line, $run_matches)) {
                $run_number = (int)$run_matches[1];
            } elseif ($current_rider && preg_match('/^\s*Run\s+#\s*$/', $line)) {
                // Standalone "Run #" without a number — look at the previous line for "N  Front Tyre"
                // But skip if the previous line already created a run header (avoid double-matching)
                $prev_line = $lines[$i - 1] ?? '';
                if (preg_match('/^\s*(\d+)\s+Front Tyre/', $prev_line, $prev_matches)) {
                    // Previous line was "N  Front Tyre..." — check if it was already matched as a run
                    $last_run = end($current_rider['runs']);
                    if (!$last_run || $last_run['run'] !== (int)$prev_matches[1]) {
                        $run_number = (int)$prev_matches[1];
                    }
                }
            } elseif ($current_rider && preg_match('/^\s*(\d+)\s+Front Tyre\s+/', $line, $run_matches) && !preg_match('/Run\s+#/', $line)) {
                // Column split stripped "Run #" — line starts with just "N  Front Tyre..."
                // Only match small numbers (run numbers are typically 1-10)
                $candidate_run = (int)$run_matches[1];
                if ($candidate_run >= 1 && $candidate_run <= 10) {
                    $run_number = $candidate_run;
                }
            }

            if ($run_number !== null) {
                $front_tyre_compound = null;
                $rear_tyre_compound = null;

                // Check current line and previous line (for severely split case) for tyre info
                $tyre_search_lines = [$line];
                if (isset($lines[$i - 1])) {
                    $tyre_search_lines[] = $lines[$i - 1];
                }

                foreach ($tyre_search_lines as $search_line) {
                    if ($front_tyre_compound === null && preg_match('/Front Tyre\s+([^\s]+(?:-[^\s]+)*)/', $search_line, $front_matches)) {
                        $front_tyre_compound = trim($front_matches[1]);
                    }
                    if ($rear_tyre_compound === null && preg_match('/Rear Tyre\s+([^\s]+(?:-[^\s]+)*)/', $search_line, $rear_matches)) {
                        $rear_tyre_compound = trim($rear_matches[1]);
                    }
                }

                // Look ahead for tyre compounds on subsequent lines if not found
                if ($front_tyre_compound === null || $rear_tyre_compound === null) {
                    for ($j = 1; $j <= 5; $j++) {
                        $candidate = $lines[$i + $j] ?? '';
                        if ($front_tyre_compound === null && preg_match('/Front Tyre\s+([^\s]+(?:-[^\s]+)*)/', $candidate, $front_matches)) {
                            $front_tyre_compound = trim($front_matches[1]);
                        }
                        if ($rear_tyre_compound === null && preg_match('/Rear Tyre\s+([^\s]+(?:-[^\s]+)*)/', $candidate, $rear_matches)) {
                            $rear_tyre_compound = trim($rear_matches[1]);
                        }
                        if ($front_tyre_compound !== null && $rear_tyre_compound !== null) {
                            break;
                        }
                    }
                }

                // Look ahead for tyre age info
                // Could be "New Tyre" or "X Laps at start"
                // Ages can be on the same line OR on separate lines
                $front_tyre_age = null;
                $rear_tyre_age = null;

                // First, try to find both ages on the same line (original format)
                for ($j = 1; $j <= 5; $j++) {
                    $candidate = $lines[$i + $j] ?? '';
                    // Match pattern like "New Tyre                          New Tyre" or "8 Laps at start            10 Laps at start"
                    if (preg_match('/^\s*(New Tyre|\d+\s+Laps?\s+at\s+start)\s+(New Tyre|\d+\s+Laps?\s+at\s+start)/i', $candidate, $age_matches)) {
                        $front_tyre_age = trim($age_matches[1]);
                        $rear_tyre_age = trim($age_matches[2]);
                        break;
                    }
                }

                // If not found together, look for them on separate lines (split format)
                if ($front_tyre_age === null || $rear_tyre_age === null) {
                    for ($j = 1; $j <= 5; $j++) {
                        $candidate = $lines[$i + $j] ?? '';
                        // Match a single tyre age on its own line
                        if (preg_match('/^\s*(New Tyre|\d+\s+Laps?\s+at\s+start)\s*$/i', $candidate, $single_age)) {
                            if ($front_tyre_age === null) {
                                $front_tyre_age = trim($single_age[1]);
                            } elseif ($rear_tyre_age === null) {
                                $rear_tyre_age = trim($single_age[1]);
                                break; // Found both, stop looking
                            }
                        }
                    }
                }

                $current_rider['runs'][] = [
                    'run' => $run_number,
                    'front_tyre_compound' => $front_tyre_compound,
                    'front_tyre_age' => $front_tyre_age,
                    'rear_tyre_compound' => $rear_tyre_compound,
                    'rear_tyre_age' => $rear_tyre_age,
                    'laps' => []
                ];

                // Store current run number for associating laps
                $current_rider['current_run'] = $run_number;
                continue;
            }

            // Check if this is a lap data line
            if ($current_rider) {
                $lap_data = $this->parseLapLine($line);
                if ($lap_data) {
                    // If this lap was parsed without a lap time (sector-only line),
                    // check if the next line has a standalone lap time that belongs here.
                    // This happens when pdftotext splits the lap time to the next line
                    // and fixSplitLapLines couldn't merge them (e.g., in two-column layouts).
                    if ($lap_data['lap_time_computed'] ?? false) {
                        $next = $lines[$i + 1] ?? '';
                        if (preg_match('/^\s*(\d+\'\d+\.\d+)\s*([*P])?\s*$/', trim($next), $time_match)) {
                            $lap_data['lap_time'] = $this->convertLapTimeToSeconds($time_match[1]);
                            if (($time_match[2] ?? '') === '*') {
                                $lap_data['cancelled'] = true;
                            } elseif (($time_match[2] ?? '') === 'P') {
                                $lap_data['pit_lane'] = true;
                            }
                            $i++; // Skip the lap time line
                        }
                    }
                    // If no current run exists, create a default run (for test sessions without run headers)
                    if (!isset($current_rider['current_run'])) {
                        $current_rider['runs'][] = [
                            'run' => 1,
                            'front_tyre_compound' => null,
                            'front_tyre_age' => null,
                            'rear_tyre_compound' => null,
                            'rear_tyre_age' => null,
                            'laps' => []
                        ];
                        $current_rider['current_run'] = 1;
                        $current_rider['is_test_session'] = true;
                    }

                    // For test sessions: if previous lap was a pit lap, start a new run
                    if (!empty($current_rider['is_test_session']) && !empty($current_rider['previous_lap_was_pit'])) {
                        $current_rider['current_run']++;
                        $current_rider['runs'][] = [
                            'run' => $current_rider['current_run'],
                            'front_tyre_compound' => null,
                            'front_tyre_age' => null,
                            'rear_tyre_compound' => null,
                            'rear_tyre_age' => null,
                            'laps' => []
                        ];
                        $current_rider['previous_lap_was_pit'] = false;
                    }

                    // Remove internal flag before storing
                    unset($lap_data['lap_time_computed']);

                    // Find the current run and add lap to it
                    $current_run_number = $current_rider['current_run'];
                    foreach ($current_rider['runs'] as &$run) {
                        if ($run['run'] === $current_run_number) {
                            $run['laps'][] = $lap_data;
                            break;
                        }
                    }

                    // Track if this lap ends the run (pit or unfinished) for test session run detection
                    if (!empty($current_rider['is_test_session'])) {
                        if (($lap_data['pit_lane'] ?? false) || ($lap_data['unfinished'] ?? false)) {
                            $current_rider['previous_lap_was_pit'] = true;
                        }
                    }
                }
            }
        }

        // Don't forget the last rider
        if ($current_rider) {
            $riders[] = $this->finalizeRider($current_rider);
        }

        return $riders;
    }

    /**
     * Finalize rider data before adding to results
     *
     * @param array $rider
     * @return array
     */
    protected function finalizeRider(array $rider): array
    {
        // Remove the temporary tracking properties
        unset($rider['current_run']);
        unset($rider['is_test_session']);
        unset($rider['previous_lap_was_pit']);

        // Remove leaked laps from column splitting before repairing run boundaries
        $rider = $this->removeLeakedLaps($rider);

        // Repair run boundaries that were lost due to pdftotext column interleaving
        $rider = $this->repairMissingRunBoundaries($rider);

        return $rider;
    }

    /**
     * Remove laps that leaked from the adjacent column during pdftotext extraction.
     *
     * When pdftotext interleaves columns, a lap from another rider's data can appear
     * at the start of a run. These are detectable because their lap number is <= the
     * last lap number of the previous run (e.g., lap 4 appearing after run 2 ended
     * with lap 9).
     */
    protected function removeLeakedLaps(array $rider): array
    {
        $prev_last_lap = null;
        $leaked_count = 0;

        foreach ($rider['runs'] as &$run) {
            if ($prev_last_lap !== null) {
                // Strip leading laps whose number is less than the previous run's last lap.
                // In real PDFs, lap numbers are continuous across runs (always increasing),
                // so a lap number going backwards indicates it leaked from the adjacent column.
                while (!empty($run['laps']) && $run['laps'][0]['lap'] !== null && $run['laps'][0]['lap'] < $prev_last_lap) {
                    array_shift($run['laps']);
                    $leaked_count++;
                }
            }

            // Strip leading laps whose number is greater than the next lap's number.
            // This catches leaks where a high-numbered lap from the adjacent column
            // appears before the real first lap (e.g., [21, 3, 4, 5] → lap 21 is leaked).
            while (count($run['laps']) >= 2
                && $run['laps'][0]['lap'] !== null
                && $run['laps'][1]['lap'] !== null
                && $run['laps'][0]['lap'] > $run['laps'][1]['lap']) {
                array_shift($run['laps']);
                $leaked_count++;
            }

            // Track the last lap number in this run
            if (!empty($run['laps'])) {
                $last_lap = end($run['laps']);
                if ($last_lap['lap'] !== null) {
                    $prev_last_lap = $last_lap['lap'];
                }
            }
        }

        // Remove any runs that became empty after stripping leaked laps
        // (but keep runs that were always empty — e.g., run headers with no laps yet)
        if ($leaked_count > 0) {
            $rider['runs'] = array_values(array_filter($rider['runs'], function ($run) {
                return !empty($run['laps']);
            }));

            // Re-number runs
            foreach ($rider['runs'] as $i => &$run) {
                $run['run'] = $i + 1;
            }
        }

        return $rider;
    }

    /**
     * Detect and repair missing run boundaries caused by pdftotext fragmenting
     * data at column boundaries.
     *
     * When pdftotext interleaves left/right column data, "Run # N" headers can be
     * split across multiple lines and become unparseable. This causes laps from the
     * next run to be appended to the current run with a gap in lap numbers.
     *
     * Detection: if total_runs > parsed runs AND a run has a gap of >= 2 in lap
     * numbers (indicating a missing pit lap + run boundary), split the run there.
     *
     * @param array $rider
     * @return array
     */
    protected function repairMissingRunBoundaries(array $rider): array
    {
        $expected_runs = $rider['total_runs'] ?? null;
        $actual_runs = count($rider['runs']);

        if (!$expected_runs || $actual_runs >= $expected_runs) {
            return $rider;
        }

        $repaired_runs = [];

        foreach ($rider['runs'] as $run) {
            $split_points = [];

            for ($i = 1; $i < count($run['laps']); $i++) {
                $prev = $run['laps'][$i - 1];
                $curr = $run['laps'][$i];

                // Split on lap number gaps (missing pit lap + run boundary)
                if ($prev['lap'] !== null && $curr['lap'] !== null &&
                    $curr['lap'] - $prev['lap'] >= 2) {
                    $split_points[] = $i;
                }
            }

            // If we still need more splits, look for pit laps as run boundaries.
            // A pit lap (pit_lane=true) followed by another lap means a run ended there.
            $remaining_needed = $expected_runs - ($actual_runs + count($split_points) - 1);
            if ($remaining_needed > 0) {
                for ($i = 1; $i < count($run['laps']); $i++) {
                    if (in_array($i, $split_points)) {
                        continue;
                    }

                    $prev = $run['laps'][$i - 1];
                    if (!empty($prev['pit_lane'])) {
                        $split_points[] = $i;
                        $remaining_needed--;
                        if ($remaining_needed <= 0) {
                            break;
                        }
                    }
                }
                sort($split_points);
            }

            if (empty($split_points)) {
                $run['run'] = count($repaired_runs) + 1;
                $repaired_runs[] = $run;
                continue;
            }

            // Split the run at each gap point
            $prev_point = 0;
            foreach ($split_points as $point) {
                $segment_laps = array_slice($run['laps'], $prev_point, $point - $prev_point);
                $repaired_runs[] = [
                    'run' => count($repaired_runs) + 1,
                    'front_tyre_compound' => $prev_point === 0 ? $run['front_tyre_compound'] : null,
                    'front_tyre_age' => $prev_point === 0 ? $run['front_tyre_age'] : null,
                    'rear_tyre_compound' => $prev_point === 0 ? $run['rear_tyre_compound'] : null,
                    'rear_tyre_age' => $prev_point === 0 ? $run['rear_tyre_age'] : null,
                    'laps' => $segment_laps,
                ];
                $prev_point = $point;
            }

            // Remaining laps after the last split point
            $remaining_laps = array_slice($run['laps'], $prev_point);
            if (!empty($remaining_laps)) {
                $repaired_runs[] = [
                    'run' => count($repaired_runs) + 1,
                    'front_tyre_compound' => null,
                    'front_tyre_age' => null,
                    'rear_tyre_compound' => null,
                    'rear_tyre_age' => null,
                    'laps' => $remaining_laps,
                ];
            }
        }

        $rider['runs'] = $repaired_runs;

        return $rider;
    }

    /**
     * Check if line is a header/title line to skip
     *
     * @param string $line
     * @return bool
     */
    protected function isHeaderLine(string $line): bool
    {
        $patterns = [
            '/CHRONOLOGICAL ANALYSIS/',
            '/MOTUL GRAND PRIX/',
            '/RACE/',
            '/Mobility Resort/',
            '/^\s*Lap\s+Lap Time\s+T1\s+T2/',
            '/^\s*Race\s+MotoGP/',
            '/TEST/',
            '/SESSION\s+\d+/',
            '/Circuit Ricardo Tormo/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $line)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if a line is part of the footer
     *
     * @param string $line
     * @return bool
     */
    protected function isFooterLine(string $line): bool
    {
        $footer_patterns = [
            '/Fastest Lap:/',
            '/These data\/results cannot be reproduced/',
            '/now known or herein after developed/',
            '/the public within 60 days/',
            '/© DORNA/',
            '/© MotoGP/',
            '/Official MotoGP Timing/',
            '/www\.motogp\.com/',
            '/Page \d+ of \d+/',
            '/Motegi, Sunday/',
        ];

        foreach ($footer_patterns as $pattern) {
            if (preg_match($pattern, $line)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse rider header from sequential lines
     *
     * Simplified approach: we only need to identify the rider by number and name.
     * Manufacturer, country, and team are looked up from the database via enrichment.
     *
     * Handles four patterns:
     * Pattern 1: "1st 93 Marc MARQUEZ ..." (position + number + name, ignore trailing content)
     * Pattern 2: "4th 5" (position + number only, name on next line)
     * Pattern 3: "1 Francesco BAGNAIA ..." (number + name, no position ordinal)
     * Pattern 4: "Pedro ACOSTA ..." or "Francesco BAGNAIA DUCATI ITA" (name-first, position+number on next line)
     *
     * @param string $line
     * @param array $lines
     * @param int $line_index
     * @return array|null
     */
    protected function parseRiderHeaderSingleLine(string $line, array $lines, int $line_index, int &$lines_consumed = 0): ?array
    {
        $trimmed = trim($line);
        $lines_consumed = 0;

        // Name pattern: First name (capitalized word) followed by one or more ALL-CAPS surname words.
        // Uses negative lookahead to stop before manufacturer keywords (DUCATI, HONDA, etc.).
        // Requires surname parts to be at least 2 chars to avoid matching "Ducati L" from "Ducati Lenovo".
        // Examples: "Marc MARQUEZ", "Fabio DI GIANNANTONIO", "Maverick VIÑALES"
        $name_pattern = '[A-Z][a-z]+(?:\s+(?!(?:DUCATI|HONDA|YAMAHA|APRILIA|KTM|SUZUKI|GASGAS)\b)[A-Z\x{00C0}-\x{017F}]{2,})+';

        // Pattern 1: Position + Number + Name (with optional trailing content)
        // Examples: "1st 93 Marc MARQUEZ DUCATI SPA", "6th 21 Franco MORBIDELLI", "8th 23 Enea BASTIANINI ITA"
        if (preg_match('/^(\d+(?:st|nd|rd|th))\s+(\d+)\s+(' . $name_pattern . ')/u', $trimmed, $matches)) {
            return $this->makeRiderResult(
                number: (int)$matches[2],
                name: $this->cleanRiderName(trim($matches[3])),
                position: trim($matches[1]),
            );
        }

        // Pattern 2: Position + Number ONLY (name on next line)
        // Example: "4th         5"
        if (preg_match('/^(\d+(?:st|nd|rd|th))\s+(\d+)\s*$/u', $trimmed, $matches)) {
            $position = trim($matches[1]);
            $number = (int)$matches[2];

            // Look ahead for a line containing a rider name
            for ($j = 1; $j <= 3; $j++) {
                $candidate = trim($lines[$line_index + $j] ?? '');
                if (preg_match('/^(' . $name_pattern . ')/u', $candidate, $name_match)) {
                    $lines_consumed = $j;
                    return $this->makeRiderResult(
                        number: $number,
                        name: $this->cleanRiderName(trim($name_match[1])),
                        position: $position,
                    );
                }
            }
        }

        // Pattern 3: Number + Name (without position ordinal)
        // Example: "1 Francesco BAGNAIA DUCATI ITA"
        // Must NOT match lap lines (which have number followed by time like "1 1'49.790")
        if (preg_match('/^(\d+)\s+(' . $name_pattern . ')/u', $trimmed, $matches)) {
            $number = (int)$matches[1];
            $name = $this->cleanRiderName(trim($matches[2]));

            // Verify this isn't a lap line by checking the character after the number
            // Lap lines have a time value (digits, apostrophe, colon) after the number
            $after_number = substr($trimmed, strlen($matches[1]));
            if (preg_match('/^\s+\d+[\':.]/', $after_number)) {
                return null;
            }

            // Look ahead for position on next lines (e.g. "1st Ducati Lenovo Team")
            $position = null;
            for ($j = 1; $j <= 3; $j++) {
                $candidate = trim($lines[$line_index + $j] ?? '');
                if (preg_match('/^(\d+(?:st|nd|rd|th))\b/', $candidate, $pos_match)) {
                    $position = trim($pos_match[1]);
                    $lines_consumed = $j;
                    break;
                }
            }

            return $this->makeRiderResult(
                number: $number,
                name: $name,
                position: $position,
            );
        }

        // Pattern 4: Name first (position + number on next line)
        // Examples: "Pedro ACOSTA", "Francesco BAGNAIA DUCATI ITA", "Raul FERNANDEZ Trackhouse MotoGP Te SPA"
        if (preg_match('/^(' . $name_pattern . ')/u', $trimmed, $matches)) {
            $name = $this->cleanRiderName(trim($matches[1]));

            // Look ahead for position + number on next lines
            for ($j = 1; $j <= 3; $j++) {
                $candidate = trim($lines[$line_index + $j] ?? '');

                // Match "1st 63 ..." or "1st 25 Runs=10 ..."
                // Also handles a leaked speed value from column splitting (e.g. "340.7 17th 87 ...")
                if (preg_match('/^(?:[\d.]+\s+)?(\d+(?:st|nd|rd|th))\s+(\d+)/', $candidate, $pn_match)) {
                    $lines_consumed = $j;
                    return $this->makeRiderResult(
                        number: (int)$pn_match[2],
                        name: $name,
                        position: trim($pn_match[1]),
                    );
                }
            }

            // Fallback: position+number may have been split by the column boundary.
            // Confirm this is a rider header by looking for Runs= on subsequent lines.
            // Don't consume the Runs= line itself — let the main loop process it normally.
            for ($j = 1; $j <= 5; $j++) {
                $candidate = trim($lines[$line_index + $j] ?? '');
                if (preg_match('/Runs=(\d+)/', $candidate)) {
                    $lines_consumed = $j - 1;
                    return $this->makeRiderResult(
                        number: 0,
                        name: $name,
                        position: null,
                    );
                }
            }
        }

        return null;
    }

    /**
     * Clean a rider name extracted from PDF text.
     * Strips trailing 3-letter country codes (e.g. "Marc MARQUEZ ITA" → "Marc MARQUEZ").
     * Only strips if the name has 3+ words to avoid removing short surnames like "MIR".
     */
    protected function cleanRiderName(string $name): string
    {
        $parts = preg_split('/\s+/', $name);
        if (count($parts) >= 3 && preg_match('/^[A-Z]{3}$/', end($parts))) {
            array_pop($parts);
            $name = implode(' ', $parts);
        }

        return $name;
    }

    /**
     * Create a standardized rider result array.
     * Only number and name are required — everything else is filled by enrichment.
     */
    protected function makeRiderResult(int $number, string $name, ?string $position = null): array
    {
        return [
            'name' => $name,
            'manufacturer' => null,
            'country' => null,
            'position' => $position,
            'number' => $number,
            'team' => null,
            'total_runs' => null,
            'runs' => [],
        ];
    }

    /**
     * Parse a lap data line
     *
     * @param string $line
     * @return array|null
     */
    protected function parseLapLine(string $line): ?array
    {
        // Fix merged decimal numbers from pdftotext (e.g., "20.27824.486" → "20.278 24.486")
        // This happens when adjacent PDF columns have no whitespace between them.
        $line = preg_replace('/(\d+\.\d{3})(\d+\.\d{3})/', '$1 $2', $line);

        // Sector time pattern: either decimal (36.123) or minutes'seconds (1'01.843)
        $sector_pattern = '(?:\d+\'[\d\.]+|[\d\.]+)';

        // Pattern for lap data without a lap time (split line that wasn't merged by fixSplitLapLines)
        // This happens when pdftotext puts sector times on a separate line from the lap time,
        // and the lap time can't be found on subsequent lines (e.g., rider's final incomplete lap).
        // Without this, the main pattern below would capture T1 as the lap time, shifting all sectors.
        // Must be checked BEFORE the main pattern since that would also match these lines.
        // The \s{15,} gap distinguishes these from normal lines (which have ~5-8 spaces before lap time).
        // Example: "  41                         18.704       26.153       22.456       24.144        333.3"
        if (preg_match('/^\s*(\d+)\s{15,}(' . $sector_pattern . ')\s+(' . $sector_pattern . ')\s+(' . $sector_pattern . ')\s+(' . $sector_pattern . ')\s*(?:([\d\.]+))?\s*$/', $line, $matches)) {
            $t1 = $this->convertSectorTimeToSeconds($matches[2]);
            $t2 = $this->convertSectorTimeToSeconds($matches[3]);
            $t3 = $this->convertSectorTimeToSeconds($matches[4]);
            $t4 = $this->convertSectorTimeToSeconds($matches[5]);
            $result = [
                'lap' => (int)$matches[1],
                'lap_time' => round($t1 + $t2 + $t3 + $t4, 3),
                'lap_time_computed' => true,
                'cancelled' => false,
                'pit_lane' => false,
                'unfinished' => false,
                't1' => $t1,
                't2' => $t2,
                't3' => $t3,
                't4' => $t4,
                'speed' => isset($matches[6]) && $matches[6] !== '' ? (float)$matches[6] : null
            ];
            return $this->fixSwappedSectorSpeed($result);
        }

        // Pattern for lap data: Lap# Time [*|P] T1 T2 T3 T4 [Speed]
        // Example: "  1       1'49.790          32.122       20.407      29.051       28.210       308.5"
        // Example with cancelled: "  5       1'45.032 *        27.222       20.431      29.123 *     28.256       312.1"
        // Example with pit lane: "  8    1'33.827 P 23.914         28.226             18.337     23.350      337.5"
        // Example without speed: "  1    2'19.817      35.745      28.749             18.668     26.339"
        // Example with long sector: "21    2'27.126 P 24.827       27.448 1'01.843     33.008       332.3"
        // Note: * after lap time indicates lap cancelled for infringement
        // Note: P after lap time indicates crossing finish line in pit lane
        // Note: Speed is optional (sometimes missing on first lap)
        // Note: Sector times can be in minutes format (e.g., 1'01.843) when rider has long recovery
        if (preg_match('/^\s*(\d+)\s+([\d\':\.]+)\s*([*P])?\s+(' . $sector_pattern . ')\s*\*?\s+(' . $sector_pattern . ')\s*\*?\s+(' . $sector_pattern . ')\s*\*?\s+(' . $sector_pattern . ')\s*\*?\s*(?:([\d\.]+))?/', $line, $matches)) {
            $marker = $matches[3] ?? '';
            $result = [
                'lap' => (int)$matches[1],
                'lap_time' => $this->convertLapTimeToSeconds($matches[2]),
                'cancelled' => $marker === '*',
                'pit_lane' => $marker === 'P',
                'unfinished' => false,
                't1' => $this->convertSectorTimeToSeconds($matches[4]),
                't2' => $this->convertSectorTimeToSeconds($matches[5]),
                't3' => $this->convertSectorTimeToSeconds($matches[6]),
                't4' => $this->convertSectorTimeToSeconds($matches[7]),
                'speed' => isset($matches[8]) && $matches[8] !== '' ? (float)$matches[8] : null
            ];
            return $this->fixSwappedSectorSpeed($result);
        }

        // Pattern for unfinished lap: "unfinished" followed by optional speed at end of line
        // Example: "         unfinished                                                              311.2"
        // These are laps where the rider didn't complete the lap (crash, off-track, session end)
        // Unfinished laps have no lap number, no lap time, and no sector times - only possibly a speed
        if (preg_match('/^\s*unfinished\s*.*?([\d\.]+)?\s*$/i', $line, $matches)) {
            return [
                'lap' => null,
                'lap_time' => null,
                'cancelled' => false,
                'pit_lane' => false,
                'unfinished' => true,
                't1' => null,
                't2' => null,
                't3' => null,
                't4' => null,
                'speed' => isset($matches[1]) && $matches[1] !== '' ? (float)$matches[1] : null
            ];
        }

        return null;
    }

    /**
     * Fix swapped t4/speed values caused by pdftotext column misalignment.
     *
     * When pdftotext renders a two-column layout, spacing can shift so that the speed
     * value (200-400 km/h) appears in the t4 field and the real t4 (sector time) ends
     * up in the speed field. Detect and swap them back.
     */
    protected function fixSwappedSectorSpeed(array $lap_data): array
    {
        if ($lap_data['t4'] !== null && $lap_data['speed'] !== null
            && $lap_data['t4'] > 200 && $lap_data['speed'] < 60) {
            [$lap_data['t4'], $lap_data['speed']] = [$lap_data['speed'], $lap_data['t4']];
        }

        return $lap_data;
    }

    /**
     * Convert lap time string to seconds
     *
     * @param string $lap_time
     * @return float
     */
    protected function convertLapTimeToSeconds(string $lap_time): float
    {
        // Format: H:MM'SS.mmm (e.g., "1:00'23.884") — rider spent extended time in pits
        if (preg_match('/(\d+):(\d+)\'([\d\.]+)/', $lap_time, $matches)) {
            $hours = (int)$matches[1];
            $minutes = (int)$matches[2];
            $seconds = (float)$matches[3];
            return round(($hours * 3600) + ($minutes * 60) + $seconds, 3);
        }

        // Format: M'SS.mmm (e.g., "1'31.026")
        if (preg_match('/(\d+)\'([\d\.]+)/', $lap_time, $matches)) {
            $minutes = (int)$matches[1];
            $seconds = (float)$matches[2];
            return round(($minutes * 60) + $seconds, 3);
        }

        // Fallback for times without minutes (e.g., "31.026")
        return round((float)$lap_time, 3);
    }

    /**
     * Convert sector time string to seconds
     *
     * Sector times are usually simple decimals (e.g., "36.123") but can occasionally
     * be in minutes format (e.g., "1'01.843") when a rider has a long recovery time.
     *
     * @param string $sector_time
     * @return float
     */
    protected function convertSectorTimeToSeconds(string $sector_time): float
    {
        // Format: M'SS.mmm (e.g., "1'01.843") - rare but possible for slow sectors
        if (preg_match('/(\d+)\'([\d\.]+)/', $sector_time, $matches)) {
            $minutes = (int)$matches[1];
            $seconds = (float)$matches[2];
            $total = ($minutes * 60) + $seconds;
            return round($total, 3);
        }

        // Standard format: SS.mmm (e.g., "36.123")
        return round((float)$sector_time, 3);
    }
}
