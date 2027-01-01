<?php

/**
 * Tests for the skills gap service
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\SkillsGapService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SkillsGapService.
 */
class SkillsGapServiceTest extends TestCase {

	/**
	 * The service over a store of rows per schema; `find` answers by id across the single-object schemas.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows Rows by schema slug.
	 *
	 * @return SkillsGapService
	 */
	private function service(array $rows): SkillsGapService {
		$store = $this->createMock(ObjectService::class);
		$store->method('findAll')->willReturnCallback(
			static function (array $query) use ($rows): array {
				$filters = $query['filters'];
				$schema  = (string)$filters['schema'];
				$match   = array_filter(
					$rows[$schema] ?? [],
					static function (array $row) use ($filters): bool {
						foreach (['learnerId', 'ncUserId'] as $key) {
							if (isset($filters[$key]) === true && ($row[$key] ?? null) !== $filters[$key]) {
								return false;
							}
						}

						return true;
					}
				);

				return OrEntityFactory::makeMany(array_values($match), $schema);
			}
		);
		$store->method('find')->willReturnCallback(
			static function (mixed $id = null, mixed $options = null) use ($rows): mixed {
				foreach ($rows as $schema => $list) {
					foreach ($list as $row) {
						if (($row['id'] ?? null) === $id && $options->schema === $schema) {
							return OrEntityFactory::make($row, $schema);
						}
					}
				}

				return null;
			}
		);

		return new SkillsGapService(objectService: $store);
	}//end service()

	/**
	 * Rows of a learner who has one programme, one role and one attained competency.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function learnerRows(): array {
		return [
			'competency'             => [
				['id' => 'c-1', 'code' => 'A1', 'title' => 'Reading'],
				['id' => 'c-2', 'code' => 'B2', 'title' => 'Writing', 'requiredForRoles' => ['teacher']],
				['id' => 'c-3', 'code' => 'C3', 'title' => 'Maths', 'requiredForRoles' => ['hr']],
			],
			'competency-attainment'  => [
				['learnerId' => 'anna', 'competencyId' => 'c-1', 'proficiencyLevelId' => 'l-2'],
				['learnerId' => 'anna', 'competencyId' => 'c-2', 'proficiencyLevelId' => null],
				['learnerId' => 'bram', 'competencyId' => 'c-2', 'proficiencyLevelId' => 'l-1'],
			],
			'learner-profile'        => [['ncUserId' => 'anna', 'roles' => ['teacher'], 'managerId' => 'mara']],
			'enrolment'              => [['learnerId' => 'anna', 'courseId' => 'course-1']],
			'course'                 => [['id' => 'course-1', 'programmeIds' => ['prog-1']]],
			'programme'              => [['id' => 'prog-1', 'requiredCompetencyIds' => ['c-1', 'c-2']]],
		];
	}//end learnerRows()

	/**
	 * A programme-required competency without a level is a gap, an attained one is listed, and a role gap shows without a programme.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#scenario-a-learner-sees-an-unmet-programme-required-competency-as-a-gap
	 */
	public function testAProgrammeGapAnAttainedAndARoleGap(): void {
		$answer = $this->service(rows: $this->learnerRows())->forLearner(learnerId: 'anna');

		self::assertSame(['c-2'], array_column($answer['programmeGaps'], 'id'));
		self::assertSame(['c-2'], array_column($answer['roleGaps'], 'id'));
		self::assertSame(['c-1'], array_column($answer['attained'], 'id'));
		self::assertSame('A1', $answer['attained'][0]['code']);
		self::assertSame(['programmeGaps' => 1, 'roleGaps' => 1, 'attained' => 1], $answer['counts']);
	}//end testAProgrammeGapAnAttainedAndARoleGap()

	/**
	 * An attainment below the framework's target level leaves the competency a gap; one at the target is attained.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#scenario-a-learner-sees-an-unmet-programme-required-competency-as-a-gap
	 */
	public function testAnAttainmentBelowTheTargetLevelIsAGap(): void {
		$rows                          = $this->learnerRows();
		$rows['competency-framework']  = [[
			'id'                => 'fw-1',
			'targetLevelId'     => 'l-2',
			'proficiencyLevels' => [['levelId' => 'l-1', 'order' => 1], ['levelId' => 'l-2', 'order' => 2]],
		]];
		$rows['competency-attainment'] = [
			['learnerId' => 'anna', 'competencyId' => 'c-1', 'frameworkId' => 'fw-1', 'proficiencyLevelId' => 'l-1'],
			['learnerId' => 'anna', 'competencyId' => 'c-2', 'frameworkId' => 'fw-1', 'proficiencyLevelId' => 'l-2'],
		];

		$answer = $this->service(rows: $rows)->forLearner(learnerId: 'anna');

		self::assertSame(['c-1'], array_column($answer['programmeGaps'], 'id'));
		self::assertSame([], $answer['roleGaps']);
		self::assertSame(['c-2'], array_column($answer['attained'], 'id'));
	}//end testAnAttainmentBelowTheTargetLevelIsAGap()

	/**
	 * A learner without enrolment or profile has no gaps and the manager reads from the profile.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#scenario-a-role-required-competency-surfaces-even-without-a-programme-link
	 */
	public function testALearnerWithoutEnrolmentAndTheManagerLookup(): void {
		$service = $this->service(rows: $this->learnerRows());

		$none = $service->forLearner(learnerId: 'zoe');
		self::assertSame([], $none['programmeGaps']);
		self::assertSame([], $none['roleGaps']);
		self::assertSame('mara', $service->managerOf(learnerId: 'anna'));
		self::assertNull($service->managerOf(learnerId: 'zoe'));
	}//end testALearnerWithoutEnrolmentAndTheManagerLookup()

	/**
	 * A cohort lists each required competency with the learners below target, thinnest first.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#scenario-a-teacher-opens-the-skills-gap-of-a-class
	 */
	public function testACohortCountsLearnersBelowTarget(): void {
		$rows                        = $this->learnerRows();
		$rows['cohort']              = [['id' => 'co-1', 'name' => 'Class 1', 'learnerIds' => ['anna', 'bram'], 'programmeId' => 'prog-1']];
		$rows['competency-framework'] = [[
			'id'                => 'fw-1',
			'targetLevelId'     => 'l-2',
			'proficiencyLevels' => [['levelId' => 'l-1', 'order' => 1], ['levelId' => 'l-2', 'order' => 2]],
		]];
		$rows['competency-attainment'] = [
			['learnerId' => 'anna', 'competencyId' => 'c-1', 'frameworkId' => 'fw-1', 'proficiencyLevelId' => 'l-2'],
			['learnerId' => 'bram', 'competencyId' => 'c-1', 'frameworkId' => 'fw-1', 'proficiencyLevelId' => 'l-1'],
			['learnerId' => 'bram', 'competencyId' => 'c-2', 'frameworkId' => 'fw-1', 'proficiencyLevelId' => 'l-1'],
		];

		$answer = $this->service(rows: $rows)->forCohort(cohortId: 'co-1');

		self::assertSame('Class 1', $answer['cohortName']);
		self::assertSame(
			[['c-2', 2, 2], ['c-1', 1, 2]],
			array_map(static fn (array $row): array => [$row['id'], $row['below'], $row['total']], $answer['rows'])
		);
	}//end testACohortCountsLearnersBelowTarget()

	/**
	 * An unknown cohort answers null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#scenario-a-teacher-opens-the-skills-gap-of-a-class
	 */
	public function testAnUnknownCohortAnswersNull(): void {
		self::assertNull($this->service(rows: $this->learnerRows())->forCohort(cohortId: 'nope'));
	}//end testAnUnknownCohortAnswersNull()
}//end class
