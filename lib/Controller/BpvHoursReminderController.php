<?php

/**
 * Learniq BPV Hours Reminder Controller
 *
 * The "Herinneren" button on the BPV-begeleider's Today: remind a training
 * company of the hours that wait for its approval
 * (bpv-coach-today-and-placement-board T5).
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\Today\BpvHoursReminder;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Sends the reminder for one company of the hours card.
 *
 * @spec openspec/changes/bpv-coach-today-and-placement-board/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
 */
class BpvHoursReminderController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest         $request     The request.
	 * @param BpvHoursReminder $reminders   Marks her placements at the company as reminded.
	 * @param IUserSession     $userSession The signed-in user.
	 * @param IL10N            $l10n        Translations.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly BpvHoursReminder $reminders,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Remind the company named by `company` of her students' waiting hours.
	 *
	 * @return JSONResponse 200 `{reminded, skipped, message}`, or 400 / 401 / 404 / 503.
	 *
	 * @spec openspec/changes/bpv-coach-today-and-placement-board/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
	 *
	 * @no-admin-idor-exempt the company is only a name to narrow her own placements: the service reads the
	 *  placements she coaches (`schoolCoachId` is the session user) with her own rights, so a name of a company
	 *  she has no students at reminds nothing and answers 404.
	 */
	#[NoAdminRequired]
	public function remind(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => $this->l10n->t('Sign in to open this page.')], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$company = $this->request->getParam('company', '');
		if (is_string($company) === false || trim($company) === '') {
			return new JSONResponse(data: ['error' => $this->l10n->t('Name the company to remind.')], statusCode: Http::STATUS_BAD_REQUEST);
		}

		$result = $this->reminders->remind(user: $user, company: $company);
		if ($result['status'] === Http::STATUS_SERVICE_UNAVAILABLE) {
			return new JSONResponse(
				data: ['error' => $this->l10n->t('The reminder could not be sent. Try again.')],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		if ($result['status'] === Http::STATUS_NOT_FOUND) {
			return new JSONResponse(
				data: ['error' => $this->l10n->t('None of your students at this company has hours waiting.')],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return new JSONResponse(
			data: [
				'reminded' => $result['reminded'],
				'skipped' => $result['skipped'],
				'message' => $this->message(reminded: $result['reminded']),
			]
		);
	}//end remind()

	/**
	 * What the coach reads after the button.
	 *
	 * @param int $reminded How many placements were reminded now.
	 *
	 * @return string
	 */
	private function message(int $reminded): string {
		if ($reminded === 0) {
			return $this->l10n->t('This company was reminded less than a day ago.');
		}

		return $this->l10n->t('The company has been reminded of the waiting hours.');
	}//end message()
}//end class
