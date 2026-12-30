<?php

/**
 * Which licences make a learning material open, and what they forbid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/open-learning-material/spec.md#requirement-licence-rules-are-enforced-on-the-server
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\OpenMaterial;

use OCA\Learniq\Service\OpenMaterial\LicenceTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\OpenMaterial\LicenceTerms::class)]
class LicenceTermsTest extends TestCase {

	/**
	 * Public-domain marks and Creative Commons Attribution licences of version 3.0 or 4.0 are open.
	 *
	 * @return void
	 */
	public function testPublicDomainAndAttributionLicencesAreOpen(): void {
		$terms = new LicenceTerms();

		$open = ['CC0-1.0', 'PDM', 'CC-BY-4.0', 'CC-BY-3.0', 'CC-BY-SA-4.0'];
		$open = array_merge($open, ['CC-BY-NC-4.0', 'CC-BY-NC-SA-4.0', 'CC-BY-ND-4.0', 'CC-BY-NC-ND-3.0']);
		foreach ($open as $licence) {
			$this->assertTrue($terms->isOpen($licence), $licence);
		}
	}//end testPublicDomainAndAttributionLicencesAreOpen()

	/**
	 * Anything else, including an old version or another case, is not open.
	 *
	 * @return void
	 */
	public function testOtherLicencesAreNotOpen(): void {
		$terms = new LicenceTerms();

		foreach (['', 'all-rights-reserved', 'CC-BY-2.0', 'CC-BY-4.0 ', 'cc-by-4.0', 'CC-BY-XX-4.0', 'MIT', 'other'] as $licence) {
			$this->assertFalse($terms->isOpen($licence), $licence);
		}
	}//end testOtherLicencesAreNotOpen()

	/**
	 * Only a no-derivatives open licence forbids derivatives.
	 *
	 * @return void
	 */
	public function testOnlyNoDerivativesForbidsDerivatives(): void {
		$terms = new LicenceTerms();

		$this->assertTrue($terms->forbidsDerivatives('CC-BY-ND-4.0'));
		$this->assertTrue($terms->forbidsDerivatives('CC-BY-NC-ND-4.0'));
		$this->assertFalse($terms->forbidsDerivatives('CC-BY-4.0'));
		$this->assertFalse($terms->forbidsDerivatives('CC-BY-NC-SA-4.0'));
		$this->assertFalse($terms->forbidsDerivatives('CC0-1.0'));
		$this->assertFalse($terms->forbidsDerivatives('closed-ND-'));
	}//end testOnlyNoDerivativesForbidsDerivatives()

	/**
	 * Only a non-commercial open licence forbids commercial use.
	 *
	 * @return void
	 */
	public function testOnlyNonCommercialForbidsCommercialUse(): void {
		$terms = new LicenceTerms();

		$this->assertTrue($terms->forbidsCommercialUse('CC-BY-NC-4.0'));
		$this->assertTrue($terms->forbidsCommercialUse('CC-BY-NC-ND-3.0'));
		$this->assertFalse($terms->forbidsCommercialUse('CC-BY-SA-4.0'));
		$this->assertFalse($terms->forbidsCommercialUse('PDM'));
		$this->assertFalse($terms->forbidsCommercialUse('closed-NC'));
	}//end testOnlyNonCommercialForbidsCommercialUse()

	/**
	 * An open licence is stored as it is, anything else as "other".
	 *
	 * @return void
	 */
	public function testAnUnknownLicenceIsStoredAsOther(): void {
		$terms = new LicenceTerms();

		$this->assertSame('CC-BY-4.0', $terms->storedCode('CC-BY-4.0'));
		$this->assertSame('CC0-1.0', $terms->storedCode('CC0-1.0'));
		$this->assertSame('other', $terms->storedCode('MIT'));
		$this->assertSame('other', $terms->storedCode(''));
	}//end testAnUnknownLicenceIsStoredAsOther()
}//end class
