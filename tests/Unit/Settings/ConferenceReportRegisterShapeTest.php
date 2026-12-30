<?php

/**
 * The conversation report is declared the way the parent-conferences spec says.
 *
 * A report links to its slot and learner, starts as a draft, moves to
 * recorded, and a declared transition notification tells the learner.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Settings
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
 * @spec openspec/specs/parent-conferences/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The ConferenceReport schema as the register declares it.
 */
class ConferenceReportRegisterShapeTest extends TestCase {

	/**
	 * The ConferenceReport schema.
	 *
	 * @var array<string, mixed>
	 */
	private array $report;

	/**
	 * Load the schema once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$decoded = json_decode($raw, true);
		$this->assertIsArray($decoded);
		$this->report = $decoded['components']['schemas']['ConferenceReport'];

	}//end setUp()

	/**
	 * A report names its slot and learner, and carries a narrative and attendees.
	 *
	 * @return void
	 * @spec   openspec/specs/parent-conferences/spec.md#scenario-a-teacher-records-a-conversation-report-after-a-completed-slot
	 */
	public function testAReportIsLinkedToItsSlotAndLearner(): void {
		foreach (['conferenceSlotId', 'learnerId', 'teacherId'] as $field) {
			$this->assertContains($field, $this->report['required'], "$field must be required");
		}

		$this->assertArrayHasKey('narrative', $this->report['properties']);
		$this->assertArrayHasKey('attendeeIds', $this->report['properties']);

	}//end testAReportIsLinkedToItsSlotAndLearner()

	/**
	 * Recording moves a draft to recorded.
	 *
	 * @return void
	 * @spec   openspec/specs/parent-conferences/spec.md#scenario-a-teacher-records-a-conversation-report-after-a-completed-slot
	 */
	public function testRecordingMovesADraftToRecorded(): void {
		$lifecycle = $this->report['x-openregister-lifecycle'];

		$this->assertSame('draft', $lifecycle['initial']);
		$this->assertSame(['record' => ['from' => 'draft', 'to' => 'recorded']], $lifecycle['transitions']);

	}//end testRecordingMovesADraftToRecorded()

	/**
	 * Recording notifies the learner through a transition notification.
	 *
	 * @return void
	 * @spec   openspec/specs/parent-conferences/spec.md#scenario-a-teacher-records-a-conversation-report-after-a-completed-slot
	 */
	public function testRecordingNotifiesTheLearner(): void {
		$notification = $this->report['x-openregister-notifications']['recorded'];

		$this->assertTrue($notification['enabled']);
		$this->assertSame(['type' => 'transition', 'action' => 'record'], $notification['trigger']);
		$this->assertSame([['kind' => 'field', 'field' => 'learnerId']], $notification['recipients']);
		$this->assertNotEmpty($notification['subject']['en']);
		$this->assertNotEmpty($notification['subject']['nl']);

	}//end testRecordingNotifiesTheLearner()
}//end class
