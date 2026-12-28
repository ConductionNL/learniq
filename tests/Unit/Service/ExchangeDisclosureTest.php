<?php

/**
 * Learniq ExchangeDisclosure unit tests.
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
 * @spec openspec/specs/data-exchange/spec.md#requirement-what-may-leave-is-decided-by-learniq-per-mapping
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ExchangeDisclosure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for which targets are statutory and which fields they require.
 */
#[CoversClass(\OCA\Learniq\Service\ExchangeDisclosure::class)]
class ExchangeDisclosureTest extends TestCase {

	/**
	 * Only the statutory targets need a known field list.
	 *
	 * @return void
	 */
	public function testOnlyStatutoryTargetsAreStatutory(): void {
		$disclosure = new ExchangeDisclosure();

		self::assertTrue($disclosure->isStatutory(target: 'bron-rod'));
		self::assertTrue($disclosure->isStatutory(target: 'swv'));
		self::assertFalse($disclosure->isStatutory(target: 'leerplicht'));
		self::assertFalse($disclosure->isStatutory(target: 'BRON-ROD'));
	}//end testOnlyStatutoryTargetsAreStatutory()

	/**
	 * A known mapping's list wins over the target's; otherwise the target's list, or none.
	 *
	 * @return void
	 */
	public function testTheMappingsRequiredFieldsWinOverTheTargets(): void {
		$disclosure = new ExchangeDisclosure();

		self::assertSame(
			['eckId', 'birthDate', 'schoolId', 'persoonsgebondenNummer', 'persoonsgebondenNummerType'],
			$disclosure->requiredFor(target: 'oso', mappingSlug: ExchangeDisclosure::ROD_LEARNER_MAPPING)
		);
		self::assertSame(['eckId', 'birthDate', 'schoolId'], $disclosure->requiredFor(target: 'bron-rod', mappingSlug: 'unknown-mapping'));
		self::assertSame(['learnerId', 'windowStart', 'windowEnd'], $disclosure->requiredFor(target: 'leerplicht'));
		self::assertSame([], $disclosure->requiredFor(target: 'swv'));
	}//end testTheMappingsRequiredFieldsWinOverTheTargets()
}//end class
