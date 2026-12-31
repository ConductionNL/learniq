<?php

/**
 * Unit tests for StudentSubjectPage.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\StudentSelfBooking;
use OCA\Learniq\Portal\StudentSubjectPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The subject page reads top to bottom: standing, grades, then what is coming up.
 */
#[CoversClass(StudentSubjectPage::class)]
final class StudentSubjectPageTest extends TestCase {

	/**
	 * The page is out of the menu and its blocks keep their order.
	 *
	 * @return void
	 */
	public function testTheBlocksReadStandingThenGradesThenWhatIsComing(): void {
		$page = (new StudentSubjectPage())->page();

		self::assertFalse($page['menu']);
		self::assertSame(
			expected: [
				'collection:studentSubjects',
				'cta:Back to all grades',
				'richText',
				'richText',
				'collection:studentGrades',
				'richText',
				'collection:studentHomework',
				'collection:studentElectiveLessons',
				'cta:Send {teacherName} a message',
			],
			actual: array_map(
				static fn (array $block): string => implode(
					separator: ':',
					array: array_filter([$block['type'], ($block['collection'] ?? ($block['type'] === 'cta' ? $block['label'] : null))])
				),
				$page['blocks']
			)
		);
	}//end testTheBlocksReadStandingThenGradesThenWhatIsComing()

	/**
	 * Her own grades are narrowed on the subject and dated, oldest first.
	 *
	 * @return void
	 */
	public function testHerGradesAreNarrowedOnTheSubjectAndSortedByDate(): void {
		$grades = (new StudentSubjectPage())->page()['blocks'][4];

		self::assertSame(
			expected: ['Your grades', 'courseId', 'courseId', 'gradedAt', ['field' => 'gradedAt', 'direction' => 'asc']],
			actual: [$grades['label'], $grades['recordField'], $grades['recordKey'], $grades['overlineDateField'], $grades['sort']]
		);
	}//end testHerGradesAreNarrowedOnTheSubjectAndSortedByDate()

	/**
	 * Her support lessons are narrowed on the subject, so a lesson of another subject is not listed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-a-support-lesson-of-another-subject-stays-off-the-page
	 */
	public function testHerSupportLessonsAreNarrowedOnTheSubject(): void {
		$lessons = array_values(array_filter(
			(new StudentSubjectPage())->page()['blocks'],
			static fn (array $block): bool => ($block['label'] ?? '') === 'Support lessons'
		));

		self::assertCount(1, $lessons);
		self::assertSame(
			expected: [StudentSelfBooking::LESSONS_COLLECTION, 'courseId', 'courseId'],
			actual: [$lessons[0]['collection'], $lessons[0]['recordField'], $lessons[0]['recordKey']]
		);
	}//end testHerSupportLessonsAreNarrowedOnTheSubject()
}//end class
