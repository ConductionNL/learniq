<?php

/**
 * Learniq portal step outcome tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

namespace OCA\Learniq\Tests\Unit\Service\Portal;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use Error;
use OCA\Learniq\Service\Portal\PortalOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A portal step outcome carries the status, the body and, for a refusal, the
 * message key, and cannot be changed afterwards.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\PortalOutcome::class)]
class PortalOutcomeTest extends TestCase {

	/**
	 * A refusal keeps its status, body and message key.
	 *
	 * @return void
	 */
	public function testARefusalKeepsStatusBodyAndReason(): void {
		$outcome = new PortalOutcome(status: 403, body: ['error' => 'locked'], reason: 'attempt.locked');

		$this->assertSame(403, $outcome->status);
		$this->assertSame(['error' => 'locked'], $outcome->body);
		$this->assertSame('attempt.locked', $outcome->reason);
	}//end testARefusalKeepsStatusBodyAndReason()

	/**
	 * A success has no reason unless one is given.
	 *
	 * @return void
	 */
	public function testASuccessHasNoReasonByDefault(): void {
		$outcome = new PortalOutcome(status: 200, body: []);

		$this->assertSame(200, $outcome->status);
		$this->assertSame([], $outcome->body);
		$this->assertNull($outcome->reason);
	}//end testASuccessHasNoReasonByDefault()

	/**
	 * An outcome is read-only: changing its status afterwards fails.
	 *
	 * @return void
	 */
	public function testAnOutcomeCannotBeChangedAfterItIsBuilt(): void {
		$outcome = new PortalOutcome(status: 200, body: []);

		$this->expectException(Error::class);

		// @phpstan-ignore-next-line Writing a readonly property is the point of this test.
		$outcome->status = 500;
	}//end testAnOutcomeCannotBeChangedAfterItIsBuilt()
}//end class
