<?php

/**
 * GuardianSubmitCheck: who may submit for a learner, and why not.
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

use OCA\Learniq\Lifecycle\GuardianSubmitCheck;
use OCA\Learniq\Lifecycle\GuardianSubmitVerdict;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Lifecycle\GuardianSubmitCheck::class)]
#[UsesClass(\OCA\Learniq\Lifecycle\GuardianSubmitVerdict::class)]
final class GuardianSubmitCheckTest extends TestCase {

	/**
	 * The findAll() configs the check asked for.
	 *
	 * @var list<array<string,mixed>>
	 */
	private array $queries = [];

	/**
	 * Build the check with a caller (or none) and the profiles findAll() returns.
	 *
	 * @param string|null $callerUid The session's user id, or null for no session.
	 * @param list<mixed> $profiles  What findAll() answers.
	 *
	 * @return GuardianSubmitCheck
	 */
	private function check(?string $callerUid, array $profiles): GuardianSubmitCheck {
		$session = $this->createMock(IUserSession::class);
		if ($callerUid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($callerUid);
			$session->method('getUser')->willReturn($user);
		}

		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($profiles): array {
				$this->queries[] = $config;
				return $profiles;
			}
		);

		return new GuardianSubmitCheck(userSession: $session, objectService: $objects);
	}//end check()

	/**
	 * An object without a learner is refused before anything is looked up.
	 *
	 * @return void
	 */
	public function testNoLearnerIsRefused(): void {
		$verdict = $this->check(callerUid: 'parent-1', profiles: [])->verdict(object: ['learnerId' => '']);

		self::assertSame(GuardianSubmitVerdict::NO_LEARNER, $verdict->outcome);
		self::assertFalse($verdict->isAllowed());
		self::assertSame([], $this->queries);
	}//end testNoLearnerIsRefused()

	/**
	 * Without a session caller the submission is refused.
	 *
	 * @return void
	 */
	public function testNoCallerIsRefused(): void {
		$verdict = $this->check(callerUid: null, profiles: [])->verdict(object: ['learnerId' => 'kid-1']);

		self::assertSame(GuardianSubmitVerdict::NO_CALLER, $verdict->outcome);
		self::assertSame([], $this->queries);
	}//end testNoCallerIsRefused()

	/**
	 * A learner without a profile is refused, naming the learner.
	 *
	 * @return void
	 */
	public function testMissingProfileIsRefused(): void {
		$verdict = $this->check(callerUid: 'parent-1', profiles: [])->verdict(object: ['learnerId' => 'kid-1']);

		self::assertSame(GuardianSubmitVerdict::NO_PROFILE, $verdict->outcome);
		self::assertSame(['learnerId' => 'kid-1'], $verdict->context);
	}//end testMissingProfileIsRefused()

	/**
	 * A linked guardian may submit; the profile is looked up in the object's tenant.
	 *
	 * @return void
	 */
	public function testLinkedGuardianIsAllowedAndTheLookupIsTenantScoped(): void {
		$profile = ['ncUserId' => 'kid-1', 'parentIds' => ['parent-2', 'parent-1']];
		$verdict = $this->check(callerUid: 'parent-1', profiles: [$profile])
			->verdict(object: ['learnerId' => 'kid-1', 'tenant_id' => 'tenant-a']);

		self::assertTrue($verdict->isAllowed());
		self::assertSame(
			[
				'filters' => [
					'ncUserId' => 'kid-1',
					'tenant_id' => 'tenant-a',
					'register' => 'learniq',
					'schema' => 'learner-profile',
				],
				'limit' => 1,
			],
			$this->queries[0]
		);
	}//end testLinkedGuardianIsAllowedAndTheLookupIsTenantScoped()

	/**
	 * Without a tenant on the object the lookup carries no tenant filter.
	 *
	 * @return void
	 */
	public function testLookupWithoutTenantHasNoTenantFilter(): void {
		$this->check(callerUid: 'parent-1', profiles: [])->verdict(object: ['learnerId' => 'kid-1']);

		self::assertArrayNotHasKey('tenant_id', $this->queries[0]['filters']);
	}//end testLookupWithoutTenantHasNoTenantFilter()

	/**
	 * The learner themselves (18+ self-signup) may submit.
	 *
	 * @return void
	 */
	public function testTheLearnerThemselvesIsAllowed(): void {
		$verdict = $this->check(callerUid: 'adult-1', profiles: [['ncUserId' => 'adult-1', 'parentIds' => []]])
			->verdict(object: ['learnerId' => 'adult-1']);

		self::assertTrue($verdict->isAllowed());
	}//end testTheLearnerThemselvesIsAllowed()

	/**
	 * Anyone else is refused as not a guardian, with caller and learner in the log context.
	 *
	 * @return void
	 */
	public function testSomeoneElseIsRefusedAsNotAGuardian(): void {
		$verdict = $this->check(callerUid: 'stranger', profiles: [['ncUserId' => 'kid-1', 'parentIds' => ['parent-1']]])
			->verdict(object: ['learnerId' => 'kid-1']);

		self::assertSame(GuardianSubmitVerdict::NOT_GUARDIAN, $verdict->outcome);
		self::assertSame(['caller' => 'stranger', 'learnerId' => 'kid-1'], $verdict->context);
	}//end testSomeoneElseIsRefusedAsNotAGuardian()

	/**
	 * Fails closed on odd profiles: an empty ncUserId never matches, a non-list parentIds allows no one,
	 * and a parent id is matched strictly.
	 *
	 * @return void
	 */
	public function testOddProfilesFailClosed(): void {
		$emptyUid = $this->check(callerUid: '', profiles: [['ncUserId' => '', 'parentIds' => []]])
			->verdict(object: ['learnerId' => 'kid-1']);
		self::assertFalse($emptyUid->isAllowed());

		$stringParents = $this->check(callerUid: 'parent-1', profiles: [['ncUserId' => 'kid-1', 'parentIds' => 'parent-1']])
			->verdict(object: ['learnerId' => 'kid-1']);
		self::assertFalse($stringParents->isAllowed());

		$numericCaller = $this->check(callerUid: '7', profiles: [['ncUserId' => 'kid-1', 'parentIds' => [7]]])
			->verdict(object: ['learnerId' => 'kid-1']);
		self::assertFalse($numericCaller->isAllowed());
	}//end testOddProfilesFailClosed()

	/**
	 * An entity answer (not an array) is serialised before it is read.
	 *
	 * @return void
	 */
	public function testAnEntityProfileIsSerialised(): void {
		$entity = new class () implements \JsonSerializable {
			/**
			 * The profile as an array.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['ncUserId' => 'kid-1', 'parentIds' => ['parent-1']];
			}//end jsonSerialize()
		};

		$verdict = $this->check(callerUid: 'parent-1', profiles: [$entity])->verdict(object: ['learnerId' => 'kid-1']);

		self::assertTrue($verdict->isAllowed());
	}//end testAnEntityProfileIsSerialised()
}//end class
