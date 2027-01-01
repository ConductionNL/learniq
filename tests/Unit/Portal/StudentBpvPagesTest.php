<?php

/**
 * Learniq student BPV portal pages test.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The student's placement, hours, trainers and work processes are read and
 * written only through the student's own claim.
 */
#[CoversClass(\OCA\Learniq\Portal\StudentBpvPages::class)]
#[UsesClass(\OCA\Learniq\Portal\StudentHoursToday::class)]
#[UsesClass(\OCA\Learniq\Portal\PortalValueLabels::class)]
#[UsesClass(\OCA\Learniq\Portal\StudentSelfAssessment::class)]
class StudentBpvPagesTest extends TestCase {

	/**
	 * The placement, hour-week, work-process and supervisor collections, in order.
	 *
	 * @return void
	 */
	public function testBpvCollectionsListThePlacementHoursProcessesAndSupervisors(): void {
		$ids = array_column((new StudentBpvPages())->bpvCollections(), 'id');

		$this->assertSame(
			['studentBpvPlacements', 'studentHourWeeks', 'studentWorkProcesses', 'studentTrainers', 'studentSchoolCoaches'],
			$ids
		);
	}//end testBpvCollectionsListThePlacementHoursProcessesAndSupervisors()

	/**
	 * Every collection of the student's own records is scoped by her claim.
	 *
	 * @return void
	 */
	public function testOwnRecordCollectionsAreScopedByTheLearnerClaim(): void {
		$pages = new StudentBpvPages();
		$own   = [
			$pages->bpvCollections()[0],
			$pages->bpvCollections()[1],
			$pages->workProcessesCollection(),
		];

		foreach ($own as $collection) {
			$this->assertSame('learnerRef', $collection['scopeField'], $collection['id']);
			$this->assertSame('learnerRef', $collection['scopeClaim'], $collection['id']);
			$this->assertSame('low', $collection['minTrust'], $collection['id']);
		}
	}//end testOwnRecordCollectionsAreScopedByTheLearnerClaim()

	/**
	 * The hour-week list does not project who submitted it, and shows what she
	 * entered next to what was approved.
	 *
	 * @return void
	 */
	public function testHourWeeksDoNotProjectSubmittedBy(): void {
		$weeks = (new StudentBpvPages())->bpvCollections()[1];

		$this->assertNotContains('submittedBy', $weeks['fields']);
		$this->assertContains('hoursSubmitted', $weeks['fields']);
		$this->assertContains('hoursApproved', $weeks['fields']);
		$this->assertSame(
			['isoWeek', 'hoursSubmitted', 'submittedAt', 'hoursApproved', 'lifecycle'],
			array_column($weeks['columns'], 'field')
		);
	}//end testHourWeeksDoNotProjectSubmittedBy()

	/**
	 * Her trainer and school coach are found through her placement, never listed.
	 *
	 * @return void
	 */
	public function testSupervisorsAreReachedThroughThePlacementAndNotListable(): void {
		$supervisors = array_column((new StudentBpvPages())->supervisorCollections(), null, 'id');

		$this->assertSame(['studentTrainers', 'studentSchoolCoaches'], array_keys($supervisors));
		foreach ($supervisors as $collection) {
			$this->assertFalse($collection['listable']);
			$this->assertSame('bpv-placement', $collection['via']['schema']);
			$this->assertSame('learnerRef', $collection['via']['scopeField']);
			$this->assertSame('learnerRef', $collection['scopeClaim']);
		}

		$this->assertSame('practicalTrainerId', $supervisors['studentTrainers']['via']['targetField']);
		$this->assertSame('schoolCoachId', $supervisors['studentSchoolCoaches']['via']['targetField']);
	}//end testSupervisorsAreReachedThroughThePlacementAndNotListable()

	/**
	 * The work-process list offers only her own estimate as a row action.
	 *
	 * @return void
	 */
	public function testWorkProcessesAllowOnlyTheSelfAssessmentAction(): void {
		$processes = (new StudentBpvPages())->workProcessesCollection();

		$this->assertSame('studentWorkProcesses', $processes['id']);
		$this->assertFalse($processes['listable']);
		$this->assertCount(1, $processes['rowActions']);
		$this->assertContains('selfAssessment', array_column($processes['columns'], 'field'));
	}//end testWorkProcessesAllowOnlyTheSelfAssessmentAction()

	/**
	 * Entering a week requires a placement of her own, picked from her own placements.
	 *
	 * @return void
	 */
	public function testHourWeekActionGuardsThePlacementAsHerOwn(): void {
		$action = (new StudentBpvPages())->hourWeekAction();

		$this->assertSame('submitHourWeek', $action['id']);
		$this->assertSame('create', $action['type']);
		$this->assertSame(['bpvPlacementId', 'isoWeek', 'hoursSubmitted'], $action['fields']);
		$this->assertTrue($action['crossRefs']['bpvPlacementId']['required']);
		$this->assertSame('learnerRef', $action['crossRefs']['bpvPlacementId']['scopeClaim']);
		$this->assertSame(StudentBpvPages::PLACEMENT_OPTIONS, $action['optionsProviders']['bpvPlacementId']);
	}//end testHourWeekActionGuardsThePlacementAsHerOwn()

	/**
	 * Writing a day is forwarded to the day endpoint with at most one photo.
	 *
	 * @return void
	 */
	public function testHourDayActionForwardsToTheDayEndpointWithOnePhoto(): void {
		$action = (new StudentBpvPages())->hourDayAction();

		$this->assertSame('writeHourDay', $action['id']);
		$this->assertSame('endpoint-forward', $action['type']);
		$this->assertSame('POST', $action['method']);
		$this->assertSame('/apps/learniq/api/portal/hour-weeks/day', $action['endpoint']);
		$this->assertSame('learnerRef', $action['scopeClaim']);
		$this->assertSame(1, $action['files']['max']);
		$this->assertSame('photo', $action['files']['field']);
		$this->assertContains('bpvPlacementId', $action['fields']);
	}//end testHourDayActionForwardsToTheDayEndpointWithOnePhoto()
}//end class
