<?php

/**
 * The record, id and actor a flow step reads off its item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Flow;

use OCA\Learniq\Flow\FlowSubject;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(FlowSubject::class)]
class FlowSubjectTest extends TestCase {

	/**
	 * An item's `json` is its record.
	 *
	 * @return void
	 */
	public function testTheJsonOfAnItemIsItsRecord(): void {
		$item = ['json' => ['id' => '7', 'title' => 'Course'], 'binary' => []];

		$this->assertSame(expected: ['id' => '7', 'title' => 'Course'], actual: (new FlowSubject())->record(item: $item));
	}//end testTheJsonOfAnItemIsItsRecord()

	/**
	 * An item without `json` is its own record; a non-array item has none.
	 *
	 * @return void
	 */
	public function testAnItemWithoutJsonIsItsOwnRecord(): void {
		$subject = new FlowSubject();

		$this->assertSame(expected: ['id' => '7'], actual: $subject->record(item: ['id' => '7']));
		$this->assertSame(expected: ['json' => 'text'], actual: $subject->record(item: ['json' => 'text']));
		$this->assertSame(expected: [], actual: $subject->record(item: 'text'));
		$this->assertSame(expected: [], actual: $subject->record(item: null));
	}//end testAnItemWithoutJsonIsItsOwnRecord()

	/**
	 * The id comes from `@self.id`, then `id`, then `uuid`.
	 *
	 * @return void
	 */
	public function testTheIdFollowsItsOrder(): void {
		$subject = new FlowSubject();

		$this->assertSame(expected: 'a', actual: $subject->idOf(record: ['@self' => ['id' => 'a'], 'id' => 'b', 'uuid' => 'c']));
		$this->assertSame(expected: 'b', actual: $subject->idOf(record: ['@self' => [], 'id' => 'b', 'uuid' => 'c']));
		$this->assertSame(expected: 'c', actual: $subject->idOf(record: ['uuid' => 'c']));
	}//end testTheIdFollowsItsOrder()

	/**
	 * An empty or non-scalar candidate is skipped, a number is read as text, and no id gives ''.
	 *
	 * @return void
	 */
	public function testEmptyCandidatesAreSkipped(): void {
		$subject = new FlowSubject();

		$this->assertSame(expected: 'b', actual: $subject->idOf(record: ['@self' => ['id' => ''], 'id' => 'b']));
		$this->assertSame(expected: 'c', actual: $subject->idOf(record: ['id' => ['x'], 'uuid' => 'c']));
		$this->assertSame(expected: '12', actual: $subject->idOf(record: ['id' => 12]));
		$this->assertSame(expected: '', actual: $subject->idOf(record: ['title' => 'none']));
	}//end testEmptyCandidatesAreSkipped()

	/**
	 * The actor is the signed-in user.
	 *
	 * @return void
	 */
	public function testTheActorIsTheSignedInUser(): void {
		$user    = $this->createStub(IUser::class);
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->assertSame(expected: $user, actual: (new FlowSubject())->actor(session: $session));
	}//end testTheActorIsTheSignedInUser()

	/**
	 * A run for nobody is refused with a plain message.
	 *
	 * @return void
	 */
	public function testARunForNobodyIsRefused(): void {
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('This step runs for a signed-in person only.');

		(new FlowSubject())->actor(session: $session);
	}//end testARunForNobodyIsRefused()
}//end class
