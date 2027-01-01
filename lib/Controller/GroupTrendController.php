<?php

/**
 * Learniq Group Trend Controller
 *
 * `GET /api/analytics/group-trend` answers the cohort x period grade averages for the group trend page, read as the caller.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\Analytics\GroupTrendMatrix;
use OCA\Learniq\Support\EntityRow;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * The group trend matrix.
 *
 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
 */
class GroupTrendController extends Controller {

	private const REGISTER = 'learniq';
	private const LIMIT = 5000;

	/**
	 * Constructor.
	 *
	 * @param IRequest       $request       HTTP request.
	 * @param ObjectService  $objectService Reads the cohorts and grade entries as the caller.
	 * @param GroupTrendMatrix $matrix      Averages the entries.
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectService $objectService,
		private readonly GroupTrendMatrix $matrix,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The average published grade per cohort and period.
	 *
	 * @return JSONResponse `{ rows, columns, cells }`, or 500 when the grades cannot be read.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/student-analytics/spec.md#requirement-cohortgroup-test-score-trend-renders-as-a-heat-map-over-existing-data
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		try {
			$cohorts = $this->read(schema: 'Cohort', filters: []);
			$entries = $this->read(schema: 'grade-entry', filters: ['lifecycle' => 'published']);
		} catch (Throwable $exception) {
			unset($exception);
			return new JSONResponse(data: ['message' => 'The grade trends could not be read.'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$published = array_values(array_filter($entries, static fn (array $entry): bool => ($entry['lifecycle'] ?? null) === 'published'));

		return new JSONResponse(data: $this->matrix->build(cohorts: $cohorts, entries: $published));
	}//end index()

	/**
	 * Every row of a schema the caller may read.
	 *
	 * @param string               $schema  The schema.
	 * @param array<string,string> $filters Extra filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function read(string $schema, array $filters): array {
		$rows = $this->objectService->findAll(
			[
				'filters' => ['register' => self::REGISTER, 'schema' => $schema] + $filters,
				'limit' => self::LIMIT,
			]
		);

		return array_map(static fn (mixed $row): array => (new EntityRow())->asArray(row: $row), $rows);
	}//end read()
}//end class
