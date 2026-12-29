<?php

/**
 * Tests for the small portal and lifecycle value objects.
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Lifecycle\SessionChangeRequest;
use OCA\Learniq\Portal\ManifestEntry;
use OCA\Learniq\Portal\StudentHoursToday;
use OCA\Learniq\Service\Catalogue\ProgrammeEnrolment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the value objects and constants of the portal layer.
 */
#[CoversClass(\OCA\Learniq\Kernel\AppIdentity::class)]
#[CoversClass(\OCA\Learniq\Lifecycle\SessionChangeRequest::class)]
#[CoversClass(\OCA\Learniq\Portal\ManifestEntry::class)]
#[CoversClass(\OCA\Learniq\Portal\StudentHoursToday::class)]
#[CoversClass(\OCA\Learniq\Service\Catalogue\ProgrammeEnrolment::class)]
class PortalValueObjectsTest extends TestCase {

	/**
	 * The app id is learniq.
	 *
	 * @return void
	 */
	public function testAppIdentityNamesTheApp(): void {
		$this->assertSame('learniq', AppIdentity::APP_ID);
	}//end testAppIdentityNamesTheApp()

	/**
	 * A manifest entry keeps its key and value, for int and string keys.
	 *
	 * @return void
	 */
	public function testManifestEntryKeepsKeyAndValue(): void {
		$byName = new ManifestEntry(key: 'courses', value: ['a' => 1]);
		$byIndex = new ManifestEntry(key: 3, value: null);

		$this->assertSame('courses', $byName->key);
		$this->assertSame(['a' => 1], $byName->value);
		$this->assertSame(3, $byIndex->key);
		$this->assertNull($byIndex->value);
	}//end testManifestEntryKeepsKeyAndValue()

	/**
	 * A session change request keeps the object and the action.
	 *
	 * @return void
	 */
	public function testSessionChangeRequestKeepsObjectAndAction(): void {
		$request = new SessionChangeRequest(object: ['id' => 's-1'], action: 'cancel');

		$this->assertSame(['id' => 's-1'], $request->object);
		$this->assertSame('cancel', $request->action);
	}//end testSessionChangeRequestKeepsObjectAndAction()

	/**
	 * A programme enrolment keeps the programme and its id.
	 *
	 * @return void
	 */
	public function testProgrammeEnrolmentKeepsProgrammeAndId(): void {
		$enrolment = new ProgrammeEnrolment(programme: ['name' => 'Zorg'], programmeId: 'pr-1');

		$this->assertSame(['name' => 'Zorg'], $enrolment->programme);
		$this->assertSame('pr-1', $enrolment->programmeId);
	}//end testProgrammeEnrolmentKeepsProgrammeAndId()

	/**
	 * The hours-today block is a tasks block over the placements the agreement fields describe.
	 *
	 * @return void
	 */
	public function testStudentHoursTodayBlockMatchesItsAgreementFields(): void {
		$block = StudentHoursToday::BLOCK;

		$this->assertSame('tasks', $block['type']);
		$this->assertSame('studentBpvPlacements', $block['collection']);
		$this->assertSame('workdays', $block['today']['weekdays']);
		$this->assertContains($block['today']['from'], StudentHoursToday::AGREEMENT_FIELDS);
		$this->assertContains($block['today']['until'], StudentHoursToday::AGREEMENT_FIELDS);
		foreach ($block['subtitleFields'] as $field) {
			$this->assertContains($field, StudentHoursToday::AGREEMENT_FIELDS);
		}
	}//end testStudentHoursTodayBlockMatchesItsAgreementFields()
}//end class
