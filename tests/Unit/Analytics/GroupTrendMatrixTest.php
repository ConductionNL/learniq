<?php

/**
 * Tests for GroupTrendMatrix and the controller that serves it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Analytics
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Analytics;

use OCA\Learniq\Controller\GroupTrendController;
use OCA\Learniq\Service\Analytics\GroupTrendMatrix;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The cohort x period averages.
 */
class GroupTrendMatrixTest extends TestCase {

	/**
	 * Averages per cohort and period, rows by name, periods in natural order.
	 *
	 * @return void
	 */
	public function testAveragesEntriesPerCohortAndPeriod(): void {
		$result = (new GroupTrendMatrix())->build(
			cohorts: [['id' => 'c2', 'name' => 'Beta'], ['id' => 'c1', 'name' => 'alpha']],
			entries: [
				['cohortId' => 'c2', 'period' => 'P2', 'value' => 8],
				['cohortId' => 'c2', 'period' => 'P10', 'value' => '6'],
				['cohortId' => 'c1', 'period' => 'P2', 'value' => 6],
				['cohortId' => 'c1', 'period' => 'P2', 'value' => 7],
			]
		);

		$this->assertSame(['alpha', 'Beta'], array_column($result['rows'], 'label'));
		$this->assertSame(['P2', 'P10'], array_column($result['columns'], 'key'));
		$this->assertSame(6.5, $result['cells']['c1']['P2']);
		$this->assertSame(8.0, $result['cells']['c2']['P2']);
		$this->assertArrayNotHasKey('P10', $result['cells']['c1']);
	}

	/**
	 * Entries that cannot be placed or averaged are left out, and a cohort with none gets no row.
	 *
	 * @return void
	 */
	public function testLeavesOutEntriesItCannotPlace(): void {
		$result = (new GroupTrendMatrix())->build(
			cohorts: [['id' => 'c1', 'name' => 'Alpha'], ['id' => 'c2', 'name' => 'Empty']],
			entries: [
				['cohortId' => 'c1', 'period' => 'P1', 'value' => 7],
				['cohortId' => '', 'period' => 'P1', 'value' => 9],
				['cohortId' => 'c1', 'period' => '', 'value' => 9],
				['cohortId' => 'c1', 'period' => 'P1', 'value' => null],
				['cohortId' => 'c1', 'period' => 'P1', 'value' => 'n/a'],
			]
		);

		$this->assertSame([['id' => 'c1', 'label' => 'Alpha']], $result['rows']);
		$this->assertSame(7.0, $result['cells']['c1']['P1']);
	}

	/**
	 * A cohort the register no longer names shows under its id.
	 *
	 * @return void
	 */
	public function testNamesAnUnknownCohortByItsId(): void {
		$result = (new GroupTrendMatrix())->build(
			cohorts: [],
			entries: [['cohortId' => 'gone', 'period' => 'P1', 'value' => 5]]
		);

		$this->assertSame([['id' => 'gone', 'label' => 'gone']], $result['rows']);
	}

	/**
	 * The controller answers the matrix of what the caller may read, and 500 when a read fails.
	 *
	 * @return void
	 */
	public function testControllerAnswersTheMatrixOrAnError(): void {
		$objectService = $this->createStub(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config): array => match ($config['filters']['schema']) {
				'Cohort' => [['id' => 'c1', 'name' => 'Alpha']],
				default => [
					['cohortId' => 'c1', 'period' => 'P1', 'value' => 8, 'lifecycle' => 'published'],
					['cohortId' => 'c1', 'period' => 'P1', 'value' => 2, 'lifecycle' => 'draft'],
				],
			}
		);
		$controller = new GroupTrendController($this->createStub(IRequest::class), $objectService, new GroupTrendMatrix());

		$response = $controller->index();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(8.0, $response->getData()['cells']['c1']['P1']);

		$failing = $this->createStub(ObjectService::class);
		$failing->method('findAll')->willThrowException(new \RuntimeException('down'));
		$failed = (new GroupTrendController($this->createStub(IRequest::class), $failing, new GroupTrendMatrix()))->index();

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $failed->getStatus());
	}
}
