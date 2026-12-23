<?php

/**
 * Learniq Employer Booking Rows Test
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\EmployerBookingRows;
use PHPUnit\Framework\TestCase;

/**
 * Which edition an employer can book, and the rows a booking writes.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */
final class EmployerBookingRowsTest extends TestCase {

	private const COMPANY = ['locationId' => 'loc-1', 'contactName' => 'Inge de Vries', 'tenant_id' => 't-1'];

	/**
	 * Only a planned edition at the company's own location can be booked.
	 *
	 * @return void
	 */
	public function testOnlyAPlannedEditionAtTheCompanysLocationIsBookable(): void {
		$rows = new EmployerBookingRows();

		self::assertTrue($rows->isBookable(cohort: ['locationId' => 'loc-1', 'lifecycle' => 'planned'], company: self::COMPANY));
		self::assertFalse($rows->isBookable(cohort: ['locationId' => 'loc-2', 'lifecycle' => 'planned'], company: self::COMPANY));
		self::assertFalse($rows->isBookable(cohort: ['locationId' => 'loc-1', 'lifecycle' => 'completed'], company: self::COMPANY));
		self::assertFalse($rows->isBookable(cohort: null, company: self::COMPANY));
	}//end testOnlyAPlannedEditionAtTheCompanysLocationIsBookable()

	/**
	 * A booking starts received, with the places asked and no participants yet, in the company's tenant.
	 *
	 * @return void
	 */
	public function testABookingRowStartsReceivedWithoutParticipants(): void {
		$row = (new EmployerBookingRows())->bookingRow(
			company: self::COMPANY,
			request: ['organisationRef' => 'co-1', 'cohortId' => 'ed-1', 'places' => 3, 'courseId' => 'course-1']
		);

		self::assertSame(['co-1', 'ed-1', 'course-1', 3, [], 0, 'Inge de Vries', 'received', 't-1'], [
			$row['organisationRef'],
			$row['cohortId'],
			$row['courseId'],
			$row['participantCount'],
			$row['participantRefs'],
			$row['missingDetailsCount'],
			$row['requestedByName'],
			$row['lifecycle'],
			$row['tenant_id'],
		]);
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $row['requestedAt']);
	}//end testABookingRowStartsReceivedWithoutParticipants()

	/**
	 * A booking without a course of its own enrols on the edition's course.
	 *
	 * @return void
	 */
	public function testAnEnrolmentTakesTheEditionsCourseWhenTheBookingNamesNone(): void {
		$row = (new EmployerBookingRows())->enrolmentRow(
			booking: ['cohortId' => 'ed-1', 'tenant_id' => 't-1'],
			job: ['organisationRef' => 'co-1', 'bookingId' => 'b-1', 'learnerRef' => 'lp-1', 'ncUserId' => 'tom', 'cohort' => ['courseId' => 'course-1', 'locationId' => 'loc-1']]
		);

		self::assertSame('course-1', $row['courseId']);
		self::assertSame('t-1', $row['tenant_id']);
	}//end testAnEnrolmentTakesTheEditionsCourseWhenTheBookingNamesNone()
}//end class
