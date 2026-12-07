<?php

/**
 * Learniq SubjectStandingReader and the componentLabel copy, unit tests.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ReadableCopies;
use OCA\Learniq\Service\SubjectStandingReader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The roll-up's reads for the pupil's subject page (vaartveld/Detail).
 */
#[CoversClass(SubjectStandingReader::class)]
#[CoversClass(ReadableCopies::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
#[UsesClass(\OCA\Learniq\Grading\NextMarkEffect::class)]
#[UsesClass(\OCA\Learniq\Grading\SubjectStanding::class)]
class SubjectStandingReaderTest extends TestCase {

	private const PLAN = [
		'id' => 'plan-wiskunde',
		'formula' => 'weighted-average',
		'components' => [
			['componentId' => 'so-h1', 'label' => 'SO hoofdstuk 1', 'weight' => 1],
			['componentId' => 'toets-h12', 'label' => 'Toets hoofdstuk 1 en 2', 'weight' => 3],
			['componentId' => 'so-h3', 'label' => 'SO hoofdstuk 3', 'weight' => 1],
			['componentId' => 'toets-h34', 'label' => 'Toets hoofdstuk 3 en 4', 'weight' => 3],
		],
		'passRules' => [['componentId' => null, 'minValue' => 5.5]],
	];

	/**
	 * Saved objects.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * An object service over a fixed store.
	 *
	 * @return ObjectService
	 */
	private function objects(): ObjectService {
		$store = [
			'curriculum-plan' => [self::PLAN],
			'assignment' => [
				// Another group's sitting of the same test is not hers.
				['id' => 'a-other', 'courseId' => 'course-wa', 'cohortId' => 'group-other', 'curriculumPlanComponentId' => 'toets-h34', 'dueAt' => '2026-11-03T08:30:00+01:00'],
				['id' => 'a-hers', 'courseId' => 'course-wa', 'cohortId' => 'group-h4b', 'curriculumPlanComponentId' => 'toets-h34', 'dueAt' => '2026-11-10T08:30:00+01:00'],
			],
			'final-grade' => [
				['id' => 'fg-last-year', 'learnerId' => 'noor', 'courseId' => 'course-wa', 'curriculumPlanId' => 'plan-old', 'current' => true],
				['id' => 'fg-now', 'learnerId' => 'noor', 'courseId' => 'course-wa', 'curriculumPlanId' => 'plan-wiskunde', 'current' => true],
			],
		];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($store): array {
				$rows = ($store[$config['filters']['schema']] ?? []);
				if (isset($config['ids']) === true) {
					return array_values(array_filter($rows, static fn (array $row): bool => in_array($row['id'], $config['ids'], true)));
				}

				return $rows;
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				$this->saved[] = $object;
				return new ObjectEntity();
			}
		);
		return $objects;
	}//end objects()

	/**
	 * The board's Wiskunde A: the next test is her group's sitting of toets-h34.
	 *
	 * @return void
	 */
	public function testTheFieldsNameHerGroupsNextTest(): void {
		$finalGrade = [
			'curriculumPlanId' => 'plan-wiskunde',
			'courseId' => 'course-wa',
			'breakdown' => ['components' => [
				'so-h1' => ['value' => 6.1, 'weight' => 1.0],
				'toets-h12' => ['value' => 4.7, 'weight' => 3.0],
				'so-h3' => ['value' => 5.8, 'weight' => 1.0],
			]],
		];

		$fields = (new SubjectStandingReader(objectService: $this->objects()))->fields(finalGrade: $finalGrade, cohortId: 'group-h4b');

		self::assertTrue($fields['current']);
		self::assertSame('Toets hoofdstuk 3 en 4', $fields['nextTestName']);
		self::assertSame('2026-11-10T08:30:00+01:00', $fields['nextTestDueAt']);
		self::assertSame(6.0, $fields['markNeeded']);
	}//end testTheFieldsNameHerGroupsNextTest()

	/**
	 * A plan that is gone gives empty fields, still current.
	 *
	 * @return void
	 */
	public function testAMissingPlanGivesNoStanding(): void {
		$fields = (new SubjectStandingReader(objectService: $this->objects()))->fields(finalGrade: ['curriculumPlanId' => 'plan-gone'], cohortId: null);

		self::assertTrue($fields['current']);
		self::assertNull($fields['nextTestName']);
	}//end testAMissingPlanGivesNoStanding()

	/**
	 * Last year's final grade of the same course stops being current.
	 *
	 * @return void
	 */
	public function testOlderFinalGradesAreNoLongerCurrent(): void {
		(new SubjectStandingReader(objectService: $this->objects()))->retireOthers(learnerId: 'noor', courseId: 'course-wa', curriculumPlanId: 'plan-wiskunde');

		self::assertCount(1, $this->saved);
		self::assertSame('fg-last-year', $this->saved[0]['id']);
		self::assertFalse($this->saved[0]['current']);
	}//end testOlderFinalGradesAreNoLongerCurrent()

	/**
	 * A grade's test name is the plan component's label.
	 *
	 * @return void
	 */
	public function testAGradeCopiesItsTestName(): void {
		$copies = new ReadableCopies(objectService: $this->objects(), users: $this->createMock(IUserManager::class));

		$row = $copies->derive(slug: 'grade-entry', row: ['curriculumPlanId' => 'plan-wiskunde', 'componentId' => 'so-h3']);
		self::assertSame('SO hoofdstuk 3', $row['componentLabel']);
		$row = $copies->derive(slug: 'grade-entry', row: ['curriculumPlanId' => 'plan-wiskunde', 'componentId' => 'unknown']);
		self::assertNull($row['componentLabel']);
	}//end testAGradeCopiesItsTestName()
}//end class
