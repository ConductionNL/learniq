<?php

/**
 * The probe reads each rule's rows once, and knows no rule it was not given.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\AttendanceFacts;
use OCA\Learniq\Service\Today\ExamFacts;
use OCA\Learniq\Service\Today\FirstTodayProbe;
use OCA\Learniq\Service\Today\FirstTodayReader;
use OCA\Learniq\Service\Today\FollowUpFacts;
use OCA\Learniq\Service\Today\PlacementFacts;
use OCA\Learniq\Service\Today\RegisterFacts;
use OCA\Learniq\Service\Today\TodayContext;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Today\FirstTodayProbe::class)]
#[UsesClass(\OCA\Learniq\Service\Today\RegisterFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\AttendanceFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FollowUpFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\PlacementFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\ExamFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayContext::class)]
#[UsesClass(\OCA\Learniq\Service\Today\AbsenceToReport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\AbsenceReportRule::class)]
class FirstTodayProbeTest extends TestCase {

	/**
	 * Daan on Monday 5 October 2026 at 10.30.
	 *
	 * @return TodayContext
	 */
	private function daan(): TodayContext {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('daan');

		return new TodayContext(user: $user, now: new DateTimeImmutable('2026-10-05T10:30:00', new DateTimeZone('Europe/Amsterdam')));
	}//end daan()

	/**
	 * The register rules and the hand-ins rule share one read of today's groups.
	 *
	 * @return void
	 */
	public function testTodaysGroupsAreReadOncePerKind(): void {
		$reader = $this->createMock(type: FirstTodayReader::class);
		$reader->expects(self::once())->method('groupsToday')->willReturn([]);
		$reader->method('rows')->willReturn([]);
		$probe = new FirstTodayProbe(reader: $reader);
		$context = $this->daan();

		self::assertSame(expected: 0, actual: $probe->facts(rule: 'lesson-register-open', context: $context)['count']);
		self::assertSame(expected: 0, actual: $probe->facts(rule: 'register-not-filled', context: $context)['count']);
		self::assertSame(expected: 0, actual: $probe->facts(rule: 'missing-hand-ins', context: $context)['count']);
	}//end testTodaysGroupsAreReadOncePerKind()

	/**
	 * A rule no role reads gives nothing and reads nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownRuleReadsNothing(): void {
		$reader = $this->createMock(type: FirstTodayReader::class);
		$reader->expects(self::never())->method('rows');
		$reader->expects(self::never())->method('groupsToday');

		self::assertNull(actual: (new FirstTodayProbe(reader: $reader))->facts(rule: 'no-such-rule', context: $this->daan()));
	}//end testAnUnknownRuleReadsNothing()

	/**
	 * Today's group 3b: one lesson at 8.30 without marks, three pupils.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function todaysGroups(): array {
		return [
			[
				'cohort' => ['id' => 'c-3b', 'name' => '3b', 'learnerIds' => ['vera', 'sami', 'noor']],
				'sessions' => [['uuid' => 's-1', 'startsAt' => '2026-10-05T08:30:00+02:00', 'endsAt' => '2026-10-05T09:20:00+02:00']],
				'records' => ['s-1' => 0],
				'reports' => 1,
			],
		];
	}//end todaysGroups()

	/**
	 * The rows the reader answers per schema: each makes its rule count one.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function rowsBySchema(): array {
		return [
			'attendance-summary' => [['thresholdNearing' => true, 'mentorId' => 'daan', 'learnerId' => 'vera']],
			'attendance-flag' => [['mentorId' => 'daan', 'lifecycle' => 'open', 'windowEnd' => '2026-10-02', 'learnerId' => 'yusuf']],
			'conference-slot' => [['teacherId' => 'daan', 'lifecycle' => 'booked']],
			'conference-round' => [],
			'assignment' => [
				[
					'id' => 'a-1',
					'cohortId' => 'c-3b',
					'dueAt' => '2026-10-05T17:00:00+02:00',
					'lifecycle' => 'published',
					'submissionCount' => 1,
					'title' => 'Essay',
				],
			],
			'group-plan' => [['id' => 'gp-1', 'lifecycle' => 'active', 'periodEndDate' => '2026-10-10']],
			'learning-plan' => [['id' => 'lp-1', 'lifecycle' => 'active', 'nextReviewAt' => '2026-10-07']],
			'support-request' => [['lifecycle' => 'submitted']],
			'leave-request' => [['lifecycle' => 'submitted', 'created' => '2026-09-21T10:00:00+02:00', 'decideBy' => '2026-10-07T10:00:00+02:00']],
			'bpv-placement' => [
				['id' => 'pl-1', 'learnerRef' => 'daan-smits', 'schoolCoachId' => 'daan', 'phase' => 'searching', 'periodFrom' => '2026-09-01'],
			],
			'bpv-visit' => [['id' => 'v-1', 'schoolCoachId' => 'daan', 'lifecycle' => 'unplanned']],
			'bpv-hour-week' => [
				['bpvPlacementId' => 'pl-1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-09-21T10:00:00+02:00', 'hoursSubmitted' => 32],
			],
			'exam-objection' => [],
			'grade-entry' => [['examSittingId' => 's-1', 'lifecycle' => 'published', 'gradedAt' => '2026-09-14T12:00:00+02:00']],
		];
	}//end rowsBySchema()

	/**
	 * Per rule: the rows it reads, the groups it reads (own or not), and its facts as the facts class counts them.
	 *
	 * @return array<string, array{0: string, 1: list<array{0: string, 1: array<string, mixed>}>, 2: list<bool>, 3: callable, 4: int}>
	 */
	public static function ruleProvider(): array {
		$rows = self::rowsBySchema();
		return [
			'register-not-filled' => [
				'register-not-filled',
				[],
				[true],
				static fn (TodayContext $context): array => (new RegisterFacts())->registerNotFilled(groups: self::todaysGroups(), now: $context->now),
				1,
			],
			'registers-not-filled-at-930' => [
				'registers-not-filled-at-930',
				[],
				[false],
				static fn (TodayContext $context): array => (new RegisterFacts())->registersNotFilledAt930(groups: self::todaysGroups(), now: $context->now),
				1,
			],
			'lesson-register-open' => [
				'lesson-register-open',
				[],
				[true],
				static fn (TodayContext $context): array => (new RegisterFacts())->lessonRegisterOpen(
					sessions: [self::todaysGroups()[0]['sessions'][0] + ['markCount' => 0]],
					now: $context->now
				),
				1,
			],
			'nearing-limit' => [
				'nearing-limit',
				[['attendance-summary', ['thresholdNearing' => true]]],
				[],
				static fn (TodayContext $context): array => (new AttendanceFacts())->nearingLimit(summaries: $rows['attendance-summary'], uid: 'daan'),
				1,
			],
			'unauthorised-absence' => [
				'unauthorised-absence',
				[['attendance-flag', ['mentorId' => 'daan', 'lifecycle' => 'open']]],
				[],
				static fn (TodayContext $context): array => (new AttendanceFacts())->unauthorisedAbsence(flags: $rows['attendance-flag'], context: $context),
				1,
			],
			'over-limit-not-reported' => [
				'over-limit-not-reported',
				[['attendance-flag', []]],
				[],
				static fn (TodayContext $context): array => (new AttendanceFacts())->overLimitNotReported(flags: $rows['attendance-flag']),
				0,
			],
			'bookings-to-confirm' => [
				'bookings-to-confirm',
				[['conference-slot', ['teacherId' => 'daan', 'lifecycle' => 'booked']]],
				[],
				static fn (TodayContext $context): array => (new FollowUpFacts())->bookingsToConfirm(slots: $rows['conference-slot'], uid: 'daan'),
				1,
			],
			'missing-hand-ins' => [
				'missing-hand-ins',
				[['assignment', ['lifecycle' => 'published']]],
				[true],
				static fn (TodayContext $context): array => (new FollowUpFacts())->missingHandIns(
					assignments: $rows['assignment'],
					groupSizes: ['c-3b' => 3],
					context: $context
				),
				1,
			],
			'mentor-talks-closing' => [
				'mentor-talks-closing',
				[['conference-round', []], ['conference-slot', []]],
				[],
				static fn (TodayContext $context): array => (new FollowUpFacts())->mentorTalksClosing(
					conference: ['rounds' => [], 'slots' => $rows['conference-slot']],
					context: $context
				),
				0,
			],
			'plan-ending' => [
				'plan-ending',
				[['group-plan', ['lifecycle' => 'active']], ['learning-plan', ['lifecycle' => 'active']]],
				[],
				static fn (TodayContext $context): array => (new FollowUpFacts())->planEnding(
					plans: ['group-plan' => $rows['group-plan'], 'learning-plan' => $rows['learning-plan']],
					today: '2026-10-05'
				),
				2,
			],
			'signal-not-taken-up' => [
				'signal-not-taken-up',
				[['support-request', ['lifecycle' => 'submitted']]],
				[],
				static fn (TodayContext $context): array => (new FollowUpFacts())->signalNotTakenUp(requests: $rows['support-request']),
				1,
			],
			'leave-past-half' => [
				'leave-past-half',
				[['leave-request', ['lifecycle' => 'submitted']]],
				[],
				static fn (TodayContext $context): array => (new FollowUpFacts())->leavePastHalf(requests: $rows['leave-request'], now: $context->now),
				1,
			],
			'placement-without-company' => [
				'placement-without-company',
				[['bpv-placement', ['schoolCoachId' => 'daan', 'phase' => 'searching']]],
				[],
				static fn (TodayContext $context): array => (new PlacementFacts())->placementWithoutCompany(
					placements: $rows['bpv-placement'],
					context: $context
				),
				1,
			],
			'visit-without-date' => [
				'visit-without-date',
				[['bpv-visit', ['schoolCoachId' => 'daan', 'lifecycle' => 'unplanned']]],
				[],
				static fn (TodayContext $context): array => (new PlacementFacts())->visitWithoutDate(visits: $rows['bpv-visit'], uid: 'daan'),
				1,
			],
			'hours-waiting' => [
				'hours-waiting',
				[['bpv-placement', ['schoolCoachId' => 'daan']], ['bpv-hour-week', ['lifecycle' => 'submitted']]],
				[],
				static fn (TodayContext $context): array => (new PlacementFacts())->hoursWaiting(
					bpv: ['placements' => $rows['bpv-placement'], 'weeks' => $rows['bpv-hour-week']],
					context: $context
				),
				1,
			],
			'objection-past-half' => [
				'objection-past-half',
				[['exam-objection', []]],
				[],
				static fn (TodayContext $context): array => (new ExamFacts())->objectionPastHalf(objections: [], now: $context->now),
				0,
			],
			'results-waiting' => [
				'results-waiting',
				[['grade-entry', ['lifecycle' => 'published']]],
				[],
				static fn (TodayContext $context): array => (new ExamFacts())->resultsWaiting(results: $rows['grade-entry'], now: $context->now),
				1,
			],
		];
	}//end ruleProvider()

	/**
	 * Each rule reads its own rows with its own filters and counts them with its facts class.
	 *
	 * @param string                                          $rule     The rule.
	 * @param list<array{0: string, 1: array<string, mixed>}> $reads    The rows it reads.
	 * @param list<bool>                                      $groups   The groups it reads, own or not.
	 * @param callable                                        $expected Its facts, from the facts class.
	 * @param int                                             $count    Its count on these rows.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('ruleProvider')]
	public function testEachRuleReadsAndCountsItsOwnRows(string $rule, array $reads, array $groups, callable $expected, int $count): void {
		$asked       = [];
		$groupsAsked = [];
		$reader      = $this->createMock(type: FirstTodayReader::class);
		$reader->method('rows')->willReturnCallback(
			static function (string $schema, array $filters=[]) use (&$asked): array {
				$asked[] = [$schema, $filters];
				return self::rowsBySchema()[$schema];
			}
		);
		$reader->method('groupsToday')->willReturnCallback(
			static function (TodayContext $context, bool $own) use (&$groupsAsked): array {
				$groupsAsked[] = $own;
				return self::todaysGroups();
			}
		);
		$context = $this->daan();

		$facts = (new FirstTodayProbe(reader: $reader))->facts(rule: $rule, context: $context);

		self::assertSame(expected: $reads, actual: $asked);
		self::assertSame(expected: $groups, actual: $groupsAsked);
		self::assertSame(expected: $expected($context), actual: $facts);
		self::assertSame(expected: $count, actual: $facts['count']);
	}//end testEachRuleReadsAndCountsItsOwnRows()

	/**
	 * Her own lessons carry their number of saved marks, by id or uuid; a lesson without one counts none.
	 *
	 * @return void
	 */
	public function testOwnSessionsCarryTheirMarkCount(): void {
		$reader = $this->createMock(type: FirstTodayReader::class);
		$reader->expects(self::once())->method('groupsToday')->with(self::isInstanceOf(className: TodayContext::class), true)->willReturn(
			[
				['cohort' => ['id' => 'c-1'], 'sessions' => [['id' => 's-1'], ['uuid' => 's-2']], 'records' => ['s-1' => 3, 's-2' => 1]],
				['cohort' => ['id' => 'c-2'], 'sessions' => [['title' => 'no id']], 'records' => []],
			]
		);

		self::assertSame(
			expected: [['id' => 's-1', 'markCount' => 3], ['uuid' => 's-2', 'markCount' => 1], ['title' => 'no id', 'markCount' => 0]],
			actual: (new FirstTodayProbe(reader: $reader))->ownSessions(context: $this->daan())
		);
	}//end testOwnSessionsCarryTheirMarkCount()

	/**
	 * Today's groups are read once per kind and day: own and all are two reads, another day a third.
	 *
	 * @return void
	 */
	public function testGroupsAreCachedPerKindAndDay(): void {
		$reader = $this->createMock(type: FirstTodayReader::class);
		$asked  = [];
		$reader->method('groupsToday')->willReturnCallback(
			static function (TodayContext $context, bool $own) use (&$asked): array {
				$asked[] = $context->today() . '|' . (int)$own;
				return [['cohort' => ['id' => $context->today() . '|' . (int)$own]]];
			}
		);
		$probe    = new FirstTodayProbe(reader: $reader);
		$monday   = $this->daan();
		$tuesday  = new TodayContext(user: $monday->user, now: $monday->now->modify('+1 day'));

		$own = $probe->groups(context: $monday, own: true);
		$all = $probe->groups(context: $monday, own: false);
		self::assertSame(expected: $own, actual: $probe->groups(context: $monday, own: true));
		self::assertSame(expected: $all, actual: $probe->groups(context: $monday, own: false));
		$probe->groups(context: $tuesday, own: true);

		self::assertSame(expected: [['cohort' => ['id' => '2026-10-05|1']]], actual: $own);
		self::assertSame(expected: [['cohort' => ['id' => '2026-10-05|0']]], actual: $all);
		self::assertSame(expected: ['2026-10-05|1', '2026-10-05|0', '2026-10-06|1'], actual: $asked);
	}//end testGroupsAreCachedPerKindAndDay()

	/**
	 * The hand-ins rule sizes each group of hers by its pupils, by id or uuid.
	 *
	 * @return void
	 */
	public function testMissingHandInsSizesGroupsByUuidToo(): void {
		$reader = $this->createMock(type: FirstTodayReader::class);
		$reader->method('groupsToday')->willReturn([['cohort' => ['uuid' => 'c-4a', 'learnerIds' => ['a', 'b']]], ['cohort' => ['id' => 'c-x']]]);
		$reader->method('rows')->willReturn(
			[['id' => 'a-2', 'cohortId' => 'c-4a', 'dueAt' => '2026-10-05T17:00:00+02:00', 'lifecycle' => 'published', 'submissionCount' => 0]]
		);

		$facts = (new FirstTodayProbe(reader: $reader))->facts(rule: 'missing-hand-ins', context: $this->daan());

		self::assertSame(expected: 1, actual: $facts['count']);
		self::assertSame(expected: 2, actual: $facts['missing']);
	}//end testMissingHandInsSizesGroupsByUuidToo()

	/**
	 * The exam committee's waiting work: unestablished published results per planned sitting, and the open agenda.
	 *
	 * @return void
	 */
	public function testExamCommitteeCountsResultsPerSittingAndTheOpenAgenda(): void {
		$reader = $this->createMock(type: FirstTodayReader::class);
		$reader->method('rows')->willReturnCallback(
			static fn (string $schema, array $filters=[]): array => match ($schema) {
				'grade-entry'    => [
					['id' => 'g1', 'examSittingId' => 's1', 'lifecycle' => 'published'],
					['id' => 'g2', 'examSittingId' => 's1', 'lifecycle' => 'published'],
					['id' => 'g3', 'examSittingId' => 's1', 'lifecycle' => 'published', 'establishedAt' => '2026-10-01'],
				],
				'exam-sitting'   => [['id' => 's1', 'assessmentId' => 'a1', 'startsAt' => '2026-10-12T09:00:00']],
				'exam'           => [['id' => 'a1', 'title' => 'Wiskunde A']],
				'exam-objection' => [['lifecycle' => 'submitted'], ['lifecycle' => 'decided']],
				'exemption-case' => [['lifecycle' => 'in-assessment'], ['lifecycle' => 'granted']],
				default          => [],
			}
		);

		$committee = (new FirstTodayProbe(reader: $reader))->examCommittee();

		self::assertCount(expectedCount: 1, haystack: $committee['sittings']);
		self::assertSame(expected: 's1', actual: $committee['sittings'][0]['sittingId']);
		self::assertSame(expected: 2, actual: $committee['sittings'][0]['results']);
		self::assertContains(needle: ['key' => 'objections', 'count' => 1], haystack: $committee['agenda']);
		self::assertContains(needle: ['key' => 'results', 'count' => 2], haystack: $committee['agenda']);
		self::assertContains(needle: ['key' => 'exemptions', 'count' => 1], haystack: $committee['agenda']);
	}//end testExamCommitteeCountsResultsPerSittingAndTheOpenAgenda()

	/**
	 * With nothing waiting the committee has no sittings and an empty agenda.
	 *
	 * @return void
	 */
	public function testExamCommitteeWithNothingWaitingIsEmpty(): void {
		$reader = $this->createMock(type: FirstTodayReader::class);
		$reader->method('rows')->willReturn([]);

		self::assertSame(expected: ['sittings' => [], 'agenda' => []], actual: (new FirstTodayProbe(reader: $reader))->examCommittee());
	}//end testExamCommitteeWithNothingWaitingIsEmpty()
}//end class
