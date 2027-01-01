<?php

/**
 * Unit tests for PdfTarget: where a rendered PDF is saved.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use Error;
use OCA\Learniq\Service\Portal\PdfTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PdfTarget.
 */
#[CoversClass(PdfTarget::class)]
class PdfTargetTest extends TestCase {

	/**
	 * The target keeps the four values it was built with.
	 *
	 * @return void
	 */
	public function testTheTargetKeepsItsValues(): void {
		$target = new PdfTarget(templateSlug: 'certificate', schema: 'credential', recordId: 'abc-123', fileName: 'certificate.pdf');

		$this->assertSame(expected: 'certificate', actual: $target->templateSlug);
		$this->assertSame(expected: 'credential', actual: $target->schema);
		$this->assertSame(expected: 'abc-123', actual: $target->recordId);
		$this->assertSame(expected: 'certificate.pdf', actual: $target->fileName);
	}//end testTheTargetKeepsItsValues()

	/**
	 * The target cannot change once built, so a later step cannot redirect the file.
	 *
	 * @return void
	 */
	public function testTheTargetCannotChange(): void {
		$target = new PdfTarget(templateSlug: 'a', schema: 'b', recordId: 'c', fileName: 'd.pdf');

		$this->expectException(exception: Error::class);
		$target->fileName = 'other.pdf';
	}//end testTheTargetCannotChange()
}//end class
