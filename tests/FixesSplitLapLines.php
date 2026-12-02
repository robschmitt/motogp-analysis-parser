<?php

namespace RobSchmitt\MotoGpAnalysis\Tests;

use ReflectionMethod;
use RobSchmitt\MotoGpAnalysis\PdfTextExtractor;

/**
 * Runs PdfTextExtractor's private fixSplitLapLines() on text, so tests can
 * check the merge without running pdftotext on a PDF.
 */
trait FixesSplitLapLines
{
    protected static function fixSplitLapLines(string $text): string
    {
        return (new ReflectionMethod(PdfTextExtractor::class, 'fixSplitLapLines'))
            ->invoke(new PdfTextExtractor(), $text);
    }
}
