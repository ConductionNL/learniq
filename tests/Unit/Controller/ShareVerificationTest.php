<?php

/**
 * ShareVerification: the defaults and write rules callers rely on.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portable-learning-record/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use Error;
use OCA\Learniq\Controller\ShareVerification;
use PHPUnit\Framework\TestCase;

/**
 * A share check is either a refusal reason or a bundle.
 */
final class ShareVerificationTest extends TestCase {

	/**
	 * A refusal carries its reason and no bundle.
	 *
	 * @return void
	 */
	public function testARefusalCarriesItsReasonAndNoBundle(): void {
		$result = new ShareVerification(reason: 'expired');

		$this->assertSame('expired', $result->reason);
		$this->assertNull($result->bundle);
	}//end testARefusalCarriesItsReasonAndNoBundle()

	/**
	 * An accepted share has no reason and holds the bundle.
	 *
	 * @return void
	 */
	public function testAnAcceptedShareHasNoReasonAndHoldsTheBundle(): void {
		$result = new ShareVerification(reason: null, bundle: ['id' => 'b1']);

		$this->assertNull($result->reason);
		$this->assertSame(['id' => 'b1'], $result->bundle);
	}//end testAnAcceptedShareHasNoReasonAndHoldsTheBundle()

	/**
	 * The outcome cannot be rewritten after the check.
	 *
	 * @return void
	 */
	public function testTheOutcomeIsReadOnly(): void {
		$result = new ShareVerification(reason: 'expired');

		$this->expectException(Error::class);
		$result->reason = null;
	}//end testTheOutcomeIsReadOnly()
}//end class
