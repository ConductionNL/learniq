<?php

/**
 * An import outcome keeps what the importer handed it, and nothing changes it
 * afterwards: the reporter writes the report from exactly these values.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\CoursePackage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use Error;
use OCA\Learniq\Service\CoursePackage\ImportReportOutcome;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ImportReportOutcome.
 */
class ImportReportOutcomeTest extends TestCase {

	/**
	 * A finished import keeps its format, course and entries, without an error.
	 *
	 * @return void
	 */
	public function testFinishedImportKeepsItsValues(): void {
		$entries = [
			['resource' => 'lesson-1', 'outcome' => 'imported'],
			['resource' => 'quiz-2', 'outcome' => 'skipped'],
		];

		$outcome = new ImportReportOutcome(
			sourceFormat: 'common-cartridge-1.3',
			courseId: '6f1c2b8e-4d2a-4b51-9a3e-0c7d5e8f1a20',
			entries: $entries,
			errorMessage: null
		);

		$this->assertSame(expected: 'common-cartridge-1.3', actual: $outcome->sourceFormat);
		$this->assertSame(expected: '6f1c2b8e-4d2a-4b51-9a3e-0c7d5e8f1a20', actual: $outcome->courseId);
		$this->assertSame(expected: $entries, actual: $outcome->entries);
		$this->assertNull(actual: $outcome->errorMessage);
	}//end testFinishedImportKeepsItsValues()

	/**
	 * A failed import carries its reason and may have no course and no entries.
	 *
	 * @return void
	 */
	public function testFailedImportCarriesItsReason(): void {
		$outcome = new ImportReportOutcome(
			sourceFormat: 'moodle-backup',
			courseId: null,
			entries: [],
			errorMessage: 'The archive has no moodle_backup.xml.'
		);

		$this->assertSame(expected: 'moodle-backup', actual: $outcome->sourceFormat);
		$this->assertNull(actual: $outcome->courseId);
		$this->assertSame(expected: [], actual: $outcome->entries);
		$this->assertSame(expected: 'The archive has no moodle_backup.xml.', actual: $outcome->errorMessage);
	}//end testFailedImportCarriesItsReason()

	/**
	 * Nothing changes an outcome once it is made.
	 *
	 * @return void
	 */
	public function testOutcomeCannotBeChangedAfterwards(): void {
		$outcome = new ImportReportOutcome(
			sourceFormat: 'scholiq-json',
			courseId: null,
			entries: [],
			errorMessage: null
		);

		$this->expectException(exception: Error::class);
		$outcome->errorMessage = 'changed';
	}//end testOutcomeCannotBeChangedAfterwards()
}//end class
