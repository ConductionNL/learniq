<?php
/**
 * Learniq StudentHomework tests
 *
 * The homework blocks of the pupil overview and the homework page: how a hand-in
 * stage reads as a label and a tone.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-pupil-overview-lists-her-homework-with-where-her-work-stands
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\StudentHomework;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the homework blocks.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-pupil-overview-lists-her-homework-with-where-her-work-stands
 */
#[CoversClass(StudentHomework::class)]
class StudentHomeworkTest extends TestCase {

	/**
	 * Every stage a row can show has both a label and a tone, and no more.
	 *
	 * @return void
	 */
	public function testEachStatusLabelHasAToneAndViceVersa(): void {
		foreach ([StudentHomework::ROWS, StudentHomework::HAND_INS] as $block) {
			$this->assertSame(
				array_keys($block['statusLabels']),
				array_keys($block['statusTones'])
			);
		}
	}//end testEachStatusLabelHasAToneAndViceVersa()

	/**
	 * The overview rows read the hand-in lookup, and the lookup's fallback is a stage they label.
	 *
	 * @return void
	 */
	public function testTheRowsLabelTheLookupFallbackAndStageValues(): void {
		$rows   = StudentHomework::ROWS;
		$lookup = StudentHomework::HAND_IN_LOOKUP;

		$this->assertSame([$lookup], $rows['lookups']);
		$this->assertSame($lookup['as'], $rows['statusField']);
		$this->assertArrayHasKey($lookup['fallback'], $rows['statusLabels']);
		$this->assertSame('Open', $rows['statusLabels']['not-handed-in']);
		$this->assertSame('warning', $rows['statusTones']['not-handed-in']);
	}//end testTheRowsLabelTheLookupFallbackAndStageValues()

	/**
	 * Work handed in, handed in late or marked is no longer to do, a draft still is.
	 *
	 * @return void
	 */
	public function testTheFirstToHandInSkipsFinishedWorkButNotADraft(): void {
		$block = StudentHomework::FIRST_TO_HAND_IN;

		$this->assertSame(1, $block['limit']);
		$this->assertSame(StudentHomework::HAND_IN_LOOKUP['as'], $block['excludeWhen']['lookup']);
		$this->assertEqualsCanonicalizing(['submitted', 'late', 'returned'], $block['excludeWhen']['in']);
		$this->assertNotContains('draft', $block['excludeWhen']['in']);
		$this->assertNotContains(StudentHomework::HAND_IN_LOOKUP['fallback'], $block['excludeWhen']['in']);
		$this->assertSame([StudentHomework::HAND_IN_LOOKUP], $block['lookups']);
	}//end testTheFirstToHandInSkipsFinishedWorkButNotADraft()

	/**
	 * Handed-in rows keep the same wording and tones on the overview and on the hand-ins list.
	 *
	 * @return void
	 */
	public function testOverviewAndHandInsAgreeOnTheSharedStages(): void {
		foreach (['submitted', 'late', 'returned'] as $stage) {
			$this->assertSame(
				StudentHomework::ROWS['statusLabels'][$stage],
				StudentHomework::HAND_INS['statusLabels'][$stage],
				$stage
			);
			$this->assertSame(
				StudentHomework::ROWS['statusTones'][$stage],
				StudentHomework::HAND_INS['statusTones'][$stage],
				$stage
			);
		}
	}//end testOverviewAndHandInsAgreeOnTheSharedStages()

	/**
	 * Rows list the nearest deadline first; hand-ins list the newest first.
	 *
	 * @return void
	 */
	public function testSortOrders(): void {
		$this->assertSame(['field' => 'dueAt', 'direction' => 'asc'], StudentHomework::ROWS['sort']);
		$this->assertSame(['field' => 'submittedAt', 'direction' => 'desc'], StudentHomework::HAND_INS['sort']);
		$this->assertSame(4, StudentHomework::ROWS['limit']);
	}//end testSortOrders()
}//end class
