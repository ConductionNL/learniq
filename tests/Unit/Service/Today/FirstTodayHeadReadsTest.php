<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * Copyright (C) 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Learniq\Service\Today\FirstTodayHeadReads;
use OCA\Learniq\Service\Today\FirstTodayPupilNames;
use OCA\Learniq\Service\Today\FirstTodayReader;
use OCA\Learniq\Service\Today\TodayContext;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The reads behind the head cards of Today: each answers rows, or null with a logged error when a read throws.
 *
 * @spec openspec/specs/dashboard/spec.md
 */
class FirstTodayHeadReadsTest extends TestCase {

	private FirstTodayReader&MockObject $reader;

	private FirstTodayPupilNames&MockObject $names;

	private LoggerInterface&MockObject $logger;

	private FirstTodayHeadReads $reads;

	/**
	 * Build the reads over a reader that resolves the context of Monday 5 October 2026.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader = $this->createMock(type: FirstTodayReader::class);
		$this->names  = $this->createMock(type: FirstTodayPupilNames::class);
		$this->logger = $this->createMock(type: LoggerInterface::class);
		$this->reader->method('contextFor')->willReturnCallback(
			static fn (IUser $user): TodayContext => new TodayContext(
				user: $user,
				now: new DateTimeImmutable('2026-10-05T08:40:00', new DateTimeZone('Europe/Amsterdam'))
			)
		);
		$this->reads = new FirstTodayHeadReads(reader: $this->reader, names: $this->names, logger: $this->logger);
	}//end setUp()

	/**
	 * A user called daan.
	 *
	 * @return IUser
	 */
	private function user(): IUser {
		$user = $this->createStub(type: IUser::class);
		$user->method('getUID')->willReturn('daan');

		return $user;
	}//end user()

	/**
	 * A translator that returns its text with the placeholders filled.
	 *
	 * @return IL10N
	 */
	private function words(): IL10N {
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $other, int $count): string => str_replace('%n', (string)$count, ($count === 1 ? $one : $other))
		);
		$l10n->method('getLocaleCode')->willReturn('nl_NL');

		return $l10n;
	}//end words()

	/**
	 * A mentor without placements has no BPV companies, and no placement hours are read.
	 *
	 * @return void
	 */
	public function testHoursPerCompanyWithoutPlacementsIsAnEmptyList(): void {
		$this->reader->expects(self::once())->method('rows')->with('bpv-placement', ['schoolCoachId' => 'daan'])->willReturn([]);

		self::assertSame(['companies' => []], $this->reads->hoursPerCompanyFor(user: $this->user()));
	}//end testHoursPerCompanyWithoutPlacementsIsAnEmptyList()

	/**
	 * Placements make the reads also fetch the submitted hour weeks.
	 *
	 * @return void
	 */
	public function testHoursPerCompanyReadsTheSubmittedWeeksOfThePlacements(): void {
		$schemas = [];
		$this->reader->method('rows')->willReturnCallback(
			static function (string $schema, array $filters=[]) use (&$schemas): array {
				$schemas[$schema] = $filters;

				return ($schema === 'bpv-placement') ? [['id' => 'p1', 'schoolCoachId' => 'daan']] : [];
			}
		);

		$result = $this->reads->hoursPerCompanyFor(user: $this->user());

		self::assertIsArray($result);
		self::assertArrayHasKey('companies', $result);
		self::assertSame(['lifecycle' => 'submitted'], $schemas['bpv-hour-week']);
	}//end testHoursPerCompanyReadsTheSubmittedWeeksOfThePlacements()

	/**
	 * A read that throws answers null and logs the failure with the reason.
	 *
	 * @return void
	 */
	public function testAFailingReadAnswersNullAndLogsTheReason(): void {
		$this->reader->method('rows')->willThrowException(new \RuntimeException('register down'));
		$this->logger->expects(self::once())->method('error')->with(
			self::stringContains('The BPV hours on Today could not be read'),
			self::callback(static fn (array $context): bool => $context['msg'] === 'register down')
		);

		self::assertNull($this->reads->hoursPerCompanyFor(user: $this->user()));
	}//end testAFailingReadAnswersNullAndLogsTheReason()

	/**
	 * The to-report card reads the open flags and answers null when the pupil names cannot be read.
	 *
	 * @return void
	 */
	public function testToReportAsksForTheNamesOfThePupilsWithAnOpenFlag(): void {
		$this->reader->method('rows')->with('attendance-flag', ['lifecycle' => ['open', 'in-handling']])->willReturn(
			[['learnerId' => 'pupil-1'], ['learnerId' => 'pupil-2']]
		);
		$this->reader->method('staffByUser')->willReturn([]);
		$this->names->expects(self::once())->method('pupilNamesByUser')->with(['pupil-1', 'pupil-2'])->willThrowException(new \RuntimeException('no names'));
		$this->logger->expects(self::once())->method('error');

		self::assertNull($this->reads->toReportFor(user: $this->user(), l10n: $this->words()));
	}//end testToReportAsksForTheNamesOfThePupilsWithAnOpenFlag()

	/**
	 * With no open flags the to-report card has rows from an empty list.
	 *
	 * @return void
	 */
	public function testToReportWithoutFlagsAnswersAnArray(): void {
		$this->reader->method('rows')->willReturn([]);
		$this->reader->method('staffByUser')->willReturn([]);
		$this->names->method('pupilNamesByUser')->willReturn([]);

		self::assertIsArray($this->reads->toReportFor(user: $this->user(), l10n: $this->words()));
	}//end testToReportWithoutFlagsAnswersAnArray()

	/**
	 * The dropped-lessons card passes the dropped groups and the staff to its rows, and logs a failure.
	 *
	 * @return void
	 */
	public function testDroppedForReadsTheGroupsDroppedToday(): void {
		$this->reader->expects(self::once())->method('droppedGroupsToday')->willReturn([]);
		$this->reader->method('staffByUser')->willReturn([]);

		self::assertIsArray($this->reads->droppedFor(user: $this->user(), l10n: $this->words()));
	}//end testDroppedForReadsTheGroupsDroppedToday()

	/**
	 * A failing dropped-lessons read answers null.
	 *
	 * @return void
	 */
	public function testDroppedForAnswersNullWhenTheReadFails(): void {
		$this->reader->method('droppedGroupsToday')->willThrowException(new \RuntimeException('boom'));
		$this->logger->expects(self::once())->method('error')->with(self::stringContains('The lessons cancelled today could not be read'));

		self::assertNull($this->reads->droppedFor(user: $this->user(), l10n: $this->words()));
	}//end testDroppedForAnswersNullWhenTheReadFails()

	/**
	 * The mentor-group day looks up the subject teachers of each group's cohort and the profiles of its pupils once.
	 *
	 * @return void
	 */
	public function testGroupDayReadsTheTeachersAndProfilesOfTheMentorGroups(): void {
		$this->reader->method('mentorGroupsToday')->willReturn(
			[['cohort' => ['id' => 'k1', 'learnerIds' => ['a', 'b', '', 7]], 'lessons' => []],
				['cohort' => ['uuid' => 'k2', 'learnerIds' => ['b', 'c']], 'lessons' => []]]
		);
		$cohorts = [];
		$this->reader->method('subjectTeachersOf')->willReturnCallback(
			static function (string $cohortId) use (&$cohorts): array {
				$cohorts[] = $cohortId;

				return [];
			}
		);
		$this->reader->expects(self::once())->method('profilesOf')->with(['a', 'b', 'c'])->willReturn([]);

		self::assertIsArray($this->reads->groupDayFor(user: $this->user(), l10n: $this->words()));
		self::assertSame(['k1', 'k2'], $cohorts);
	}//end testGroupDayReadsTheTeachersAndProfilesOfTheMentorGroups()

	/**
	 * The per-year overview asks for no grades when the mentor has no pupils.
	 *
	 * @return void
	 */
	public function testPerYearWithoutPupilsReadsNoGrades(): void {
		$schemas = [];
		$this->reader->method('rows')->willReturnCallback(
			static function (string $schema) use (&$schemas): array {
				$schemas[] = $schema;

				return [];
			}
		);
		$this->reader->method('unexcusedOf')->willReturn([]);

		$this->reads->perYearFor(user: $this->user(), l10n: $this->words());

		self::assertNotContains('final-grade', $schemas);
	}//end testPerYearWithoutPupilsReadsNoGrades()
}//end class
