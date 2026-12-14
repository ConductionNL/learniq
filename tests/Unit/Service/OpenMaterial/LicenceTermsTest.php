<?php
/**
 * Learniq LicenceTerms tests
 *
 * The notes of one migrated privacy request: the marker line, an unmapped
 * kind, the description and the audit trail.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\OpenMaterial
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/open-learning-material/spec.md
 */

declare(strict_types=1);


declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\OpenMaterial;

use OCA\Learniq\Service\OpenMaterial\LicenceTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the licence rules.
 *
 * @spec openspec/specs/open-learning-material/spec.md
 */
#[CoversClass(LicenceTerms::class)]
class LicenceTermsTest extends TestCase {

	/**
	 * Licence codes with whether each is open, forbids derivatives, forbids commercial use.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool}>
	 */
	public static function licences(): array {
		return [
			'cc0'          => ['CC0-1.0', true, false, false],
			'pdm'          => ['PDM', true, false, false],
			'by 4'         => ['CC-BY-4.0', true, false, false],
			'by 3'         => ['CC-BY-3.0', true, false, false],
			'by-sa'        => ['CC-BY-SA-4.0', true, false, false],
			'by-nc'        => ['CC-BY-NC-4.0', true, false, true],
			'by-nc-sa'     => ['CC-BY-NC-SA-3.0', true, false, true],
			'by-nd'        => ['CC-BY-ND-4.0', true, true, false],
			'by-nc-nd'     => ['CC-BY-NC-ND-4.0', true, true, true],
			'by 2'         => ['CC-BY-2.0', false, false, false],
			'lowercase'    => ['cc-by-4.0', false, false, false],
			'proprietary'  => ['All rights reserved', false, false, false],
			'empty'        => ['', false, false, false],
			'trailing'     => ['CC-BY-4.0x', false, false, false],
			'nd unknown'   => ['CC-BY-ND-2.0', false, false, false],
		];
	}//end licences()

	/**
	 * Only CC0, PDM and CC BY 3.0 / 4.0 variants are open.
	 *
	 * @param string $code  The licence.
	 * @param bool   $open  Expected openness.
	 * @param bool   $nd    Expected derivative ban.
	 * @param bool   $nc    Expected commercial ban.
	 *
	 * @return void
	 */
	#[DataProvider('licences')]
	public function testRules(string $code, bool $open, bool $nd, bool $nc): void {
		$sut = new LicenceTerms();

		$this->assertSame($open, $sut->isOpen($code));
		$this->assertSame($nd, $sut->forbidsDerivatives($code));
		$this->assertSame($nc, $sut->forbidsCommercialUse($code));
		$this->assertSame(($open === true ? $code : 'other'), $sut->storedCode($code));
	}//end testRules()
}//end class
