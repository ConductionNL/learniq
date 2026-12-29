<?php

/**
 * Learniq parent inbox collections tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ParentInboxCollections;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The guardian's three inbox collections: report cards, new grades and talks her child booked.
 */
#[CoversClass(\OCA\Learniq\Portal\ParentInboxCollections::class)]
class ParentInboxCollectionsTest extends TestCase {

	/**
	 * A reverse join descriptor, as the parent collections share it.
	 *
	 * @var array<string, mixed>
	 */
	private const CHILD_JOIN = [
		'schema' => 'learner-guardian',
		'field' => 'guardianRef',
		'key' => 'learnerRef',
	];

	/**
	 * The collections keyed by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function byId(): array {
		$byId = [];
		foreach ((new ParentInboxCollections())->collections(childJoin: self::CHILD_JOIN) as $collection) {
			$byId[$collection['id']] = $collection;
		}

		return $byId;
	}//end byId()

	/**
	 * Three inboxes, report cards first, then grades, then the child's own bookings.
	 *
	 * @return void
	 */
	public function testThreeInboxesInOrder(): void {
		$ids = array_column((new ParentInboxCollections())->collections(childJoin: self::CHILD_JOIN), 'id');

		$this->assertSame(['parentInbox', 'parentGradeInbox', 'parentPupilBookingInbox'], $ids);
	}//end testThreeInboxesInOrder()

	/**
	 * Every inbox reads only the guardian's own children, through the join it is given,
	 * and needs substantial trust.
	 *
	 * @return void
	 */
	public function testEveryInboxIsScopedToTheGuardiansChildren(): void {
		foreach (self::byId() as $id => $collection) {
			$this->assertSame('inbox', $collection['kind'], $id);
			$this->assertSame('learniq', $collection['register'], $id);
			$this->assertSame('learnerRef', $collection['scopeField'], $id);
			$this->assertSame('guardianRef', $collection['scopeClaim'], $id);
			$this->assertSame(self::CHILD_JOIN, $collection['via'], $id);
			$this->assertSame('learnerRef', $collection['groupByField'], $id);
			$this->assertSame('substantial', $collection['minTrust'], $id);
			$this->assertTrue($collection['listable'], $id);
		}
	}//end testEveryInboxIsScopedToTheGuardiansChildren()

	/**
	 * A report-card or grade notice stays hidden until its visibleFrom moment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-new-grade-reaches-the-guardians-inbox-when-it-becomes-visible
	 */
	public function testNoticesWaitForTheirMoment(): void {
		$byId = self::byId();

		$this->assertSame('visibleFrom', $byId['parentInbox']['visibleFromField']);
		$this->assertSame('visibleFrom', $byId['parentGradeInbox']['visibleFromField']);
		$this->assertSame('visibleFrom', $byId['parentGradeInbox']['messageFields']['receivedAt']);
		$this->assertArrayNotHasKey('visibleFromField', $byId['parentPupilBookingInbox']);
	}//end testNoticesWaitForTheirMoment()

	/**
	 * A grade notice names the subject only; the grade itself is never read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-new-grade-reaches-the-guardians-inbox-when-it-becomes-visible
	 */
	public function testAGradeNoticeCarriesNoGrade(): void {
		$grade = self::byId()['parentGradeInbox'];

		$this->assertSame('grade-notification', $grade['schema']);
		$this->assertSame(['learnerRef', 'event', 'courseName', 'visibleFrom'], $grade['fields']);
		$this->assertSame('courseName', $grade['messageFields']['subject']);
		foreach ($grade['fields'] as $field) {
			$this->assertStringNotContainsStringIgnoringCase('grade', $field);
			$this->assertStringNotContainsStringIgnoringCase('score', $field);
		}
	}//end testAGradeNoticeCarriesNoGrade()

	/**
	 * The report-card inbox reads the stamped notice line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-school-notices-about-a-child-reach-the-guardians-inbox
	 */
	public function testTheReportCardInboxReadsTheNoticeLine(): void {
		$inbox = self::byId()['parentInbox'];

		$this->assertSame('report-card-parent-notification', $inbox['schema']);
		$this->assertSame(['subject' => 'subject', 'receivedAt' => 'visibleFrom'], $inbox['messageFields']);
	}//end testTheReportCardInboxReadsTheNoticeLine()

	/**
	 * The bookings inbox shows only a talk the child booked herself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-may-book-her-own-mentor-talk-when-the-round-allows-it
	 */
	public function testTheBookingInboxShowsOnlyThePupilsOwnBookings(): void {
		$inbox = self::byId()['parentPupilBookingInbox'];

		$this->assertSame('conference-signup', $inbox['schema']);
		$this->assertSame(['bookedBy' => 'pupil'], $inbox['filter']);
		$this->assertSame(['subject' => 'slotLabel', 'receivedAt' => 'bookedAt'], $inbox['messageFields']);
	}//end testTheBookingInboxShowsOnlyThePupilsOwnBookings()
}//end class
