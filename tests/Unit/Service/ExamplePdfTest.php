<?php

/**
 * Tests for ExamplePdf.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ExamplePdf;
use PHPUnit\Framework\TestCase;

/**
 * The example PDF is a valid one-page PDF that carries the title and the lines.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 */
final class ExamplePdfTest extends TestCase {

	/**
	 * The file starts and ends as a PDF and its cross-reference points at every object.
	 *
	 * @return void
	 */
	public function testTheCrossReferencePointsAtEveryObject(): void {
		$pdf = ExamplePdf::fromLines(title: 'Schoolgids 2026-2027', lines: ['Schooltijden: 8.30 tot 14.15 uur.']);

		self::assertStringStartsWith('%PDF-1.4', $pdf);
		self::assertStringEndsWith("%%EOF\n", $pdf);

		preg_match('/startxref\n(\d+)\n/', $pdf, $start);
		self::assertSame('xref', substr($pdf, (int)$start[1], 4));

		preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $offsets);
		self::assertCount(6, $offsets[1]);
		foreach ($offsets[1] as $index => $offset) {
			self::assertSame(($index + 1) . ' 0 obj', substr($pdf, (int)$offset, strlen(($index + 1) . ' 0 obj')));
		}
	}//end testTheCrossReferencePointsAtEveryObject()

	/**
	 * The stream's declared length is its exact size.
	 *
	 * @return void
	 */
	public function testTheStreamLengthIsExact(): void {
		$pdf = ExamplePdf::fromLines(title: 'Rapport 1', lines: ['Rekenen: 7,9', '', 'Taal: 8,3']);

		preg_match('/<< \/Length (\d+) >>\nstream\n(.*)\nendstream/s', $pdf, $stream);
		self::assertSame((int)$stream[1], strlen($stream[2]));
	}//end testTheStreamLengthIsExact()

	/**
	 * The title and the lines are in the text, in WinAnsi and with the delimiters escaped.
	 *
	 * @return void
	 */
	public function testTheTextIsWrittenInWinAnsiWithDelimitersEscaped(): void {
		$pdf = ExamplePdf::fromLines(title: 'Rapport 1: Vera', lines: ['Wereldoriëntatie: 8,2', 'Gym (buiten)']);

		self::assertStringContainsString('(Rapport 1: Vera) Tj', $pdf);
		self::assertStringContainsString("(Wereldori\xEBntatie: 8,2) Tj", $pdf);
		self::assertStringContainsString('(Gym \\(buiten\\)) Tj', $pdf);
	}//end testTheTextIsWrittenInWinAnsiWithDelimitersEscaped()

	/**
	 * A long paragraph wraps into lines that fit the page.
	 *
	 * @return void
	 */
	public function testALongParagraphWraps(): void {
		$pdf = ExamplePdf::fromLines(title: 'T', lines: [str_repeat('woord ', 40)]);

		preg_match_all('/T\* \(([^)]*)\) Tj/', $pdf, $lines);
		self::assertGreaterThan(1, count($lines[1]));
		foreach ($lines[1] as $line) {
			self::assertLessThanOrEqual(90, strlen($line));
		}
	}//end testALongParagraphWraps()
}//end class
