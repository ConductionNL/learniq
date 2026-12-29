<?php

/**
 * Tests for PortalAttemptStart: the state of one portal exam start.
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
 * @spec openspec/specs/assessment/spec.md#requirement-a-portal-attempt-follows-every-test-rule-inside-the-endpoints
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use Error;
use OCA\Learniq\Service\Portal\PortalAttemptStart;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A portal attempt start keeps exactly what the start puts on it, and nothing until then.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\PortalAttemptStart::class)]
class PortalAttemptStartTest extends TestCase {

	/**
	 * The values the start sets read back as they were set.
	 *
	 * @return void
	 */
	public function testItKeepsTheValuesTheStartSetsOnIt(): void {
		$learner = new PortalLearner(
			profileRef: 'profile-1',
			ncUserId: 'sam',
			tenantId: 'tenant-1',
			user: $this->createMock(originalClassName: IUser::class)
		);
		$start   = new PortalAttemptStart();

		$start->learner    = $learner;
		$start->taskId     = 'task-1';
		$start->exam       = ['id' => 'exam-1'];
		$start->accessCode = 'abc';
		$start->extra      = 1.25;
		$start->attempts   = [['id' => 'a-1']];

		$this->assertSame(expected: $learner, actual: $start->learner);
		$this->assertSame(expected: 'task-1', actual: $start->taskId);
		$this->assertSame(expected: ['id' => 'exam-1'], actual: $start->exam);
		$this->assertSame(expected: 'abc', actual: $start->accessCode);
		$this->assertSame(expected: 1.25, actual: $start->extra);
		$this->assertSame(expected: [['id' => 'a-1']], actual: $start->attempts);
	}//end testItKeepsTheValuesTheStartSetsOnIt()

	/**
	 * The access code is whatever the visitor sent, so it may be null.
	 *
	 * @return void
	 */
	public function testTheAccessCodeMayBeNull(): void {
		$start = new PortalAttemptStart();

		$start->accessCode = null;

		$this->assertNull(actual: $start->accessCode);
	}//end testTheAccessCodeMayBeNull()

	/**
	 * The properties a start must be given.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function properties(): array {
		return [
			'learner'    => ['learner'],
			'taskId'     => ['taskId'],
			'exam'       => ['exam'],
			'accessCode' => ['accessCode'],
			'extra'      => ['extra'],
			'attempts'   => ['attempts'],
		];
	}//end properties()

	/**
	 * A property nobody has filled in refuses to be read, so a missing value never passes as empty.
	 *
	 * @param string $property The property name.
	 *
	 * @return void
	 */
	#[DataProvider('properties')]
	public function testAnUnfilledPropertyRefusesToBeRead(string $property): void {
		$start = new PortalAttemptStart();

		$this->expectException(exception: Error::class);
		$start->{$property};
	}//end testAnUnfilledPropertyRefusesToBeRead()

	/**
	 * Two starts do not share their values.
	 *
	 * @return void
	 */
	public function testTwoStartsDoNotShareValues(): void {
		$first          = new PortalAttemptStart();
		$first->taskId  = 'task-1';
		$second         = new PortalAttemptStart();
		$second->taskId = 'task-2';

		$this->assertSame(expected: 'task-1', actual: $first->taskId);
		$this->assertSame(expected: 'task-2', actual: $second->taskId);
	}//end testTwoStartsDoNotShareValues()
}//end class
