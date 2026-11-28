<?php

/**
 * Learniq example PDF.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

/**
 * A one-page PDF with a title and lines of text, for the papers of an example set.
 *
 * Example data needs a file a guardian can open, not a designed document, so
 * this writes the smallest valid PDF itself: Helvetica in WinAnsi, the title
 * in bold, the lines wrapped to the page, and an exact cross-reference table.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 */
final class ExamplePdf {

	/**
	 * Characters per line before a line wraps (11 pt Helvetica on A4 with 56 pt margins).
	 */
	private const WRAP = 90;

	/**
	 * Lines that fit under the title on one page.
	 */
	private const MAX_LINES = 52;

	/**
	 * The PDF bytes of one page with the title and the lines.
	 *
	 * @param string             $title The title, in bold.
	 * @param array<int, string> $lines The text, one paragraph per entry; an empty entry is a blank line.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	public static function fromLines(string $title, array $lines): string {
		$objects = [
			'<< /Type /Catalog /Pages 2 0 R >>',
			'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
			'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>',
			self::stream(content: self::content(title: $title, lines: $lines)),
			'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
			'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
		];

		$pdf     = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objects as $index => $object) {
			$offsets[] = strlen($pdf);
			$pdf      .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
		}

		$xref = strlen($pdf);
		$pdf .= 'xref' . "\n" . '0 ' . (count($objects) + 1) . "\n" . "0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		return $pdf . 'trailer' . "\n" . '<< /Size ' . (count($objects) + 1) . ' /Root 1 0 R >>' . "\n" . 'startxref' . "\n" . $xref . "\n%%EOF\n";
	}//end fromLines()

	/**
	 * The page's drawing commands.
	 *
	 * @param string             $title The title.
	 * @param array<int, string> $lines The paragraphs.
	 *
	 * @return string
	 */
	private static function content(string $title, array $lines): string {
		$text = 'BT /F2 16 Tf 56 780 Td 20 TL (' . self::escape(text: $title) . ') Tj /F1 11 Tf 15 TL T*';
		foreach (array_slice(self::wrapped(lines: $lines), 0, self::MAX_LINES) as $line) {
			$text .= ' T* (' . self::escape(text: $line) . ') Tj';
		}

		return $text . ' ET';
	}//end content()

	/**
	 * The paragraphs wrapped to the page width.
	 *
	 * @param array<int, string> $lines The paragraphs.
	 *
	 * @return array<int, string>
	 */
	private static function wrapped(array $lines): array {
		$out = [];
		foreach ($lines as $line) {
			$line = trim((string)$line);
			if ($line === '') {
				$out[] = '';
				continue;
			}

			array_push($out, ...explode("\n", wordwrap($line, self::WRAP, "\n", true)));
		}

		return $out;
	}//end wrapped()

	/**
	 * A stream object with its exact length.
	 *
	 * @param string $content The stream's bytes.
	 *
	 * @return string
	 */
	private static function stream(string $content): string {
		return '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
	}//end stream()

	/**
	 * Text as a PDF string in WinAnsi: the delimiters escaped, a character WinAnsi lacks as "?".
	 *
	 * @param string $text UTF-8 text.
	 *
	 * @return string
	 */
	private static function escape(string $text): string {
		$ansi = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
		return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $ansi);
	}//end escape()
}//end class
