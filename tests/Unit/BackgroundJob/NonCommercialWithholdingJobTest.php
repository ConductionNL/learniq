<?php

/**
 * Learniq NonCommercialWithholdingJob unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\BackgroundJob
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
 * @spec openspec/specs/open-learning-material/spec.md#scenario-non-commercial-material-is-flagged-in-a-paid-course
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\BackgroundJob;

use OCA\Learniq\BackgroundJob\ActorForwarding;
use OCA\Learniq\BackgroundJob\NonCommercialWithholdingJob;
use OCA\Learniq\Service\OpenMaterial\NonCommercialWithholding;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

/**
 * The deferred withholding sync runs once per course named in the buffered entries.
 */
class NonCommercialWithholdingJobTest extends TestCase {

	/**
	 * Each course is synced once, in first-seen order; entries without a usable course id are skipped.
	 *
	 * @return void
	 */
	public function testEachNamedCourseIsSyncedOnce(): void {
		$synced = [];
		$withholding = $this->createMock(NonCommercialWithholding::class);
		$withholding->method('syncCourse')->willReturnCallback(
			static function (string $courseId) use (&$synced): int {
				$synced[] = $courseId;
				return 1;
			}
		);

		$this->runJob(withholding: $withholding, entries: [
			['courseId' => 'course-b'],
			['courseId' => 'course-a'],
			['courseId' => 'course-b'],
			['courseId' => ''],
			['courseId' => 42],
			['courseId' => null],
			['other' => 'course-c'],
		]);

		self::assertSame(['course-b', 'course-a'], $synced);
	}//end testEachNamedCourseIsSyncedOnce()

	/**
	 * Without entries nothing is synced.
	 *
	 * @return void
	 */
	public function testNoEntriesSyncNothing(): void {
		$withholding = $this->createMock(NonCommercialWithholding::class);
		$withholding->expects(self::never())->method('syncCourse');

		$this->runJob(withholding: $withholding, entries: []);
	}//end testNoEntriesSyncNothing()

	/**
	 * Run the job's protected runDeferred() with entries.
	 *
	 * @param NonCommercialWithholding         $withholding The withholding double.
	 * @param array<int, array<string, mixed>> $entries     The buffered entries.
	 *
	 * @return void
	 */
	private function runJob(NonCommercialWithholding $withholding, array $entries): void {
		$job = new NonCommercialWithholdingJob(
			forwarding: new ActorForwarding(
				time: $this->createMock(ITimeFactory::class),
				userSession: $this->createMock(IUserSession::class),
				userManager: $this->createMock(IUserManager::class),
				organisation: $this->createMock(OrganisationService::class)
			),
			logger: new NullLogger(),
			withholding: $withholding
		);

		$method = new ReflectionMethod($job, 'runDeferred');
		$method->invoke($job, new DeferredListenerContext(userId: 'docent-1', orgUuid: null, entries: $entries));
	}//end runJob()
}//end class
