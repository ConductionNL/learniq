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
use OCA\Learniq\Service\EnrolmentForecastCellEdit;
use OCA\Learniq\Service\EnrolmentForecastMatrix;
use OCA\Learniq\Service\EnrolmentForecastPartRead;
use OCA\Learniq\Support\ReadsForecastScenario;
use OCA\Learniq\Support\SavesInSchema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Reads and edits the rates and intake of an enrolment-forecast scenario.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
class EnrolmentForecastMatrixController extends Controller {

	use ReadsForecastScenario;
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
			return $this->scenarioNotFound();
		}

		try {
			return new JSONResponse(data: $this->answer(forecast: $forecast, part: $part));
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}
	}//end matrix()

	/**
	 * Write one edited cell of the rates or the intake into the scenario.
	 *
	 * The row id (`<scenario id>:<index>`), the column key and the new value come
	 * with the request, as the data-matrix widget sends them.
	 *
	 * @param string $part `rates` or `intake`.
	 *
	 * @return JSONResponse `{ value }` as stored, or 400/401/403/404.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
	 */
	#[NoAdminRequired]
	public function saveCell(string $part): JSONResponse {
		$refusal = $this->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$row      = (string) $this->request->getParam('row', '');
		$separator = strrpos($row, ':');
		$forecast  = null;
		if ($separator !== false) {
			$forecast = $this->load(id: substr($row, 0, $separator));
		}

		if ($forecast === null) {
			return $this->scenarioNotFound();
		}

		$edit = new EnrolmentForecastCellEdit(
			part: $part,
			row: substr($row, (int) $separator + 1),
			column: (string) $this->request->getParam('column', ''),
			value: $this->request->getParam('value')
		);

		return $this->store(forecast: $forecast, edit: $edit);
	}//end saveCell()

	/**
	 * The answer of one part of a scenario.
	 *
	 * @param array<string, mixed> $forecast The scenario.
	 * @param string               $part     `rates`, `intake`, `years` or `subjects`.
	 *
	 * @return array<string, mixed> `{ rows, columns, cells }`.
	 *
	 * @throws InvalidArgumentException When the part is unknown.
	 */
	private function answer(array $forecast, string $part): array {
		if ($part === 'years' || $part === 'subjects') {
			return $this->matrices->result(scenario: $forecast, part: $part);
		}

		$read = new EnrolmentForecastPartRead(part: $part, programmeNames: $this->programmeNames(forecast: $forecast, part: $part));

		return $this->matrices->matrix(scenario: $forecast, read: $read);
	}//end answer()

	/**
	 * Store an edited cell and answer the value as stored.
	 *
	 * @param array<string, mixed>      $forecast The scenario.
	 * @param EnrolmentForecastCellEdit $edit     The cell and its new value.
	 *
	 * @return JSONResponse `{ value }`, or 400 when the edit is not valid.
	 */
	private function store(array $forecast, EnrolmentForecastCellEdit $edit): JSONResponse {
		try {
			$forecast = $this->matrices->withCell(scenario: $forecast, edit: $edit);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		$this->saveInSchema(object: $forecast, register: self::REGISTER, schema: self::SCHEMA);

		return new JSONResponse(data: ['value' => $forecast[$edit->part][(int) $edit->row][$edit->column]]);
	}//end store()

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
		foreach ((array) ($forecast[$part] ?? []) as $entry) {
			$programmeId = (string) (((array) $entry)['programmeId'] ?? '');
			$name        = $this->programmeName(id: $programmeId);
			if ($name !== '') {
				$names[$programmeId] = $name;
			}
		}

		return $names;
	}//end programmeNames()

	/**
	 * The name of one programme, read as the caller.
	 *
	 * @param string $id The programme.
	 *
	 * @return string The name, or an empty string when there is none or the caller cannot read it.
	 */
	private function programmeName(string $id): string {
		if ($id === '') {
			return '';
		}

		try {
			$row = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: self::REGISTER, schema: 'programme'));
		} catch (Throwable $exception) {
			unset($exception);
			return '';
		}

		return (string) (((array) $row?->jsonSerialize())['name'] ?? '');
	}//end programmeName()
}//end class
