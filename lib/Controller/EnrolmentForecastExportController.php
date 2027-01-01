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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use Throwable;

/**
 * Exports the stored forecast of an enrolment-forecast scenario.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
class EnrolmentForecastExportController extends Controller {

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
			return new JSONResponse(data: ['error' => 'This scenario cannot be found, or you cannot see it.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$result = (array) ($forecast['result'] ?? []);
		$year   = preg_replace('/[^0-9A-Za-z-]/', '', (string) ($result['targetYear'] ?? ($forecast['targetYear'] ?? '')));
		$csv    = $this->matrices->csv(scenario: $forecast);

		return new DataDownloadResponse(data: $csv, filename: 'enrolment-forecast-'.$year.'.csv', contentType: 'text/csv');
	}//end export()

	/**
	 * The refusal for a caller who is not signed in or may not use the forecast.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may go on.
	 */
	private function refusal(): ?JSONResponse {
		$user = $this->caller->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$this->caller->actionAuth->requireAction(user: $user, action: self::ACTION);
		} catch (OCSForbiddenException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refusal()

	/**
	 * The scenario, read as the caller.
	 *
	 * @param string $id The scenario.
	 *
	 * @return array<string, mixed>|null
	 */
	private function load(string $id): ?array {
		try {
			$row = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: self::REGISTER, schema: self::SCHEMA));
		} catch (Throwable $exception) {
			unset($exception);
			return null;
		}

		if ($row === null) {
			return null;
		}

		$data = (array)$row->jsonSerialize();
		$data['id'] = (string)($data['id'] ?? $id);

		return $data;
	}//end load()
}//end class
