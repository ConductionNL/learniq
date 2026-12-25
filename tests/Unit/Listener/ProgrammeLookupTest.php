<?php

/**
 * Learniq ProgrammeLookup tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\ProgrammeLookup;
use PHPUnit\Framework\TestCase;

/**
 * The programme of a final grade comes from the plan's programme, else the row's own.
 */
final class ProgrammeLookupTest extends TestCase {

	/**
	 * A host of the trait whose findAll returns the given rows and records the query.
	 *
	 * @param array<int, mixed> $rows Rows the object service returns.
	 */
	private function host(array $rows): object {
		$service = new class($rows) {
			public array $queries = [];

			public function __construct(private array $rows) {
			}

			public function findAll(array $query): array {
				$this->queries[] = $query;

				return $this->rows;
			}
		};

		return new class($service) {
			use ProgrammeLookup;

			private const LEARNIQ_REGISTER = 'learniq';
			private const PROGRAMME_SCHEMA = 'programme';

			public function __construct(public object $objectService) {
			}

			public function programme(string $plan, mixed $current): ?string {
				return $this->programmeFor(curriculumPlanId: $plan, current: $current);
			}
		};
	}

	public function testProgrammeOfThePlanWins(): void {
		$host = $this->host([['id' => 'prog-1']]);

		self::assertSame('prog-1', $host->programme('plan-1', 'old'));
		self::assertSame(
			['filters' => ['register' => 'learniq', 'schema' => 'programme', 'curriculumPlanId' => 'plan-1'], 'limit' => 1],
			$host->objectService->queries[0]
		);
	}

	public function testUuidIsUsedWhenThereIsNoId(): void {
		self::assertSame('u-9', $this->host([['uuid' => 'u-9']])->programme('plan-1', null));
	}

	public function testPlanWithoutProgrammeKeepsTheCurrentValue(): void {
		self::assertSame('keep', $this->host([])->programme('plan-1', 'keep'));
		self::assertNull($this->host([])->programme('plan-1', null));
		self::assertNull($this->host([])->programme('plan-1', ''));
	}

	public function testProgrammeWithoutUsableIdFallsBackToTheCurrentValue(): void {
		self::assertSame('keep', $this->host([['id' => '']])->programme('plan-1', 'keep'));
		self::assertNull($this->host([['name' => 'x']])->programme('plan-1', 7));
	}
}
