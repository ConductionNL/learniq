<?php

/**
 * Learniq student portal pages test: the collections, the documents page and the hours bar.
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

use OCA\Learniq\Portal\StudentPortalPages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What the pupil's timetable, homework, absence summary and documents read.
 */
#[CoversClass(\OCA\Learniq\Portal\StudentPortalPages::class)]
#[UsesClass(\OCA\Learniq\Portal\StudentFlowActions::class)]
class StudentPortalPagesBlocksTest extends TestCase {

	/**
	 * Her timetable reads the sessions of her cohorts through her claim.
	 *
	 * @return void
	 */
	public function testSessionsCollectionReadsHerCohortsThroughHerClaim(): void {
		$sessions = (new StudentPortalPages())->sessionsCollection();

		$this->assertSame('studentSessions', $sessions['id']);
		$this->assertSame('session', $sessions['schema']);
		$this->assertSame('cohortId', $sessions['scopeField']);
		$this->assertSame('learnerRef', $sessions['scopeClaim']);
		$this->assertTrue($sessions['listable']);
		$this->assertNotEmpty($sessions['via']);
		$this->assertNotEmpty($sessions['columns']);
	}//end testSessionsCollectionReadsHerCohortsThroughHerClaim()

	/**
	 * The timetable block carries the label and range it is given.
	 *
	 * @return void
	 */
	public function testTimetableBlockCarriesTheGivenLabelAndRange(): void {
		$pages = new StudentPortalPages();

		$week = $pages->timetableBlock('This week', 'week');
		$this->assertSame('calendar', $week['type']);
		$this->assertSame('timetable', $week['display']);
		$this->assertSame('This week', $week['label']);
		$this->assertSame('week', $week['range']);
		$this->assertNotEmpty($week['sources']);

		$today = $pages->timetableBlock('Today', 'day');
		$this->assertSame('Today', $today['label']);
		$this->assertSame('day', $today['range']);
		$this->assertSame($week['sources'], $today['sources']);
	}//end testTimetableBlockCarriesTheGivenLabelAndRange()

	/**
	 * Homework is the published assignments whose pupil list holds her.
	 *
	 * @return void
	 */
	public function testHomeworkCollectionIsThePublishedAssignmentsOfHerGroup(): void {
		$homework = (new StudentPortalPages())->homeworkCollection();

		$this->assertSame('studentHomework', $homework['id']);
		$this->assertSame('assignment', $homework['schema']);
		$this->assertSame('learnerRefs', $homework['scopeField']);
		$this->assertSame('learnerRef', $homework['scopeClaim']);
		$this->assertSame(['lifecycle' => 'published'], $homework['filter']);
		$this->assertContains('dueAt', $homework['fields']);
	}//end testHomeworkCollectionIsThePublishedAssignmentsOfHerGroup()

	/**
	 * The absence summary is her own, shown as figures and not listed.
	 *
	 * @return void
	 */
	public function testAttendanceSummaryIsHerOwnAndNotListable(): void {
		$summary = (new StudentPortalPages())->attendanceSummaryCollection();

		$this->assertSame('studentAttendanceSummary', $summary['id']);
		$this->assertSame('attendance-summary', $summary['schema']);
		$this->assertSame('learnerRef', $summary['scopeField']);
		$this->assertFalse($summary['listable']);
		$this->assertContains('absentUnauthorisedDays', $summary['fields']);
		$this->assertContains('lateMinutes', $summary['fields']);
	}//end testAttendanceSummaryIsHerOwnAndNotListable()

	/**
	 * The documents page lists each enrolment's documents grouped, with an empty state.
	 *
	 * @return void
	 */
	public function testDocumentsPageListsEnrolmentDocumentsWithAnEmptyState(): void {
		$page = (new StudentPortalPages())->documentsPage();

		$this->assertSame('studentDocuments', $page['id']);
		$documents = array_values(array_filter($page['blocks'], static fn(array $block): bool => ($block['type'] ?? '') === 'documents'));
		$this->assertCount(1, $documents);
		$this->assertSame('studentEnrolments', $documents[0]['collection']);
		$this->assertTrue($documents[0]['eachRecord']);
		$this->assertSame('There are no documents yet.', $documents[0]['emptyLabel']);
		$this->assertSame('richText', $page['blocks'][0]['type']);
	}//end testDocumentsPageListsEnrolmentDocumentsWithAnEmptyState()

	/**
	 * The hours bar reads the collection it is given and totals the agreed hours.
	 *
	 * @return void
	 */
	public function testHoursBarReadsTheGivenCollectionAndTotalsAgreedHours(): void {
		$bar = (new StudentPortalPages())->hoursBar('studentBpvPlacements');

		$this->assertSame('kpi', $bar['type']);
		$this->assertSame('studentBpvPlacements', $bar['collection']);
		$this->assertSame('segmented', $bar['display']);
		$this->assertSame('agreedHours', $bar['totalField']);
		$this->assertSame('hours', $bar['unit']);
		$this->assertNotEmpty($bar['segments']);
		$this->assertNotEmpty($bar['cards']);
		$this->assertSame('other', (new StudentPortalPages())->hoursBar('other')['collection']);
	}//end testHoursBarReadsTheGivenCollectionAndTotalsAgreedHours()
}//end class
