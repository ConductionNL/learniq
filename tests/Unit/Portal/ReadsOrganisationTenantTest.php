<?php
/**
 * Learniq ReadsOrganisationTenant tests
 *
 * An OpenRegister organisation becomes a portal tenant only when it has both
 * a slug and a uuid.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalTenant;
use OCA\Learniq\Portal\ReadsOrganisationTenant;
use PHPUnit\Framework\TestCase;

/**
 * Tests for turning an organisation entity into a tenant.
 *
 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
 */
class ReadsOrganisationTenantTest extends TestCase {

	/**
	 * Run the trait's tenantOf on an organisation.
	 *
	 * @param object $organisation The organisation entity.
	 *
	 * @return PortalTenant|null
	 */
	private function tenantOf(object $organisation): ?PortalTenant {
		$reader = new class () {
			use ReadsOrganisationTenant;

			/**
			 * Expose the trait's private method.
			 *
			 * @param object $organisation The organisation entity.
			 *
			 * @return PortalTenant|null
			 */
			public function read(object $organisation): ?PortalTenant {
				return $this->tenantOf($organisation);
			}
		};

		return $reader->read($organisation);
	}//end tenantOf()

	/**
	 * An organisation with a slug and a uuid becomes a tenant carrying both.
	 *
	 * @return void
	 */
	public function testOrganisationWithSlugAndUuidBecomesTenant(): void {
		$organisation = new class () {
			public function getSlug(): string {
				return 'acme';
			}

			public function getUuid(): string {
				return 'uuid-1';
			}
		};

		$tenant = $this->tenantOf($organisation);

		$this->assertInstanceOf(PortalTenant::class, $tenant);
		$this->assertSame('acme', $tenant->slug);
		$this->assertSame('uuid-1', $tenant->uuid);
	}//end testOrganisationWithSlugAndUuidBecomesTenant()

	/**
	 * Accessors answered by __call, as on an OpenRegister Entity, still count.
	 *
	 * @return void
	 */
	public function testAccessorsAnsweredByMagicCallAreRead(): void {
		$organisation = new class () {
			public function __call(string $name, array $arguments): string {
				return match ($name) {
					'getSlug' => 'magic',
					'getUuid' => 'uuid-magic',
					default => '',
				};
			}
		};

		$tenant = $this->tenantOf($organisation);

		$this->assertSame('magic', $tenant?->slug);
		$this->assertSame('uuid-magic', $tenant?->uuid);
	}//end testAccessorsAnsweredByMagicCallAreRead()

	/**
	 * Surrounding whitespace is trimmed from the slug and the uuid.
	 *
	 * @return void
	 */
	public function testSlugAndUuidAreTrimmed(): void {
		$organisation = new class () {
			public function getSlug(): string {
				return '  acme ';
			}

			public function getUuid(): string {
				return " uuid-1\n";
			}
		};

		$tenant = $this->tenantOf($organisation);

		$this->assertSame('acme', $tenant?->slug);
		$this->assertSame('uuid-1', $tenant?->uuid);
	}//end testSlugAndUuidAreTrimmed()

	/**
	 * A blank slug or a blank uuid gives no tenant.
	 *
	 * @return void
	 */
	public function testBlankSlugOrUuidGivesNoTenant(): void {
		$blankSlug = new class () {
			public function getSlug(): string {
				return '   ';
			}

			public function getUuid(): string {
				return 'uuid-1';
			}
		};
		$blankUuid = new class () {
			public function getSlug(): string {
				return 'acme';
			}

			public function getUuid(): ?string {
				return null;
			}
		};

		$this->assertNull($this->tenantOf($blankSlug));
		$this->assertNull($this->tenantOf($blankUuid));
	}//end testBlankSlugOrUuidGivesNoTenant()

	/**
	 * An object without both accessors gives no tenant.
	 *
	 * @return void
	 */
	public function testObjectWithoutAccessorsGivesNoTenant(): void {
		$onlySlug = new class () {
			public function getSlug(): string {
				return 'acme';
			}
		};

		$this->assertNull($this->tenantOf($onlySlug));
		$this->assertNull($this->tenantOf(new \stdClass()));
	}//end testObjectWithoutAccessorsGivesNoTenant()
}//end class
