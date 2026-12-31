<?php

/**
 * Unit tests for the expiry notices the credential schema declares.
 *
 * Asserts the `x-openregister-notifications` that `lib/Settings/learniq_register.json`
 * declares on Credential for expiry: the notice when fewer than 30 days remain,
 * computed daily from `daysUntilExpiry`, and the notice when it expires.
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
 * @spec openspec/specs/certification/spec.md#requirement-detect-expiries-on-a-daily-schedule
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the expiry notices of the Credential schema.
 */
class CredentialExpiryNoticeRegisterTest extends TestCase {

	/**
	 * The notifications the Credential schema declares.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $notices;

	/**
	 * Load the Credential notifications once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(filename: __DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse(condition: $raw, message: 'learniq_register.json must be readable');

		$decoded = json_decode(json: $raw, associative: true);
		$this->assertIsArray(actual: $decoded, message: 'learniq_register.json must be valid JSON');
		$this->notices = $decoded['components']['schemas']['Credential']['x-openregister-notifications'];

	}//end setUp()

	/**
	 * The learner, the learner's manager and the compliance officers are told once when the days left drop to 30 or fewer.
	 *
	 * @return void
	 */
	public function testTheLearnerIsToldWhenThirtyDaysRemain(): void {
		$notice = $this->notices['expiringSoon'];

		$this->assertTrue(condition: $notice['enabled']);
		$this->assertSame(expected: 'calculatedChange', actual: $notice['trigger']['type']);
		$this->assertSame(expected: 'daysUntilExpiry', actual: $notice['trigger']['field']);
		$this->assertSame(expected: ['lte' => 30], actual: $notice['trigger']['condition']);
		$this->assertSame(expected: ['gt' => 30], actual: $notice['trigger']['previously'], message: 'told once, on the day it crosses 30');
		$this->assertSame(
			expected: [
				['kind' => 'field', 'field' => 'learnerUserId'],
				['kind' => 'field', 'field' => 'learnerManagerUserId'],
				['kind' => 'groups', 'groups' => ['compliance-officers']],
			],
			actual: $notice['recipients']
		);

	}//end testTheLearnerIsToldWhenThirtyDaysRemain()

	/**
	 * The learner is told when the credential expires.
	 *
	 * @return void
	 */
	public function testTheLearnerIsToldWhenItExpires(): void {
		$notice = $this->notices['expired'];

		$this->assertTrue(condition: $notice['enabled']);
		$this->assertSame(expected: ['type' => 'transition', 'action' => 'expire'], actual: $notice['trigger']);
		$this->assertSame(expected: [['kind' => 'field', 'field' => 'learnerUserId']], actual: $notice['recipients']);

	}//end testTheLearnerIsToldWhenItExpires()
}//end class
