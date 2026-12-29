<?php

/**
 * Unit tests for PortalTenant.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalTenant;
use PHPUnit\Framework\TestCase;

/**
 * A tenant owns the rows whose `@self.organisation` is its uuid.
 *
 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
 */
class PortalTenantTest extends TestCase {

	/**
	 * The tenant keeps the slug and uuid it was made with.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
	 */
	public function testTenantKeepsItsSlugAndUuid(): void {
		$tenant = new PortalTenant('acme', 'uuid-acme');
		self::assertSame('acme', $tenant->slug);
		self::assertSame('uuid-acme', $tenant->uuid);
	}//end testTenantKeepsItsSlugAndUuid()

	/**
	 * A row stamped with the tenant uuid belongs to it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
	 */
	public function testOwnsARowOfItsOwnOrganisation(): void {
		$tenant = new PortalTenant('acme', 'uuid-acme');
		self::assertTrue($tenant->owns(['@self' => ['organisation' => 'uuid-acme']]));
	}//end testOwnsARowOfItsOwnOrganisation()

	/**
	 * A row of another organisation does not belong to the tenant.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
	 */
	public function testDoesNotOwnARowOfAnotherOrganisation(): void {
		$tenant = new PortalTenant('acme', 'uuid-acme');
		self::assertFalse($tenant->owns(['@self' => ['organisation' => 'uuid-other']]));
	}//end testDoesNotOwnARowOfAnotherOrganisation()

	/**
	 * A row without an organisation, or without an @self block, belongs to nobody.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
	 */
	public function testDoesNotOwnARowWithoutAnOrganisation(): void {
		$tenant = new PortalTenant('acme', 'uuid-acme');
		self::assertFalse($tenant->owns(['@self' => ['id' => 'row-1']]));
		self::assertFalse($tenant->owns(['@self' => 'not-an-array']));
		self::assertFalse($tenant->owns([]));
	}//end testDoesNotOwnARowWithoutAnOrganisation()

	/**
	 * A tenant with an empty uuid owns no row, not even one with an empty organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
	 */
	public function testATenantWithoutAUuidOwnsNothing(): void {
		$tenant = new PortalTenant('acme', '');
		self::assertFalse($tenant->owns(['@self' => ['organisation' => '']]));
		self::assertFalse($tenant->owns(['@self' => ['organisation' => 'uuid-acme']]));
	}//end testATenantWithoutAUuidOwnsNothing()
}//end class
