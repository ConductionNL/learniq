<?php

/**
 * Learniq portal learner forward
 *
 * The receiver order every portal controller shares: admit the forward, resolve
 * the pupil, run the step, relay the outcome, and answer a 502 on any failure.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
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
 * @spec exclude shared receiver helper: it carries the portal flow of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCP\AppFramework\Http\JSONResponse;

/**
 * For a controller that holds `$this->verifier`, `$this->request`, `$this->learners`, `$this->messages` and `$this->logger`.
 *
 * @spec exclude shared receiver helper: it carries the portal flow of the callers' own specs and adds no behaviour of its own
 */
trait ForwardsToPortalLearner {

	/**
	 * Receive the forward for one pupil and run the step for them.
	 *
	 * @param callable(PortalLearner):PortalOutcome $step           The step for the resolved pupil.
	 * @param string                                $failureMessage The log line for a failed step, with a `{msg}` placeholder.
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude shared receiver helper: it carries the portal flow of the callers' own specs and adds no behaviour of its own
	 */
	private function forwardStep(callable $step, string $failureMessage): JSONResponse {
		$failure = new PortalForwardFailure(logger: $this->logger, message: $failureMessage);
		$forward = new PortalLearnerForward(gate: new PortalForwardGate(verifier: $this->verifier, request: $this->request), learners: $this->learners);

		return $forward->respond(step: new PortalLearnerStep(run: $step(...), messages: $this->messages->message(...)), failure: $failure);
	}//end forwardStep()
}//end trait
