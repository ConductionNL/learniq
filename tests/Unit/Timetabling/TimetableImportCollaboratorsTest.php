<?php

/**
 * Learniq TimetableImportCollaborators unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Timetabling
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
 * @spec openspec/specs/timetable-source/spec.md#requirement-a-timetable-import-job-delivers-into-planninq-when-planninq-is-the-source-req-003
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Timetabling;

use OCA\Learniq\Kernel\Contracts\TimetableExchangeSettingsInterface;
use OCA\Learniq\Timetabling\Source\TimetableSourceResolver;
use OCA\Learniq\Timetabling\TimetableConflictDetector;
use OCA\Learniq\Timetabling\TimetableImportCollaborators;
use PHPUnit\Framework\TestCase;

/**
 * The collaborators a timetable import job reads and checks with.
 */
final class TimetableImportCollaboratorsTest extends TestCase {

	/**
	 * Each collaborator is handed to the job as it was given, each under its own name.
	 *
	 * @return void
	 */
	public function testEachCollaboratorIsKeptUnderItsOwnName(): void {
		$sources   = $this->createStub(type: TimetableSourceResolver::class);
		$groupMaps = $this->createStub(type: TimetableExchangeSettingsInterface::class);
		$detector  = $this->createStub(type: TimetableConflictDetector::class);

		$collaborators = new TimetableImportCollaborators(sources: $sources, groupMaps: $groupMaps, conflictDetector: $detector);

		self::assertSame(expected: $sources, actual: $collaborators->sources);
		self::assertSame(expected: $groupMaps, actual: $collaborators->groupMaps);
		self::assertSame(expected: $detector, actual: $collaborators->conflictDetector);
	}//end testEachCollaboratorIsKeptUnderItsOwnName()

	/**
	 * The collaborators cannot be swapped after the job got them.
	 *
	 * @return void
	 */
	public function testTheCollaboratorsCannotBeReplaced(): void {
		$collaborators = new TimetableImportCollaborators(
			sources: $this->createStub(type: TimetableSourceResolver::class),
			groupMaps: $this->createStub(type: TimetableExchangeSettingsInterface::class),
			conflictDetector: $this->createStub(type: TimetableConflictDetector::class),
		);

		$this->expectException(exception: \Error::class);
		$collaborators->sources = $this->createStub(type: TimetableSourceResolver::class);
	}//end testTheCollaboratorsCannotBeReplaced()
}//end class
