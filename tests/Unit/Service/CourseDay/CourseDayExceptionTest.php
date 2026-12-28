<?php

/**
 * Tests for CourseDayException: a refused course day action and its status.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CourseDay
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
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-day-has-a-minimum-a-decision-date-and-a-status-that-moves-by-itself
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CourseDay;

use OCA\Learniq\Service\CourseDay\CourseDayException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Service\CourseDay\CourseDayException::class)]
class CourseDayExceptionTest extends TestCase {

	/**
	 * The refusal carries its message for the caller and its HTTP status.
	 *
	 * @return void
	 */
	public function testTheRefusalCarriesItsMessageAndStatus(): void {
		$refusal = new CourseDayException(message: 'This course day is already cancelled.', status: 409);

		self::assertInstanceOf(RuntimeException::class, $refusal);
		self::assertSame('This course day is already cancelled.', $refusal->getMessage());
		self::assertSame(409, $refusal->getStatus());
	}//end testTheRefusalCarriesItsMessageAndStatus()
}//end class
