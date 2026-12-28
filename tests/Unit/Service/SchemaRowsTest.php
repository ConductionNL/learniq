<?php

/**
 * Learniq SchemaRows tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\SchemaRows;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The rows of one schema as arrays, whatever shape the store answers in.
 */
#[CoversClass(\OCA\Learniq\Service\SchemaRows::class)]
class SchemaRowsTest extends TestCase {

	/**
	 * An entity is read as its object data, a plain array as it is; the read carries the schema and the limit.
	 *
	 * @return void
	 */
	public function testObjectDataReadsEntitiesAndArrays(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('findAll')
			->with(['filters' => ['lifecycle' => 'active', 'register' => 'learniq', 'schema' => 'course'], 'limit' => 5])
			->willReturn([OrEntityFactory::make(['id' => 'c-1', 'name' => 'Meldcode'], 'course'), ['id' => 'c-2', 'name' => 'BHV']]);

		self::assertSame(
			[['id' => 'c-1', 'name' => 'Meldcode'], ['id' => 'c-2', 'name' => 'BHV']],
			(new SchemaRows(objectService: $objects, limit: 5))->objectData(schema: 'course', filters: ['lifecycle' => 'active'])
		);
	}//end testObjectDataReadsEntitiesAndArrays()
}//end class
