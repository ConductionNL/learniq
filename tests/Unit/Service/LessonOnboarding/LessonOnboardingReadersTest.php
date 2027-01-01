<?php

/**
 * LessonOnboardingReaders unit tests: the bundle holds the readers it was built with.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\LessonOnboarding
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\LessonOnboarding;

use Error;
use OCA\Learniq\Service\LessonOnboarding\LessonDraftBuilder;
use OCA\Learniq\Service\LessonOnboarding\LessonOnboardingReaders;
use OCA\Learniq\Service\LessonOnboarding\OfficeLessonExtractor;
use OCA\Learniq\Service\LessonOnboarding\OnboardingFolderSetting;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each reader comes back as the object given for it, and none can be swapped afterwards.
 */
#[CoversClass(LessonOnboardingReaders::class)]
final class LessonOnboardingReadersTest extends TestCase {

	/**
	 * Every property holds the object passed for it, not another one.
	 *
	 * @return void
	 */
	public function testItHoldsEachReaderItWasGiven(): void {
		$extractor = $this->createStub(type: OfficeLessonExtractor::class);
		$builder   = $this->createStub(type: LessonDraftBuilder::class);
		$root      = $this->createStub(type: IRootFolder::class);
		$folder    = $this->createStub(type: OnboardingFolderSetting::class);

		$readers = new LessonOnboardingReaders(extractor: $extractor, draftBuilder: $builder, rootFolder: $root, folderSetting: $folder);

		self::assertSame(expected: $extractor, actual: $readers->extractor);
		self::assertSame(expected: $builder, actual: $readers->draftBuilder);
		self::assertSame(expected: $root, actual: $readers->rootFolder);
		self::assertSame(expected: $folder, actual: $readers->folderSetting);
	}//end testItHoldsEachReaderItWasGiven()

	/**
	 * A reader cannot be replaced once the bundle is built.
	 *
	 * @return void
	 */
	public function testAReaderCannotBeReplaced(): void {
		$readers = new LessonOnboardingReaders(
			extractor: $this->createStub(type: OfficeLessonExtractor::class),
			draftBuilder: $this->createStub(type: LessonDraftBuilder::class),
			rootFolder: $this->createStub(type: IRootFolder::class),
			folderSetting: $this->createStub(type: OnboardingFolderSetting::class)
		);

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$readers->rootFolder = $this->createStub(type: IRootFolder::class);
	}//end testAReaderCannotBeReplaced()
}//end class
