<?php

/**
 * Tests for TextValue: reading a mixed value as a string.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude shared conversion helper: it carries the value reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use OCA\Learniq\Support\TextValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TextValue.
 */
#[CoversClass(TextValue::class)]
class TextValueTest extends TestCase {

	public function testAStringIsKeptAsIsAndAnythingElseReadsEmpty(): void {
		$text = new TextValue();

		$this->assertSame(' a b ', $text->orEmpty(' a b '));
		foreach ([null, 5, 1.5, true, ['a'], new \stdClass()] as $value) {
			$this->assertSame('', $text->orEmpty($value));
		}
	}//end testAStringIsKeptAsIsAndAnythingElseReadsEmpty()

	public function testAStringIsTrimmedAndAnythingElseReadsEmpty(): void {
		$text = new TextValue();

		$this->assertSame('a b', $text->trimmedOrEmpty("  a b\n"));
		$this->assertSame('', $text->trimmedOrEmpty('   '));
		foreach ([null, 5, false, ['a']] as $value) {
			$this->assertSame('', $text->trimmedOrEmpty($value));
		}
	}//end testAStringIsTrimmedAndAnythingElseReadsEmpty()
}//end class
