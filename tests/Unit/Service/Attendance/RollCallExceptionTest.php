<?php

/**
 * Learniq RollCallException unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Attendance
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
 * @spec openspec/specs/attendance/spec.md#requirement-who-may-open-which-groups-register
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\RollCallException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for the status a refused roll-call carries.
 */
class RollCallExceptionTest extends TestCase {

	/**
	 * The message and the status come back as given.
	 *
	 * @return void
	 */
	public function testCarriesMessageAndStatus(): void {
		$exception = new RollCallException('Not your group', RollCallException::FORBIDDEN);

		$this->assertInstanceOf(RuntimeException::class, $exception);
		$this->assertSame('Not your group', $exception->getMessage());
		$this->assertSame(403, $exception->getStatus());
	}//end testCarriesMessageAndStatus()

	/**
	 * The three statuses are the HTTP codes the page answers with.
	 *
	 * @return void
	 */
	public function testStatusConstantsAreHttpCodes(): void {
		$this->assertSame(400, RollCallException::BAD_REQUEST);
		$this->assertSame(403, RollCallException::FORBIDDEN);
		$this->assertSame(422, RollCallException::UNPROCESSABLE);
	}//end testStatusConstantsAreHttpCodes()
}//end class
