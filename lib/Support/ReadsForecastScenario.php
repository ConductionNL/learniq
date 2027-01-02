<?php

/**
 * Learniq forecast scenario access
 *
 * Who may use the forecast and how a scenario is read as the caller, shared by the forecast controllers.
 *
 * @category Support
 * @package  OCA\Learniq\Support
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

namespace OCA\Learniq\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCS\OCSForbiddenException;
use Throwable;

/**
 * The refusal and the scenario read the forecast controllers share.
 *
 * The using class holds `$caller` (CallerActions) and `$objectService`, and the
 * constants ACTION, REGISTER and SCHEMA.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
trait ReadsForecastScenario {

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
	 * The answer for a scenario that is not there or that the caller cannot see.
	 *
	 * @return JSONResponse
	 */
	private function scenarioNotFound(): JSONResponse {
		return new JSONResponse(data: ['error' => 'This scenario cannot be found, or you cannot see it.'], statusCode: Http::STATUS_NOT_FOUND);
	}//end scenarioNotFound()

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

		$data       = (array) $row->jsonSerialize();
		$data['id'] = (string) ($data['id'] ?? $id);

		return $data;
	}//end load()
}//end trait
