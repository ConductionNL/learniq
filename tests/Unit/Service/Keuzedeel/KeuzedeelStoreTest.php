<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-an-mbo-student-chooses-a-keuzedeel-inside-its-window
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Keuzedeel;

use OCA\Learniq\Service\Keuzedeel\KeuzedeelStore;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Keuzedeel\KeuzedeelStore::class)]
#[UsesClass(\OCA\Learniq\Service\Keuzedeel\KeuzedeelRules::class)]
class KeuzedeelStoreTest extends TestCase {

	/**
	 * Only offered keuzedelen of her programme and groups, from her live enrolments.
	 *
	 * @return void
	 */
	public function testOffersForTheStudent(): void {
		$offers = $this->store()->offersFor('milan');

		self::assertSame(expected: ['kd-all', 'kd-prog', 'kd-group'], actual: array_column($offers, 'id'));
	}//end testOffersForTheStudent()

	/**
	 * One offer by id, her own choices, and nothing for an unknown id.
	 *
	 * @return void
	 */
	public function testOfferAndChoices(): void {
		$store = $this->store();

		self::assertSame(expected: 'kd-prog', actual: $store->offer('kd-prog')['id']);
		self::assertNull(actual: $store->offer('nope'));
		self::assertNull(actual: $store->offer(''));
		self::assertSame(expected: ['kc-1'], actual: array_column($store->choices(['learnerId' => 'milan']), 'id'));
	}//end testOfferAndChoices()

	/**
	 * A choice is saved as the system into the keuzedeel-choice schema and comes back as stored.
	 *
	 * @return void
	 */
	public function testSaveChoiceWritesWithoutRbac(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())
			->method('saveObject')
			->willReturnCallback(
				static function (array $object, ObjectSaveOptions $options, bool $_rbac = true): ObjectEntity {
					self::assertSame(expected: 'learniq', actual: $options->target->register);
					self::assertSame(expected: 'keuzedeel-choice', actual: $options->target->schema);
					self::assertFalse(condition: $_rbac);
					return OrEntityFactory::make($object + ['id' => 'kc-9'], 'keuzedeel-choice');
				}
			);

		$saved = (new KeuzedeelStore(objectService: $objects))->saveChoice(['learnerId' => 'milan', 'offerId' => 'kd-prog']);

		self::assertSame(expected: 'kc-9', actual: $saved['id']);
		self::assertSame(expected: 'kd-prog', actual: $saved['offerId']);
	}//end testSaveChoiceWritesWithoutRbac()

	/**
	 * The store over an in-memory register.
	 *
	 * @return KeuzedeelStore
	 */
	private function store(): KeuzedeelStore {
		$rows = [
			'enrolment'        => [
				['id' => 'en-1', 'learnerId' => 'milan', 'programmeId' => 'p-1', 'cohortId' => 'mt3a', 'lifecycle' => 'active'],
				['id' => 'en-2', 'learnerId' => 'milan', 'programmeId' => 'p-old', 'cohortId' => 'old', 'lifecycle' => 'withdrawn'],
			],
			'keuzedeel-offer'  => [
				['id' => 'kd-all', 'lifecycle' => 'offered'],
				['id' => 'kd-prog', 'programmeId' => 'p-1', 'lifecycle' => 'offered'],
				['id' => 'kd-group', 'cohortIds' => ['mt3a'], 'lifecycle' => 'offered'],
				['id' => 'kd-old', 'programmeId' => 'p-old', 'lifecycle' => 'offered'],
				['id' => 'kd-gone', 'lifecycle' => 'withdrawn'],
			],
			'keuzedeel-choice' => [['id' => 'kc-1', 'learnerId' => 'milan'], ['id' => 'kc-2', 'learnerId' => 'sara']],
		];
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config = []) use ($rows): array {
				$schema = (string) $config['filters']['schema'];
				return array_map(static fn (array $row): ObjectEntity => OrEntityFactory::make($row, $schema), $rows[$schema] ?? []);
			}
		);

		return new KeuzedeelStore(objectService: $objects);
	}//end store()
}//end class
