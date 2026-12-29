<?php

/**
 * Unit tests for ImportDecision
 *
 * @category Test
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
 * @spec openspec/specs/open-learning-material/spec.md#requirement-licence-rules-are-enforced-on-the-server
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\OpenMaterial;

use OCA\Learniq\Service\OpenMaterial\ImportDecision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The link, copy or refused decision of an import and its non-commercial flag.
 */
#[CoversClass(ImportDecision::class)]
class ImportDecisionTest extends TestCase {

	/**
	 * A new decision is not flagged and serialises with its mode and reason.
	 *
	 * @return void
	 */
	public function testDecisionIsCommercialByDefault(): void {
		$decision = new ImportDecision(mode: ImportDecision::REFUSED, reason: 'no-derivatives');

		self::assertFalse($decision->isNonCommercial());
		self::assertSame(['mode' => 'refused', 'reason' => 'no-derivatives', 'nonCommercial' => false], $decision->toArray());
	}//end testDecisionIsCommercialByDefault()

	/**
	 * Flagging returns a new decision and leaves the original as it was.
	 *
	 * @return void
	 */
	public function testWithNonCommercialReturnsFlaggedCopy(): void {
		$decision = new ImportDecision(mode: ImportDecision::COPY, reason: 'attribution');
		$flagged = $decision->withNonCommercial(nonCommercial: true);

		self::assertNotSame($decision, $flagged);
		self::assertFalse($decision->isNonCommercial());
		self::assertTrue($flagged->isNonCommercial());
		self::assertSame(['mode' => 'copy', 'reason' => 'attribution', 'nonCommercial' => true], $flagged->toArray());
		self::assertFalse($flagged->withNonCommercial(nonCommercial: false)->isNonCommercial());
	}//end testWithNonCommercialReturnsFlaggedCopy()

	/**
	 * The three modes keep their API values.
	 *
	 * @return void
	 */
	public function testModeValues(): void {
		self::assertSame('link', ImportDecision::LINK);
		self::assertSame('copy', ImportDecision::COPY);
		self::assertSame('refused', ImportDecision::REFUSED);
	}//end testModeValues()
}//end class
