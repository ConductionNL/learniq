<?php

/**
 * Learniq ExampleSetPreparation unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Kernel\Contracts\ExamplePortalProvisionerInterface;
use OCA\Learniq\Service\ExampleSetDates;
use OCA\Learniq\Service\ExampleSetOrganisation;
use OCA\Learniq\Service\ExampleSetPreparation;
use OCA\Learniq\Service\SharedCodeFilter;
use PHPUnit\Framework\TestCase;

/**
 * The collaborators that prepare an example set before it is imported.
 */
final class ExampleSetPreparationTest extends TestCase {

	/**
	 * Each collaborator reaches the loader as given, under its own name.
	 *
	 * @return void
	 */
	public function testEachCollaboratorIsKeptUnderItsOwnName(): void {
		$sharedCodes  = $this->createStub(type: SharedCodeFilter::class);
		$dates        = $this->createStub(type: ExampleSetDates::class);
		$organisation = $this->createStub(type: ExampleSetOrganisation::class);
		$portals      = $this->createStub(type: ExamplePortalProvisionerInterface::class);

		$preparation = new ExampleSetPreparation(sharedCodes: $sharedCodes, dates: $dates, organisation: $organisation, examplePortals: $portals);

		self::assertSame(expected: $sharedCodes, actual: $preparation->sharedCodes);
		self::assertSame(expected: $dates, actual: $preparation->dates);
		self::assertSame(expected: $organisation, actual: $preparation->organisation);
		self::assertSame(expected: $portals, actual: $preparation->examplePortals);
	}//end testEachCollaboratorIsKeptUnderItsOwnName()
}//end class
