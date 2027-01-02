<?php

/**
 * Learniq enrolment forecast scenario controller
 *
 * The base of the controllers that read or edit one enrolment-forecast scenario:
 * who may use the forecast, how a scenario is read as the caller, and the matrix
 * service the endpoints answer from.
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
use OCP\IRequest;

/**
 * The part the controllers of one enrolment-forecast scenario share.
 *
 * It holds who may use the forecast, how a scenario is read as the caller and the
 * matrix service the endpoints answer from.
 *
 * @spec openspec/changes/declarative-pages-g3-2-enrolment-forecast/specs/navigation/spec.md#requirement-the-enrolment-forecast-is-manifest-configuration
 */
abstract class EnrolmentForecastScenarioController extends Controller {

	use ReadsForecastScenario;

	public const ACTION = EnrolmentForecastController::ACTION;
	protected const REGISTER = 'learniq';
	protected const SCHEMA = 'enrolment-forecast';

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
		protected readonly CallerActions $caller,
		protected readonly ObjectService $objectService,
		protected readonly EnrolmentForecastMatrix $matrices,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()
}//end class
