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

use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Exports the stored forecast of an enrolment-forecast scenario as a CSV download.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
class EnrolmentForecastExportController extends EnrolmentForecastScenarioController {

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
		$refusal = $this->requireForecastUse();
		if ($refusal !== null) {
			return $refusal;
		}

		$forecast = $this->load(id: $id);
		if ($forecast === null) {
			return $this->scenarioNotFound();
		}

		$csv = $this->matrices->csv(scenario: $forecast);

		return new DataDownloadResponse(data: $csv, filename: $this->fileName(forecast: $forecast), contentType: 'text/csv');
	}//end export()

	/**
	 * The file name of the export, with the target year when the scenario has one.
	 *
	 * @param array<string, mixed> $forecast The scenario.
	 *
	 * @return string The file name.
	 */
	private function fileName(array $forecast): string {
		$result = (array) ($forecast['result'] ?? []);
		$year   = preg_replace('/[^0-9A-Za-z-]/', '', (string) ($result['targetYear'] ?? ($forecast['targetYear'] ?? '')));
		if ($year === '') {
			return 'enrolment-forecast.csv';
		}

		return 'enrolment-forecast-'.$year.'.csv';
	}//end fileName()
}//end class
