<?php

/**
 * Unit tests for ExamplePortalTarget: the portal an example account is granted on, by slug and organisation.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use Error;
use OCA\Learniq\Portal\ExamplePortalTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Portal\ExamplePortalTarget::class)]
class ExamplePortalTargetTest extends TestCase {

	/**
	 * The slug and the organisation come back as they were given.
	 *
	 * @return void
	 */
	public function testTheSlugAndOrganisationAreKept(): void {
		$target = new ExamplePortalTarget(slug: 'bpv-portal', organisation: 'Bakkerij De Korenaar');

		self::assertSame('bpv-portal', $target->slug);
		self::assertSame('Bakkerij De Korenaar', $target->organisation);
	}//end testTheSlugAndOrganisationAreKept()

	/**
	 * A portal without an organisation keeps the empty string, not null.
	 *
	 * @return void
	 */
	public function testAnEmptyOrganisationStaysEmpty(): void {
		$target = new ExamplePortalTarget(slug: 'bpv-portal', organisation: '');

		self::assertSame('', $target->organisation);
	}//end testAnEmptyOrganisationStaysEmpty()

	/**
	 * Once made, the target cannot be pointed at another portal.
	 *
	 * @return void
	 */
	public function testTheTargetCannotBeChanged(): void {
		$target = new ExamplePortalTarget(slug: 'bpv-portal', organisation: 'Bakkerij De Korenaar');

		$this->expectException(Error::class);
		// @phpstan-ignore-next-line property.readOnlyAssignOutOfClass -- the write is what the test proves is refused.
		$target->slug = 'other-portal';
	}//end testTheTargetCannotBeChanged()
}//end class
