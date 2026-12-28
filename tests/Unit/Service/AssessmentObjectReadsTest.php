<?php

/**
 * Learniq AssessmentObjectReads tests.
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
 *
 * @spec openspec/specs/assessment/spec.md#requirement-per-item-statistics-are-computed-from-graded-results-gated-by-a-minimum-sample-size
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\AssessmentObjectReads;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One object by uuid, scoped to the tenant, whatever shape the store answers in.
 */
#[CoversClass(\OCA\Learniq\Service\AssessmentObjectReads::class)]
class AssessmentObjectReadsTest extends TestCase {

	/**
	 * A missing object is null; an object answered as an entity is its row; the tenant scopes the read.
	 *
	 * @return void
	 */
	public function testOneObjectByUuid(): void {
		$configs = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$configs): array {
				$configs[] = $config;
				if ($config['ids'] === ['a-1']) {
					return [OrEntityFactory::make(['id' => 'a-1', 'title' => 'Toets 1'], 'assessment')];
				}

				return [];
			}
		);
		$reads = (new AssessmentObjectReads(objectService: $objects))->inTenant(tenantId: 't-1');

		self::assertNull($reads->one(schema: 'assessment', uuid: 'gone'));
		self::assertSame('Toets 1', $reads->one(schema: 'assessment', uuid: 'a-1')['title']);
		self::assertSame(
			['ids' => ['a-1'], 'filters' => ['tenant_id' => 't-1', 'register' => 'learniq', 'schema' => 'assessment'], 'limit' => 1],
			$configs[1]
		);
	}//end testOneObjectByUuid()
}//end class
