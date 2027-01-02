<?php

/**
 * Unit tests for MentorTalkReminders: "Herinnering sturen" written on the open invitations.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\MentorTalkReminders;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The writes of a reminder, the once-a-day rule and who still has to choose.
 */
#[CoversClass(\OCA\Learniq\Service\Today\MentorTalkReminders::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorGroupFacts::class)]
final class MentorTalkRemindersTest extends TestCase {

	/**
	 * Each saveObject() call: object, register, schema, uuid, rbac, multitenancy.
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $writes = [];

	/**
	 * Monday 5 October 2026, 08:00 UTC.
	 *
	 * @return DateTimeImmutable
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-10-05T08:00:00+00:00');
	}//end now()

	/**
	 * Reminders over an ObjectService that records its writes.
	 *
	 * @return MentorTalkReminders
	 */
	private function reminders(): MentorTalkReminders {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity {
				$this->writes[] = [$object, $options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy];
				return new ObjectEntity();
			}
		);

		return new MentorTalkReminders(objectService: $objects);
	}//end reminders()

	/**
	 * No invitations: nothing to remind, 404.
	 *
	 * @return void
	 */
	public function testNoInvitationsIsNotFound(): void {
		$result = $this->reminders()->send(invitations: [], now: self::now());

		$this->assertSame(expected: ['status' => 404, 'reminded' => 0, 'skipped' => 0], actual: $result);
		$this->assertSame(expected: [], actual: $this->writes);
	}//end testNoInvitationsIsNotFound()

	/**
	 * A first reminder writes the mark and its moment once, on the invitation's uuid, without the id fields.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-reminds-the-11-pupils-without-a-time
	 */
	public function testAFirstReminderWritesTheMarkOnce(): void {
		$invitation = ['id' => 'inv-1', 'uuid' => 'ignored', '@self' => ['id' => 'x'], 'learnerRef' => 'lp-1', 'status' => 'open'];

		$result = $this->reminders()->send(invitations: [$invitation], now: self::now());

		$this->assertSame(expected: ['status' => 200, 'reminded' => 1, 'skipped' => 0], actual: $result);
		$this->assertSame(
			expected: [
				[
					['reminder' => 'sent', 'remindedAt' => '2026-10-05T08:00:00+00:00', 'learnerRef' => 'lp-1', 'status' => 'open'],
					'learniq',
					'conference-invitation',
					'inv-1',
					false,
					false,
				],
			],
			actual: $this->writes
		);
	}//end testAFirstReminderWritesTheMarkOnce()

	/**
	 * A second reminder first clears the mark so the portal rule fires again; one reminded today is skipped.
	 *
	 * @return void
	 */
	public function testASecondReminderClearsTheMarkFirstAndARecentOneIsSkipped(): void {
		$again  = ['uuid' => 'inv-2', 'reminder' => 'sent', 'remindedAt' => '2026-10-03T08:00:00+00:00'];
		$recent = ['@self' => ['id' => 'inv-3'], 'reminder' => 'sent', 'remindedAt' => '2026-10-04T09:00:00+00:00'];

		$result = $this->reminders()->send(invitations: [$again, $recent], now: self::now());

		$this->assertSame(expected: ['status' => 200, 'reminded' => 1, 'skipped' => 1], actual: $result);
		$this->assertSame(
			expected: [
				[['reminder' => '', 'remindedAt' => '2026-10-03T08:00:00+00:00'], 'inv-2'],
				[['reminder' => 'sent', 'remindedAt' => '2026-10-05T08:00:00+00:00'], 'inv-2'],
			],
			actual: array_map(static fn (array $write): array => [$write[0], $write[3]], $this->writes)
		);
	}//end testASecondReminderClearsTheMarkFirstAndARecentOneIsSkipped()

	/**
	 * An invitation known only by its `@self.id` is written on that id.
	 *
	 * @return void
	 */
	public function testAnInvitationIsWrittenOnItsSelfId(): void {
		$this->reminders()->send(invitations: [['@self' => ['id' => 'inv-4']]], now: self::now());

		$this->assertSame(expected: 'inv-4', actual: $this->writes[0][3]);
		$this->assertSame(expected: ['reminder' => 'sent', 'remindedAt' => '2026-10-05T08:00:00+00:00'], actual: $this->writes[0][0]);
	}//end testAnInvitationIsWrittenOnItsSelfId()

	/**
	 * Only a booked, acknowledged or confirmed slot counts as a chosen time.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-reminds-the-11-pupils-without-a-time
	 */
	public function testThePupilsWithoutAChosenTime(): void {
		$groups = [['cohort' => ['learnerIds' => ['p1', 'p2', 'p3', 'p4', 'p5']]]];
		$slots  = [
			['learnerId' => 'p1', 'lifecycle' => 'booked'],
			['learnerId' => 'p2', 'lifecycle' => 'acknowledged'],
			['learnerId' => 'p3', 'lifecycle' => 'confirmed'],
			['learnerId' => 'p4', 'lifecycle' => 'cancelled'],
			['lifecycle' => 'free'],
		];

		$this->assertSame(expected: ['p4', 'p5'], actual: $this->reminders()->withoutTime(groups: $groups, slots: $slots));
	}//end testThePupilsWithoutAChosenTime()
}//end class
