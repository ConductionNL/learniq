<?php

/**
 * Tests for ExampleSetFileList.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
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

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ExampleSetFileList;
use PHPUnit\Framework\TestCase;

/**
 * A descriptor's file list is read apart from what the import reads.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 */
final class ExampleSetFileListTest extends TestCase {

	/**
	 * The declarations come from their own key, and anything that is not a declaration is left out.
	 *
	 * @return void
	 */
	public function testTheDeclarationsLiveUnderTheirOwnKey(): void {
		$guide = ['uuid' => 'ee01002e-0000-4000-8000-000000000001', 'schema' => 'school-document', 'fileName' => 'Schoolgids 2026-2027.pdf'];
		$data  = ['x-openregister' => ['type' => 'profile'], ExampleSetFileList::KEY => ['skip' => 'not a declaration', 'guide' => $guide]];
		$list  = new ExampleSetFileList(data: $data);

		self::assertSame(expected: [$guide], actual: $list->declared());
		self::assertSame(expected: ['x-openregister' => ['type' => 'profile']], actual: $list->descriptor());
	}//end testTheDeclarationsLiveUnderTheirOwnKey()

	/**
	 * A descriptor without a list, or with a list that is not one, declares no file and is handed on whole.
	 *
	 * @return void
	 */
	public function testADescriptorWithoutAListDeclaresNothing(): void {
		$data = ['x-openregister' => ['type' => 'profile']];

		self::assertSame(expected: [], actual: (new ExampleSetFileList(data: $data))->declared());
		self::assertSame(expected: $data, actual: (new ExampleSetFileList(data: $data))->descriptor());
		self::assertSame(expected: [], actual: (new ExampleSetFileList(data: [ExampleSetFileList::KEY => 'none']))->declared());
	}//end testADescriptorWithoutAListDeclaresNothing()
}//end class
