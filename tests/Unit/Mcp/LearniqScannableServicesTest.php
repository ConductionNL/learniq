<?php

/**
 * Tests for LearniqScannableServices: the services OpenRegister scans for MCP tools.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mcp-tool-surface/spec.md#requirement-no-hand-written-mcp-tool-code-remains-in-learniq-req-006
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Mcp;

use OCA\Learniq\Mcp\LearniqScannableServices;
use OCA\Learniq\Service\LearniqAgentTools;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for LearniqScannableServices.
 */
#[CoversClass(\OCA\Learniq\Mcp\LearniqScannableServices::class)]
class LearniqScannableServicesTest extends TestCase {

	/**
	 * The agent tools are the one service scanned.
	 *
	 * @return void
	 */
	public function testTheAgentToolsAreTheOneScannedService(): void {
		self::assertSame([LearniqAgentTools::class], (new LearniqScannableServices())->getScannableServiceClasses());
	}//end testTheAgentToolsAreTheOneScannedService()
}//end class
