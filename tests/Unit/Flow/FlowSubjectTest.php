<?php

/**
 * The record, the id and the actor of a flow item.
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Flow\FlowSubject::class)]
class FlowSubjectTest extends TestCase {

	/**
	 * The record is the item's `json` when it has one, else the item itself, else nothing.
	 *
	 * @return void
	 */
	public function testTheRecordIsTheJsonOrTheItem(): void {
		$subject = new FlowSubject();

		$this->assertSame(expected: ['id' => 'a'], actual: $subject->record(item: ['json' => ['id' => 'a'], 'id' => 'b']));
		$this->assertSame(expected: ['id' => 'b'], actual: $subject->record(item: ['id' => 'b']));
		$this->assertSame(expected: ['json' => 'text'], actual: $subject->record(item: ['json' => 'text']));
		$this->assertSame(expected: [], actual: $subject->record(item: 'not an array'));
		$this->assertSame(expected: [], actual: $subject->record(item: null));
	}

	/**
	 * The id is `@self.id`, else `id`, else `uuid`; empty or non-scalar candidates are passed over.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param string               $expect The expected id.
	 *
	 * @return void
	 */
	#[DataProvider('records')]
	public function testIdOf(array $record, string $expect): void {
		$this->assertSame(expected: $expect, actual: (new FlowSubject())->idOf(record: $record));
	}

	/**
	 * The records and the id each gives.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function records(): array {
		return [
			'self id wins'          => [['@self' => ['id' => 's1'], 'id' => 'i1', 'uuid' => 'u1'], 's1'],
			'id before uuid'        => [['id' => 'i1', 'uuid' => 'u1'], 'i1'],
			'uuid last'             => [['uuid' => 'u1'], 'u1'],
			'empty self id passed'  => [['@self' => ['id' => ''], 'id' => 'i1'], 'i1'],
			'array id passed'       => [['id' => ['x'], 'uuid' => 'u1'], 'u1'],
			'numeric id'            => [['id' => 42], '42'],
			'no id at all'          => [['name' => 'x'], ''],
			'empty record'          => [[], ''],
		];
	}

	/**
	 * The actor is the signed-in user.
	 *
	 * @return void
	 */
	public function testTheActorIsTheSignedInUser(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->assertSame(expected: $user, actual: (new FlowSubject())->actor(session: $session));
	}

	/**
	 * A run for nobody has no actor.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsRefused(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'This step runs for a signed-in person only.');

		(new FlowSubject())->actor(session: $session);
	}
}
