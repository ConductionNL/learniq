<?php

/**
 * Learniq Today Head Controller
 *
 * The lists beside the First today card: the BPV hours per company, the
 * cancelled lessons, the pupils to report, absence and results per year, and
 * the mentor group's day. Each is read for the signed-in user with her own
 * rights.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\Today\FirstTodayHeadReads;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\IUser;

/**
 * The lists beside the First today card.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
 */
class TodayHeadController extends Controller {

	use AnswersTodayRead;

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request     The request.
	 * @param IUserSession        $userSession The signed-in user.
	 * @param IL10N               $l10n        Translations.
	 * @param FirstTodayHeadReads $head        The lists; it logs a failed read.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
		private readonly FirstTodayHeadReads $head,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The hours of the caller's BPV students that wait for their company, per company, the longest waiting first.
	 *
	 * @return JSONResponse `{companies: [{company, students, weeks, hours, oldestSubmittedAt, oldestWeek}]}`, or 401 / 503.
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
	 *
	 * @no-admin-idor-exempt the list is the caller's own: only placements where the session user is the school
	 *  coach are read, with her own rights, and the hour weeks are kept only for those placements. No id is
	 *  taken from the request.
	 */
	#[NoAdminRequired]
	public function bpvHours(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->head->hoursPerCompanyFor(user: $user),
			failed: $this->l10n->t('The BPV hours on Today could not be read. Try again.')
		);
	}//end bpvHours()

	/**
	 * The lessons cancelled today, one row per teacher, for a head's Today (Lessons cancelled today).
	 *
	 * @return JSONResponse `{rows, hours, teachers}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
	 * @contract tests/Unit/Controller/TodayFirstControllerTest.php::testAWordedListAnswersTheReadOr401Or503 (its row in wordedLists())
	 *
	 * @no-admin-idor-exempt the lessons are read for the session user with her own rights over the groups she may
	 *  open; no id is taken from the request.
	 */
	#[NoAdminRequired]
	public function dropped(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->head->droppedFor(user: $user, l10n: $this->l10n),
			failed: $this->l10n->t('The cancelled lessons could not be read. Try again.')
		);
	}//end dropped()

	/**
	 * The pupils the school must still report to the attendance officer, for a head's Today (To report to the
	 * attendance officer).
	 *
	 * @return JSONResponse `{rows, pupils}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
	 * @contract tests/Unit/Controller/TodayFirstControllerTest.php::testAWordedListAnswersTheReadOr401Or503 (its row in wordedLists())
	 *
	 * @no-admin-idor-exempt the attendance flags are read for the session user with her own rights; no id is
	 *  taken from the request.
	 */
	#[NoAdminRequired]
	public function toReport(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->head->toReportFor(user: $user, l10n: $this->l10n),
			failed: $this->l10n->t('The pupils to report could not be read. Try again.')
		);
	}//end toReport()

	/**
	 * Absence and results per year of a programme, for a head's Today (Absence and results per year).
	 *
	 * @return JSONResponse `{rows}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-shows-absence-and-results-per-year
	 * @contract tests/Unit/Controller/TodayFirstControllerTest.php::testAWordedListAnswersTheReadOr401Or503 (its row in wordedLists())
	 *
	 * @no-admin-idor-exempt the groups are the ones the session user may open (RollCallAccess), the grades are read
	 *  with her own rights; no id is taken from the request.
	 */
	#[NoAdminRequired]
	public function perYear(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->head->perYearFor(user: $user, l10n: $this->l10n),
			failed: $this->l10n->t('Absence and results per year could not be read. Try again.')
		);
	}//end perYear()

	/**
	 * The lessons of today of the signed-in mentor's group that she should know about (Today in my mentor group).
	 *
	 * @return JSONResponse `{rows, groupName}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-what-happens-in-her-mentor-groups-lessons-today
	 * @contract tests/Unit/Controller/TodayFirstControllerTest.php::testAWordedListAnswersTheReadOr401Or503 (its row in wordedLists())
	 *
	 * @no-admin-idor-exempt the list is the caller's own: only the groups RollCallAccess::cohortsFor() lets her
	 *  open and whose mentor she is are read, with her own rights. No id is taken from the request.
	 */
	#[NoAdminRequired]
	public function groupDay(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->head->groupDayFor(user: $user, l10n: $this->l10n),
			failed: $this->l10n->t('The day of your mentor group could not be read. Try again.')
		);
	}//end groupDay()
}//end class
