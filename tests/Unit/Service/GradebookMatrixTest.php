<?php

/**
 * Learniq GradebookMatrix tests
 *
 * Pins how a cohort and plan become the rows, columns and cells of the
 * gradebook page: learners as rows, plan components as columns, and superseded
 * entries left out.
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
 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\GradebookMatrix;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * Building the gradebook matrix.
 */
class GradebookMatrixTest extends TestCase {

	/**
	 * The matrix over a user directory that knows Anna only.
	 *
	 * @return GradebookMatrix
	 */
	private function matrix(): GradebookMatrix {
		$users = $this->createStub(IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => ($uid === 'anna' ? 'Anna de Vries' : null));

		return new GradebookMatrix(users: $users);
	}//end matrix()

	/**
	 * Rows follow the learners and take their names, columns follow the components.
	 *
	 * @return void
	 */
	public function testRowsAndColumnsFollowTheCohortAndPlan(): void {
		$matrix = $this->matrix()->build(
			learnerIds: ['anna', 'bob', 'anna', 7],
			components: [['componentId' => 'c1', 'label' => 'Exam'], ['componentId' => 'c2'], ['label' => 'no id']],
			entries: [],
		);

		$this->assertSame([['id' => 'anna', 'label' => 'Anna de Vries'], ['id' => 'bob', 'label' => 'bob']], $matrix['rows']);
		$this->assertSame([['key' => 'c1', 'label' => 'Exam'], ['key' => 'c2', 'label' => 'c2']], $matrix['columns']);
		$this->assertSame(['anna' => ['c1' => null, 'c2' => null], 'bob' => ['c1' => null, 'c2' => null]], $matrix['cells']);
	}//end testRowsAndColumnsFollowTheCohortAndPlan()

	/**
	 * Each cell holds its live mark as a number; an empty cell is null.
	 *
	 * @return void
	 */
	public function testCellsHoldTheLiveMarkAsANumber(): void {
		$matrix = $this->matrix()->build(
			learnerIds: ['anna', 'bob', 'cy'],
			components: [['componentId' => 'c1']],
			entries: [
				['learnerId' => 'anna', 'componentId' => 'c1', 'value' => '7.5', 'lifecycle' => 'published'],
				['learnerId' => 'bob', 'componentId' => 'c1', 'value' => 6, 'lifecycle' => 'concept'],
			],
		);

		$this->assertSame(['anna' => ['c1' => 7.5], 'bob' => ['c1' => 6.0], 'cy' => ['c1' => null]], $matrix['cells']);
	}//end testCellsHoldTheLiveMarkAsANumber()

	/**
	 * A revised or invalidated entry does not count; the entry after it does.
	 *
	 * @return void
	 */
	public function testSupersededEntriesAreIgnored(): void {
		$matrix = $this->matrix()->build(
			learnerIds: ['anna'],
			components: [['componentId' => 'c1']],
			entries: [
				['learnerId' => 'anna', 'componentId' => 'c1', 'value' => 4, 'lifecycle' => 'revised'],
				['learnerId' => 'anna', 'componentId' => 'c1', 'value' => 5, 'lifecycle' => 'invalidated'],
				['learnerId' => 'anna', 'componentId' => 'c1', 'value' => 8, 'lifecycle' => 'concept'],
			],
		);

		$this->assertSame(8.0, $matrix['cells']['anna']['c1']);
	}//end testSupersededEntriesAreIgnored()
}//end class
