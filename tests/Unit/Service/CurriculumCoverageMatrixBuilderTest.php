<?php

/**
 * Tests for CurriculumCoverageMatrixBuilder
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
 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CompetencyTree;
use OCA\Learniq\Service\CurriculumCoverageMatrixBuilder;
use OCA\Learniq\Service\CurriculumGapList;
use OCA\Learniq\Service\CurriculumGoalOutline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The matrix lays goals under their domain with a word per year, and the gap list names what is not covered.
 */
#[CoversClass(\OCA\Learniq\Service\CurriculumCoverageMatrixBuilder::class)]
#[CoversClass(\OCA\Learniq\Service\CurriculumGapList::class)]
#[CoversClass(\OCA\Learniq\Service\CurriculumGoalOutline::class)]
#[UsesClass(\OCA\Learniq\Service\CompetencyTree::class)]
class CurriculumCoverageMatrixBuilderTest extends TestCase {

	private const LABELS = [
		'plannedAssessed' => 'Planned and assessed',
		'planned'         => 'Planned',
		'assessed'        => 'Assessed',
		'notCovered'      => 'Not covered',
		'allYears'        => 'All years',
		'noSubject'       => 'No subject',
	];

	/**
	 * The goals: one domain with two leaves, and one retired leaf that never shows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function goals(): array {
		return [
			['id' => 'dom', 'code' => 'D1', 'title' => 'Numbers', 'order' => 1],
			['id' => 'g2', 'code' => 'D1.2', 'title' => 'Fractions', 'parentId' => 'dom', 'order' => 2],
			['id' => 'g1', 'code' => 'D1.1', 'title' => 'Counting', 'parentId' => 'dom', 'order' => 1],
			['id' => 'old', 'code' => 'D1.3', 'title' => 'Retired', 'parentId' => 'dom', 'order' => 3, 'lifecycle' => 'retired'],
		];
	}

	/**
	 * Coverage rows: the all-subjects total, two year rows, and a subject's year row with gaps.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function coverage(): array {
		$entries = [
			['competencyId' => 'g1', 'planned' => true, 'assessed' => true],
			['competencyId' => 'g2', 'planned' => true, 'assessed' => false],
		];

		return [
			['subjectScope' => 'all', 'year' => null, 'goals' => $entries],
			['subjectScope' => 'all', 'year' => 'groep 10', 'goals' => [$entries[1]]],
			['subjectScope' => 'all', 'year' => 'groep 2', 'goals' => [$entries[0]]],
			['subjectScope' => 'subject', 'subjectId' => 'c-1', 'year' => 'groep 2', 'uncoveredIds' => ['g2'], 'plannedNotAssessedIds' => ['g1']],
			['subjectScope' => 'none', 'year' => 'groep 2', 'uncoveredIds' => [], 'plannedNotAssessedIds' => []],
		];
	}

	/**
	 * A goal shows under its domain, with a word in the years it applies to and none elsewhere.
	 *
	 * @return void
	 */
	public function testAGoalShowsUnderItsDomainWithAWordPerYear(): void {
		$matrix = (new CurriculumCoverageMatrixBuilder(new CurriculumGoalOutline(new CompetencyTree())))->matrix($this->goals(), $this->coverage(), 'all', self::LABELS);

		self::assertSame(
			[
				['id' => 'g1', 'label' => 'D1.1 · Counting', 'group' => 'D1 · Numbers'],
				['id' => 'g2', 'label' => 'D1.2 · Fractions', 'group' => 'D1 · Numbers'],
			],
			$matrix['rows']
		);
		self::assertSame(
			[['key' => 'y:groep 2', 'label' => 'groep 2'], ['key' => 'y:groep 10', 'label' => 'groep 10']],
			$matrix['columns']
		);
		self::assertSame(['y:groep 2' => 'Planned and assessed', 'y:groep 10' => ''], $matrix['cells']['g1']);
		self::assertSame(['y:groep 2' => '', 'y:groep 10' => 'Planned'], $matrix['cells']['g2']);
	}

	/**
	 * Without year rows the matrix has one column for all years.
	 *
	 * @return void
	 */
	public function testWithoutYearRowsThereIsOneColumnForAllYears(): void {
		$rows   = [array_values($this->coverage())[0]];
		$matrix = (new CurriculumCoverageMatrixBuilder(new CurriculumGoalOutline(new CompetencyTree())))->matrix($this->goals(), $rows, 'all', self::LABELS);

		self::assertSame([['key' => 'all', 'label' => 'All years']], $matrix['columns']);
		self::assertSame(['all' => 'Planned and assessed'], $matrix['cells']['g1']);
		self::assertSame(['all' => 'Planned'], $matrix['cells']['g2']);
	}

	/**
	 * A subject with no coverage rows has an empty matrix.
	 *
	 * @return void
	 */
	public function testASubjectWithoutCoverageHasAnEmptyMatrix(): void {
		$matrix = (new CurriculumCoverageMatrixBuilder(new CurriculumGoalOutline(new CompetencyTree())))->matrix($this->goals(), $this->coverage(), 'c-9', self::LABELS);

		self::assertSame([], $matrix['rows']);
		self::assertSame([], $matrix['cells']);
	}

	/**
	 * The gap list names the uncovered and the planned-but-not-assessed goals per subject and year, and skips empty sections.
	 *
	 * @return void
	 */
	public function testTheGapListNamesWhatIsNotCoveredPerSubjectAndYear(): void {
		$gaps = (new CurriculumGapList(new CurriculumGoalOutline(new CompetencyTree())))->build($this->goals(), $this->coverage(), ['c-1' => 'Maths'], self::LABELS);

		self::assertSame(
			[['subject' => 'Maths', 'year' => 'groep 2', 'notCovered' => ['D1.2 · Fractions'], 'plannedNotAssessed' => ['D1.1 · Counting']]],
			$gaps
		);
	}
}
