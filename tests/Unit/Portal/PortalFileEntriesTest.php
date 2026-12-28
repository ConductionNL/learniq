<?php

/**
 * Unit tests for PortalFileEntries: the files attached to one portal paper.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-reads-her-childrens-published-reports-and-the-schools-papers-on-one-page
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalFileEntries;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\OpenRegister\Service\FileService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A record without an id lists no files; a listing that fails lists none and is logged.
 */
#[CoversClass(\OCA\Learniq\Portal\PortalFileEntries::class)]
class PortalFileEntriesTest extends TestCase {

	/**
	 * A record without an id has no files, and none are asked for.
	 *
	 * @return void
	 */
	public function testARecordWithoutAnIdHasNoFiles(): void {
		$files = $this->createMock(originalClassName: FileService::class);
		$files->expects($this->never())->method('getFiles');
		$logger = new CapturingLogger();

		$entries = (new PortalFileEntries(fileService: $files, logger: $logger))->forRecord(schema: 'report-card', row: ['title' => 'Rapport']);

		self::assertSame(expected: [], actual: $entries);
		self::assertSame(expected: [], actual: $logger->records);
	}//end testARecordWithoutAnIdHasNoFiles()

	/**
	 * A listing that fails gives no entries and a warning with the reason.
	 *
	 * @return void
	 */
	public function testAFailingListingIsLoggedAndEmpty(): void {
		$files = $this->createMock(originalClassName: FileService::class);
		$files->expects($this->once())->method('getFiles')->with('rc-1')->willThrowException(new RuntimeException('folder gone'));
		$logger = new CapturingLogger();

		$entries = (new PortalFileEntries(fileService: $files, logger: $logger))->forRecord(schema: 'report-card', row: ['id' => 'rc-1']);

		self::assertSame(expected: [], actual: $entries);
		self::assertCount(expectedCount: 1, haystack: $logger->records);
		self::assertSame(expected: 'warning', actual: $logger->records[0]['level']);
		self::assertSame(expected: ['reason' => 'folder gone'], actual: $logger->records[0]['context']);
	}//end testAFailingListingIsLoggedAndEmpty()
}//end class
