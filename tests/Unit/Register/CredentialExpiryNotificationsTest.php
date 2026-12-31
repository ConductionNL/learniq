<?php

/**
 * Learniq credential expiry notifications test.
 *
 * The credential reminds its learner, the learner's manager and the compliance officers at 90, 60 and 30 days before the expiry, and tells the learner on the expiry itself.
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
	 * The reminders reach the learner, the manager and the compliance officers, the expiry only the learner, and no tier lies outside 90, 60 and 30 days.
	 *
	 * @return void
	 */
	public function testEachReminderReachesTheLearnerTheManagerAndTheComplianceOfficers(): void {
		$rules = $this->rules();

		$this->assertSame([['kind' => 'field', 'field' => 'learnerUserId']], $rules['expired']['recipients']);

		foreach (['expiringIn90Days', 'expiringIn60Days', 'expiringSoon'] as $name) {
			$this->assertSame(
				[
					['kind' => 'field', 'field' => 'learnerUserId'],
					['kind' => 'field', 'field' => 'learnerManagerUserId'],
					['kind' => 'groups', 'groups' => ['compliance-officers']],
				],
				$rules[$name]['recipients'],
				$name
			);
		}

		foreach ($rules as $name => $rule) {
			$limit = ($rule['trigger']['condition']['lte'] ?? null);
			if ($limit !== null) {
				$this->assertContains($limit, [90, 60, 30], $name);
			}
		}

	}//end testEachReminderReachesTheLearnerTheManagerAndTheComplianceOfficers()
}//end class
