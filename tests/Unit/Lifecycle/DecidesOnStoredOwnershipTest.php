<?php

/**
 * Learniq DecidesOnStoredOwnership unit tests.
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
 * @spec openregister:openspec/changes/lifecycle-guards-see-the-stored-object/tasks.md#2.1
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\DecidesOnStoredOwnership;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DecidesOnStoredOwnership::checkTransition().
 */
class DecidesOnStoredOwnershipTest extends TestCase {

	/**
	 * A guard using the trait that owns `learnerId` and `tenant_id` and records what check() saw.
	 *
	 * @return object
	 */
	private function guard(): object {
		return new class {
			use DecidesOnStoredOwnership;

			/**
			 * What check() was called with.
			 *
			 * @var array<string, mixed>
			 */
			public array $seen = [];

			/**
			 * The ownership fields.
			 *
			 * @return array<int, string>
			 */
			protected function storedOwnershipFields(): array {
				return ['learnerId', 'tenant_id'];
			}//end storedOwnershipFields()

			/**
			 * Record the call; allow only learner-1.
			 *
			 * @param array<string, mixed> $object The payload.
			 * @param string               $action The action.
			 * @param string               $userId The caller.
			 *
			 * @return GuardResult
			 */
			public function check(array $object, string $action, string $userId): GuardResult {
				$this->seen = ['object' => $object, 'action' => $action, 'userId' => $userId];
				if (($object['learnerId'] ?? null) === 'learner-1') {
					return GuardResult::allow();
				}

				return GuardResult::deny('Not your submission.');
			}//end check()
		};
	}//end guard()

	/**
	 * Build a context for a payload against a stored row.
	 *
	 * @param array<string, mixed> $payload The incoming payload.
	 * @param array<string, mixed> $stored  The stored row.
	 *
	 * @return LifecycleGuardContext
	 */
	private function context(array $payload, array $stored): LifecycleGuardContext {
		return new LifecycleGuardContext(
			object: $payload,
			stored: OrEntityFactory::make($stored, 'portfolio-submission'),
			action: 'submit',
			userId: 'learner-1',
		);
	}//end context()

	/**
	 * A payload that renames the owner is judged on the stored owner.
	 *
	 * @return void
	 */
	public function testAWriterCannotReassignOwnershipInTheSameRequest(): void {
		$guard  = $this->guard();
		$result = $guard->checkTransition(
			$this->context(
				payload: ['id' => 's-1', 'learnerId' => 'learner-1', 'title' => 'New title'],
				stored: ['id' => 's-1', 'learnerId' => 'learner-2', 'title' => 'Old title']
			)
		);

		$this->assertFalse(condition: $result->isAllowed());
		$this->assertSame(expected: 'learner-2', actual: $guard->seen['object']['learnerId']);
		$this->assertSame(expected: 'New title', actual: $guard->seen['object']['title']);
	}//end testAWriterCannotReassignOwnershipInTheSameRequest()

	/**
	 * The stored owner passes even when the payload leaves the field out.
	 *
	 * @return void
	 */
	public function testTheStoredOwnerIsFilledInWhenThePayloadOmitsIt(): void {
		$guard  = $this->guard();
		$result = $guard->checkTransition(
			$this->context(payload: ['id' => 's-1', 'title' => 'New title'], stored: ['id' => 's-1', 'learnerId' => 'learner-1'])
		);

		$this->assertTrue(condition: $result->isAllowed());
		$this->assertSame(expected: 'learner-1', actual: $guard->seen['object']['learnerId']);
	}//end testTheStoredOwnerIsFilledInWhenThePayloadOmitsIt()

	/**
	 * An ownership field the stored object lacks is removed from the payload.
	 *
	 * @return void
	 */
	public function testThePayloadCannotAddAnOwnershipFieldTheStoredRowLacks(): void {
		$guard  = $this->guard();
		$result = $guard->checkTransition(
			$this->context(
				payload: ['id' => 's-1', 'learnerId' => 'learner-1', 'tenant_id' => 'tenant-x'],
				stored: ['id' => 's-1']
			)
		);

		$this->assertFalse(condition: $result->isAllowed());
		$this->assertArrayNotHasKey(key: 'learnerId', array: $guard->seen['object']);
		$this->assertArrayNotHasKey(key: 'tenant_id', array: $guard->seen['object']);
	}//end testThePayloadCannotAddAnOwnershipFieldTheStoredRowLacks()

	/**
	 * The action and the caller are passed through to check() unchanged.
	 *
	 * @return void
	 */
	public function testTheActionAndCallerReachCheck(): void {
		$guard = $this->guard();
		$guard->checkTransition($this->context(payload: ['id' => 's-1'], stored: ['id' => 's-1', 'learnerId' => 'learner-1']));

		$this->assertSame(expected: 'submit', actual: $guard->seen['action']);
		$this->assertSame(expected: 'learner-1', actual: $guard->seen['userId']);
	}//end testTheActionAndCallerReachCheck()
}//end class
