<?php

/**
 * Learniq credential expiry notifications test.
 *
 * The credential reminds its learner, and only its learner, at 30 days before the expiry and on the expiry itself.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#scenario-daily-expiry-detection-dispatches-tiered-notifications
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the Credential expiry notification rules as shipped.
 */
class CredentialExpiryNotificationsTest extends TestCase {

	/**
	 * The Credential notification rules as shipped.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rules(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas']['Credential']['x-openregister-notifications'];
	}//end rules()

	/**
	 * The thirty day reminder fires once, when the days until expiry drop to 30 or fewer.
	 *
	 * @return void
	 */
	public function testTheLearnerIsRemindedAtThirtyDays(): void {
		$rule = $this->rules()['expiringSoon'];

		$this->assertTrue($rule['enabled']);
		$this->assertSame('calculatedChange', $rule['trigger']['type']);
		$this->assertSame('daysUntilExpiry', $rule['trigger']['field']);
		$this->assertSame(['lte' => 30], $rule['trigger']['condition']);
		$this->assertSame(['gt' => 30], $rule['trigger']['previously']);
	}//end testTheLearnerIsRemindedAtThirtyDays()

	/**
	 * The expiry itself notifies on the `expire` transition.
	 *
	 * @return void
	 */
	public function testTheLearnerIsToldWhenTheCredentialExpires(): void {
		$rule = $this->rules()['expired'];

		$this->assertTrue($rule['enabled']);
		$this->assertSame(['type' => 'transition', 'action' => 'expire'], $rule['trigger']);
	}//end testTheLearnerIsToldWhenTheCredentialExpires()

	/**
	 * Both expiry rules go to the learner alone, and no 90 or 60 day tier exists.
	 *
	 * @return void
	 */
	public function testOnlyTheLearnerIsNotifiedAndNoOtherTierExists(): void {
		$rules = $this->rules();

		foreach (['expiringSoon', 'expired'] as $name) {
			$this->assertSame([['kind' => 'field', 'field' => 'learnerUserId']], $rules[$name]['recipients'], $name);
		}

		foreach ($rules as $name => $rule) {
			$limit = ($rule['trigger']['condition']['lte'] ?? null);
			if ($limit !== null) {
				$this->assertSame(30, $limit, $name);
			}
		}
	}//end testOnlyTheLearnerIsNotifiedAndNoOtherTierExists()
}//end class
