<?php

/**
 * Learniq Mentor Talks Controller
 *
 * The mentor talks of next week on a mentor's Today (board vaartveld/LqRoleB,
 * "Mentorgesprekken volgende week") and its "Herinnering sturen".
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
use OCA\Learniq\Service\Today\MentorTalksService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Reads the card and sends its reminder.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
 */
class MentorTalksController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request     The request.
	 * @param MentorTalksService $talks       Reads her talks and reminds her pupils.
	 * @param IUserSession       $userSession The signed-in user.
	 * @param IL10N              $l10n        Translations.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly MentorTalksService $talks,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Her mentor talks of next week, per day.
	 *
	 * @return JSONResponse `{groups, line, room, planned, total, open, pending, canRemind}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
	 *
	 * @no-admin-idor-exempt the card is the caller's own: only the groups she may open and mentors, the rounds
	 *  she holds talks in and her own slots (`teacherId` is the session user) are read, with her own rights.
	 *  No id is taken from the request.
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => $this->l10n->t('Sign in to open this page.')], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$card = $this->talks->talksFor(user: $user, l10n: $this->l10n);
		if ($card === null) {
			return new JSONResponse(
				data: ['error' => $this->l10n->t('Your mentor talks could not be read. Try again.')],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return new JSONResponse(data: $card);
	}//end index()

	/**
	 * The mentor talks over the school, for a head's Today (Mentor talks).
	 *
	 * @return JSONResponse `{rows, planned, total, days, closing}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-the-mentor-talks-over-the-school
	 *
	 * @no-admin-idor-exempt the groups are the ones the session user may open (RollCallAccess), the rounds and
	 *  slots are read with her own rights; no id is taken from the request.
	 */
	#[NoAdminRequired]
	public function school(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => $this->l10n->t('Sign in to open this page.')], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$card = $this->talks->schoolFor(user: $user, l10n: $this->l10n);
		if ($card === null) {
			return new JSONResponse(
				data: ['error' => $this->l10n->t('The mentor talks over the school could not be read. Try again.')],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return new JSONResponse(data: $card);
	}//end school()

	/**
	 * "Herinnering sturen": remind her pupils who chose no time yet.
	 *
	 * @return JSONResponse 200 `{reminded, skipped, message}`, or 401 / 404 / 503.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
	 *
	 * @no-admin-idor-exempt nothing is taken from the request: the pupils are those of the groups the session
	 *  user mentors, read with her own rights, in rounds she holds talks in.
	 */
	#[NoAdminRequired]
	public function remind(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => $this->l10n->t('Sign in to open this page.')], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$result = $this->talks->remind(user: $user, l10n: $this->l10n);
		if ($result['status'] === Http::STATUS_SERVICE_UNAVAILABLE) {
			return new JSONResponse(
				data: ['error' => $this->l10n->t('The reminder could not be sent. Try again.')],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		if ($result['status'] === Http::STATUS_NOT_FOUND) {
			return new JSONResponse(
				data: ['error' => $this->l10n->t('Every pupil of your mentor group has chosen a time, or choosing has closed.')],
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
	 * What the mentor reads after the button.
	 *
	 * @param int $reminded How many pupils were reminded now.
	 *
	 * @return string
	 */
	private function message(int $reminded): string {
		if ($reminded === 0) {
			return $this->l10n->t('These pupils were reminded less than a day ago.');
		}

		return $this->l10n->n('%n pupil has been reminded to choose a time.', '%n pupils have been reminded to choose a time.', $reminded);
	}//end message()
}//end class
