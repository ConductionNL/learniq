<?php

/**
 * Learniq ProgrammeEnrolment unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Catalogue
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
 * @spec exclude Value object of the catalogue enrolment flow, not a behavioural requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Catalogue;

use OCA\Learniq\Service\Catalogue\ProgrammeEnrolment;
use PHPUnit\Framework\TestCase;

/**
 * The programme a catalogue enrolment is for.
 */
final class ProgrammeEnrolmentTest extends TestCase {

	/**
	 * The programme and the uuid it was asked for by are kept as given.
	 *
	 * @return void
	 */
	public function testTheProgrammeAndTheAskedUuidAreKept(): void {
		$programme = ['id' => 'prog-1', 'title' => 'Nursing level 4', 'status' => 'published'];

		$enrolment = new ProgrammeEnrolment(programme: $programme, programmeId: 'prog-1');

		self::assertSame(expected: $programme, actual: $enrolment->programme);
		self::assertSame(expected: 'prog-1', actual: $enrolment->programmeId);
	}//end testTheProgrammeAndTheAskedUuidAreKept()
}//end class
