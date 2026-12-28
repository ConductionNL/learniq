<?php

/**
 * Learniq StandardProtocolPaths unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Middleware\Support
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
 * @spec openspec/specs/api-contract/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Middleware\Support;

use OCA\Learniq\Middleware\Support\StandardProtocolPaths;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for StandardProtocolPaths::appRelative().
 */
#[CoversClass(\OCA\Learniq\Middleware\Support\StandardProtocolPaths::class)]
class StandardProtocolPathsTest extends TestCase {

	/**
	 * A path under the app root is cut to what follows the root; any other is kept, with a leading slash.
	 *
	 * @return void
	 */
	public function testAPathIsMadeRelativeToTheAppRoot(): void {
		self::assertSame('/api/v1/lrs/statements', StandardProtocolPaths::appRelative(path: '/index.php/apps/learniq/api/v1/lrs/statements'));
		self::assertSame('/api/courses', StandardProtocolPaths::appRelative(path: 'apps/learniq/api/courses'));
		self::assertSame('/api/courses', StandardProtocolPaths::appRelative(path: 'api/courses'));
		self::assertSame('/apps/learniqx/api', StandardProtocolPaths::appRelative(path: '/apps/learniqx/api'));
	}//end testAPathIsMadeRelativeToTheAppRoot()
}//end class
