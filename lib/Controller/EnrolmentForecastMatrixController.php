<?php

/**
 * Learniq Enrolment Forecast Matrix Controller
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

use InvalidArgumentException;
use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\CallerActions;
use OCA\Learniq\Service\EnrolmentForecastMatrix;
use OCA\Learniq\Support\SavesInSchema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use Throwable;

/**
 * Reads and edits the rates and intake of an enrolment-forecast scenario.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
class EnrolmentForecastMatrixController extends Controller {

	use SavesInSchema;

	public const ACTION = EnrolmentForecastController::ACTION;
	private const REGISTER = 'learniq';
	private const SCHEMA = 'enrolment-forecast';

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request       HTTP request.
	 * @param CallerActions           $caller        The user session and the ADR-023 action matrix.
	 * @param ObjectService           $objectService Reads and writes the scenario as the caller.
	 * @param EnrolmentForecastMatrix $matrices      Reads and edits the rates and intake as a matrix.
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
	 * The rates or the intake of a scenario as a data-matrix answer.
	 *
	 * @param string $part     `rates` or `intake`, or `years` or `subjects` for the stored forecast.
	 * @param string $scenario The scenario id.
	 *
	 * @return JSONResponse `{ rows, columns, cells }`, or 400/401/403/404.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	#[NoAdminRequired]
	public function matrix(string $part, string $scenario=''): JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$forecast = $this->load(id: $scenario);
		if ($forecast === null) {
			return new JSONResponse(data: ['error' => 'This scenario cannot be found, or you cannot see it.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		try {
			if ($part === 'years' || $part === 'subjects') {
				return new JSONResponse(data: $this->matrices->result(scenario: $forecast, part: $part));
			}

			$matrix = $this->matrices->matrix(scenario: $forecast, part: $part, programmeNames: $this->programmeNames(forecast: $forecast, part: $part));
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(data: $matrix);
	}//end matrix()

	/**
	 * Write one edited cell of the rates or the intake into the scenario.
	 *
	 * @param string $part   `rates` or `intake`.
	 * @param string $row    The row id, `<scenario id>:<index>`.
	 * @param string $column The column key.
	 * @param mixed  $value  The new value.
	 *
	 * @return JSONResponse `{ value }` as stored, or 400/401/403/404.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	#[NoAdminRequired]
	public function saveCell(string $part, string $row='', string $column='', mixed $value=null): JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$separator = strrpos($row, ':');
		$index     = '';
		$forecast  = null;
		if ($separator !== false) {
			$index    = substr($row, $separator + 1);
			$forecast = $this->load(id: substr($row, 0, $separator));
		}

		if ($forecast === null) {
			return new JSONResponse(data: ['error' => 'This scenario cannot be found, or you cannot see it.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		try {
			$forecast = $this->matrices->withCell(scenario: $forecast, part: $part, row: $index, column: $column, value: $value);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		$this->saveInSchema(object: $forecast, register: self::REGISTER, schema: self::SCHEMA);

		return new JSONResponse(data: ['value' => $forecast[$part][(int) $index][$column]]);
	}//end saveCell()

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
	 * The names of the programmes a part of the scenario names, read as the caller.
	 *
	 * A programme the caller cannot read keeps no name; the matrix then shows its id.
	 *
	 * @param array<string, mixed> $forecast The scenario.
	 * @param string               $part     `rates` or `intake`.
	 *
	 * @return array<string, string> Programme id => name.
	 */
	private function programmeNames(array $forecast, string $part): array {
		$names = [];
		foreach ((array)($forecast[$part] ?? []) as $entry) {
			$programmeId = (string)(((array)$entry)['programmeId'] ?? '');
			if ($programmeId === '' || isset($names[$programmeId]) === true) {
				continue;
			}

			try {
				$row = $this->objectService->find(id: $programmeId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'programme'));
			} catch (Throwable $exception) {
				unset($exception);
				continue;
			}

			if ($row === null) {
				continue;
			}

			$name = (string)(((array)$row->jsonSerialize())['name'] ?? '');
			if ($name !== '') {
				$names[$programmeId] = $name;
			}
		}

		return $names;
	}//end programmeNames()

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
