<?php

/**
 * Whether the caller is the person named on a row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-a-learner-runs-the-transitions-on-their-own-rows
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\LearnerCaller;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins that only the named person, an administrator or a system call passes.
 */
#[CoversClass(LearnerCaller::class)]
class LearnerCallerTest extends TestCase {

	/**
	 * Callers, whether they are an administrator, the row's person field, and the expected answer.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: mixed, 3: bool}>
	 */
	public static function callerProvider(): array {
		return [
			'system call without a session' => ['', false, 'pupil1', true],
			'administrator'                 => ['boss', true, 'pupil1', true],
			'the named person'              => ['pupil1', false, 'pupil1', true],
			'another person'                => ['pupil2', false, 'pupil1', false],
			'a row naming nobody'           => ['pupil1', false, null, false],
			'a person field that is no id'  => ['pupil1', false, ['pupil1'], false],
			'a numeric person field'        => ['1', false, 1, false],
		];
	}//end callerProvider()

	/**
	 * The answer for each kind of caller.
	 *
	 * @param string $userId  The caller
	 * @param bool   $isAdmin Whether the caller administers the instance
	 * @param mixed  $named   The row's person field
	 * @param bool   $allowed The expected answer
	 *
	 * @return void
	 */
	#[DataProvider('callerProvider')]
	public function testIsNamed(string $userId, bool $isAdmin, mixed $named, bool $allowed): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $isAdmin && $uid === $userId);

		$this->assertSame(expected: $allowed, actual: (new LearnerCaller($groups))->isNamed(userId: $userId, named: $named));
	}//end testIsNamed()

	/**
	 * A system call never asks the group manager.
	 *
	 * @return void
	 */
	public function testASystemCallSkipsTheAdministratorLookup(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');

		$this->assertTrue((new LearnerCaller($groups))->isNamed(userId: '', named: null));
	}//end testASystemCallSkipsTheAdministratorLookup()
}//end class
