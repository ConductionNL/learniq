<?php

/**
 * Learniq ImportDecision unit tests.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\OpenMaterial;

use OCA\Learniq\Service\OpenMaterial\ImportDecision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ImportDecision.
 */
#[CoversClass(ImportDecision::class)]
class ImportDecisionTest extends TestCase {

	/**
	 * A new decision is commercial until it is flagged.
	 *
	 * @return void
	 */
	public function testANewDecisionIsNotFlaggedNonCommercial(): void {
		$decision = new ImportDecision(mode: ImportDecision::LINK, reason: 'no-derivatives');

		$this->assertFalse($decision->isNonCommercial());
		$this->assertSame(
			['mode' => 'link', 'reason' => 'no-derivatives', 'nonCommercial' => false],
			$decision->toArray()
		);
	}//end testANewDecisionIsNotFlaggedNonCommercial()

	/**
	 * Flagging returns a new decision with the same mode and reason and leaves the original alone.
	 *
	 * @return void
	 */
	public function testFlaggingNonCommercialReturnsACopyAndKeepsTheOriginal(): void {
		$decision = new ImportDecision(mode: ImportDecision::COPY, reason: 'open-licence');
		$flagged  = $decision->withNonCommercial(true);

		$this->assertNotSame($decision, $flagged);
		$this->assertTrue($flagged->isNonCommercial());
		$this->assertFalse($decision->isNonCommercial());
		$this->assertSame(
			['mode' => 'copy', 'reason' => 'open-licence', 'nonCommercial' => true],
			$flagged->toArray()
		);
	}//end testFlaggingNonCommercialReturnsACopyAndKeepsTheOriginal()

	/**
	 * The flag can be switched off again on a further copy.
	 *
	 * @return void
	 */
	public function testTheFlagCanBeClearedOnAFurtherCopy(): void {
		$flagged = (new ImportDecision(mode: ImportDecision::REFUSED, reason: 'no-licence'))->withNonCommercial(true);
		$cleared = $flagged->withNonCommercial(false);

		$this->assertTrue($flagged->isNonCommercial());
		$this->assertFalse($cleared->isNonCommercial());
		$this->assertSame('refused', $cleared->mode);
		$this->assertSame('no-licence', $cleared->reason);
	}//end testTheFlagCanBeClearedOnAFurtherCopy()

	/**
	 * The three modes keep their API values.
	 *
	 * @return void
	 */
	public function testTheModeConstantsKeepTheirApiValues(): void {
		$this->assertSame('link', ImportDecision::LINK);
		$this->assertSame('copy', ImportDecision::COPY);
		$this->assertSame('refused', ImportDecision::REFUSED);
	}//end testTheModeConstantsKeepTheirApiValues()
}//end class
