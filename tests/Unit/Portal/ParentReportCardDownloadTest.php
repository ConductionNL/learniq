<?php

/**
 * Tests for the guardian's report card download.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/report-card/spec.md#requirement-a-guardian-downloads-the-published-report-card
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalContributionProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The parent audience may download the PDF of its own child's published
 * report card and nothing else.
 */
#[CoversClass(PortalContributionProvider::class)]
class ParentReportCardDownloadTest extends TestCase {

	/**
	 * The parent collections by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function collections(): array {
		$manifest = (new PortalContributionProvider())->getContribution(['audience' => 'parent']);

		return array_column($manifest['collections'], null, 'id');
	}//end collections()

	/**
	 * The guardian's report cards opt in to the file download.
	 *
	 * @return void
	 * @spec   openspec/specs/report-card/spec.md#scenario-a-guardian-downloads-her-childs-report-card
	 */
	public function testTheReportCardsCollectionDeclaresFilesDownload(): void {
		self::assertTrue($this->collections()['parentReportCards']['filesDownload'] ?? false);
	}//end testTheReportCardsCollectionDeclaresFilesDownload()

	/**
	 * The download is scoped like the read: by the guardian's own claim over
	 * the child join, so a card of a child who is not hers is never served.
	 *
	 * @return void
	 * @spec   openspec/specs/report-card/spec.md#scenario-another-childs-report-card
	 */
	public function testTheDownloadIsScopedToTheGuardiansOwnChildren(): void {
		$collection = $this->collections()['parentReportCards'];

		self::assertSame('report-card', $collection['schema']);
		self::assertSame('learnerRef', $collection['scopeField']);
		self::assertSame('guardianRef', $collection['scopeClaim']);
		self::assertNotEmpty($collection['via']);
	}//end testTheDownloadIsScopedToTheGuardiansOwnChildren()

	/**
	 * Only a card published to parents can be downloaded.
	 *
	 * @return void
	 */
	public function testOnlyAPublishedCardIsDownloadable(): void {
		self::assertSame(['lifecycle' => 'published-to-parents'], $this->collections()['parentReportCards']['filter']);
	}//end testOnlyAPublishedCardIsDownloadable()

	/**
	 * No other parent collection opens a file download.
	 *
	 * @return void
	 */
	public function testNoOtherParentCollectionOpensDownloads(): void {
		$downloading = [];
		foreach ($this->collections() as $id => $collection) {
			if (($collection['filesDownload'] ?? false) === true) {
				$downloading[] = $id;
			}
		}

		self::assertSame(['parentReportCards'], $downloading);
	}//end testNoOtherParentCollectionOpensDownloads()
}//end class
