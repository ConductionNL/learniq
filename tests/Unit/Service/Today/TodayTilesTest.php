<?php

/**
 * The role tiles on Today: which tiles a role gets and the reads behind them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCA\Learniq\Kernel\Contracts\SegmentServiceInterface;
use OCA\Learniq\Service\Today\FirstTodayHeadReads;
use OCA\Learniq\Service\Today\FirstTodayPupilNames;
use OCA\Learniq\Service\Today\FirstTodayReader;
use OCA\Learniq\Service\Today\TodayContext;
use OCA\Learniq\Service\Today\FirstTodayProbe;
use OCA\Learniq\Service\Today\FirstTodayService;
use OCA\Learniq\Service\Today\TodayTiles;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Service\Today\TodayTiles::class)]
#[CoversClass(\OCA\Learniq\Service\Today\FirstTodayService::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FirstTodayProbe::class)]
#[UsesClass(\OCA\Learniq\Service\Today\RegisterFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\AttendanceFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\PlacementFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\ExamFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayCountFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FirstTodayRules::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FollowUpFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayContext::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorGroupFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorSignals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\FirstTodayHeadReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\FirstTodaySignalSources::class)]
class TodayTilesTest extends TestCase {

	/**
	 * The reader double.
	 *
	 * @var FirstTodayReader&MockObject
	 */
	private FirstTodayReader&MockObject $reader;
	private FirstTodayPupilNames&MockObject $names;

	/**
	 * The head's lists over the doubles of the last service().
	 *
	 * @return FirstTodayHeadReads
	 */
	private function head(): FirstTodayHeadReads {
		return new FirstTodayHeadReads(reader: $this->reader, names: $this->names, logger: new NullLogger());
	}//end head()

	/**
	 * The service for a user of a role at a school kind, on Monday 5 October 2026 at a time.
	 *
	 * @param string $role    The primary role.
	 * @param string $segment The school kind.
	 * @param string $time    `H:i`, Amsterdam.
	 *
	 * @return FirstTodayService
	 */
	private function service(string $role, string $segment, string $time='09:05'): FirstTodayService {
		$roles = $this->createMock(type: DashboardRoleServiceInterface::class);
		$roles->method('resolvePrimaryRole')->willReturn($role);
		$segments = $this->createMock(type: SegmentServiceInterface::class);
		$segments->method('currentSegment')->willReturn($segment);
		$this->reader = $this->createMock(type: FirstTodayReader::class);
		$this->reader->method('contextFor')->willReturnCallback(
			static fn (IUser $user): TodayContext => new TodayContext(
				user: $user,
				now: new DateTimeImmutable('2026-10-05T' . $time . ':00', new DateTimeZone('Europe/Amsterdam'))
			)
		);

		$this->names = $this->createMock(type: FirstTodayPupilNames::class);

		return new FirstTodayService(roles: $roles, segments: $segments, reader: $this->reader, names: $this->names, logger: new NullLogger());
	}//end service()

	/**
	 * A user signed in as daan.
	 *
	 * @return IUser
	 */
	private function daan(): IUser {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('daan');
		return $user;
	}//end daan()

	/**
	 * Meester Daan's tiles: the open register, the parent reports and his conference times; his groups are read once.
	 *
	 * @return void
	 */
	public function testTheGroupTeacherCountsHisRegisterReportsAndConference(): void {
		$service = $this->service(role: 'instructor', segment: 'po', time: '08:40');
		$this->reader->expects(self::once())->method('groupsToday')->with(self::anything(), true)->willReturn(
			[[
				'cohort' => ['id' => 'groep-7', 'name' => 'Groep 7'],
				'sessions' => [['id' => 's-1', 'startsAt' => '2026-10-05T08:30:00+02:00']],
				'records' => ['s-1' => 0],
				'reports' => 2,
			],
			]
		);
		$this->reader->expects(self::once())->method('rows')
			->with('conference-slot', ['teacherId' => 'daan'])
			->willReturn([['teacherId' => 'daan', 'lifecycle' => 'booked'], ['teacherId' => 'daan', 'lifecycle' => 'confirmed']]);

		$answer = $service->tilesFor(user: $this->daan());

		self::assertSame(expected: 'group-teacher', actual: $answer['role']);
		self::assertSame(
			expected: [
				['id' => 'registers-not-filled', 'count' => 1, 'total' => 1],
				['id' => 'parent-reports-waiting', 'count' => 2, 'groups' => 1],
				['id' => 'conference-times', 'count' => 1, 'chosen' => 2, 'total' => 2],
			],
			actual: $answer['tiles']
		);
	}//end testTheGroupTeacherCountsHisRegisterReportsAndConference()

	/**
	 * A subject teacher's marking stack counts hand-ins of his own groups only.
	 *
	 * @return void
	 */
	public function testTheSubjectTeacherCountsHisMarkingStack(): void {
		$service = $this->service(role: 'instructor', segment: 'vo');
		$this->reader->method('groupsToday')->willReturn([['cohort' => ['id' => 'h5a'], 'sessions' => [], 'records' => [], 'reports' => 0]]);
		$this->reader->method('rows')->willReturnCallback(
			static fn (string $schema, array $filters=[]): array => match ($schema . '|' . ($filters['lifecycle'] ?? '')) {
				'assignment|published' => [['id' => 'essay', 'cohortId' => 'h5a'], ['id' => 'other', 'cohortId' => 'h4b']],
				'submission|submitted' => [['assignmentId' => 'essay', 'lifecycle' => 'submitted'], ['assignmentId' => 'other', 'lifecycle' => 'submitted']],
				'submission|late' => [['assignmentId' => 'essay', 'lifecycle' => 'late']],
				default => [],
			}
		);

		$tiles = array_column($service->tilesFor(user: $this->daan())['tiles'], null, 'id');

		self::assertSame(expected: 'subject-teacher', actual: $service->tilesFor(user: $this->daan())['role']);
		self::assertSame(expected: 2, actual: $tiles['submissions-to-mark']['count']);
		self::assertSame(expected: 1, actual: $tiles['submissions-to-mark']['assignments']);
	}//end testTheSubjectTeacherCountsHisMarkingStack()

	/**
	 * The head reads every group: registers filled, cancelled lessons, pupils with three fails and leave to decide.
	 *
	 * @return void
	 */
	public function testTheHeadCountsTheSchool(): void {
		$service = $this->service(role: 'administration-manager', segment: 'po');
		// Groups with marks and reports are read once; the cancelled-lessons tile reads only the lessons.
		$this->reader->expects(self::once())->method('groupsToday')->with(self::anything(), false)->willReturn(
			[
				[
					'cohort' => ['id' => 'h4b', 'programmeYear' => 4, 'learnerIds' => ['yusuf']],
					'sessions' => [['id' => 'a']],
					'records' => ['a' => 27],
					'reports' => 0,
				],
				[
					'cohort' => ['id' => 'h5a', 'programmeYear' => 5, 'learnerIds' => []],
					'sessions' => [['id' => 'b']],
					'records' => ['b' => 0],
					'reports' => 0,
				],
			]
		);
		$this->reader->expects(self::once())->method('sessionsTodayWithCancelled')->willReturn(
			[
				['cohort' => ['id' => 'h4b'], 'sessions' => [['id' => 'a']]],
				['cohort' => ['id' => 'h5a'], 'sessions' => [['id' => 'b', 'lifecycle' => 'cancelled']]],
			]
		);
		$this->reader->method('rows')->willReturnCallback(
			static fn (string $schema): array => match ($schema) {
				'final-grade' => array_fill(0, 3, ['learnerId' => 'yusuf', 'passed' => false]),
				'leave-request' => [['lifecycle' => 'submitted'], ['lifecycle' => 'submitted']],
				default => [],
			}
		);

		$answer = $service->tilesFor(user: $this->daan());

		self::assertSame(expected: 'head', actual: $answer['role']);
		self::assertSame(
			expected: [
				['id' => 'registers-filled-per-group', 'count' => 1, 'total' => 2],
				['id' => 'lessons-cancelled-today', 'count' => 1],
				['id' => 'insufficient-per-year', 'count' => 1, 'perYear' => [4 => 1]],
				['id' => 'leave-to-decide', 'count' => 2],
			],
			actual: $answer['tiles']
		);
	}//end testTheHeadCountsTheSchool()

	/**
	 * A head in secondary education (board vaartveld/LqRoleC, teamleider) counts present pupils, hours without
	 * notice this week, cancelled lessons and pupils with three fails, in that order.
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-jeroen-smits-tiles-on-monday
	 */
	public function testTheHeadOfASecondarySchoolCountsTheTeamLeadersTiles(): void {
		$service = $this->service(role: 'team-lead', segment: 'vo', time: '10:15');
		$this->reader->method('sessionsTodayWithCancelled')->willReturn(
			[['cohort' => ['id' => 'h4b'], 'sessions' => [['id' => 'a'], ['id' => 'b', 'lifecycle' => 'cancelled']]]]
		);
		$this->reader->method('groupsToday')->willReturn(
			[
				[
					'cohort' => ['id' => 'h4b', 'programmeYear' => 4, 'learnerIds' => ['yusuf', 'lisa', 'tim']],
					'sessions' => [['id' => 'a'], ['id' => 'b', 'lifecycle' => 'cancelled']],
					'records' => ['a' => 3],
					'marks' => ['a' => ['yusuf' => ['status' => 'absent-unexcused'], 'lisa' => ['status' => 'present']]],
					'reportRows' => ['tim' => ['reason' => 'ill']],
				],
			]
		);
		$this->reader->method('rows')->willReturnCallback(
			static fn (string $schema): array => match ($schema) {
				'final-grade' => array_fill(0, 3, ['learnerId' => 'yusuf', 'passed' => false]),
				default => [],
			}
		);
		$this->reader->expects(self::once())->method('unexcusedOf')->with(['yusuf', 'lisa', 'tim'])->willReturn(
			[
				['status' => 'absent-unexcused', 'learnerId' => 'yusuf', 'markedAt' => '2026-10-05T08:40:00+02:00'],
				['status' => 'absent-unexcused', 'learnerId' => 'someone-else', 'markedAt' => '2026-10-05T08:40:00+02:00'],
			]
		);

		$answer = $service->tilesFor(user: $this->daan());

		self::assertSame(expected: 'head', actual: $answer['role']);
		self::assertSame(
			expected: ['pupils-present-today', 'unexcused-hours-this-week', 'lessons-cancelled-today', 'insufficient-per-year'],
			actual: array_column($answer['tiles'], 'id')
		);
		self::assertSame(
			expected: ['count' => 1, 'total' => 3, 'reported' => 1, 'unreported' => 1],
			actual: array_diff_key($answer['byTile']['pupilsPresentToday'], ['id' => true])
		);
		self::assertSame(expected: 1, actual: $answer['byTile']['unexcusedHoursThisWeek']['count']);
		self::assertSame(expected: 1, actual: $answer['byTile']['lessonsCancelledToday']['count']);
		self::assertSame(expected: 1, actual: $answer['byTile']['insufficientPerYear']['count']);
	}//end testTheHeadOfASecondarySchoolCountsTheTeamLeadersTiles()

	/**
	 * The intern begeleider counts plans that end within seven days.
	 *
	 * @return void
	 */
	public function testTheCareCoordinatorCountsPlansEnding(): void {
		$service = $this->service(role: 'coordinator', segment: 'po');
		$this->reader->expects(self::never())->method('groupsToday');
		$this->reader->method('rows')->willReturnCallback(
			static fn (string $schema): array => match ($schema) {
				'learning-plan' => [['lifecycle' => 'active', 'nextReviewAt' => '2026-10-09'], ['lifecycle' => 'active', 'nextReviewAt' => '2026-11-30']],
				default => [],
			}
		);

		self::assertSame(
			expected: [
				'role' => 'care-coordinator',
				'tiles' => [['id' => 'plans-ending', 'count' => 1]],
				'byTile' => ['plansEnding' => ['id' => 'plans-ending', 'count' => 1]],
			],
			actual: $service->tilesFor(user: $this->daan())
		);
	}//end testTheCareCoordinatorCountsPlansEnding()

	/**
	 * A role Today has no tiles for reads nothing.
	 *
	 * @return void
	 */
	public function testARoleWithoutTilesReadsNothing(): void {
		$service = $this->service(role: 'learner', segment: 'vo');
		$this->reader->expects(self::never())->method('contextFor');
		$this->reader->expects(self::never())->method('rows');
		$this->reader->expects(self::never())->method('groupsToday');

		$answer = $service->tilesFor(user: $this->daan());
		self::assertSame(expected: [], actual: $answer['tiles']);
		self::assertSame(expected: [], actual: $answer['byTile']);
	}//end testARoleWithoutTilesReadsNothing()

	/**
	 * Pieter Jansen's Mentor view: four tiles over 3HV-B only (board vaartveld/LqRoleB).
	 *
	 * @return void
	 * @spec openspec/specs/dashboard/spec.md#scenario-pieter-jansens-tiles-on-monday
	 */
	public function testTheMentorCountsHerMentorGroupInFourTiles(): void {
		$service = $this->service(role: 'instructor', segment: 'vo', time: '10:15');
		$this->reader->expects(self::once())->method('groupsToday')->with(self::anything(), false)->willReturn(
			[
				[
					'cohort' => ['id' => 'h4b', 'mentorId' => 'daan', 'learnerIds' => ['p1', 'p2', 'p3']],
					'sessions' => [['id' => 's1']],
					'marks' => ['s1' => ['p1' => ['status' => 'absent-unexcused'], 'p2' => ['status' => 'present']]],
					'reportRows' => [],
				],
				['cohort' => ['id' => 'v4c', 'mentorId' => 'sanne', 'learnerIds' => ['q1']], 'sessions' => [], 'marks' => []],
			]
		);
		$this->reader->method('rows')->willReturnCallback(
			static fn (string $schema, array $filters=[]): array => match ([$schema, $filters]) {
				['conference-slot', ['teacherId' => 'daan']] => [['learnerId' => 'p2', 'lifecycle' => 'booked', 'startsAt' => '2026-10-13T16:10:00+02:00']],
				['final-grade', ['current' => true]] => [['learnerId' => 'p2', 'value' => 6.84]],
				['attendance-flag', ['learnerId' => ['p1', 'p2', 'p3']]] => [['learnerId' => 'p3', 'lifecycle' => 'reported']],
				['final-grade', ['learnerId' => ['p1', 'p2', 'p3'], 'current' => true]] => [['learnerId' => 'p2', 'value' => 6.84]],
				default => [],
			}
		);

		$answer = $service->tilesFor(user: $this->daan(), view: 'mentor');

		self::assertSame(expected: 'mentor', actual: $answer['role']);
		self::assertSame(
			expected: [
				['id' => 'present-today', 'count' => 2, 'total' => 3, 'reported' => 0, 'unreported' => 1],
				['id' => 'pupils-with-signal', 'count' => 1, 'total' => 3],
				['id' => 'talks-planned', 'count' => 1, 'total' => 3, 'open' => 2],
				['id' => 'class-average', 'count' => 6.8, 'grades' => 1],
			],
			actual: $answer['tiles']
		);
	}//end testTheMentorCountsHerMentorGroupInFourTiles()

	/**
	 * A mentor who mentors none of her groups counts nothing in each of the four tiles, and reads no rows.
	 *
	 * @return void
	 */
	public function testAMentorWithoutAMentorGroupCountsNothing(): void {
		$service = $this->service(role: 'instructor', segment: 'vo', time: '10:15');
		$this->reader->method('groupsToday')->willReturn(
			[['cohort' => ['id' => 'v4c', 'mentorId' => 'sanne', 'learnerIds' => ['q1']], 'sessions' => [], 'marks' => []]]
		);
		$this->reader->expects(self::never())->method('rows');

		$answer = $service->tilesFor(user: $this->daan(), view: 'mentor');

		self::assertSame(expected: 'mentor', actual: $answer['role']);
		self::assertSame(
			expected: [
				['id' => 'present-today', 'count' => 0, 'total' => 0],
				['id' => 'pupils-with-signal', 'count' => 0, 'total' => 0],
				['id' => 'talks-planned', 'count' => 0, 'total' => 0],
				['id' => 'class-average', 'count' => 0, 'total' => 0],
			],
			actual: $answer['tiles']
		);
	}//end testAMentorWithoutAMentorGroupCountsNothing()

	/**
	 * Every tile is keyed by the camelCase form of its id, which a caption token can name.
	 *
	 * @return void
	 */
	public function testByTileKeysEveryTileInCamelCase(): void {
		$tiles = [];
		foreach (array_merge(array_values(TodayTiles::TILES), ...array_values(array_map('array_values', TodayTiles::TILES_BY_SCHOOL_KIND))) as $ids) {
			foreach ($ids as $id) {
				$tiles[$id] = ['id' => $id, 'count' => 2];
			}
		}

		$keyed = $this->tiles()->byTile(tiles: array_values($tiles));

		self::assertSame(
			expected: [
				'registersNotFilled',
				'parentReportsWaiting',
				'conferenceTimes',
				'submissionsToMark',
				'presentToday',
				'pupilsWithSignal',
				'talksPlanned',
				'classAverage',
				'plansEnding',
				'registersFilledPerGroup',
				'lessonsCancelledToday',
				'insufficientPerYear',
				'leaveToDecide',
				'pupilsPresentToday',
				'unexcusedHoursThisWeek',
			],
			actual: array_keys($keyed)
		);
		foreach (array_keys($keyed) as $key) {
			self::assertMatchesRegularExpression(pattern: '/^[A-Za-z0-9_]+$/', string: $key);
		}

		self::assertSame(expected: ['id' => 'leave-to-decide', 'count' => 2], actual: $keyed['leaveToDecide']);
	}//end testByTileKeysEveryTileInCamelCase()

	/**
	 * A row without an id is left out of the keyed tiles.
	 *
	 * @return void
	 */
	public function testByTileSkipsARowWithoutAnId(): void {
		self::assertSame(expected: [], actual: $this->tiles()->byTile(tiles: [['count' => 3], ['id' => '', 'count' => 1]]));
	}//end testByTileSkipsARowWithoutAnId()

	/**
	 * Tiles over a reader and a probe that are never asked: byTile() reads nothing.
	 *
	 * @return TodayTiles
	 */
	private function tiles(): TodayTiles {
		$reader = $this->createMock(type: FirstTodayReader::class);
		$reader->expects(self::never())->method('rows');

		return new TodayTiles(reader: $reader, probe: new FirstTodayProbe(reader: $reader));
	}//end tiles()

	/**
	 * A failed read answers null, so the controller can say so.
	 *
	 * @return void
	 */
	public function testAFailedReadAnswersNull(): void {
		$service = $this->service(role: 'administration-manager', segment: 'vo');
		$this->reader->method('groupsToday')->willThrowException(new RuntimeException('down'));

		self::assertNull(actual: $service->tilesFor(user: $this->daan()));
	}//end testAFailedReadAnswersNull()

	/**
	 * The BPV hours per company read her own placements and the submitted weeks, and nothing more without placements.
	 *
	 * @return void
	 */
	public function testHoursPerCompanyReadsHerPlacementsAndTheSubmittedWeeks(): void {
		$service = $this->service(role: 'instructor', segment: 'mbo');
		$this->reader->method('rows')->willReturnCallback(
			static fn (string $schema, array $filters=[]): array => match ([$schema, $filters]) {
				['bpv-placement', ['schoolCoachId' => 'daan']] => [
					['id' => 'p-1', 'schoolCoachId' => 'daan', 'trainingCompanyName' => 'Van Dijk Machinebouw'],
				],
				['bpv-hour-week', ['lifecycle' => 'submitted']] => [
					[
						'bpvPlacementId' => 'p-1',
						'isoWeek' => '2026-W40',
						'hoursSubmitted' => 24,
						'submittedAt' => '2026-10-02T17:00:00+02:00',
						'lifecycle' => 'submitted',
					],
				],
				default => [],
			}
		);

		$answer = $this->head()->hoursPerCompanyFor(user: $this->daan());

		self::assertSame(expected: ['Van Dijk Machinebouw'], actual: array_column($answer['companies'], 'company'));
		self::assertSame(expected: 24.0, actual: $answer['companies'][0]['hours']);
	}//end testHoursPerCompanyReadsHerPlacementsAndTheSubmittedWeeks()

	/**
	 * A teacher who coaches no placement reads no hour weeks; a failed read answers null.
	 *
	 * @return void
	 */
	public function testHoursPerCompanyWithoutPlacementsOrAFailedRead(): void {
		$service = $this->service(role: 'instructor', segment: 'mbo');
		$this->reader->expects(self::once())->method('rows')->with('bpv-placement', ['schoolCoachId' => 'daan'])->willReturn([]);

		self::assertSame(expected: ['companies' => []], actual: $this->head()->hoursPerCompanyFor(user: $this->daan()));

		$failing = $this->service(role: 'instructor', segment: 'mbo');
		$this->reader->method('rows')->willThrowException(new RuntimeException('down'));
		self::assertNull(actual: $this->head()->hoursPerCompanyFor(user: $this->daan()));
	}//end testHoursPerCompanyWithoutPlacementsOrAFailedRead()
}//end class
