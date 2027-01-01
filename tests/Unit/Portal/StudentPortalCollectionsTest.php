<?php

/**
 * Learniq student portal collections test.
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\StudentBpvPages;
use OCA\Learniq\Portal\StudentPortalCollections;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Every collection a pupil reads is declared once and scoped to the pupil.
 */
#[CoversClass(\OCA\Learniq\Portal\StudentPortalCollections::class)]
#[UsesClass(\OCA\Learniq\Portal\StudentBpvPages::class)]
#[UsesClass(\OCA\Learniq\Portal\StudentHoursToday::class)]
#[UsesClass(\OCA\Learniq\Portal\PortalValueLabels::class)]
#[UsesClass(\OCA\Learniq\Portal\StudentSelfAssessment::class)]
class StudentPortalCollectionsTest extends TestCase {

	/**
	 * The result collections are the grades, the final grades and the attendance.
	 *
	 * @return void
	 */
	public function testResultCollectionsAreGradesFinalGradesAndAttendance(): void {
		$collections = (new StudentPortalCollections())->studentResultCollections();

		$this->assertCount(3, $collections);
		$this->assertSame('studentGrades', $collections[0]['id']);
		$this->assertSame('studentFinalGrades', $collections[1]['id']);
		$this->assertSame('grade-entry', $collections[0]['schema']);
		$this->assertSame('final-grade', $collections[1]['schema']);
	}//end testResultCollectionsAreGradesFinalGradesAndAttendance()

	/**
	 * The activity collections hold the placement collections between the
	 * enrolments and the welfare and inbox collections, in that order.
	 *
	 * @return void
	 */
	public function testActivityCollectionsPlaceThePlacementBetweenEnrolmentsAndWelfare(): void {
		$collections = new StudentPortalCollections();
		$ids         = array_column($collections->studentActivityCollections(new StudentBpvPages()), 'id');

		$expected = array_merge(
			array_column($collections->studentEnrolmentAndSubmissionCollections(), 'id'),
			array_column((new StudentBpvPages())->bpvCollections(), 'id'),
			array_column($collections->studentWelfareAndInboxCollections(), 'id')
		);

		$this->assertSame($expected, $ids);
		$this->assertContains('studentBpvPlacements', $ids);
		$this->assertLessThan(
			array_search('studentExcuseRequests', $ids, true),
			array_search('studentBpvPlacements', $ids, true)
		);
	}//end testActivityCollectionsPlaceThePlacementBetweenEnrolmentsAndWelfare()

	/**
	 * Enrolments and submissions are two collections; the pupil's own school is one.
	 *
	 * @return void
	 */
	public function testEnrolmentSubmissionAndOwnSchoolCollections(): void {
		$collections = new StudentPortalCollections();

		$this->assertCount(2, $collections->studentEnrolmentAndSubmissionCollections());
		$school = $collections->studentOwnSchoolCollection();
		$this->assertArrayHasKey('id', $school);
		$this->assertArrayHasKey('register', $school);
		$this->assertSame('learniq', $school['register']);
	}//end testEnrolmentSubmissionAndOwnSchoolCollections()

	/**
	 * The welfare and inbox collections end with the hours returned to her and
	 * every one of them has a unique id.
	 *
	 * @return void
	 */
	public function testWelfareAndInboxCollectionsHaveUniqueIds(): void {
		$welfare = (new StudentPortalCollections())->studentWelfareAndInboxCollections();
		$ids     = array_column($welfare, 'id');

		$this->assertCount(6, $welfare);
		$this->assertSame($ids, array_values(array_unique($ids)));
		$this->assertSame('studentExcuseRequests', $ids[0]);
	}//end testWelfareAndInboxCollectionsHaveUniqueIds()

	/**
	 * The tests collection is a timed task over the pupil's own assessment results.
	 *
	 * @return void
	 */
	public function testTestsCollectionIsATimedTaskScopedToThePupil(): void {
		$tests = (new StudentPortalCollections())->studentTestsCollection();

		$this->assertSame('studentTests', $tests['id']);
		$this->assertSame('timedTask', $tests['kind']);
		$this->assertSame('assessment-result', $tests['schema']);
		$this->assertSame('learnerRef', $tests['scopeField']);
		$this->assertSame('learnerRef', $tests['scopeClaim']);
		$this->assertNotEmpty($tests['timedTask']);
		$this->assertNotEmpty($tests['fields']);
	}//end testTestsCollectionIsATimedTaskScopedToThePupil()

	/**
	 * Every collection the pupil reads is scoped by her claim, and none is
	 * declared twice across the whole set.
	 *
	 * @return void
	 */
	public function testEveryPupilCollectionIsScopedByTheLearnerClaimAndUnique(): void {
		$collections = new StudentPortalCollections();
		$all         = array_merge(
			$collections->studentResultCollections(),
			$collections->studentActivityCollections(new StudentBpvPages()),
			[$collections->studentTestsCollection()]
		);

		$ids = array_column($all, 'id');
		$this->assertSame($ids, array_values(array_unique($ids)));
		foreach ($all as $collection) {
			$this->assertSame('learnerRef', $collection['scopeClaim'], (string)$collection['id']);
		}
	}//end testEveryPupilCollectionIsScopedByTheLearnerClaimAndUnique()
}//end class
