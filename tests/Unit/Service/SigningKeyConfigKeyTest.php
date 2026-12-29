<?php

/**
 * The app config keys that hold a tenant's credential signing key.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-allow-the-credential-signing-key-to-be-rotated-from-settings
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\SigningKeyConfigKey;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SigningKeyConfigKey.
 */
class SigningKeyConfigKeyTest extends TestCase {

	/**
	 * The key is `signing.<purpose>.` and the first 32 hex characters of the tenant's SHA-256.
	 *
	 * @return void
	 */
	public function testKeyFoldsTheTenantIdIntoItsHash(): void {
		$key = SigningKeyConfigKey::forTenant(purpose: SigningKeyConfigKey::PUBLIC, tenantId: 'tenant-1');

		$this->assertSame(expected: 'signing.public.' . substr(hash('sha256', 'tenant-1'), 0, 32), actual: $key);
	}//end testKeyFoldsTheTenantIdIntoItsHash()

	/**
	 * A UUID tenant stays within Nextcloud's 64 character limit, for the longest purpose.
	 *
	 * @return void
	 */
	public function testKeyFitsTheAppConfigLimitForAUuidTenant(): void {
		$key = SigningKeyConfigKey::forTenant(
			purpose: SigningKeyConfigKey::FINGERPRINT,
			tenantId: '3f2b8c1e-7a54-4d0e-9b61-0c5d2e8f7a19'
		);

		$this->assertLessThanOrEqual(expected: 52, actual: strlen($key));
		$this->assertLessThan(expected: 64, actual: strlen($key));
	}//end testKeyFitsTheAppConfigLimitForAUuidTenant()

	/**
	 * Each purpose and each tenant gets its own key, and the same inputs give the same key.
	 *
	 * @return void
	 */
	public function testPurposesAndTenantsDoNotShareAKey(): void {
		$keys = [
			SigningKeyConfigKey::forTenant(purpose: SigningKeyConfigKey::PRIVATE, tenantId: 'a'),
			SigningKeyConfigKey::forTenant(purpose: SigningKeyConfigKey::PUBLIC, tenantId: 'a'),
			SigningKeyConfigKey::forTenant(purpose: SigningKeyConfigKey::ARCHIVED, tenantId: 'a'),
			SigningKeyConfigKey::forTenant(purpose: SigningKeyConfigKey::PRIVATE, tenantId: 'b'),
		];

		$this->assertCount(expectedCount: 4, haystack: array_unique($keys));
		$this->assertSame(
			expected: $keys[0],
			actual: SigningKeyConfigKey::forTenant(purpose: SigningKeyConfigKey::PRIVATE, tenantId: 'a')
		);
	}//end testPurposesAndTenantsDoNotShareAKey()
}//end class
