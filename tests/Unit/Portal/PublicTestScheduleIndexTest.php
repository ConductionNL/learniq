<?php

/**
 * Unit tests for PublicTestScheduleIndex.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-school-offers-its-portal-an-index-of-its-public-courses-programmes-and-school-days
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PublicIndexReads;
use OCA\Learniq\Portal\PublicTestScheduleIndex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The test schedule items at their edges: no day, no class programme, no single weight.
 */
#[CoversClass(\OCA\Learniq\Portal\PublicTestScheduleIndex::class)]
#[UsesClass(\OCA\Learniq\Portal\ScheduleDateText::class)]
class PublicTestScheduleIndexTest extends TestCase {

	/**
	 * The index over the given rows per schema.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows Rows per schema.
	 * @param TestCase                                        $test The test that builds the double.
	 *
	 * @return PublicTestScheduleIndex
	 */
	private static function index(array $rows, TestCase $test): PublicTestScheduleIndex {
		$reads = $test->createMock(PublicIndexReads::class);
		$reads->method('rows')->willReturnCallback(static fn (string $schema): array => ($rows[$schema] ?? []));
		$reads->method('idOf')->willReturnCallback(static fn (array $row): string => (string)($row['id'] ?? ''));
		$reads->method('word')->willReturnCallback(static fn (string $text): string => $text);

		return new PublicTestScheduleIndex($reads);
	}//end index()

	/**
	 * A sitting without a day is left out; one without an assessment has no
	 * subject and no weight; a class without a programme names no group; a
	 * component two plans weigh has no single weight.
	 *
	 * @return void
	 */
	public function testItemsAtTheirEdges(): void {
		$rows = [
			'exam-period' => [
				['id' => 'p1', 'name' => 'Toetsweek 2', 'public' => true, 'lifecycle' => 'published', 'startsOn' => '2027-01-11', 'endsOn' => '2027-01-15'],
			],
			'exam-sitting' => [
				['id' => 's-noday', 'examPeriodId' => 'p1', 'startsAt' => '2027'],
				['id' => 's-bare', 'examPeriodId' => 'p1', 'startsAt' => '2027-01-11T08:30:00+01:00', 'cohortIds' => ['c-loose']],
				['id' => 's-two', 'examPeriodId' => 'p1', 'startsAt' => '2027-01-12T08:30:00+01:00', 'assessmentId' => 'a-1'],
				['id' => 's-nocomp', 'examPeriodId' => 'p1', 'startsAt' => '2027-01-13T08:30:00+01:00', 'assessmentId' => 'a-2'],
			],
			'exam' => [
				['id' => 'a-1', 'courseId' => 'course-1', 'curriculumPlanComponentId' => 'comp-1'],
				['id' => 'a-2', 'courseId' => 'course-1'],
			],
			'course' => [['id' => 'course-1', 'name' => 'Wiskunde']],
			'cohort' => [['id' => 'c-loose']],
			'curriculum-plan' => [
				['id' => 'plan-a', 'requiredCourseIds' => ['course-1'], 'components' => [['componentId' => 'comp-1', 'weight' => 2]]],
				['id' => 'plan-b', 'requiredCourseIds' => ['course-1'], 'components' => [['componentId' => 'comp-1', 'weight' => 3]]],
			],
		];

		$items = self::index($rows, $this)->items('', '2027-01-01');

		self::assertSame(['test:s-bare', 'test:s-two', 'test:s-nocomp'], array_column($items, 'id'));
		self::assertSame('', $items[0]['title']);
		self::assertSame([], $items[0]['groups']);
		self::assertSame('Wiskunde', $items[1]['title']);
		foreach ($items as $item) {
			self::assertArrayNotHasKey('weight', $item, $item['id']);
		}
	}//end testItemsAtTheirEdges()
}//end class
