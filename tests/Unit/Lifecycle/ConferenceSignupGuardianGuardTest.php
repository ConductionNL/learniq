<?php

/**
 * Learniq ConferenceSignupGuardianGuard unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 * @spec openspec/specs/parent-conferences/spec.md#requirement-a-guardian-or-self-signup-submission-is-gated-by-a-per-object-authorization-guard
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Tests\Support\GuardVerdicts;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Lifecycle\ConferenceSignupGuardianGuard;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the ConferenceSignupGuardianGuard lifecycle guard (draft → submitted).
 */
class ConferenceSignupGuardianGuardTest extends TestCase {

	use GuardVerdicts;

	/**
	 * ObjectService mock.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * User-session mock.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Set up fresh mocks before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectService::class);
		$this->userSession = $this->createMock(IUserSession::class);

	}//end setUp()

	/**
	 * Make IUserSession return a user with the given uid.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function signInAs(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);

	}//end signInAs()

	/**
	 * Wire ObjectService::findAll to return the given LearnerProfile row(s) for
	 * a learner-profile query, empty for everything else.
	 *
	 * @param array<int, array<string, mixed>> $profiles Rows to return for a learner-profile query.
	 *
	 * @return void
	 */
	private function wireLearnerProfile(array $profiles): void {
		$this->objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($profiles) {
				if ($config['filters']['schema'] === 'learner-profile') {
					return $profiles;
				}

				return [];
			}
		);

	}//end wireLearnerProfile()

	/**
	 * Build the guard under test.
	 *
	 * @return ConferenceSignupGuardianGuard
	 */
	private function makeGuard(): ConferenceSignupGuardianGuard {
		return new ConferenceSignupGuardianGuard(
			$this->userSession,
			$this->objectService,
			$this->createMock(LoggerInterface::class),
		);

	}//end makeGuard()

	/**
	 * A linked guardian (caller's uid is in LearnerProfile.parentIds) may submit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-a-linked-guardian-can-submit-a-signup-for-their-own-child
	 */
	public function testLinkedGuardianPasses(): void {
		$this->signInAs('parent-1');
		$this->wireLearnerProfile([['ncUserId' => 'learner-1', 'parentIds' => ['parent-1', 'parent-2']]]);

		$object = ['learnerId' => 'learner-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'submitted'];

		self::assertAllowed($this->makeGuard()->check($object, 'submit', ''));

	}//end testLinkedGuardianPasses()

	/**
	 * An unrelated user (neither a linked guardian nor the learner) is blocked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-an-unrelated-user-cannot-submit-a-signup-for-someone-elses-child
	 */
	public function testUnrelatedUserIsBlocked(): void {
		$this->signInAs('stranger-1');
		$this->wireLearnerProfile([['ncUserId' => 'learner-1', 'parentIds' => ['parent-1', 'parent-2']]]);

		$object = ['learnerId' => 'learner-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'submitted'];

		self::assertDenied($this->makeGuard()->check($object, 'submit', ''));

	}//end testUnrelatedUserIsBlocked()

	/**
	 * An 18+ learner signing up for themselves (caller uid === LearnerProfile.ncUserId) passes,
	 * even with no parentIds linked.
	 *
	 * @return void
	 */
	public function testSelfSignupPasses(): void {
		$this->signInAs('learner-1');
		$this->wireLearnerProfile([['ncUserId' => 'learner-1', 'parentIds' => []]]);

		$object = ['learnerId' => 'learner-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'submitted'];

		self::assertAllowed($this->makeGuard()->check($object, 'submit', ''));

	}//end testSelfSignupPasses()

	/**
	 * A missing LearnerProfile fails closed.
	 *
	 * @return void
	 */
	public function testMissingLearnerProfileFailsClosed(): void {
		$this->signInAs('parent-1');
		$this->wireLearnerProfile([]);

		$object = ['learnerId' => 'learner-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'submitted'];

		self::assertDenied($this->makeGuard()->check($object, 'submit', ''));

	}//end testMissingLearnerProfileFailsClosed()

	/**
	 * A missing learnerId on the signup fails closed without querying.
	 *
	 * @return void
	 */
	public function testMissingLearnerIdFailsClosedWithoutQuerying(): void {
		$this->signInAs('parent-1');
		$this->objectService->expects(self::never())->method('findAll');

		$object = ['tenant_id' => 'tenant-a', 'lifecycle' => 'submitted'];

		self::assertDenied($this->makeGuard()->check($object, 'submit', ''));

	}//end testMissingLearnerIdFailsClosedWithoutQuerying()

	/**
	 * No authenticated session (getUser() returns null) fails closed.
	 *
	 * @return void
	 */
	public function testNoAuthenticatedUserFailsClosed(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->wireLearnerProfile([['ncUserId' => 'learner-1', 'parentIds' => ['parent-1']]]);

		$object = ['learnerId' => 'learner-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'submitted'];

		self::assertDenied($this->makeGuard()->check($object, 'submit', ''));

	}//end testNoAuthenticatedUserFailsClosed()

	/**
	 * Through the lifecycle engine the learner comes from the stored object:
	 * a payload naming her own child does not pass for a row without one.
	 *
	 * @return void
	 */
	public function testTheStoredLearnerDecides(): void {
		$this->signInAs('parent-1');
		$this->wireLearnerProfile([['ncUserId' => 'learner-1', 'parentIds' => ['parent-1']]]);
		$payload = ['learnerId' => 'learner-1', 'tenant_id' => 'tenant-a', 'lifecycle' => 'submitted'];
		$context = new \OCA\OpenRegister\Lifecycle\LifecycleGuardContext(
			object: $payload,
			stored: \OCA\Learniq\Tests\Support\OrEntityFactory::make(['id' => 'row-1', 'tenant_id' => 'tenant-a'], 'conference-signup'),
			action: 'submit',
			userId: 'parent-1'
		);

		self::assertAllowed($this->makeGuard()->check($payload, 'submit', 'parent-1'));
		self::assertDenied($this->makeGuard()->checkTransition($context));
	}//end testTheStoredLearnerDecides()
}//end class
