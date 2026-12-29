<?php

/**
 * Lesson file readers bundle tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\LessonOnboarding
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

namespace OCA\Learniq\Tests\Unit\Service\LessonOnboarding;

use OCA\Learniq\Service\LessonOnboarding\DocumentLessonReader;
use OCA\Learniq\Service\LessonOnboarding\DocxLessonReader;
use OCA\Learniq\Service\LessonOnboarding\LessonFileReaders;
use OCA\Learniq\Service\LessonOnboarding\PresentationLessonReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The bundle hands each reader out under its own name, unchanged, and cannot
 * be reassigned.
 */
#[CoversClass(LessonFileReaders::class)]
class LessonFileReadersTest extends TestCase {

	/**
	 * Each reader comes back as the very instance that went in.
	 *
	 * @return void
	 */
	public function testEachReaderIsExposedUnderItsOwnName(): void {
		$docx = $this->createStub(DocxLessonReader::class);
		$presentation = $this->createStub(PresentationLessonReader::class);
		$document = $this->createStub(DocumentLessonReader::class);

		$readers = new LessonFileReaders(docx: $docx, presentation: $presentation, document: $document);

		$this->assertSame($docx, $readers->docx);
		$this->assertSame($presentation, $readers->presentation);
		$this->assertSame($document, $readers->document);
	}//end testEachReaderIsExposedUnderItsOwnName()

	/**
	 * The three properties are read-only, so a reader cannot be swapped after
	 * the bundle is built.
	 *
	 * @return void
	 */
	public function testTheReadersCannotBeReassigned(): void {
		$properties = (new ReflectionClass(LessonFileReaders::class))->getProperties();

		$this->assertSame(['docx', 'presentation', 'document'], array_map(static fn ($property) => $property->getName(), $properties));
		foreach ($properties as $property) {
			$this->assertTrue($property->isReadOnly(), $property->getName() . ' must be readonly');
		}
	}//end testTheReadersCannotBeReassigned()
}//end class
