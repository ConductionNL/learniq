<?php

/**
 * Unit tests for MentorTalksService: the mentor talks card, the school card and the reminder.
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\FirstTodayReader;
use OCA\Learniq\Service\Today\MentorTalksService;
use OCA\Learniq\Service\Today\SchoolTalks;
use OCA\Learniq\Service\Today\TodayContext;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * What the service reads, what it answers and what it writes.
 */
#[CoversClass(\OCA\Learniq\Service\Today\MentorTalksService::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorTalks::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorTalkPeople::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorTalkReminders::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorGroupFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\SchoolTalks::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayContext::class)]
final class MentorTalksServiceTest extends TestCase {

	/**
	 * What both rounds share: her talks, closing on 12 October.
	 */
	private const ROUND = ['teacherIds' => ['pieter'], 'bookingClosesAt' => '2026-10-12T23:59:00+02:00'];

	/**
	 * Each rows() call: schema and filters.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $reads = [];

	/**
	 * Each profilesOf() call's learner ids.
	 *
	 * @var list<list<string>>
	 */
	private array $profileReads = [];

	/**
	 * The uuids saveObject() wrote, with the reminder value.
	 *
	 * @var list<array{0: string|null, 1: mixed}>
	 */
	private array $writes = [];

	/**
	 * The conference invitations of round r1.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $invitations = [];

	/**
	 * Monday 5 October 2026, 08:00 in Amsterdam.
	 *
	 * @return DateTimeImmutable
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-10-05T08:00:00', new DateTimeZone('Europe/Amsterdam'));
	}//end now()

	/**
	 * An IL10N that fills `%n` and `%1$s` placeholders.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$fill = static function (string $text, array $parameters): string {
			foreach (array_values($parameters) as $index => $value) {
				$text = str_replace('%' . ($index + 1) . '$s', (string)$value, $text);
			}

			return $text;
		};
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('nl');
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => $fill($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count, array $parameters=[]) use ($fill): string {
				$text = $plural;
				if ($count === 1) {
					$text = $singular;
				}

				return $fill(str_replace('%n', (string)$count, $text), $parameters);
			}
		);
		return $l10n;
	}//end l10n()

	/**
	 * 3HV-B, pupils p1 to p5, mentored by pieter, and a group of somebody else.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function mentorGroups(): array {
		return [
			['cohort' => ['id' => 'h3b', 'name' => '3HV-B', 'mentorId' => 'pieter', 'learnerIds' => ['p1', 'p2', 'p3', 'p4', 'p5']]],
			['cohort' => ['id' => 'h3c', 'name' => '3HV-C', 'mentorId' => 'anna', 'learnerIds' => ['q1']]],
		];
	}//end mentorGroups()

	/**
	 * Her round r1, open until 12 October, and a round of another group.
	 *
	 * @param string $lifecycle The lifecycle of r1.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function rounds(string $lifecycle='booking-open'): array {
		return [
			['id' => 'r1', 'cohortIds' => ['h3b'], 'lifecycle' => $lifecycle] + self::ROUND,
			['id' => 'r2', 'cohortIds' => ['h3c'], 'lifecycle' => 'booking-open'] + self::ROUND,
		];
	}//end rounds()

	/**
	 * Her slots next week: p1 booked, p2 booked by a parent, one free; and a slot in r2.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function slots(): array {
		$slot = ['conferenceRoundId' => 'r1', 'teacherId' => 'pieter', 'location' => 'Lokaal 1.12'];
		return [
			['id' => 's1', 'startsAt' => '2026-10-13T16:10:00+02:00', 'learnerId' => 'p1', 'lifecycle' => 'booked'] + $slot,
			['id' => 's2', 'startsAt' => '2026-10-13T16:30:00+02:00', 'learnerId' => 'p2', 'lifecycle' => 'booked', 'guardianRef' => 'g2'] + $slot,
			['id' => 's3', 'startsAt' => '2026-10-13T16:50:00+02:00', 'lifecycle' => 'free'] + $slot,
			['id' => 'o1', 'startsAt' => '2026-10-13T19:00:00+02:00', 'learnerId' => 'p3', 'lifecycle' => 'booked', 'conferenceRoundId' => 'r2'] + $slot,
		];
	}//end slots()

	/**
	 * Profiles by user id: the pupils (p5 without a profile id) and p2's parent.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function profiles(): array {
		return [
			'p1' => ['id' => 'lp-1', 'givenName' => 'Lisa', 'familyName' => 'van Dijk'],
			'p2' => ['id' => 'lp-2', 'givenName' => 'Noor', 'familyName' => 'Bakker', 'guardianRefs' => ['g1', 'g2'], 'parentIds' => ['ouder-1', 'ouder-2']],
			'p3' => ['id' => 'lp-3', 'givenName' => 'Jesse', 'familyName' => 'de Wit'],
			'p4' => ['uuid' => 'lp-4', 'givenName' => 'Sam', 'familyName' => 'Visser'],
			'p5' => ['givenName' => 'Mo', 'familyName' => 'Kaya'],
			'ouder-2' => ['givenName' => 'Arjen', 'familyName' => 'Bakker'],
		];
	}//end profiles()

	/**
	 * The service over a reader of the fixtures above.
	 *
	 * @param list<array<string, mixed>> $groups  What groupsToday() answers.
	 * @param list<array<string, mixed>> $rounds  The conference rounds.
	 * @param LoggerInterface|null       $logger  The logger.
	 * @param bool                       $failing Whether contextFor() throws.
	 *
	 * @return MentorTalksService
	 */
	private function service(array $groups, array $rounds, ?LoggerInterface $logger=null, bool $failing=false): MentorTalksService {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');

		$reader = $this->createMock(originalClassName: FirstTodayReader::class);
		if ($failing === true) {
			$reader->method('contextFor')->willThrowException(new RuntimeException('register down'));
		} else {
			$reader->method('contextFor')->willReturn(new TodayContext(user: $user, now: self::now()));
		}

		$reader->method('groupsToday')->willReturnCallback(
			static function (TodayContext $context, bool $own) use ($groups): array {
				self::assertFalse(condition: $own);
				return $groups;
			}
		);
		$reader->method('rows')->willReturnCallback(
			function (string $schema, array $filters=[]) use ($rounds): array {
				$this->reads[] = [$schema, $filters];
				return match ($schema) {
					'conference-round' => $rounds,
					'conference-slot' => self::slots(),
					'conference-invitation' => array_values(
						array_filter($this->invitations, static fn (array $row): bool => $row['conferenceRoundId'] === $filters['conferenceRoundId'])
					),
					default => [],
				};
			}
		);
		$reader->method('profilesOf')->willReturnCallback(
			function (array $learnerIds): array {
				$this->profileReads[] = $learnerIds;
				return array_intersect_key(self::profiles(), array_flip($learnerIds));
			}
		);

		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->writes[] = [$options->uuid, $object['reminder']];
				return new ObjectEntity();
			}
		);

		return new MentorTalksService(
			reader: $reader,
			objectService: $objects,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end service()

	/**
	 * The signed-in mentor.
	 *
	 * @return IUser
	 */
	private function mentor(): IUser {
		return $this->createMock(originalClassName: IUser::class);
	}//end mentor()

	/**
	 * A logger that expects one error with this message and the exception's message.
	 *
	 * @param string $message The logged message.
	 *
	 * @return LoggerInterface
	 */
	private function loggerExpecting(string $message): LoggerInterface {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$message,
			self::callback(
				callback: static fn (array $context): bool => $context['msg'] === 'register down' && $context['exception'] instanceof RuntimeException
			)
		);
		return $logger;
	}//end loggerExpecting()

	/**
	 * Her card is built from her mentor group, her round and her own slots in it, with the parent who booked.
	 *
	 * @return void
	 */
	public function testTheCardReadsHerGroupRoundAndSlotsAndTheParents(): void {
		$card = $this->service(groups: self::mentorGroups(), rounds: self::rounds())->talksFor(user: $this->mentor(), l10n: $this->l10n());

		$this->assertNotNull(actual: $card);
		$this->assertSame(expected: [2, 5, 3], actual: [$card['planned'], $card['total'], $card['open']]);
		$this->assertSame(expected: ['2026-10-13'], actual: array_column($card['groups'], 'id'));
		$this->assertSame(
			expected: [['16:10', 'Lisa van Dijk'], ['16:30', 'Noor Bakker and Arjen Bakker'], ['16:50', 'Still free']],
			actual: array_map(static fn (array $item): array => [$item['time'], $item['who']], $card['groups'][0]['items'])
		);
		$this->assertTrue(condition: $card['canRemind']);
		$this->assertSame(expected: [['conference-round', []], ['conference-slot', ['teacherId' => 'pieter']]], actual: $this->reads);
		$this->assertSame(expected: [['p1', 'p2', 'p3', 'p4', 'p5'], ['ouder-2']], actual: $this->profileReads);
	}//end testTheCardReadsHerGroupRoundAndSlotsAndTheParents()

	/**
	 * A mentor of no group gets an empty card without reading rounds or slots, and no parents are read.
	 *
	 * @return void
	 */
	public function testAMentorOfNoGroupGetsAnEmptyCard(): void {
		$card = $this->service(groups: [self::mentorGroups()[1]], rounds: self::rounds())->talksFor(user: $this->mentor(), l10n: $this->l10n());

		$this->assertSame(expected: [[], 0, 0, false], actual: [$card['groups'], $card['planned'], $card['total'], $card['canRemind']]);
		$this->assertSame(expected: [], actual: $this->reads);
		$this->assertSame(expected: [[]], actual: $this->profileReads);
	}//end testAMentorOfNoGroupGetsAnEmptyCard()

	/**
	 * A failed read of her card is null and logged.
	 *
	 * @return void
	 */
	public function testAFailedCardReadIsNull(): void {
		$service = $this->service(
			groups: self::mentorGroups(),
			rounds: self::rounds(),
			logger: $this->loggerExpecting(message: '[MentorTalksService] The mentor talks could not be read: {msg}'),
			failing: true
		);

		$this->assertNull(actual: $service->talksFor(user: $this->mentor(), l10n: $this->l10n()));
	}//end testAFailedCardReadIsNull()

	/**
	 * The school card is SchoolTalks over every group she may open and all rounds and slots.
	 *
	 * @return void
	 */
	public function testTheSchoolCardReadsEveryGroupRoundAndSlot(): void {
		$l10n = $this->l10n();
		$card = $this->service(groups: self::mentorGroups(), rounds: self::rounds())->schoolFor(user: $this->mentor(), l10n: $l10n);

		$this->assertSame(
			expected: (new SchoolTalks(l10n: $l10n))->card(groups: self::mentorGroups(), rounds: self::rounds(), slots: self::slots(), now: self::now()),
			actual: $card
		);
		$this->assertSame(expected: [['conference-round', []], ['conference-slot', []]], actual: $this->reads);
	}//end testTheSchoolCardReadsEveryGroupRoundAndSlot()

	/**
	 * A failed read of the school card is null and logged.
	 *
	 * @return void
	 */
	public function testAFailedSchoolReadIsNull(): void {
		$service = $this->service(
			groups: self::mentorGroups(),
			rounds: self::rounds(),
			logger: $this->loggerExpecting(message: '[MentorTalksService] The mentor talks over the school could not be read: {msg}'),
			failing: true
		);

		$this->assertNull(actual: $service->schoolFor(user: $this->mentor(), l10n: $this->l10n()));
	}//end testAFailedSchoolReadIsNull()

	/**
	 * The reminder goes on the open invitations of her open round for the pupils without a time.
	 *
	 * @return void
	 */
	public function testTheReminderGoesOnTheOpenInvitationsOfThePupilsWithoutATime(): void {
		$this->invitations = [
			['id' => 'inv-1', 'conferenceRoundId' => 'r1', 'learnerRef' => 'lp-1', 'status' => 'open'],
			['id' => 'inv-3', 'conferenceRoundId' => 'r1', 'learnerRef' => 'lp-3', 'status' => 'open'],
			['id' => 'inv-3b', 'conferenceRoundId' => 'r1', 'learnerRef' => 'lp-3', 'status' => 'accepted'],
			['id' => 'inv-4', 'conferenceRoundId' => 'r1', 'learnerRef' => 'lp-4', 'status' => 'open'],
			['id' => 'inv-x', 'conferenceRoundId' => 'r1', 'status' => 'open'],
		];

		$result = $this->service(groups: self::mentorGroups(), rounds: self::rounds())->remind(user: $this->mentor(), l10n: $this->l10n());

		$this->assertSame(expected: ['status' => 200, 'reminded' => 2, 'skipped' => 0], actual: $result);
		$this->assertSame(expected: [['inv-3', 'sent'], ['inv-4', 'sent']], actual: $this->writes);
		$this->assertSame(expected: ['p3', 'p4', 'p5'], actual: $this->profileReads[0]);
		$this->assertSame(expected: ['conference-invitation', ['conferenceRoundId' => 'r1']], actual: $this->reads[2]);
	}//end testTheReminderGoesOnTheOpenInvitationsOfThePupilsWithoutATime()

	/**
	 * A round closed for booking, or every pupil with a time, is 404: no invitation is read and nothing is written.
	 *
	 * @return void
	 */
	public function testNothingToRemindIsNotFound(): void {
		$closedRounds = self::rounds(lifecycle: 'booking-closed');
		$closed       = $this->service(groups: self::mentorGroups(), rounds: $closedRounds)->remind(user: $this->mentor(), l10n: $this->l10n());
		$this->assertSame(expected: ['status' => 404, 'reminded' => 0, 'skipped' => 0], actual: $closed);
		$this->assertSame(expected: [[], ['conference-round', 'conference-slot']], actual: [$this->profileReads, array_column($this->reads, 0)]);
		$this->reads = [];

		$allChose = [['cohort' => ['id' => 'h3b', 'mentorId' => 'pieter', 'learnerIds' => ['p1', 'p2']]]];
		$done     = $this->service(groups: $allChose, rounds: self::rounds())->remind(user: $this->mentor(), l10n: $this->l10n());
		$this->assertSame(expected: ['status' => 404, 'reminded' => 0, 'skipped' => 0], actual: $done);
		$this->assertSame(expected: [[], ['conference-round', 'conference-slot']], actual: [$this->profileReads, array_column($this->reads, 0)]);
		$this->assertSame(expected: [], actual: $this->writes);
	}//end testNothingToRemindIsNotFound()

	/**
	 * A failed reminder is 503 and logged.
	 *
	 * @return void
	 */
	public function testAFailedReminderIsUnavailable(): void {
		$service = $this->service(
			groups: self::mentorGroups(),
			rounds: self::rounds(),
			logger: $this->loggerExpecting(message: '[MentorTalksService] The mentor talk reminder could not be sent: {msg}'),
			failing: true
		);

		$this->assertSame(
			expected: ['status' => 503, 'reminded' => 0, 'skipped' => 0],
			actual: $service->remind(user: $this->mentor(), l10n: $this->l10n())
		);
	}//end testAFailedReminderIsUnavailable()
}//end class
