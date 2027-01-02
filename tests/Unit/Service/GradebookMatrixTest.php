<?php

/**
 * Learniq GradebookMatrix tests
 *
 * Pins how a cohort and plan become the rows, columns and cells of the
 * gradebook page: learners as rows, plan components as columns, superseded
 * entries left out and a published mark read only.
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
use PHPUnit\Framework\TestCase;

/**
 * Building the gradebook matrix.
 */
class GradebookMatrixTest extends TestCase {

	/**
	 * Rows follow the learners and take their names, columns follow the components.
	 *
	 * @return void
	 */
	public function testRowsAndColumnsFollowTheCohortAndPlan(): void {
		$matrix = (new GradebookMatrix())->build(
			learnerIds: ['anna', 'bob', 'anna', 7],
			components: [['componentId' => 'c1', 'label' => 'Exam'], ['componentId' => 'c2'], ['label' => 'no id']],
			entries: [],
			names: ['anna' => 'Anna de Vries', 'bob' => ''],
		);

		$this->assertSame([['id' => 'anna', 'label' => 'Anna de Vries'], ['id' => 'bob', 'label' => 'bob']], $matrix['rows']);
		$this->assertSame([['id' => 'c1', 'label' => 'Exam'], ['id' => 'c2', 'label' => 'c2']], $matrix['columns']);
		$this->assertCount(4, $matrix['cells']);
	}//end testRowsAndColumnsFollowTheCohortAndPlan()

	/**
	 * A concept mark is editable, a published one is read only, an empty cell has no value.
	 *
	 * @return void
	 */
	public function testPublishedMarksAreReadOnlyAndEmptyCellsAreOpen(): void {
		$matrix = (new GradebookMatrix())->build(
			learnerIds: ['anna', 'bob'],
			components: [['componentId' => 'c1']],
			entries: [
				['learnerId' => 'anna', 'componentId' => 'c1', 'value' => '7.5', 'lifecycle' => 'published'],
				['learnerId' => 'bob', 'componentId' => 'c1', 'value' => 6, 'lifecycle' => 'concept'],
			],
			names: [],
		);

		$this->assertSame(
			[
				['row' => 'anna', 'column' => 'c1', 'value' => 7.5, 'readOnly' => true],
				['row' => 'bob', 'column' => 'c1', 'value' => 6.0, 'readOnly' => false],
			],
			$matrix['cells'],
		);

		$empty = (new GradebookMatrix())->build(learnerIds: ['cy'], components: [['componentId' => 'c1']], entries: [], names: []);
		$this->assertSame([['row' => 'cy', 'column' => 'c1', 'value' => null, 'readOnly' => false]], $empty['cells']);
	}//end testPublishedMarksAreReadOnlyAndEmptyCellsAreOpen()

	/**
	 * A revised or invalidated entry does not count; the entry after it does.
	 *
	 * @return void
	 */
	public function testSupersededEntriesAreIgnored(): void {
		$matrix = (new GradebookMatrix())->build(
			learnerIds: ['anna'],
			components: [['componentId' => 'c1']],
			entries: [
				['learnerId' => 'anna', 'componentId' => 'c1', 'value' => 4, 'lifecycle' => 'revised'],
				['learnerId' => 'anna', 'componentId' => 'c1', 'value' => 5, 'lifecycle' => 'invalidated'],
				['learnerId' => 'anna', 'componentId' => 'c1', 'value' => 8, 'lifecycle' => 'concept'],
			],
			names: [],
		);

		$this->assertSame(8.0, $matrix['cells'][0]['value']);
		$this->assertFalse($matrix['cells'][0]['readOnly']);
	}//end testSupersededEntriesAreIgnored()
}//end class
