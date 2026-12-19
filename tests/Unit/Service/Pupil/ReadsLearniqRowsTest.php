<?php

/**
 * Learniq ReadsLearniqRows tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use JsonSerializable;
use OCA\Learniq\Service\Pupil\ReadsLearniqRows;
use PHPUnit\Framework\TestCase;

/**
 * Rows come back as arrays with an id, empties dropped, read without RBAC.
 */
final class ReadsLearniqRowsTest extends TestCase {

	private function host(array $rows): object {
		$service = new class($rows) {
			public array $calls = [];

			public function __construct(private array $rows) {
			}

			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				$this->calls[] = [$config, $_rbac, $_multitenancy];

				return $this->rows;
			}
		};

		return new class($service) {
			use ReadsLearniqRows;

			private const REGISTER = 'learniq';
			private const MAX_ROWS = 50;

			public function __construct(public object $objectService) {
			}

			public function read(string $schema, array $filters, ?int $limit = null): array {
				return ($limit === null) ? $this->rows($schema, $filters) : $this->rows($schema, $filters, $limit);
			}
		};
	}

	public function testQueryScopesRegisterSchemaAndReadsAsSystem(): void {
		$host = $this->host([]);
		$host->read('pupil', ['classId' => 'c1']);

		[$config, $rbac, $tenancy] = $host->objectService->calls[0];
		self::assertSame(['register' => 'learniq', 'schema' => 'pupil', 'classId' => 'c1'], $config['filters']);
		self::assertSame(50, $config['limit']);
		self::assertFalse($rbac);
		self::assertFalse($tenancy);
	}

	public function testExplicitLimitIsPassedThrough(): void {
		$host = $this->host([]);
		$host->read('pupil', [], 5);

		self::assertSame(5, $host->objectService->calls[0][0]['limit']);
	}

	public function testEntitiesAreSerialisedAndEmptyRowsDropped(): void {
		$entity = new class implements JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'e-1', 'name' => 'Eva'];
			}
		};

		$result = $this->host([$entity, [], 'junk', ['id' => 'a-1']])->read('pupil', []);

		self::assertSame([['id' => 'e-1', 'name' => 'Eva'], ['id' => 'a-1']], $result);
	}

	public function testMissingIdIsFilledFromUuidOrEmpty(): void {
		$result = $this->host([['uuid' => 'u-1'], ['name' => 'x'], ['uuid' => 7]])->read('pupil', []);

		self::assertSame(['u-1', '', ''], array_column($result, 'id'));
	}
}
