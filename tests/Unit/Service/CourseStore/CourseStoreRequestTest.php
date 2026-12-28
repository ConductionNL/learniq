<?php

/**
 * Tests for CourseStoreRequest: the registry object, its package and the
 * installer of one course store install.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CourseStore
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/course-management/spec.md#requirement-installing-a-shared-course-creates-an-independent-copy-that-keeps-the-credit
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CourseStore;

use OCA\Learniq\Service\CourseStore\CourseStoreRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CourseStoreRequest.
 */
#[CoversClass(\OCA\Learniq\Service\CourseStore\CourseStoreRequest::class)]
class CourseStoreRequestTest extends TestCase {

	/**
	 * A package stored as JSON text is decoded; one stored as data is kept; none is null.
	 *
	 * @return void
	 */
	public function testThePackageIsDecodedWhenItIsJsonText(): void {
		$text = new CourseStoreRequest(item: ['id' => 'reg-1', 'package' => '{"manifest":{"title":"Lassen"}}'], userId: 'jan');
		self::assertSame(['manifest' => ['title' => 'Lassen']], $text->package);
		self::assertSame('jan', $text->userId);
		self::assertSame('reg-1', $text->item['id']);

		$data = new CourseStoreRequest(item: ['package' => ['manifest' => []]], userId: 'jan');
		self::assertSame(['manifest' => []], $data->package);

		self::assertNull((new CourseStoreRequest(item: [], userId: 'jan'))->package);
		self::assertNull((new CourseStoreRequest(item: ['package' => 'not json'], userId: 'jan'))->package);
	}//end testThePackageIsDecodedWhenItIsJsonText()
}//end class
