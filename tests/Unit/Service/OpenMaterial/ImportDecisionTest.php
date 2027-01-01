<?php

/**
 * Learniq import decision unit tests.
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
 * A decision names link, copy or refused with its reason, and carries the non-commercial flag.
 *
 * @spec openspec/specs/open-learning-material/spec.md#requirement-licence-rules-are-enforced-on-the-server
 */
#[CoversClass(ImportDecision::class)]
class ImportDecisionTest extends TestCase {

	/**
	 * A new decision keeps its mode and reason and is not flagged non-commercial.
	 *
	 * @return void
	 */
	public function testNewDecisionIsCommercialByDefault(): void {
		$decision = new ImportDecision(mode: ImportDecision::LINK, reason: 'no-derivatives');

		$this->assertSame('link', $decision->mode);
		$this->assertSame('no-derivatives', $decision->reason);
		$this->assertFalse($decision->isNonCommercial());
		$this->assertSame(
			['mode' => 'link', 'reason' => 'no-derivatives', 'nonCommercial' => false],
			$decision->toArray()
		);
	}//end testNewDecisionIsCommercialByDefault()

	/**
	 * Flagging returns a new decision and leaves the original untouched.
	 *
	 * @return void
	 */
	public function testWithNonCommercialReturnsFlaggedCopy(): void {
		$decision = new ImportDecision(mode: ImportDecision::COPY, reason: 'open-licence');
		$flagged  = $decision->withNonCommercial(true);

		$this->assertNotSame($decision, $flagged);
		$this->assertFalse($decision->isNonCommercial());
		$this->assertTrue($flagged->isNonCommercial());
		$this->assertSame('copy', $flagged->mode);
		$this->assertSame('open-licence', $flagged->reason);
		$this->assertSame(
			['mode' => 'copy', 'reason' => 'open-licence', 'nonCommercial' => true],
			$flagged->toArray()
		);
	}//end testWithNonCommercialReturnsFlaggedCopy()

	/**
	 * The flag can be switched off again on a flagged decision.
	 *
	 * @return void
	 */
	public function testFlagCanBeClearedAgain(): void {
		$flagged = (new ImportDecision(mode: ImportDecision::REFUSED, reason: 'no-licence'))->withNonCommercial(true);
		$cleared = $flagged->withNonCommercial(false);

		$this->assertTrue($flagged->isNonCommercial());
		$this->assertFalse($cleared->isNonCommercial());
		$this->assertSame('refused', $cleared->mode);
	}//end testFlagCanBeClearedAgain()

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
