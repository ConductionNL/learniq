<?php

/**
 * The First today card of a user: her role, the rule that wins, and the reads it makes.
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
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCA\Learniq\Kernel\Contracts\SegmentServiceInterface;
use OCA\Learniq\Service\Today\AbsenceToReport;
use OCA\Learniq\Service\Today\AbsentToday;
use OCA\Learniq\Service\Today\FirstTodayHeadReads;
use OCA\Learniq\Service\Today\FirstTodayPupilNames;
use OCA\Learniq\Service\Today\FirstTodayReader;
use OCA\Learniq\Service\Today\FirstTodayService;
use OCA\Learniq\Service\Today\GroupDayToday;
use OCA\Learniq\Service\Today\LeaveToDecide;
use OCA\Learniq\Service\Today\LessonsDroppedToday;
use OCA\Learniq\Service\Today\LessonsToday;
use OCA\Learniq\Service\Today\PlacementFacts;
use OCA\Learniq\Service\Today\ReviewToday;
use OCA\Learniq\Service\Today\TodayContext;
use OCA\Learniq\Service\Today\YearOverview;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Service\Today\FirstTodayService::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FirstTodayRules::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FirstTodayProbe::class)]
#[UsesClass(\OCA\Learniq\Service\Today\RegisterFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\AttendanceFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FollowUpFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayContext::class)]
#[UsesClass(\OCA\Learniq\Service\Today\PlacementFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\ExamFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayTiles::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayCountFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorGroupFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\LessonsToday::class)]
#[UsesClass(\OCA\Learniq\Service\Today\ReviewToday::class)]
#[UsesClass(\OCA\Learniq\Service\Today\AbsentToday::class)]
#[UsesClass(\OCA\Learniq\Service\Today\LeaveToDecide::class)]
#[UsesClass(\OCA\Learniq\Service\Today\LessonsDroppedToday::class)]
#[UsesClass(\OCA\Learniq\Service\Today\AbsenceToReport::class)]
#[UsesClass(\OCA\Learniq\Service\Today\YearOverview::class)]
#[UsesClass(\OCA\Learniq\Service\Today\GroupDayToday::class)]
#[UsesClass(\OCA\Learniq\Service\Today\LessonFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\LessonRowFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\AbsenceFinder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\AbsenceReportRule::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\FirstTodayHeadReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\HandInTally::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\LessonLabels::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\TodayParts::class)]
class FirstTodayServiceTest extends TestCase {

	/**
	 * The reader double.
	 *
	 * @var FirstTodayReader&MockObject
	 */
	private FirstTodayReader&MockObject $reader;
	private FirstTodayPupilNames&MockObject $names;
	private LoggerInterface $logger;

	/**
	 * The head's lists over the doubles of the last service().
	 *
	 * @return FirstTodayHeadReads
	 */
	private function head(): FirstTodayHeadReads {
		return new FirstTodayHeadReads(reader: $this->reader, names: $this->names, logger: $this->logger);
	}//end head()

	/**
	 * The service for a user of a role at a school kind, on Monday 5 October 2026 at a time.
	 *
	 * @param string               $role    The primary role.
	 * @param string               $segment The school kind.
	 * @param string               $time    `H:i`, Amsterdam.
	 * @param LoggerInterface|null $logger  The logger; a NullLogger when none.
	 *
	 * @return FirstTodayService
	 */
	private function service(string $role, string $segment, string $time='08:40', ?LoggerInterface $logger=null): FirstTodayService {
		$roles = $this->createMock(originalClassName: DashboardRoleServiceInterface::class);
		$roles->method('resolvePrimaryRole')->willReturn($role);
		$segments = $this->createMock(originalClassName: SegmentServiceInterface::class);
		$segments->method('currentSegment')->willReturn($segment);
		$this->reader = $this->createMock(originalClassName: FirstTodayReader::class);
		$this->names = $this->createMock(originalClassName: FirstTodayPupilNames::class);
		$this->reader->method('contextFor')->willReturnCallback(
			static fn (IUser $user): TodayContext => new TodayContext(
				user: $user,
				now: new DateTimeImmutable('2026-10-05T' . $time . ':00', new DateTimeZone('Europe/Amsterdam'))
			)
		);

		$this->logger = ($logger ?? new NullLogger());

		return new FirstTodayService(roles: $roles, segments: $segments, reader: $this->reader, names: $this->names, logger: $this->logger);
	}//end service()

	/**
	 * A user signed in as daan.
	 *
	 * @return IUser
	 */
	private function daan(): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('daan');
		return $user;
	}//end daan()

	/**
	 * Meester Daan at 8.40 reads that the register of groep 7 is not filled, with the two parent reports.
	 *
	 * @return void
	 */
	public function testMeesterDaanReadsTheOpenRegisterFirst(): void {
		$service = $this->service(role: 'instructor', segment: 'po');
		$this->reader->expects(self::once())->method('groupsToday')
			->with(self::callback(callback: static fn (TodayContext $context): bool => $context->today() === '2026-10-05'), true)
			->willReturn(
				[[
					'cohort' => ['id' => 'groep-7', 'name' => 'Groep 7'],
					'sessions' => [['id' => 's-1', 'startsAt' => '2026-10-05T08:30:00+02:00']],
					'records' => ['s-1' => 0],
					'reports' => 2,
				],
				]
			);
		$this->reader->expects(self::never())->method('rows');

		$card = $service->forUser(user: $this->daan());

		self::assertSame(expected: 'group-teacher', actual: $card['role']);
		self::assertSame(expected: 'register-not-filled', actual: $card['rule']);
		self::assertSame(expected: 1, actual: $card['count']);
		self::assertSame(expected: 2, actual: $card['reportCount']);
		self::assertSame(expected: 'Groep 7', actual: $card['cohortName']);
	}//end testMeesterDaanReadsTheOpenRegisterFirst()

	/**
	 * Nothing waits: no card, and every rule of the role was asked.
	 *
	 * @return void
	 */
	public function testNothingFirstAnswersNoRule(): void {
		$service = $this->service(role: 'instructor', segment: 'vo', time: '10:30');
		$this->reader->expects(self::once())->method('groupsToday')->willReturn([]);
		$this->reader->expects(self::exactly(count: 2))->method('rows')->willReturn([]);

		self::assertSame(expected: ['role' => 'subject-teacher', 'rule' => null, 'count' => 0], actual: $service->forUser(user: $this->daan()));
	}//end testNothingFirstAnswersNoRule()

	/**
	 * In the Mentor view a teacher reads the mentor's rules, on her own mentor pupils.
	 *
	 * @return void
	 */
	public function testTheMentorViewReadsTheMentorsRules(): void {
		$service = $this->service(role: 'instructor', segment: 'vo');
		$this->reader->expects(self::once())->method('rows')
			->with('attendance-flag', ['mentorId' => 'daan', 'lifecycle' => 'open'])
			->willReturn([['learnerId' => 'yusuf', 'mentorId' => 'daan', 'lifecycle' => 'open', 'windowEnd' => '2026-10-02']]);

		$card = $service->forUser(user: $this->daan(), view: 'mentor');

		self::assertSame(expected: 'mentor', actual: $card['role']);
		self::assertSame(expected: 'unauthorised-absence', actual: $card['rule']);
		self::assertSame(expected: 'yusuf', actual: $card['learnerId']);
	}//end testTheMentorViewReadsTheMentorsRules()

	/**
	 * A role Today has no card for reads nothing.
	 *
	 * @return void
	 */
	public function testARoleWithoutACardReadsNothing(): void {
		$service = $this->service(role: 'learner', segment: 'vo');
		$this->reader->expects(self::never())->method('rows');
		$this->reader->expects(self::never())->method('groupsToday');

		self::assertSame(expected: ['role' => null, 'rule' => null, 'count' => 0], actual: $service->forUser(user: $this->daan()));
	}//end testARoleWithoutACardReadsNothing()

	/**
	 * The directeur's leave requests past half their time win over the registers.
	 *
	 * @return void
	 */
	public function testTheHeadReadsLeaveRequestsFirst(): void {
		$service = $this->service(role: 'administration-manager', segment: 'po', time: '09:05');
		$this->reader->expects(self::once())->method('rows')
			->with('leave-request', ['lifecycle' => 'submitted'])
			->willReturn(
				[
					['lifecycle' => 'submitted', 'created' => '2026-09-21T10:00:00+02:00', 'decideBy' => '2026-10-07T10:00:00+02:00'],
					['lifecycle' => 'submitted', 'created' => '2026-09-22T10:00:00+02:00', 'decideBy' => '2026-10-08T10:00:00+02:00'],
				]
			);
		$this->reader->expects(self::never())->method('groupsToday');

		$card = $service->forUser(user: $this->daan());

		self::assertSame(expected: 'leave-past-half', actual: $card['rule']);
		self::assertSame(expected: 2, actual: $card['count']);
	}//end testTheHeadReadsLeaveRequestsFirst()

	/**
	 * A failed read gives no card, so the endpoint can say it could not check.
	 *
	 * @return void
	 */
	public function testAFailedReadGivesNoCard(): void {
		$service = $this->service(role: 'coordinator', segment: 'po');
		$this->reader->method('rows')->willThrowException(new RuntimeException('database gone'));

		self::assertNull(actual: $service->cardFor(user: $this->daan()));
	}//end testAFailedReadGivesNoCard()

	/**
	 * The card comes back as forUser() answers it when the reads succeed.
	 *
	 * @return void
	 */
	public function testCardForAnswersTheCard(): void {
		$service = $this->service(role: 'coordinator', segment: 'po');
		$this->reader->method('rows')->willReturn([]);

		self::assertSame(expected: ['role' => 'care-coordinator', 'rule' => null, 'count' => 0], actual: $service->cardFor(user: $this->daan()));
	}//end testCardForAnswersTheCard()

	/**
	 * In the BPV view a teacher reads the BPV-begeleider's rules: a student without a company first.
	 *
	 * @return void
	 */
	public function testTheBpvViewReadsTheCoachsRules(): void {
		$service = $this->service(role: 'instructor', segment: 'mbo');
		$this->reader->expects(self::once())->method('rows')
			->with('bpv-placement', ['schoolCoachId' => 'daan', 'phase' => 'searching'])
			->willReturn([['learnerRef' => 'daan-smits', 'schoolCoachId' => 'daan', 'phase' => 'searching', 'periodFrom' => '2026-09-01']]);

		$card = $service->forUser(user: $this->daan(), view: 'bpv');

		self::assertSame(expected: 'bpv-coach', actual: $card['role']);
		self::assertSame(expected: 'placement-without-company', actual: $card['rule']);
		self::assertSame(expected: 'daan-smits', actual: $card['learnerRef']);
	}//end testTheBpvViewReadsTheCoachsRules()

	/**
	 * The exam committee reads results waiting when no objection is past half its term.
	 *
	 * @return void
	 */
	public function testTheExamCommitteeReadsResultsWaitingAfterObjections(): void {
		$service = $this->service(role: 'compliance-officer', segment: 'mbo');
		$this->reader->method('rows')->willReturnCallback(
			static fn (string $schema): array => match ($schema) {
				'exam-objection' => [],
				'grade-entry' => [['examSittingId' => 's-1', 'lifecycle' => 'published', 'gradedAt' => '2026-09-14T12:00:00+02:00']],
				default => [],
			}
		);

		$card = $service->forUser(user: $this->daan());

		self::assertSame(expected: 'exam-committee', actual: $card['role']);
		self::assertSame(expected: 'results-waiting', actual: $card['rule']);
		self::assertSame(expected: 1, actual: $card['sittings']);
	}//end testTheExamCommitteeReadsResultsWaitingAfterObjections()

	/**
	 * The coach's hours and visits are read only when no student is without a company.
	 *
	 * @return void
	 */
	public function testTheCoachReadsVisitsAndHoursInOrder(): void {
		$service = $this->service(role: 'instructor', segment: 'mbo');
		$asked = [];
		$this->reader->method('rows')->willReturnCallback(
			static function (string $schema, array $filters=[]) use (&$asked): array {
				$asked[] = $schema;
				return [];
			}
		);

		self::assertSame(
			expected: ['role' => 'bpv-coach', 'rule' => null, 'count' => 0],
			actual: $service->forUser(user: $this->daan(), view: 'bpv')
		);
		self::assertSame(expected: ['bpv-placement', 'bpv-visit', 'bpv-placement', 'bpv-hour-week'], actual: $asked);
	}//end testTheCoachReadsVisitsAndHoursInOrder()

	/**
	 * The exam committee reads the results to establish per sitting and the agenda; nobody else reads anything.
	 *
	 * @return void
	 */
	public function testExamCommitteeForReadsTheCommitteesListsOnly(): void {
		$service = $this->service(role: 'compliance-officer', segment: 'mbo');
		$this->reader->method('rows')->willReturnCallback(
			static fn (string $schema): array => match ($schema) {
				'grade-entry' => [
					['examSittingId' => 's-1', 'lifecycle' => 'published', 'establishedAt' => ''],
					['examSittingId' => 's-1', 'lifecycle' => 'published', 'establishedAt' => '2026-10-01T10:00:00+02:00'],
				],
				'exam-sitting' => [['id' => 's-1', 'assessmentId' => 'e-1', 'startsAt' => '2026-09-14T09:00:00+02:00']],
				'exam' => [['id' => 'e-1', 'title' => 'Engels spreken']],
				'exam-objection' => [['lifecycle' => 'examiner-responded']],
				default => [],
			}
		);

		self::assertSame(
			expected: [
				'sittings' => [['sittingId' => 's-1', 'title' => 'Engels spreken', 'startsAt' => '2026-09-14T09:00:00+02:00', 'results' => 1]],
				'agenda' => [['key' => 'objections', 'count' => 1], ['key' => 'results', 'count' => 1]],
			],
			actual: $service->examCommitteeFor(user: $this->daan())
		);

		$teacher = $this->service(role: 'instructor', segment: 'mbo');
		$this->reader->expects(self::never())->method('rows');
		self::assertSame(expected: ['sittings' => [], 'agenda' => []], actual: $teacher->examCommitteeFor(user: $this->daan()));
	}//end testExamCommitteeForReadsTheCommitteesListsOnly()

	/**
	 * A failed read of the committee's lists answers null.
	 *
	 * @return void
	 */
	public function testExamCommitteeForAnswersNullWhenTheReadFailed(): void {
		$service = $this->service(role: 'compliance-officer', segment: 'vo');
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $service->examCommitteeFor(user: $this->daan()));
	}//end testExamCommitteeForAnswersNullWhenTheReadFailed()

	/**
	 * An IL10N that fills placeholders and picks the plural by count.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters=[]): string {
				foreach (array_values($parameters) as $index => $value) {
					$text = str_replace('%' . ($index + 1) . '$s', (string)$value, $text);
				}

				return $text;
			}
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count): string {
				$text = $many;
				if ($count === 1) {
					$text = $one;
				}

				return str_replace('%n', (string)$count, $text);
			}
		);
		return $l10n;
	}//end l10n()

	/**
	 * Now in the service's context: Monday 5 October 2026 at 8.40, Amsterdam.
	 *
	 * @return DateTimeImmutable
	 */
	private function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-10-05T08:40:00', new DateTimeZone('Europe/Amsterdam'));
	}//end now()

	/**
	 * Group 3b with one lesson of course c-1 at 10.00 and three pupils.
	 *
	 * @return array<string, mixed>
	 */
	private function group3b(): array {
		return [
			'cohort' => ['id' => 'c-3b', 'name' => '3b', 'mentorId' => 'daan', 'learnerIds' => ['vera', 'sami', '', 7]],
			'sessions' => [
				['id' => 's-1', 'courseId' => 'c-1', 'title' => 'Engels', 'startsAt' => '2026-10-05T10:00:00+02:00', 'endsAt' => '2026-10-05T10:50:00+02:00'],
			],
			'records' => ['s-1' => 0],
			'tallies' => ['s-1' => ['marks' => 0, 'present' => 0, 'late' => 0, 'ill' => 0, 'absent' => 0]],
			'marks' => ['s-1' => ['vera' => ['status' => 'absent']]],
			'reports' => 0,
			'reportRows' => [],
		];
	}//end group3b()

	/**
	 * The service's error log line for a failed read, as the logger received it.
	 *
	 * @param CapturingLogger $logger The logger.
	 *
	 * @return string
	 */
	private function loggedError(CapturingLogger $logger): string {
		self::assertCount(expectedCount: 1, haystack: $logger->records);
		self::assertSame(expected: 'error', actual: $logger->records[0]['level']);
		self::assertSame(expected: 'down', actual: $logger->records[0]['context']['msg']);
		return $logger->records[0]['message'];
	}//end loggedError()

	/**
	 * A failed read in cardFor() is logged and answers null.
	 *
	 * @return void
	 */
	public function testCardForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'coordinator', segment: 'po', logger: $logger);
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $service->cardFor(user: $this->daan()));
		self::assertSame(expected: '[FirstTodayService] The First today card could not be read: {msg}', actual: $this->loggedError(logger: $logger));
	}//end testCardForLogsAFailedRead()

	/**
	 * The care coordinator's tiles are counted and keyed for the manifest.
	 *
	 * @return void
	 */
	public function testTilesForCountsTheRolesTiles(): void {
		$service = $this->service(role: 'coordinator', segment: 'po');
		$asked   = [];
		$this->reader->method('rows')->willReturnCallback(
			static function (string $schema, array $filters=[]) use (&$asked): array {
				$asked[] = $schema;
				return [];
			}
		);

		$tiles = $service->tilesFor(user: $this->daan());

		self::assertSame(expected: 'care-coordinator', actual: $tiles['role']);
		self::assertSame(expected: [['id' => 'plans-ending', 'count' => 0]], actual: $tiles['tiles']);
		self::assertSame(expected: ['plansEnding' => ['id' => 'plans-ending', 'count' => 0]], actual: $tiles['byTile']);
		self::assertSame(expected: ['group-plan', 'learning-plan'], actual: $asked);
	}//end testTilesForCountsTheRolesTiles()

	/**
	 * A head's tiles follow the school kind the segment service names.
	 *
	 * @return void
	 */
	public function testTilesForPassesTheSchoolKind(): void {
		$vo = $this->service(role: 'team-lead', segment: 'vo')->tilesFor(user: $this->daan());
		$po = $this->service(role: 'team-lead', segment: 'po')->tilesFor(user: $this->daan());

		self::assertSame(
			expected: ['pupils-present-today', 'unexcused-hours-this-week', 'lessons-cancelled-today', 'insufficient-per-year'],
			actual: array_column($vo['tiles'], 'id')
		);
		self::assertSame(
			expected: ['registers-filled-per-group', 'lessons-cancelled-today', 'insufficient-per-year', 'leave-to-decide'],
			actual: array_column($po['tiles'], 'id')
		);
	}//end testTilesForPassesTheSchoolKind()

	/**
	 * A role without tiles reads nothing and gets none.
	 *
	 * @return void
	 */
	public function testTilesForARoleWithoutTilesReadsNothing(): void {
		$service = $this->service(role: 'learner', segment: 'vo');
		$this->reader->expects(self::never())->method('contextFor');
		$this->reader->expects(self::never())->method('rows');

		self::assertSame(expected: ['role' => null, 'tiles' => [], 'byTile' => []], actual: $service->tilesFor(user: $this->daan()));
	}//end testTilesForARoleWithoutTilesReadsNothing()

	/**
	 * A failed tile read is logged and answers null.
	 *
	 * @return void
	 */
	public function testTilesForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'coordinator', segment: 'po', logger: $logger);
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $service->tilesFor(user: $this->daan()));
		self::assertSame(expected: '[FirstTodayService] The tiles on Today could not be read: {msg}', actual: $this->loggedError(logger: $logger));
	}//end testTilesForLogsAFailedRead()

	/**
	 * My lessons today: her own groups with their subject teachers, and the first test in a plan per lesson.
	 *
	 * @return void
	 */
	public function testLessonsForListsHerLessonsWithTheirTest(): void {
		$service = $this->service(role: 'instructor', segment: 'vo');
		$group   = $this->group3b();
		$this->reader->expects(self::once())->method('groupsToday')
			->with(self::isInstanceOf(className: TodayContext::class), true)
			->willReturn([$group]);
		$this->reader->expects(self::once())->method('subjectTeachersOfGroups')->with(['c-3b'])->willReturn(['c-3b' => ['c-1' => ['daan']]]);
		$this->reader->expects(self::once())->method('rows')->with('assignment', ['lifecycle' => 'published'])->willReturn(
			[
				['sessionId' => 's-1', 'title' => 'Huiswerk'],
				['sessionId' => 's-1', 'title' => '', 'curriculumPlanComponentId' => 'pta-1'],
				['sessionId' => '', 'title' => 'Zonder les', 'curriculumPlanComponentId' => 'pta-1'],
				['sessionId' => 's-1', 'title' => 'SO woordjes', 'curriculumPlanComponentId' => 'pta-1'],
				['sessionId' => 's-1', 'title' => 'Tweede toets', 'curriculumPlanComponentId' => 'pta-2'],
			]
		);
		$l10n = $this->l10n();

		$lessons = $service->lessonsFor(user: $this->daan(), l10n: $l10n);

		$group['subjectTeachers'] = ['c-1' => ['daan']];
		$expected = (new LessonsToday(l10n: $l10n))->rows(groups: [$group], uid: 'daan', now: $this->now(), tests: ['s-1' => 'SO woordjes']);
		self::assertSame(expected: ['lessons' => $expected], actual: $lessons);
		self::assertCount(expectedCount: 1, haystack: $lessons['lessons']);
		self::assertStringContainsString(needle: 'SO woordjes', haystack: $lessons['lessons'][0]['line']);
		self::assertSame(expected: 'test', actual: $lessons['lessons'][0]['state']);
	}//end testLessonsForListsHerLessonsWithTheirTest()

	/**
	 * A failed read of her lessons is logged and answers null.
	 *
	 * @return void
	 */
	public function testLessonsForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'instructor', segment: 'vo', logger: $logger);
		$this->reader->method('groupsToday')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $service->lessonsFor(user: $this->daan(), l10n: $this->l10n()));
		self::assertSame(expected: '[FirstTodayService] My lessons today could not be read: {msg}', actual: $this->loggedError(logger: $logger));
	}//end testLessonsForLogsAFailedRead()

	/**
	 * Marking reads her published and closed assignments and their submitted, late and returned hand-ins.
	 *
	 * @return void
	 */
	public function testReviewForCountsTheHandInsToMark(): void {
		$service = $this->service(role: 'instructor', segment: 'vo');
		$group   = $this->group3b();
		$this->reader->method('groupsToday')->willReturn([$group]);
		$this->reader->method('subjectTeachersOfGroups')->willReturn(['c-3b' => ['c-1' => ['daan']]]);
		$rows = [
			'assignment|published' => [['id' => 'a-1', 'cohortId' => 'c-3b', 'courseId' => 'c-1', 'lifecycle' => 'published', 'title' => 'Essay']],
			'assignment|closed' => [['id' => 'a-2', 'cohortId' => 'c-3b', 'courseId' => 'c-1', 'lifecycle' => 'closed', 'title' => 'Verslag']],
			'submission|submitted' => [['assignmentId' => 'a-1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-10-05T08:00:00+02:00']],
			'submission|late' => [['assignmentId' => 'a-2', 'lifecycle' => 'late', 'submittedAt' => '2026-10-01T08:00:00+02:00']],
			'submission|returned' => [['assignmentId' => 'a-1', 'lifecycle' => 'returned']],
		];
		$asked = [];
		$this->reader->method('rows')->willReturnCallback(
			static function (string $schema, array $filters=[]) use ($rows, &$asked): array {
				$asked[] = $schema . '|' . $filters['lifecycle'];
				return $rows[$schema . '|' . $filters['lifecycle']];
			}
		);
		$l10n = $this->l10n();

		$review = $service->reviewFor(user: $this->daan(), l10n: $l10n);

		self::assertSame(expected: array_keys($rows), actual: $asked);
		$group['subjectTeachers'] = ['c-1' => ['daan']];
		self::assertSame(
			expected: (new ReviewToday(l10n: $l10n))->rows(
				assignments: array_merge($rows['assignment|published'], $rows['assignment|closed']),
				submissions: array_merge($rows['submission|submitted'], $rows['submission|late'], $rows['submission|returned']),
				groups: [$group],
				uid: 'daan',
				now: $this->now()
			),
			actual: $review
		);
		self::assertSame(expected: 2, actual: $review['toMark']);
		self::assertSame(expected: 2, actual: $review['assignments']);
		self::assertSame(expected: 1, actual: $review['arrivedToday']);
	}//end testReviewForCountsTheHandInsToMark()

	/**
	 * A hand-in that names her as a marker (double marking) also reads her
	 * submitted marks and the groups, keyed by id or uuid; without such a
	 * hand-in neither is read (testReviewForCountsTheHandInsToMark).
	 *
	 * @return void
	 */
	public function testReviewForReadsHerMarksWhenAHandInNamesHerAsMarker(): void {
		$service = $this->service(role: 'instructor', segment: 'vo');
		$this->reader->method('groupsToday')->willReturn([]);
		$this->reader->method('subjectTeachersOfGroups')->willReturn([]);
		$cohorts = [['id' => 'c-3b', 'name' => '3B'], ['uuid' => 'c-4a', 'name' => '4A']];
		$marks   = [['submissionId' => 's-1', 'markerId' => 'daan', 'lifecycle' => 'submitted']];
		$rows    = [
			'assignment|published' => [
				['id' => 'a-1', 'cohortId' => 'c-3b', 'courseId' => 'c-1', 'lifecycle' => 'published', 'title' => 'Essay'],
				['id' => 'a-2', 'cohortId' => 'c-4a', 'courseId' => 'c-2', 'lifecycle' => 'published', 'title' => 'Betoog'],
			],
			'assignment|closed' => [],
			'submission|submitted' => [
				['id' => 's-1', 'assignmentId' => 'a-1', 'lifecycle' => 'submitted', 'markerIds' => ['ilse', 'daan'], 'submittedAt' => '2026-10-05T08:00:00+02:00'],
				['id' => 's-2', 'assignmentId' => 'a-2', 'lifecycle' => 'submitted', 'markerIds' => ['daan'], 'submittedAt' => '2026-10-02T08:00:00+02:00'],
			],
			'submission|late' => [],
			'submission|returned' => [],
			'submission-mark|daan|submitted' => $marks,
			'cohort|' => $cohorts,
		];
		$asked = [];
		$this->reader->method('rows')->willReturnCallback(
			static function (string $schema, array $filters=[]) use ($rows, &$asked): array {
				$key = $schema . '|' . implode('|', $filters);
				$asked[] = $key;
				return $rows[$key];
			}
		);
		$l10n = $this->l10n();

		$review = $service->reviewFor(user: $this->daan(), l10n: $l10n);

		self::assertSame(expected: array_keys($rows), actual: $asked);
		self::assertSame(
			expected: (new ReviewToday(l10n: $l10n))->rows(
				assignments: $rows['assignment|published'],
				submissions: $rows['submission|submitted'],
				groups: [],
				uid: 'daan',
				now: $this->now(),
				marks: $marks,
				cohorts: ['c-3b' => $cohorts[0], 'c-4a' => $cohorts[1]]
			),
			actual: $review
		);
		self::assertSame(expected: 1, actual: $review['toMark']);
		self::assertStringContainsString(needle: '4A', haystack: json_encode($review));
	}//end testReviewForReadsHerMarksWhenAHandInNamesHerAsMarker()

	/**
	 * A failed read of Marking is logged and answers null.
	 *
	 * @return void
	 */
	public function testReviewForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'instructor', segment: 'vo', logger: $logger);
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $service->reviewFor(user: $this->daan(), l10n: $this->l10n()));
		self::assertSame(expected: '[FirstTodayService] Marking could not be read: {msg}', actual: $this->loggedError(logger: $logger));
	}//end testReviewForLogsAFailedRead()

	/**
	 * Absent in my lessons reads the profiles of her groups' pupils once each, skipping ids that are no pupil.
	 *
	 * @return void
	 */
	public function testAbsentForReadsTheProfilesOfHerPupils(): void {
		$service = $this->service(role: 'instructor', segment: 'vo');
		$group   = $this->group3b();
		$other   = ['cohort' => ['uuid' => 'c-3c', 'learnerIds' => ['sami', 'lotte']], 'sessions' => []];
		$this->reader->method('groupsToday')->willReturn([$group, $other]);
		$this->reader->method('subjectTeachersOfGroups')->with(['c-3b', 'c-3c'])->willReturn(['c-3b' => ['c-1' => ['daan']]]);
		$profiles = ['vera' => ['fullName' => 'Vera de Vries']];
		$this->reader->expects(self::once())->method('profilesOf')->with(['vera', 'sami', 'lotte'])->willReturn($profiles);
		$l10n = $this->l10n();

		$absent = $service->absentFor(user: $this->daan(), l10n: $l10n);

		$group['subjectTeachers'] = ['c-1' => ['daan']];
		$other['subjectTeachers'] = [];
		self::assertSame(
			expected: (new AbsentToday(l10n: $l10n))->rows(groups: [$group, $other], profiles: $profiles, uid: 'daan', now: $this->now()),
			actual: $absent
		);
		self::assertSame(expected: 1, actual: $absent['absent']);
	}//end testAbsentForReadsTheProfilesOfHerPupils()

	/**
	 * A failed read of Absent in my lessons is logged and answers null.
	 *
	 * @return void
	 */
	public function testAbsentForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'instructor', segment: 'vo', logger: $logger);
		$this->reader->method('groupsToday')->willReturn([$this->group3b()]);
		$this->reader->method('profilesOf')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $service->absentFor(user: $this->daan(), l10n: $this->l10n()));
		self::assertSame(expected: '[FirstTodayService] Absent in my lessons could not be read: {msg}', actual: $this->loggedError(logger: $logger));
	}//end testAbsentForLogsAFailedRead()

	/**
	 * The leave requests to decide name their pupils by the requests' learnerRef.
	 *
	 * @return void
	 */
	public function testLeaveForNamesThePupilsOfTheRequests(): void {
		$service  = $this->service(role: 'team-lead', segment: 'vo');
		$requests = [
			[
				'id' => 'l-1',
				'learnerRef' => 'p-1',
				'lifecycle' => 'submitted',
				'created' => '2026-09-28T10:00:00+02:00',
				'decideBy' => '2026-10-12T10:00:00+02:00',
			],
			['id' => 'l-2', 'lifecycle' => 'submitted'],
		];
		$this->reader->expects(self::once())->method('rows')->with('leave-request', ['lifecycle' => 'submitted'])->willReturn($requests);
		$names = ['p-1' => ['fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b']];
		$this->names->expects(self::once())->method('pupilNamesOf')->with(['p-1', ''])->willReturn($names);
		$l10n = $this->l10n();

		$leave = $service->leaveFor(user: $this->daan(), l10n: $l10n);

		self::assertSame(
			expected: (new LeaveToDecide(l10n: $l10n))->rows(requests: $requests, profiles: $names, zone: new DateTimeZone('Europe/Amsterdam')),
			actual: $leave
		);
		self::assertSame(expected: 2, actual: $leave['waiting']);
	}//end testLeaveForNamesThePupilsOfTheRequests()

	/**
	 * A failed read of the leave requests is logged and answers null.
	 *
	 * @return void
	 */
	public function testLeaveForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'team-lead', segment: 'vo', logger: $logger);
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $service->leaveFor(user: $this->daan(), l10n: $this->l10n()));
		self::assertSame(
			expected: '[FirstTodayService] The leave requests on Today could not be read: {msg}',
			actual: $this->loggedError(logger: $logger)
		);
	}//end testLeaveForLogsAFailedRead()

	/**
	 * The cancelled lessons are the reader's dropped groups, named by the staff rows.
	 *
	 * @return void
	 */
	public function testDroppedForListsTheCancelledLessonsPerTeacher(): void {
		$service = $this->service(role: 'team-lead', segment: 'vo');
		$groups  = [
			[
				'cohort' => ['id' => 'c-3b', 'name' => '3b'],
				'sessions' => [['id' => 's-1', 'courseId' => 'c-1', 'lifecycle' => 'cancelled', 'startsAt' => '2026-10-05T10:00:00+02:00']],
				'subjectTeachers' => ['c-1' => ['anne']],
			],
		];
		$staff = ['anne' => ['ncUserId' => 'anne', 'name' => 'Anne Bakker']];
		$this->reader->expects(self::once())->method('droppedGroupsToday')
			->with(self::callback(callback: static fn (TodayContext $context): bool => $context->uid() === 'daan'))
			->willReturn($groups);
		$this->reader->expects(self::once())->method('staffByUser')->willReturn($staff);
		$l10n = $this->l10n();

		$dropped = $this->head()->droppedFor(user: $this->daan(), l10n: $l10n);

		self::assertSame(expected: (new LessonsDroppedToday(l10n: $l10n))->rows(groups: $groups, staff: $staff), actual: $dropped);
		self::assertSame(expected: 1, actual: $dropped['hours']);
	}//end testDroppedForListsTheCancelledLessonsPerTeacher()

	/**
	 * A failed read of the cancelled lessons is logged and answers null.
	 *
	 * @return void
	 */
	public function testDroppedForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'team-lead', segment: 'vo', logger: $logger);
		$this->reader->method('droppedGroupsToday')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $this->head()->droppedFor(user: $this->daan(), l10n: $this->l10n()));
		self::assertSame(
			expected: '[FirstTodayService] The lessons cancelled today could not be read: {msg}',
			actual: $this->loggedError(logger: $logger)
		);
	}//end testDroppedForLogsAFailedRead()

	/**
	 * The pupils to report are read from the open and in-handling flags, named by the flags' learnerId.
	 *
	 * @return void
	 */
	public function testToReportForNamesThePupilsOfTheFlags(): void {
		$service = $this->service(role: 'team-lead', segment: 'vo');
		$flags   = [
			['id' => 'f-1', 'learnerId' => 'vera', 'lifecycle' => 'open', 'kind' => 'unauthorised-absence', 'mentorId' => 'anne'],
			['id' => 'f-2', 'lifecycle' => 'in-handling'],
		];
		$this->reader->expects(self::once())->method('rows')
			->with('attendance-flag', ['lifecycle' => ['open', 'in-handling']])
			->willReturn($flags);
		$names = ['vera' => ['fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b']];
		$this->names->expects(self::once())->method('pupilNamesByUser')->with(['vera', ''])->willReturn($names);
		$staff = ['anne' => ['name' => 'Anne Bakker']];
		$this->reader->expects(self::once())->method('staffByUser')->willReturn($staff);
		$l10n = $this->l10n();

		self::assertSame(
			expected: (new AbsenceToReport(l10n: $l10n))->rows(flags: $flags, pupils: $names, staff: $staff, zone: new DateTimeZone('Europe/Amsterdam')),
			actual: $this->head()->toReportFor(user: $this->daan(), l10n: $l10n)
		);
	}//end testToReportForNamesThePupilsOfTheFlags()

	/**
	 * A failed read of the pupils to report is logged and answers null.
	 *
	 * @return void
	 */
	public function testToReportForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'team-lead', segment: 'vo', logger: $logger);
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $this->head()->toReportFor(user: $this->daan(), l10n: $this->l10n()));
		self::assertSame(
			expected: '[FirstTodayService] The pupils to report on Today could not be read: {msg}',
			actual: $this->loggedError(logger: $logger)
		);
	}//end testToReportForLogsAFailedRead()

	/**
	 * Absence and results per year read every group she may open, the programmes by id, and her pupils' marks.
	 *
	 * @return void
	 */
	public function testPerYearForReadsTheGroupsProgrammesAndGrades(): void {
		$service = $this->service(role: 'team-lead', segment: 'vo');
		$groups  = [
			['cohort' => ['id' => 'c-3b', 'name' => '3b', 'programmeId' => 'p-1', 'programmeYear' => 3, 'learnerIds' => ['vera', 'sami']], 'sessions' => []],
			['cohort' => ['id' => 'c-4a', 'name' => '4a', 'programmeId' => 'p-2', 'programmeYear' => 4, 'learnerIds' => ['lotte', '']], 'sessions' => []],
		];
		$this->reader->expects(self::once())->method('groupsToday')->with(self::isInstanceOf(className: TodayContext::class), false)->willReturn($groups);
		$programmes = [['id' => 'p-1', 'name' => 'Havo'], ['uuid' => 'p-2', 'name' => 'Vwo']];
		$current    = [['learnerId' => 'vera', 'value' => 7.5, 'current' => true]];
		$fails      = array_fill(start_index: 0, count: 3, value: ['learnerId' => 'sami', 'passed' => false]);
		$this->reader->method('rows')->willReturnCallback(
			static fn (string $schema, array $filters=[]): array => match ([$schema, $filters]) {
				['programme', []] => $programmes,
				['final-grade', ['current' => true, 'learnerId' => ['vera', 'sami', 'lotte']]] => $current,
				['final-grade', ['passed' => false, 'learnerId' => ['vera', 'sami', 'lotte']]] => $fails,
			}
		);
		$unexcused = [['learnerId' => 'lotte', 'status' => 'absent']];
		$this->reader->expects(self::once())->method('unexcusedOf')->with(['vera', 'sami', 'lotte'])->willReturn($unexcused);
		$l10n = $this->l10n();

		$perYear = $this->head()->perYearFor(user: $this->daan(), l10n: $l10n);

		self::assertSame(
			expected: (new YearOverview(l10n: $l10n))->rows(
				groups: $groups,
				programmes: ['p-1' => $programmes[0], 'p-2' => $programmes[1]],
				unexcused: $unexcused,
				finalGrades: $current,
				fails: $fails,
				now: $this->now()
			),
			actual: $perYear
		);
		self::assertSame(expected: ['3 havo', '4 vwo'], actual: array_column($perYear['rows'], 'year'));
		self::assertSame(expected: [1, 0], actual: array_column($perYear['rows'], 'insufficientCount'));
	}//end testPerYearForReadsTheGroupsProgrammesAndGrades()

	/**
	 * Groups without pupils ask for no final grades at all: the grade reads are scoped to the pupils.
	 *
	 * @return void
	 */
	public function testPerYearForReadsNoGradesWithoutPupils(): void {
		$service = $this->service(role: 'team-lead', segment: 'vo');
		$groups  = [['cohort' => ['id' => 'c-3b', 'name' => '3b', 'programmeId' => 'p-1', 'programmeYear' => 3, 'learnerIds' => []], 'sessions' => []]];
		$this->reader->method('groupsToday')->willReturn($groups);
		$schemas = [];
		$this->reader->method('rows')->willReturnCallback(
			static function (string $schema) use (&$schemas): array {
				$schemas[] = $schema;
				return [];
			}
		);
		$this->reader->method('unexcusedOf')->willReturn([]);

		$perYear = $this->head()->perYearFor(user: $this->daan(), l10n: $this->l10n());

		self::assertNotNull(actual: $perYear);
		self::assertSame(expected: ['programme'], actual: $schemas);
	}//end testPerYearForReadsNoGradesWithoutPupils()

	/**
	 * A failed read of absence and results per year is logged and answers null.
	 *
	 * @return void
	 */
	public function testPerYearForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'team-lead', segment: 'vo', logger: $logger);
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $this->head()->perYearFor(user: $this->daan(), l10n: $this->l10n()));
		self::assertSame(
			expected: '[FirstTodayService] Absence and results per year could not be read: {msg}',
			actual: $this->loggedError(logger: $logger)
		);
	}//end testPerYearForLogsAFailedRead()

	/**
	 * Today in my mentor group reads the groups the reader says she mentors, with their subject teachers and pupils.
	 *
	 * @return void
	 */
	public function testGroupDayForKeepsTheGroupsSheMentors(): void {
		$service = $this->service(role: 'instructor', segment: 'vo');
		$mine    = $this->group3b();
		$byUuid  = ['cohort' => ['uuid' => 'c-2c', 'mentorId' => 'daan', 'learnerIds' => ['sami', 'noor']], 'sessions' => []];
		$this->reader->expects(self::never())->method('groupsToday');
		$this->reader->expects(self::once())->method('mentorGroupsToday')
			->with(self::isInstanceOf(className: TodayContext::class))
			->willReturn([$mine, $byUuid]);
		$asked = [];
		$this->reader->method('subjectTeachersOf')->willReturnCallback(
			static function (string $cohortId) use (&$asked): array {
				$asked[] = $cohortId;
				return ['c-1' => ['anne']];
			}
		);
		$profiles = ['vera' => ['fullName' => 'Vera de Vries']];
		$this->reader->expects(self::once())->method('profilesOf')->with(['vera', 'sami', 'noor'])->willReturn($profiles);
		$l10n = $this->l10n();

		$day = $this->head()->groupDayFor(user: $this->daan(), l10n: $l10n);

		self::assertSame(expected: ['c-3b', 'c-2c'], actual: $asked);
		$mine['subjectTeachers']   = ['c-1' => ['anne']];
		$byUuid['subjectTeachers'] = ['c-1' => ['anne']];
		self::assertSame(
			expected: (new GroupDayToday(l10n: $l10n))->rows(groups: [$mine, $byUuid], profiles: $profiles, uid: 'daan'),
			actual: $day
		);
		self::assertSame(expected: '3b', actual: $day['groupName']);
	}//end testGroupDayForKeepsTheGroupsSheMentors()

	/**
	 * A failed read of Today in my mentor group is logged and answers null.
	 *
	 * @return void
	 */
	public function testGroupDayForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'instructor', segment: 'vo', logger: $logger);
		$this->reader->method('mentorGroupsToday')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $this->head()->groupDayFor(user: $this->daan(), l10n: $this->l10n()));
		self::assertSame(
			expected: '[FirstTodayService] Today in my mentor group could not be read: {msg}',
			actual: $this->loggedError(logger: $logger)
		);
	}//end testGroupDayForLogsAFailedRead()

	/**
	 * A coach without placements reads no hour weeks and has no companies.
	 *
	 * @return void
	 */
	public function testHoursPerCompanyForWithoutPlacementsReadsNoWeeks(): void {
		$service = $this->service(role: 'instructor', segment: 'mbo');
		$this->reader->expects(self::once())->method('rows')->with('bpv-placement', ['schoolCoachId' => 'daan'])->willReturn([]);

		self::assertSame(expected: ['companies' => []], actual: $this->head()->hoursPerCompanyFor(user: $this->daan()));
	}//end testHoursPerCompanyForWithoutPlacementsReadsNoWeeks()

	/**
	 * The coach's hours per company are counted over her placements and the submitted hour weeks.
	 *
	 * @return void
	 */
	public function testHoursPerCompanyForCountsHerPlacementsWeeks(): void {
		$service    = $this->service(role: 'instructor', segment: 'mbo');
		$placements = [['id' => 'pl-1', 'learnerRef' => 'daan-smits', 'schoolCoachId' => 'daan', 'trainingCompanyName' => 'Bakkerij Jansen']];
		$weeks      = [['bpvPlacementId' => 'pl-1', 'lifecycle' => 'submitted', 'submittedAt' => '2026-09-28T10:00:00+02:00', 'hoursSubmitted' => 32]];
		$this->reader->expects(self::exactly(count: 2))->method('rows')->willReturnCallback(
			static fn (string $schema, array $filters=[]): array => match ([$schema, $filters]) {
				['bpv-placement', ['schoolCoachId' => 'daan']] => $placements,
				['bpv-hour-week', ['lifecycle' => 'submitted']] => $weeks,
			}
		);

		$hours = $this->head()->hoursPerCompanyFor(user: $this->daan());

		$context = new TodayContext(user: $this->daan(), now: $this->now());
		self::assertSame(
			expected: ['companies' => (new PlacementFacts())->hoursPerCompany(bpv: ['placements' => $placements, 'weeks' => $weeks], context: $context)],
			actual: $hours
		);
		self::assertSame(expected: 'Bakkerij Jansen', actual: $hours['companies'][0]['company']);
		self::assertSame(expected: 32.0, actual: $hours['companies'][0]['hours']);
	}//end testHoursPerCompanyForCountsHerPlacementsWeeks()

	/**
	 * A failed read of the BPV hours is logged and answers null.
	 *
	 * @return void
	 */
	public function testHoursPerCompanyForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'instructor', segment: 'mbo', logger: $logger);
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $this->head()->hoursPerCompanyFor(user: $this->daan()));
		self::assertSame(
			expected: '[FirstTodayService] The BPV hours on Today could not be read: {msg}',
			actual: $this->loggedError(logger: $logger)
		);
	}//end testHoursPerCompanyForLogsAFailedRead()

	/**
	 * A failed read of the exam committee's lists is logged.
	 *
	 * @return void
	 */
	public function testExamCommitteeForLogsAFailedRead(): void {
		$logger  = new CapturingLogger();
		$service = $this->service(role: 'compliance-officer', segment: 'vo', logger: $logger);
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $service->examCommitteeFor(user: $this->daan()));
		self::assertSame(
			expected: '[FirstTodayService] What waits for the exam committee could not be read: {msg}',
			actual: $this->loggedError(logger: $logger)
		);
	}//end testExamCommitteeForLogsAFailedRead()
}//end class
