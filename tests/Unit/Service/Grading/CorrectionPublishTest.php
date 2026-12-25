<?php

/**
 * Learniq CorrectionPublish unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Grading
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
 * @spec openspec/specs/governance-four-eyes/spec.md#requirement-second-approver-for-changes-to-approved-data
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Grading;

use OCA\Learniq\Service\Grading\CorrectionPublish;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CorrectionPublish's entry id.
 */
class CorrectionPublishTest extends TestCase {

	/**
	 * The entry's `id` names it, even when it also carries a `uuid`.
	 *
	 * @return void
	 */
	public function testTheEntryIdIsPreferredOverItsUuid(): void {
		$publish = new CorrectionPublish(entry: ['id' => 'entry-id', 'uuid' => 'entry-uuid', 'grade' => '7.5'], publisher: 'teacher-a');

		$this->assertSame(expected: 'entry-id', actual: $publish->entryId);
		$this->assertSame(expected: 'teacher-a', actual: $publish->publisher);
		$this->assertSame(expected: '7.5', actual: $publish->entry['grade']);
	}//end testTheEntryIdIsPreferredOverItsUuid()

	/**
	 * An entry without an `id` is named by its `uuid`.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAnIdIsNamedByItsUuid(): void {
		$this->assertSame(expected: 'entry-uuid', actual: (new CorrectionPublish(entry: ['uuid' => 'entry-uuid'], publisher: 'teacher-a'))->entryId);
	}//end testAnEntryWithoutAnIdIsNamedByItsUuid()

	/**
	 * An entry with neither gets the empty string, never null.
	 *
	 * @return void
	 */
	public function testAnEntryWithNeitherIdNorUuidGetsAnEmptyId(): void {
		$this->assertSame(expected: '', actual: (new CorrectionPublish(entry: ['grade' => '6'], publisher: 'teacher-a'))->entryId);
	}//end testAnEntryWithNeitherIdNorUuidGetsAnEmptyId()

	/**
	 * A numeric id is cast to its string form.
	 *
	 * @return void
	 */
	public function testANumericIdIsCastToAString(): void {
		$this->assertSame(expected: '42', actual: (new CorrectionPublish(entry: ['id' => 42], publisher: 'teacher-a'))->entryId);
	}//end testANumericIdIsCastToAString()
}//end class
