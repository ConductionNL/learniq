<?php

/**
 * Tests for PortalApplicationRounds: the admissions round an applicant
 * applies to through the portal.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Portal\PortalTenant;
use OCA\Learniq\Portal\PortalTenants;
use OCA\Learniq\Service\Portal\PortalApplicationRounds;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for PortalApplicationRounds.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\PortalApplicationRounds::class)]
#[UsesClass(\OCA\Learniq\Portal\PortalTenant::class)]
class PortalApplicationRoundsTest extends TestCase {

	private const ORG = 'uuid-roc';

	/**
	 * The rounds over a store with these rounds by id, and these open rounds.
	 *
	 * @param array<string, array<string, mixed>|null> $byId Rounds by id; null makes find() answer null; absent throws.
	 * @param array<int, mixed>                        $open What the open-round read answers.
	 *
	 * @return PortalApplicationRounds
	 */
	private function rounds(array $byId, array $open=[]): PortalApplicationRounds {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options = null) use ($byId) {
				if (array_key_exists((string)$id, $byId) === false) {
					throw new RuntimeException('not found');
				}

				if ($byId[$id] === null) {
					return null;
				}

				return OrEntityFactory::make($byId[$id] + ['id' => $id, '@self' => ['organisation' => self::ORG]], (string)$options?->schema);
			}
		);
		$objects->method('findAll')->willReturn($open);
		$tenants = $this->createMock(PortalTenants::class);
		$tenants->method('bySlug')->willReturnCallback(
			static fn (string $slug): ?PortalTenant => ($slug === 'roc' ? new PortalTenant(slug: 'roc', uuid: self::ORG) : null)
		);

		return new PortalApplicationRounds(objectService: $objects, tenants: $tenants);
	}//end rounds()

	/**
	 * A named open round of the portal's organisation is the round applied for.
	 *
	 * @return void
	 */
	public function testANamedOpenRoundIsChosen(): void {
		$answer = $this->rounds(byId: ['r1' => ['lifecycle' => 'open', 'name' => 'Instroom 2027']])->forPortal(organisation: 'roc', roundId: ' r1 ');

		self::assertIsArray($answer);
		self::assertSame('r1', $answer['round']['id']);
		self::assertSame('Instroom 2027', $answer['round']['name']);
		self::assertSame(self::ORG, $answer['tenant']->uuid);
	}//end testANamedOpenRoundIsChosen()

	/**
	 * An unknown portal, a round that cannot be read or is null, and a closed round are refused.
	 *
	 * @return void
	 */
	public function testRefusals(): void {
		$rounds = $this->rounds(byId: ['r-null' => null, 'r-closed' => ['lifecycle' => 'closed']]);

		self::assertSame('not-found', $rounds->forPortal(organisation: 'other', roundId: 'r-closed'));
		self::assertSame('not-found', $rounds->forPortal(organisation: 'roc', roundId: 'r-gone'));
		self::assertSame('not-found', $rounds->forPortal(organisation: 'roc', roundId: 'r-null'));
		self::assertSame('closed', $rounds->forPortal(organisation: 'roc', roundId: 'r-closed'));
	}//end testRefusals()

	/**
	 * Without a named round the one open round of the organisation is chosen,
	 * entity rows included; none or several are refused.
	 *
	 * @return void
	 */
	public function testTheOneOpenRoundIsChosen(): void {
		$mine  = OrEntityFactory::make(['id' => 'r1', 'lifecycle' => 'open', '@self' => ['organisation' => self::ORG]], 'admissions-round');
		$other = ['id' => 'r2', 'lifecycle' => 'open', '@self' => ['organisation' => 'uuid-elsewhere']];

		$answer = $this->rounds(byId: [], open: [$mine, $other])->forPortal(organisation: 'roc', roundId: '');
		self::assertIsArray($answer);
		self::assertSame('r1', $answer['round']['id']);

		self::assertSame('no-round', $this->rounds(byId: [], open: [$other])->forPortal(organisation: 'roc', roundId: ''));
		self::assertSame('choose-round', $this->rounds(byId: [], open: [$mine, $mine])->forPortal(organisation: 'roc', roundId: ''));
	}//end testTheOneOpenRoundIsChosen()
}//end class
