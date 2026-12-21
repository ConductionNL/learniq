<?php

/**
 * Unit tests for the per-purpose image-material consent a learner profile holds.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the consent record of a learner profile is one answer per purpose.
 */
class LearnerConsentRegisterTest extends TestCase {

	/**
	 * Each purpose is its own boolean that stays unset until staff decide it.
	 *
	 * @return void
	 * @spec   openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-school-records-per-purpose-consent-for-a-learner
	 */
	public function testEveryPurposeIsItsOwnUndecidedAnswer(): void {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$this->assertIsArray($register);
		$consent = $register['components']['schemas']['LearnerProfile']['properties']['beeldmateriaalConsent'];

		$this->assertSame(['website', 'socialMedia', 'schoolgids', 'classPhoto', 'video'], array_keys($consent['properties']));
		foreach ($consent['properties'] as $purpose => $property) {
			$this->assertSame('boolean', $property['type'], "$purpose is a yes or no");
			$this->assertTrue($property['nullable'], "$purpose can still be undecided");
			$this->assertNull($property['default'], "$purpose starts undecided, not refused");
		}

		// Setting one purpose never requires another, so each persists alone.
		$this->assertArrayNotHasKey('required', $consent);
	}//end testEveryPurposeIsItsOwnUndecidedAnswer()
}//end class
