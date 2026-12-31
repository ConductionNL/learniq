<?php

/**
 * Course template refused exception tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Exception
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

namespace OCA\Learniq\Tests\Unit\Exception;

use OCA\Learniq\Exception\CourseTemplateRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refused course-template action reaches the controller with the HTTP status
 * to answer, a machine-readable reason and a message for the user.
 */
#[CoversClass(CourseTemplateRefusedException::class)]
class CourseTemplateRefusedExceptionTest extends TestCase {

	/**
	 * The status, the reason and the message are each kept as given.
	 *
	 * @return void
	 */
	public function testKeepsTheStatusTheReasonAndTheMessage(): void {
		$exception = new CourseTemplateRefusedException(status: 409, reason: 'not-a-template', message: 'This course is not a template.');

		$this->assertSame(expected: 409, actual: $exception->getStatus());
		$this->assertSame(expected: 'not-a-template', actual: $exception->getReason());
		$this->assertSame(expected: 'This course is not a template.', actual: $exception->getMessage());
	}//end testKeepsTheStatusTheReasonAndTheMessage()

	/**
	 * The HTTP status is not the exception code: a generic handler that reads
	 * the code does not mistake it for a status.
	 *
	 * @return void
	 */
	public function testTheStatusIsNotTheExceptionCode(): void {
		$exception = new CourseTemplateRefusedException(status: 404, reason: 'not-found', message: 'No such template.');

		$this->assertSame(expected: 0, actual: $exception->getCode());
		$this->assertNull(actual: $exception->getPrevious());
	}//end testTheStatusIsNotTheExceptionCode()

	/**
	 * It is a RuntimeException, so a generic handler still catches a refusal.
	 *
	 * @return void
	 */
	public function testIsARuntimeException(): void {
		$this->assertInstanceOf(
			expected: RuntimeException::class,
			actual: new CourseTemplateRefusedException(status: 500, reason: 'not-saved', message: 'The course could not be saved.')
		);
	}//end testIsARuntimeException()

	/**
	 * Two refusals do not share their status or reason.
	 *
	 * @return void
	 */
	public function testEachInstanceCarriesItsOwnStatusAndReason(): void {
		$first  = new CourseTemplateRefusedException(status: 403, reason: 'forbidden', message: 'One.');
		$second = new CourseTemplateRefusedException(status: 422, reason: 'invalid', message: 'Two.');

		$this->assertSame(expected: [403, 'forbidden'], actual: [$first->getStatus(), $first->getReason()]);
		$this->assertSame(expected: [422, 'invalid'], actual: [$second->getStatus(), $second->getReason()]);
	}//end testEachInstanceCarriesItsOwnStatusAndReason()
}//end class
