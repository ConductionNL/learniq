<?php

/**
 * ContactHoursReader: the register reads behind the contact hours report.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md#requirement-a-coordinator-compares-owed-given-and-attended-contact-hours
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\Calendar\SchoolYear;
use OCA\Learniq\Service\ContactHoursReader;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Filters, id reads, row normalisation and the swallowed read failure.
 */
#[CoversClass(\OCA\Learniq\Service\ContactHoursReader::class)]
#[UsesClass(\OCA\Learniq\Service\Calendar\SchoolYear::class)]
class ContactHoursReaderTest extends TestCase {

	/**
	 * Every findAll call: [config, rbac].
	 *
	 * @var list<array{0: array<string,mixed>, 1: bool}>
	 */
	private array $calls = [];

	/**
	 * A reader whose register answers per schema from the given rows.
	 *
	 * @param array<string, array<int|string, mixed>> $bySchema Rows per schema slug (arrays or entities),
	 *                                                       or per school year for the cohort reads.
	 *
	 * @return ContactHoursReader
	 */
	private function reader(array $bySchema): ContactHoursReader {
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true) use ($bySchema): array {
				$this->calls[] = [$config, $_rbac];
				$schema = (string)$config['filters']['schema'];
				$rows = ($bySchema[$schema] ?? []);
				if (isset($config['filters']['academicYear']) === true && isset($rows[$config['filters']['academicYear']]) === true) {
					return $rows[$config['filters']['academicYear']];
				}

				return $rows;
			}
		);

		return new ContactHoursReader(objectService: $objectService, schoolYear: new SchoolYear());
	}//end reader()

	/**
	 * One asked-for group is read by id, unfiltered by year.
	 *
	 * @return void
	 */
	public function testOneCohortIsReadById(): void {
		$reader = $this->reader(bySchema: ['cohort' => [['id' => 'mv2a', 'academicYear' => '2020-2021']]]);

		$result = $reader->cohorts(from: '2026-09-01', to: '2026-12-01', cohortId: 'mv2a');

		self::assertSame(expected: [['id' => 'mv2a', 'academicYear' => '2020-2021']], actual: $result);
		self::assertCount(expectedCount: 1, haystack: $this->calls);
		self::assertSame(
			expected: ['filters' => ['register' => 'learniq', 'schema' => 'cohort'], 'ids' => ['mv2a']],
			actual: $this->calls[0][0]
		);
		self::assertFalse(condition: $this->calls[0][1]);
	}//end testOneCohortIsReadById()

	/**
	 * A window spanning two school years reads both, keeps only rows of the
	 * year asked, drops rows without id, and reads entities as arrays.
	 *
	 * @return void
	 */
	public function testAWindowReadsEachSchoolYearAndKeepsMatchingGroups(): void {
		$reader = $this->reader(
			bySchema: [
				'cohort' => [
					'2025-2026' => [
						['id' => 'a', 'academicYear' => '2025-2026'],
						['id' => 'stray', 'academicYear' => '2024-2025'],
						['academicYear' => '2025-2026'],
					],
					'2026-2027' => [
						OrEntityFactory::make(data: ['academicYear' => '2026-2027', 'name' => 'B'], uuid: 'b'),
						['id' => 'c', 'academicYear' => '2026-2027', 'name' => 'C'],
						'not-a-row',
					],
				],
			]
		);

		$result = $reader->cohorts(from: '2026-06-01', to: '2026-09-15', cohortId: '');

		self::assertSame(expected: ['a', 'b', 'c'], actual: array_column($result, 'id'));
		self::assertSame(expected: 'B', actual: $result[1]['name']);
		self::assertSame(
			expected: [
				['register' => 'learniq', 'schema' => 'cohort', 'academicYear' => '2025-2026'],
				['register' => 'learniq', 'schema' => 'cohort', 'academicYear' => '2026-2027'],
			],
			actual: array_map(static fn (array $call): array => $call[0]['filters'], $this->calls)
		);
		self::assertArrayNotHasKey(key: 'ids', array: $this->calls[0][0]);
	}//end testAWindowReadsEachSchoolYearAndKeepsMatchingGroups()

	/**
	 * A window inside one school year reads it once; a null id means all groups.
	 *
	 * @return void
	 */
	public function testAWindowInOneYearReadsItOnce(): void {
		$reader = $this->reader(bySchema: ['cohort' => ['2026-2027' => [['id' => 'c', 'academicYear' => '2026-2027']]]]);

		$result = $reader->cohorts(from: '2026-09-01', to: '2027-03-01', cohortId: null);

		self::assertSame(expected: [['id' => 'c', 'academicYear' => '2026-2027']], actual: $result);
		self::assertCount(expectedCount: 1, haystack: $this->calls);
	}//end testAWindowInOneYearReadsItOnce()

	/**
	 * Course names by id, falling back to the code, dropping id-less rows.
	 *
	 * @return void
	 */
	public function testCourseNamesFallBackToTheCode(): void {
		$reader = $this->reader(
			bySchema: [
				'course' => [
					['id' => 'eng', 'name' => 'Engels', 'code' => 'ENG'],
					['id' => 'mkt', 'code' => 'MKT'],
					['id' => 'none'],
					['name' => 'Orphan'],
				],
			]
		);

		self::assertSame(expected: ['eng' => 'Engels', 'mkt' => 'MKT', 'none' => ''], actual: $reader->courseNames());
		self::assertSame(expected: ['filters' => ['register' => 'learniq', 'schema' => 'course']], actual: $this->calls[0][0]);
	}//end testCourseNamesFallBackToTheCode()

	/**
	 * Report periods are filtered on the school year, also client-side.
	 *
	 * @return void
	 */
	public function testReportPeriodsKeepOnlyTheYearAsked(): void {
		$reader = $this->reader(
			bySchema: [
				'report-period' => [
					['periodCode' => '1', 'academicYear' => '2026-2027'],
					['periodCode' => 'x', 'academicYear' => '2025-2026'],
					['periodCode' => 'y'],
					['periodCode' => '2', 'academicYear' => '2026-2027'],
				],
			]
		);

		self::assertSame(expected: ['1', '2'], actual: array_column($reader->reportPeriods(academicYear: '2026-2027'), 'periodCode'));
		self::assertSame(
			expected: ['register' => 'learniq', 'schema' => 'report-period', 'academicYear' => '2026-2027'],
			actual: $this->calls[0][0]['filters']
		);
	}//end testReportPeriodsKeepOnlyTheYearAsked()

	/**
	 * Attendance is filtered on the group, also client-side.
	 *
	 * @return void
	 */
	public function testAttendanceKeepsOnlyTheGroupAsked(): void {
		$reader = $this->reader(
			bySchema: [
				'attendance-record' => [
					['id' => 'r1', 'cohortId' => 'mv2a'],
					['id' => 'r2', 'cohortId' => 'other'],
					['id' => 'r3'],
					['id' => 'r4', 'cohortId' => 'mv2a'],
				],
			]
		);

		self::assertSame(expected: ['r1', 'r4'], actual: array_column($reader->attendance(cohortId: 'mv2a'), 'id'));
		self::assertSame(expected: ['register' => 'learniq', 'schema' => 'attendance-record', 'cohortId' => 'mv2a'], actual: $this->calls[0][0]['filters']);
	}//end testAttendanceKeepsOnlyTheGroupAsked()

	/**
	 * A failing register read is an empty answer, not an error.
	 *
	 * @return void
	 */
	public function testAFailingReadIsEmpty(): void {
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('findAll')->willThrowException(new RuntimeException('down'));
		$reader = new ContactHoursReader(objectService: $objectService);

		self::assertSame(expected: [], actual: $reader->courseNames());
		self::assertSame(expected: [], actual: $reader->attendance(cohortId: 'mv2a'));
		self::assertSame(expected: [], actual: $reader->cohorts(from: '2026-09-01', to: '2026-10-01', cohortId: 'mv2a'));
	}//end testAFailingReadIsEmpty()
}//end class
