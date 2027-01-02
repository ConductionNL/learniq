<?php

/**
 * Learniq Enrolment Forecast Export Controller
 *
 * `GET /api/enrolment-forecasts/matrix/{part}?scenario=<id>` and `PUT` on the
 * same address with `{ row, column, value }`: the rates or the intake of a
 * scenario as the shared data-matrix widget reads them, and one edited cell
 * written back. A row id is `<scenario id>:<index>`, because the widget's save
 * call carries no page token. Behind the same ADR-023 action
 * `report.enrolment-forecast` as compute; the scenario is read and written as
 * the caller, so its own authorization also applies.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\CallerActions;
use OCA\Learniq\Service\EnrolmentForecastMatrix;
use OCA\Learniq\Support\ReadsForecastScenario;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Exports the stored forecast of an enrolment-forecast scenario as a CSV download.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
class EnrolmentForecastExportController extends Controller {

	use ReadsForecastScenario;

	public const ACTION = EnrolmentForecastController::ACTION;
	private const REGISTER = 'learniq';
	private const SCHEMA = 'enrolment-forecast';

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request       HTTP request.
	 * @param CallerActions           $caller        The user session and the ADR-023 action matrix.
	 * @param ObjectService           $objectService Reads the scenario as the caller.
	 * @param EnrolmentForecastMatrix $matrices      Writes the forecast as CSV.
	 */
	public function __construct(
		IRequest $request,
		private readonly CallerActions $caller,
		private readonly ObjectService $objectService,
		private readonly EnrolmentForecastMatrix $matrices,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The stored forecast of a scenario as a CSV download.
	 *
	 * @param string $id The scenario.
	 *
	 * @return DataDownloadResponse|JSONResponse The CSV, or 401/403/404.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	#[NoAdminRequired]
	public function export(string $id): DataDownloadResponse|JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$forecast = $this->load(id: $id);
		if ($forecast === null) {
			return $this->scenarioNotFound();
		}

		$result = (array) ($forecast['result'] ?? []);
		$year   = preg_replace('/[^0-9A-Za-z-]/', '', (string) ($result['targetYear'] ?? ($forecast['targetYear'] ?? '')));
		$csv    = $this->matrices->csv(scenario: $forecast);

		$suffix = '';
		if ($year !== '') {
			$suffix = '-'.$year;
		}

		return new DataDownloadResponse(data: $csv, filename: 'enrolment-forecast'.$suffix.'.csv', contentType: 'text/csv');
	}//end export()
}//end class
