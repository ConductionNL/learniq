<?php
/**
 * Learniq DataSubjectRequestNotes tests
 *
 * The notes of one migrated privacy request: the marker line, an unmapped
 * kind, the description and the audit trail.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-privacy-requests-live-in-openregisters-data-subject-request-register
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Repair;

use OCA\Learniq\Repair\DataSubjectRequestNotes;
use OCA\Learniq\Repair\MigrateDataSubjectRequestsToOpenRegister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the notes of a migrated privacy request.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-privacy-requests-live-in-openregisters-data-subject-request-register
 */
#[CoversClass(DataSubjectRequestNotes::class)]
class DataSubjectRequestNotesTest extends TestCase {

	/**
	 * A request of a kind OpenRegister has a type for, with nothing else, is just the marker.
	 *
	 * @return void
	 */
	public function testMappedKindWithoutDescriptionOrTrailIsJustTheMarker(): void {
		$notes = (new DataSubjectRequestNotes())->notesFor(row: ['kind' => 'deletion'], sourceId: 'u-1');

		$this->assertSame(MigrateDataSubjectRequestsToOpenRegister::MARKER . 'u-1', $notes);
	}//end testMappedKindWithoutDescriptionOrTrailIsJustTheMarker()

	/**
	 * A kind without a type is kept on its own line; an empty kind is not.
	 *
	 * @return void
	 */
	public function testUnmappedKindIsNamedAndEmptyKindIsNot(): void {
		$sut = new DataSubjectRequestNotes();

		$this->assertSame(
			MigrateDataSubjectRequestsToOpenRegister::MARKER . "u-2\nOriginal kind: access",
			$sut->notesFor(row: ['kind' => 'access'], sourceId: 'u-2')
		);
		$this->assertSame(
			MigrateDataSubjectRequestsToOpenRegister::MARKER . 'u-3',
			$sut->notesFor(row: ['kind' => ''], sourceId: 'u-3')
		);
	}//end testUnmappedKindIsNamedAndEmptyKindIsNot()

	/**
	 * The description follows a blank line, trimmed; a blank or non-string one is dropped.
	 *
	 * @return void
	 */
	public function testDescriptionIsTrimmedAfterABlankLine(): void {
		$sut    = new DataSubjectRequestNotes();
		$marker = MigrateDataSubjectRequestsToOpenRegister::MARKER . 'u-4';

		$this->assertSame($marker . "\n\nPlease erase me", $sut->notesFor(row: ['description' => "  Please erase me \n"], sourceId: 'u-4'));
		$this->assertSame($marker, $sut->notesFor(row: ['description' => '   '], sourceId: 'u-4'));
		$this->assertSame($marker, $sut->notesFor(row: ['description' => ['x']], sourceId: 'u-4'));
	}//end testDescriptionIsTrimmedAfterABlankLine()

	/**
	 * Each trail entry becomes a history line: when, who, what, and the note if any.
	 *
	 * @return void
	 */
	public function testAuditTrailBecomesAHistoryBlock(): void {
		$notes = (new DataSubjectRequestNotes())->notesFor(
			row: [
				'kind'       => 'correction',
				'auditTrail' => [
					['recordedAt' => '2026-01-02', 'recordedBy' => 'ann', 'action' => 'received'],
					['recordedAt' => '2026-01-03', 'recordedBy' => 'bob', 'action' => 'decided', 'note' => 'done'],
					'not an entry',
					['action' => 'bare', 'note' => ''],
				],
			],
			sourceId: 'u-5'
		);

		$this->assertSame(
			MigrateDataSubjectRequestsToOpenRegister::MARKER . "u-5\n\nHistory:\n"
			. "- 2026-01-02 ann: received\n- 2026-01-03 bob: decided (done)\n-  : bare",
			$notes
		);
	}//end testAuditTrailBecomesAHistoryBlock()

	/**
	 * A trail that is not a list, or holds no entry, adds no History heading.
	 *
	 * @return void
	 */
	public function testNoHistoryHeadingWithoutEntries(): void {
		$sut    = new DataSubjectRequestNotes();
		$marker = MigrateDataSubjectRequestsToOpenRegister::MARKER . 'u-6';

		$this->assertSame($marker, $sut->notesFor(row: ['auditTrail' => 'oops'], sourceId: 'u-6'));
		$this->assertSame($marker, $sut->notesFor(row: ['auditTrail' => ['x', 3]], sourceId: 'u-6'));
		$this->assertSame($marker, $sut->notesFor(row: ['auditTrail' => []], sourceId: 'u-6'));
	}//end testNoHistoryHeadingWithoutEntries()

	/**
	 * OpenRegister caps notes at 4000 characters.
	 *
	 * @return void
	 */
	public function testNotesAreCappedAt4000Characters(): void {
		$notes = (new DataSubjectRequestNotes())->notesFor(
			row: ['description' => str_repeat('é', 5000)],
			sourceId: 'u-7'
		);

		$this->assertSame(4000, mb_strlen($notes));
		$this->assertStringStartsWith(MigrateDataSubjectRequestsToOpenRegister::MARKER . "u-7\n\n", $notes);
	}//end testNotesAreCappedAt4000Characters()
}//end class
