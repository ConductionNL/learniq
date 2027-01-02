<?php

/**
 * Learniq Enrolment Forecast Controller
 *
 * `POST /api/enrolment-forecasts/{id}/compute`: compute a scenario and store
 * the result on it, for team leads and compliance officers behind the ADR-023
 * action `report.enrolment-forecast`. The scenario is read and written as the
 * caller, so its own authorization also applies.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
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
 * @spec openspec/specs/student-analytics/spec.md#requirement-a-planner-forecasts-next-years-learners-per-programme-year-and-subject
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use InvalidArgumentException;
use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\EnrolmentForecastServiceInterface;
use OCA\Learniq\Service\CallerActions;
use OCA\Learniq\Support\ReadsForecastScenario;
use OCA\Learniq\Support\SavesInSchema;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Compute a forecast scenario.
 *
 * @spec openspec/specs/student-analytics/spec.md#requirement-a-planner-forecasts-next-years-learners-per-programme-year-and-subject
 */
class EnrolmentForecastController extends Controller {

	use ReadsForecastScenario;
	use SavesInSchema;

	public const ACTION = 'report.enrolment-forecast';
	private const REGISTER = 'learniq';
	private const SCHEMA = 'enrolment-forecast';

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request       HTTP request.
	 * @param CallerActions $caller The user session and the ADR-023 action matrix.
	 * @param EnrolmentForecastServiceInterface $forecasts     Computes the forecast.
	 * @param ObjectService            $objectService Reads and writes the scenario as the caller.
	 */
	public function __construct(
		IRequest $request,
		private readonly CallerActions $caller,
		private readonly EnrolmentForecastServiceInterface $forecasts,
		private readonly ObjectService $objectService,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Compute the scenario and store its result.
	 *
	 * @param string $id The scenario.
	 *
	 * @return JSONResponse The result, or 400/401/403/404.
	 *
	 * @spec openspec/specs/student-analytics/spec.md#requirement-a-planner-forecasts-next-years-learners-per-programme-year-and-subject
	 */
	#[NoAdminRequired]
	public function compute(string $id): JSONResponse {
		$refusal = $this->requireForecastUse();
		if ($refusal !== null) {
			return $refusal;
		}

		$forecast = $this->load(id: $id);
		if ($forecast === null) {
			return $this->scenarioNotFound();
		}

		try {
			$result = $this->forecasts->compute(forecast: $forecast);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		$forecast['result'] = $result;
		$this->saveInSchema(object: $forecast, register: self::REGISTER, schema: self::SCHEMA);

		return new JSONResponse(data: $result);
	}//end compute()
}//end class
