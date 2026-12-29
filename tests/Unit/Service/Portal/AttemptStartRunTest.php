<?php

/**
 * Learniq portal attempt start check tests.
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
use OCA\Learniq\Service\Portal\AttemptStartRun;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A start check carries the pupil and the raw test it is run for, and cannot be
 * changed afterwards.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\AttemptStartRun::class)]
class AttemptStartRunTest extends TestCase {

	/**
	 * The pupil and the raw test come back as they were given.
	 *
	 * @return void
	 */
	public function testThePupilAndTheTestComeBackAsGiven(): void {
		$learner = new PortalLearner(
			profileRef: 'profile-1',
			ncUserId: 'pupil',
			tenantId: '',
			user: $this->createMock(IUser::class),
		);
		$exam    = ['id' => 'exam-1', 'title' => 'Fractions'];

		$run = new AttemptStartRun(learner: $learner, exam: $exam);

		$this->assertSame($learner, $run->learner);
		$this->assertSame($exam, $run->exam);
	}//end testThePupilAndTheTestComeBackAsGiven()

	/**
	 * A start check is read-only: replacing the test afterwards fails.
	 *
	 * @return void
	 */
	public function testAStartCheckCannotBeChangedAfterItIsBuilt(): void {
		$learner = new PortalLearner(
			profileRef: 'profile-1',
			ncUserId: 'pupil',
			tenantId: 'tenant-1',
			user: $this->createMock(IUser::class),
		);
		$run     = new AttemptStartRun(learner: $learner, exam: []);

		$this->expectException(Error::class);

		// @phpstan-ignore-next-line Writing a readonly property is the point of this test.
		$run->exam = ['id' => 'exam-2'];
	}//end testAStartCheckCannotBeChangedAfterItIsBuilt()
}//end class
