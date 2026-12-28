<?php

/**
 * Learniq MaterialFromRecord unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\OpenMaterial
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
 * @spec openspec/specs/open-learning-material/spec.md#requirement-material-carries-its-source-and-attribution
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\OpenMaterial;

use OCA\Learniq\Service\OpenMaterial\MaterialFromRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MaterialFromRecord::kindOf().
 */
#[CoversClass(\OCA\Learniq\Service\OpenMaterial\MaterialFromRecord::class)]
class MaterialFromRecordTest extends TestCase {

	/**
	 * A copied file's kind follows its media type, case-insensitively.
	 *
	 * @return void
	 */
	public function testTheKindFollowsTheMediaType(): void {
		self::assertSame('video', MaterialFromRecord::kindOf(mimeType: 'Video/MP4'));
		self::assertSame('slides', MaterialFromRecord::kindOf(mimeType: 'application/vnd.openxmlformats-officedocument.presentationml.presentation'));
		self::assertSame('slides', MaterialFromRecord::kindOf(mimeType: 'application/vnd.ms-powerpoint'));
		self::assertSame('document', MaterialFromRecord::kindOf(mimeType: 'application/pdf'));
	}//end testTheKindFollowsTheMediaType()
}//end class
