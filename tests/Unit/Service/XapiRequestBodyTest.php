<?php

/**
 * Learniq XapiRequestBody unit tests.
 *
 * @category Tests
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

use OCA\Learniq\Service\XapiRequestBody;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The raw request body.
 */
#[CoversClass(\OCA\Learniq\Service\XapiRequestBody::class)]
class XapiRequestBodyTest extends TestCase {

	/**
	 * Outside a web request there is no body: the read is empty.
	 *
	 * @return void
	 */
	public function testWithoutARequestTheBodyIsEmpty(): void {
		self::assertSame('', (new XapiRequestBody())->read(maxBytes: 1024));
	}//end testWithoutARequestTheBodyIsEmpty()
}//end class
