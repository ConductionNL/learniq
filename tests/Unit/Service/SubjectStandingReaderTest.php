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
use Psr\Log\LoggerInterface;
use RuntimeException;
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
	 * @spec   openspec/specs/grading/spec.md#scenario-last-years-final-grade-is-not-current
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

	/**
	 * An object service over an arbitrary store; `ids` are ignored so a row with
	 * another id can come back, as OpenRegister may answer.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $store Rows per schema.
	 *
	 * @return ObjectService
	 */
	private function looseObjects(array $store): ObjectService {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => ($store[$config['filters']['schema']] ?? [])
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				$this->saved[] = $object;
				return new ObjectEntity();
			}
		);
		return $objects;
	}//end looseObjects()

	/**
	 * An object service whose every read fails.
	 *
	 * @return ObjectService
	 */
	private function failingObjects(): ObjectService {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('database gone'));
		$objects->expects($this->never())->method('saveObject');
		return $objects;
	}//end failingObjects()

	/**
	 * A logger that expects exactly one warning carrying this error.
	 *
	 * @param string $prefix The start of the logged message.
	 *
	 * @return LoggerInterface
	 */
	private function warnedOnce(string $prefix): LoggerInterface {
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringStartsWith(prefix: $prefix),
			['error' => 'database gone']
		);
		return $logger;
	}//end warnedOnce()

	/**
	 * Stamping merges the standing fields into the final grade, using the
	 * entry's group to pick her sitting.
	 *
	 * @return void
	 */
	public function testStampAddsTheFieldsForTheEntrysGroup(): void {
		$finalGrade = [
			'id' => 'fg-now',
			'curriculumPlanId' => 'plan-wiskunde',
			'courseId' => 'course-wa',
			'breakdown' => ['components' => ['so-h1' => ['value' => 6.1, 'weight' => 1.0]]],
		];

		$stamped = (new SubjectStandingReader(objectService: $this->objects()))->stamp(finalGrade: $finalGrade, entry: ['cohortId' => 'group-h4b']);

		$this->assertSame(expected: 'fg-now', actual: $stamped['id']);
		$this->assertTrue(condition: $stamped['current']);
		$this->assertSame(expected: 'Toets hoofdstuk 1 en 2', actual: $stamped['nextTestName']);
	}//end testStampAddsTheFieldsForTheEntrysGroup()

	/**
	 * An entry with an empty group counts as no group: every sitting is a
	 * candidate and the earliest one wins.
	 *
	 * @return void
	 */
	public function testStampTreatsAnEmptyGroupAsNoGroup(): void {
		$finalGrade = [
			'curriculumPlanId' => 'plan-wiskunde',
			'courseId' => 'course-wa',
			'breakdown' => ['components' => [
				'so-h1' => ['value' => 6.1, 'weight' => 1.0],
				'toets-h12' => ['value' => 4.7, 'weight' => 3.0],
				'so-h3' => ['value' => 5.8, 'weight' => 1.0],
			]],
		];

		$stamped = (new SubjectStandingReader(objectService: $this->objects()))->stamp(finalGrade: $finalGrade, entry: ['cohortId' => '']);

		$this->assertSame(expected: '2026-11-03T08:30:00+01:00', actual: $stamped['nextTestDueAt']);
	}//end testStampTreatsAnEmptyGroupAsNoGroup()

	/**
	 * A read that fails leaves the final grade as it was and logs why.
	 *
	 * @return void
	 */
	public function testStampReturnsTheGradeUnchangedWhenTheReadFails(): void {
		$finalGrade = ['curriculumPlanId' => 'plan-wiskunde', 'value' => 6.2];
		$reader = new SubjectStandingReader(
			objectService: $this->failingObjects(),
			logger: $this->warnedOnce(prefix: '[SubjectStandingReader] Could not work out')
		);

		$this->assertSame(expected: $finalGrade, actual: $reader->stamp(finalGrade: $finalGrade, entry: ['cohortId' => 42]));
	}//end testStampReturnsTheGradeUnchangedWhenTheReadFails()

	/**
	 * The quiet retire does the same writes as retireOthers().
	 *
	 * @return void
	 */
	public function testRetireOthersQuietlyRetiresTheOlderGrade(): void {
		$reader = new SubjectStandingReader(objectService: $this->objects());
		$reader->retireOthersQuietly(learnerId: 'noor', courseId: 'course-wa', curriculumPlanId: 'plan-wiskunde');

		$this->assertSame(expected: ['fg-last-year'], actual: array_column($this->saved, 'id'));
	}//end testRetireOthersQuietlyRetiresTheOlderGrade()

	/**
	 * The quiet retire logs a failed read instead of throwing.
	 *
	 * @return void
	 */
	public function testRetireOthersQuietlyLogsAFailure(): void {
		$reader = new SubjectStandingReader(
			objectService: $this->failingObjects(),
			logger: $this->warnedOnce(prefix: '[SubjectStandingReader] Could not mark older final grades')
		);

		$reader->retireOthersQuietly(learnerId: 'noor', courseId: 'course-wa', curriculumPlanId: 'plan-wiskunde');
	}//end testRetireOthersQuietlyLogsAFailure()

	/**
	 * Without a course there is nothing to retire and nothing is read.
	 *
	 * @return void
	 */
	public function testRetireOthersWithoutACourseReadsNothing(): void {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->expects($this->never())->method('findAll');
		$objects->expects($this->never())->method('saveObject');
		$reader = new SubjectStandingReader(objectService: $objects);

		$reader->retireOthers(learnerId: 'noor', courseId: null, curriculumPlanId: 'plan-wiskunde');
		$reader->retireOthers(learnerId: 'noor', courseId: '', curriculumPlanId: 'plan-wiskunde');
	}//end testRetireOthersWithoutACourseReadsNothing()

	/**
	 * A grade already not current is left alone, and a row of another learner
	 * that OpenRegister returned anyway is not touched.
	 *
	 * @return void
	 */
	public function testRetireOthersSkipsRetiredAndForeignRows(): void {
		$store = ['final-grade' => [
			['id' => 'fg-retired', 'learnerId' => 'noor', 'courseId' => 'course-wa', 'curriculumPlanId' => 'plan-old', 'current' => false],
			['id' => 'fg-sam', 'learnerId' => 'sam', 'courseId' => 'course-wa', 'curriculumPlanId' => 'plan-old', 'current' => true],
			['id' => 'fg-older', 'learnerId' => 'noor', 'courseId' => 'course-wa', 'curriculumPlanId' => 'plan-older'],
		]];

		$reader = new SubjectStandingReader(objectService: $this->looseObjects(store: $store));
		$reader->retireOthers(learnerId: 'noor', courseId: 'course-wa', curriculumPlanId: 'plan-wiskunde');

		$this->assertSame(expected: ['fg-older'], actual: array_column($this->saved, 'id'));
		$this->assertFalse(condition: $this->saved[0]['current']);
	}//end testRetireOthersSkipsRetiredAndForeignRows()

	/**
	 * componentLabel() answers the plan's label for the component, or null.
	 *
	 * @return void
	 */
	public function testComponentLabel(): void {
		$plan = ['id' => 'plan-x', 'components' => [
			'not-a-component',
			['componentId' => 'blank', 'label' => '   '],
			['componentId' => 'so-1', 'label' => '  SO 1 '],
		]];
		$reader = new SubjectStandingReader(objectService: $this->looseObjects(store: ['curriculum-plan' => [$plan]]));

		$this->assertSame(expected: 'SO 1', actual: $reader->componentLabel(planId: 'plan-x', componentId: 'so-1'));
		$this->assertNull(actual: $reader->componentLabel(planId: 'plan-x', componentId: 'blank'));
		$this->assertNull(actual: $reader->componentLabel(planId: 'plan-x', componentId: 'absent'));
	}//end testComponentLabel()

	/**
	 * componentLabel() reads nothing for an id that is not a usable string.
	 *
	 * @return void
	 */
	public function testComponentLabelOfUnusableIdsReadsNothing(): void {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->expects($this->never())->method('findAll');
		$reader = new SubjectStandingReader(objectService: $objects);

		$this->assertNull(actual: $reader->componentLabel(planId: 42, componentId: 'so-1'));
		$this->assertNull(actual: $reader->componentLabel(planId: 'plan-x', componentId: null));
		$this->assertNull(actual: $reader->componentLabel(planId: 'plan-x', componentId: ''));
	}//end testComponentLabelOfUnusableIdsReadsNothing()

	/**
	 * A final grade without a plan id reads nothing and gets empty fields.
	 *
	 * @return void
	 */
	public function testFieldsWithoutAPlanIdReadNothing(): void {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->expects($this->never())->method('findAll');

		$fields = (new SubjectStandingReader(objectService: $objects))->fields(finalGrade: [], cohortId: null);

		$this->assertTrue(condition: $fields['current']);
		$this->assertNull(actual: $fields['nextTestName']);
	}//end testFieldsWithoutAPlanIdReadNothing()

	/**
	 * A plan row with another id than asked for is not the plan.
	 *
	 * @return void
	 */
	public function testFieldsIgnoreAPlanWithAnotherId(): void {
		$store = ['curriculum-plan' => [['uuid' => 'plan-other'] + self::PLAN]];
		unset($store['curriculum-plan'][0]['id']);

		$fields = (new SubjectStandingReader(objectService: $this->looseObjects(store: $store)))->fields(
			finalGrade: ['curriculumPlanId' => 'plan-wiskunde', 'breakdown' => ['components' => ['so-h1' => ['value' => 6.1, 'weight' => 1.0]]]],
			cohortId: null
		);

		$this->assertTrue(condition: $fields['current']);
		$this->assertNull(actual: $fields['nextTestName']);
		$this->assertNull(actual: $fields['weightedSum']);
	}//end testFieldsIgnoreAPlanWithAnotherId()

	/**
	 * No usable sitting (no due date, other group, other component) means no due date.
	 *
	 * @return void
	 */
	public function testFieldsHaveNoDueDateWithoutAUsableSitting(): void {
		$store = [
			'curriculum-plan' => [self::PLAN],
			'assignment' => [
				['id' => 'a-undated', 'curriculumPlanComponentId' => 'toets-h12', 'dueAt' => ''],
				['id' => 'a-other-group', 'curriculumPlanComponentId' => 'toets-h12', 'cohortId' => 'group-other', 'dueAt' => '2026-10-01T08:00:00+02:00'],
				['id' => 'a-other-test', 'curriculumPlanComponentId' => 'so-h3', 'dueAt' => '2026-10-02T08:00:00+02:00'],
			],
		];

		$fields = (new SubjectStandingReader(objectService: $this->looseObjects(store: $store)))->fields(
			finalGrade: [
				'curriculumPlanId' => 'plan-wiskunde',
				'courseId' => 42,
				'breakdown' => ['components' => ['so-h1' => ['value' => 6.1, 'weight' => 1.0]]],
			],
			cohortId: 'group-h4b'
		);

		$this->assertSame(expected: 'Toets hoofdstuk 1 en 2', actual: $fields['nextTestName']);
		$this->assertNull(actual: $fields['nextTestDueAt']);
	}//end testFieldsHaveNoDueDateWithoutAUsableSitting()
}//end class
