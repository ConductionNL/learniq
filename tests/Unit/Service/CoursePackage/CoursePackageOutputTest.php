<?php

/**
 * Course package output bundle tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CoursePackage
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CoursePackage;

use OCA\Learniq\Service\CoursePackage\CoursePackageFileWriter;
use OCA\Learniq\Service\CoursePackage\CoursePackageImportReporter;
use OCA\Learniq\Service\CoursePackage\CoursePackageObjectWriter;
use OCA\Learniq\Service\CoursePackage\CoursePackageOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The bundle hands out the object writer, the file writer and the import
 * reporter under their own names, unchanged, and cannot be reassigned.
 */
#[CoversClass(CoursePackageOutput::class)]
class CoursePackageOutputTest extends TestCase {

	/**
	 * Each collaborator comes back as the very instance that went in.
	 *
	 * @return void
	 */
	public function testEachCollaboratorIsExposedUnderItsOwnName(): void {
		$objectWriter = $this->createStub(CoursePackageObjectWriter::class);
		$fileWriter = $this->createStub(CoursePackageFileWriter::class);
		$reporter = $this->createStub(CoursePackageImportReporter::class);

		$output = new CoursePackageOutput(objectWriter: $objectWriter, fileWriter: $fileWriter, reporter: $reporter);

		$this->assertSame($objectWriter, $output->objectWriter);
		$this->assertSame($fileWriter, $output->fileWriter);
		$this->assertSame($reporter, $output->reporter);
	}//end testEachCollaboratorIsExposedUnderItsOwnName()

	/**
	 * The three properties are read-only, so none can be swapped after the
	 * bundle is built.
	 *
	 * @return void
	 */
	public function testTheCollaboratorsCannotBeReassigned(): void {
		$properties = (new ReflectionClass(CoursePackageOutput::class))->getProperties();

		$this->assertSame(['objectWriter', 'fileWriter', 'reporter'], array_map(static fn ($property) => $property->getName(), $properties));
		foreach ($properties as $property) {
			$this->assertTrue($property->isReadOnly(), $property->getName() . ' must be readonly');
		}
	}//end testTheCollaboratorsCannotBeReassigned()
}//end class
