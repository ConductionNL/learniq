<?php

/**
 * Learniq ExcuseRequestStaffOwner: a profile without a school, or one that cannot be read.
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
 * @spec openspec/specs/attendance/spec.md#requirement-the-server-stamps-who-an-excuse-request-is-about-and-who-filed-it
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Attendance;

use OCA\Learniq\Service\Attendance\ExcuseRequestStaffOwner;
use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The school stamp when the profile gives none.
 */
#[CoversClass(\OCA\Learniq\Service\Attendance\ExcuseRequestStaffOwner::class)]
#[UsesClass(\OCA\Learniq\Support\TextValue::class)]
class ExcuseRequestStaffOwnerTest extends TestCase {

	/**
	 * A profile without a school stamps none.
	 *
	 * @return void
	 */
	public function testAProfileWithoutASchoolStampsNone(): void {
		$profiles = $this->createMock(LearnerRefResolver::class);
		$profiles->expects(self::once())->method('byRef')->with('profile-1')->willReturn(['ncUserId' => 'pupil-1']);
		$owner = new ExcuseRequestStaffOwner($profiles, $this->createMock(IUserSession::class), new CapturingLogger());

		self::assertSame([], $owner->schoolFields(['learnerRef' => 'profile-1'], 'profile-1'));
	}//end testAProfileWithoutASchoolStampsNone()

	/**
	 * An unreadable profile is logged as a warning and stamps nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableProfileIsLoggedAndStampsNothing(): void {
		$profiles = $this->createMock(LearnerRefResolver::class);
		$profiles->method('byRef')->willThrowException(new RuntimeException('register down'));
		$logger = new CapturingLogger();
		$owner = new ExcuseRequestStaffOwner($profiles, $this->createMock(IUserSession::class), $logger);

		self::assertSame([], $owner->schoolFields([], 'profile-1'));
		self::assertSame(
			[['level' => 'warning', 'message' => '[ExcuseRequestStaffOwner] Could not read the learner profile: {msg}', 'context' => ['msg' => 'register down']]],
			$logger->records
		);
	}//end testAnUnreadableProfileIsLoggedAndStampsNothing()
}//end class
