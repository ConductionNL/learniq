<?php

/**
 * Tests for CredentialPage: one page of credentials to read.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CredentialPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CredentialPage.
 */
#[CoversClass(\OCA\Learniq\Service\CredentialPage::class)]
class CredentialPageTest extends TestCase {

	/**
	 * A page carries where it starts and how many it reads.
	 *
	 * @return void
	 */
	public function testAPageCarriesItsOffsetAndLimit(): void {
		$page = new CredentialPage(offset: 200, limit: 100);

		self::assertSame([200, 100], [$page->offset, $page->limit]);
	}//end testAPageCarriesItsOffsetAndLimit()
}//end class
