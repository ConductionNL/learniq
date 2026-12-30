<?php

/**
 * Learniq PlacementVisits unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Bpv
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
 * @spec openspec/specs/bpv/spec.md#requirement-a-placement-has-a-phase-that-follows-its-facts-and-says-when-it-is-late
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Bpv;

use OCA\Learniq\Bpv\PlacementVisits;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The visits of a placement come back as rows, an empty list for a new
 * placement, and null (with a warning) when the lookup fails.
 */
class PlacementVisitsTest extends TestCase {

	/**
	 * A new placement has no visits and nothing is read.
	 *
	 * @return void
	 */
	public function testANewPlacementHasNoVisitsAndNothingIsRead(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects(self::never())->method('findAll');

		$visits = new PlacementVisits($objects, $this->createMock(LoggerInterface::class));

		self::assertSame([], $visits->forPlacement(placementId: ''));
	}//end testANewPlacementHasNoVisitsAndNothingIsRead()

	/**
	 * The visits of the placement are read from the visit schema and returned as rows.
	 *
	 * @return void
	 */
	public function testTheVisitsAreReadFromTheVisitSchemaAndReturnedAsRows(): void {
		$serialisable = new class {
			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'v-2', 'date' => '2026-12-02'];
			}
		};

		$objects = $this->createMock(ObjectService::class);
		$objects->expects(self::once())->method('findAll')->with(
			[
				'filters' => ['register' => 'learniq', 'schema' => 'bpv-visit', 'bpvPlacementId' => 'pl-7'],
				'limit'   => 200,
			],
			false,
			false
		)->willReturn([['id' => 'v-1', 'date' => '2026-11-04'], $serialisable, 'not a row']);

		$visits = new PlacementVisits($objects, $this->createMock(LoggerInterface::class));

		self::assertSame(
			[['id' => 'v-1', 'date' => '2026-11-04'], ['id' => 'v-2', 'date' => '2026-12-02'], []],
			$visits->forPlacement(placementId: 'pl-7')
		);
	}//end testTheVisitsAreReadFromTheVisitSchemaAndReturnedAsRows()

	/**
	 * A failed lookup gives null and a warning naming the placement.
	 *
	 * @return void
	 */
	public function testAFailedLookupGivesNullAndAWarning(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('database gone'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			self::stringContains('Could not read the visits'),
			['id' => 'pl-7', 'msg' => 'database gone']
		);

		self::assertNull((new PlacementVisits($objects, $logger))->forPlacement(placementId: 'pl-7'));
	}//end testAFailedLookupGivesNullAndAWarning()
}//end class
