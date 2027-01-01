<?php

/**
 * CourseNoticeLines test.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\CourseNoticeLines;
use PHPUnit\Framework\TestCase;

/**
 * The sender line, the enrolment line and its link of a course notice.
 */
class CourseNoticeLinesTest extends TestCase {

	/**
	 * A notice from Rob Maas of the administration about I-2026-0412 reads
	 * as the board draws it, and links to that enrolment's page.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-linda-reads-that-one-birth-date-is-still-missing
	 */
	public function testANoticeNamesItsSenderAndItsEnrolment(): void {
		$notice = (new CourseNoticeLines())->stamped(notice: [
			'noticeSubject' => 'Nog één gegeven nodig voor het examen van donderdag',
			'senderName' => 'Rob Maas',
			'senderRole' => 'administratie',
			'bookingNumber' => 'I-2026-0412',
			'bookingRef' => 'ee060020-0000-4000-8000-000000000002',
		]);

		self::assertSame(expected: 'Rob Maas, administratie', actual: $notice['senderLine']);
		self::assertSame(expected: 'inschrijving I-2026-0412', actual: $notice['aboutLine']);
		self::assertSame(expected: '/mijn/learniq/employerBookings/ee060020-0000-4000-8000-000000000002', actual: $notice['aboutLink']);
		self::assertSame(expected: 'Nog één gegeven nodig voor het examen van donderdag', actual: $notice['noticeSubject']);
	}//end testANoticeNamesItsSenderAndItsEnrolment()

	/**
	 * A sender without a role is named alone.
	 *
	 * @return void
	 */
	public function testASenderWithoutARoleIsNamedAlone(): void {
		self::assertSame(expected: 'Sophie van Dam', actual: (new CourseNoticeLines())->senderLine(name: 'Sophie van Dam', role: ''));
	}//end testASenderWithoutARoleIsNamedAlone()

	/**
	 * A value sent for a computed field never survives: without a sender, a
	 * number or a plain id the field is removed, not kept.
	 *
	 * @return void
	 */
	public function testASentValueIsReplacedOrRemoved(): void {
		$notice = (new CourseNoticeLines())->stamped(notice: [
			'senderLine' => 'Iemand anders',
			'aboutLine' => 'inschrijving X',
			'aboutLink' => 'https://elders.example/phish',
			'senderRole' => 'planning',
			'bookingRef' => '../../etc',
		]);

		self::assertArrayNotHasKey(key: 'senderLine', array: $notice);
		self::assertArrayNotHasKey(key: 'aboutLine', array: $notice);
		self::assertArrayNotHasKey(key: 'aboutLink', array: $notice);
	}//end testASentValueIsReplacedOrRemoved()
}//end class
