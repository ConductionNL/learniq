<?php

/**
 * Learniq Today First Controller
 *
 * `GET /api/today/first` answers the First today card of the signed-in user:
 * the first rule of her role's ordered list that has a row, with its count
 * and what the card names, or `rule: null` when nothing is first. A rule
 * Today has a card for also carries the card's `title`, `reason` and the
 * `page` its action opens (FirstTodayCard); Today draws one attention card
 * from them, so the page asks once. `GET /api/today/counts` answers the
 * role tiles of the same role: per tile that role acts on, its count.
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
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\Today\FirstTodayCard;
use OCA\Learniq\Service\Today\FirstTodayHeadReads;
use OCA\Learniq\Service\Today\FirstTodayService;
use OCA\Learniq\Service\Today\MentorSignalsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * The First today card of the signed-in user.
 *
 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
 */
class TodayFirstController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request     The request.
	 * @param IUserSession      $userSession The signed-in user.
	 * @param FirstTodayService         $firstToday  The First today rules; it logs a failed read.
	 * @param IL10N                     $l10n        Translations.
	 * @param MentorSignalsService      $signals     Signals in my class; it logs a failed read.
	 * @param FirstTodayHeadReads       $head        The lists beside the card; it logs a failed read.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly FirstTodayService $firstToday,
		private readonly IL10N $l10n,
		private readonly MentorSignalsService $signals,
		private readonly FirstTodayHeadReads $head,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The First today card. Query parameter `view`: '' or `mentor`.
	 *
	 * @return JSONResponse `{role, rule, count, ...facts}`, or 401 / 503.
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-today-shows-one-first-today-card-per-role-from-the-roles-ordered-rules
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-a-mentor-switches-today-to-her-mentor-class
	 *
	 * @no-admin-idor-exempt the card is the caller's own: every count is read for the session user, with her
	 *  own rights, and the register groups through RollCallAccess::cohortsFor(), which returns only the groups
	 *  she may open. No id is taken from the request.
	 */
	#[NoAdminRequired]
	public function show(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user, string $view): ?array => $this->cardOf(user: $user, view: $view),
			failed: $this->l10n->t('What comes first today could not be read. Try again.')
		);
	}//end show()

	/**
	 * The role tiles on Today. Query parameter `view`: '' or `mentor`.
	 *
	 * @return JSONResponse `{role, tiles: [{id, count, ...}]}`, or 401 / 503.
	 *
	 * @spec openspec/changes/archive/2026-11-25-today-first-per-school-role/specs/dashboard/spec.md#requirement-each-role-tile-counts-what-that-role-acts-on-and-opens-the-list-it-counts
	 *
	 * @no-admin-idor-exempt the tiles are the caller's own: every count is read for the session user, with her
	 *  own rights, and the register groups through RollCallAccess::cohortsFor(), which returns only the groups
	 *  she may open. No id is taken from the request.
	 */
	#[NoAdminRequired]
	public function counts(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user, string $view): ?array => $this->firstToday->tilesFor(user: $user, view: $view),
			failed: $this->l10n->t('The counts on Today could not be read. Try again.')
		);
	}//end counts()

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
	 * The signed-in teacher's own lessons of today, with what each register says (My lessons today).
	 *
	 * @return JSONResponse `{lessons}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-her-own-lessons-of-the-day-with-what-each-register-says
	 */
	#[NoAdminRequired]
	public function lessons(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->firstToday->lessonsFor(user: $user, l10n: $this->l10n),
			failed: $this->l10n->t('Your lessons of today could not be read. Try again.')
		);
	}//end lessons()

	/**
	 * The hand-ins the signed-in teacher has to mark, per assignment of hers (Marking).
	 *
	 * @return JSONResponse `{rows, toMark, assignments, arrivedToday, arrivedLine}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-hand-ins-she-has-to-mark-per-assignment
	 */
	#[NoAdminRequired]
	public function review(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->firstToday->reviewFor(user: $user, l10n: $this->l10n),
			failed: $this->l10n->t('The work to mark could not be read. Try again.')
		);
	}//end review()

	/**
	 * The leave requests that wait for a decision, for a head's Today (Leave requests).
	 *
	 * @return JSONResponse `{rows, waiting}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
	 *
	 * @no-admin-idor-exempt the requests are read for the session user with her own rights (the leave-request
	 *  schema lets only the directeur and the teamleider read them); no id is taken from the request.
	 */
	#[NoAdminRequired]
	public function leave(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->firstToday->leaveFor(user: $user, l10n: $this->l10n),
			failed: $this->l10n->t('The leave requests could not be read. Try again.')
		);
	}//end leave()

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
	 * The pupils absent in the signed-in teacher's lessons of today, with why (Absent in my lessons).
	 *
	 * @return JSONResponse `{rows, absent, pupils, pupilsLine}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-teachers-today-lists-the-pupils-absent-in-her-lessons-with-why
	 * @contract tests/Unit/Controller/TodayFirstControllerTest.php::testAWordedListAnswersTheReadOr401Or503 (its row in wordedLists())
	 */
	#[NoAdminRequired]
	public function absent(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->firstToday->absentFor(user: $user, l10n: $this->l10n),
			failed: $this->l10n->t('The pupils absent in your lessons could not be read. Try again.')
		);
	}//end absent()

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

	/**
	 * Signals in my class: one row per pupil of the signed-in mentor's groups who has a signal, with its kind.
	 *
	 * @return JSONResponse `{rows, groupName}`; 401 without a user; 503 when the read failed.
	 *
	 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
	 *
	 * @no-admin-idor-exempt the list is the caller's own: only the groups RollCallAccess::cohortsFor() lets her
	 *  open and whose mentor she is are read, and every row with her own rights. No id is taken from the request.
	 */
	#[NoAdminRequired]
	public function signals(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->signals->signalsFor(user: $user, l10n: $this->l10n),
			failed: $this->l10n->t('The signals in your class could not be read. Try again.')
		);
	}//end signals()

	/**
	 * What waits for the exam committee: the results to establish per sitting and the agenda of open items.
	 *
	 * @return JSONResponse `{sittings: [{sittingId, title, startsAt, results}], agenda: [{key, item, count}]}`, or 401 / 503.
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#T3
	 *
	 * @no-admin-idor-exempt the lists are read for the session user with her own rights, and only when she is a
	 *  member of a school's exam committee; anybody else gets two empty lists. No id is taken from the request.
	 */
	#[NoAdminRequired]
	public function examCommittee(): JSONResponse {
		return $this->answer(
			read: fn (IUser $user): ?array => $this->withAgendaItems(answer: $this->firstToday->examCommitteeFor(user: $user)),
			failed: $this->l10n->t('What waits for the exam committee could not be read. Try again.')
		);
	}//end examCommittee()

	/**
	 * The agenda rows with the words they are listed with.
	 *
	 * @param array<string, mixed>|null $answer The service's answer.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#T3
	 */
	private function withAgendaItems(?array $answer): ?array {
		if ($answer === null) {
			return null;
		}

		$words = [
			'objections' => $this->l10n->t('Objections to decide'),
			'results' => $this->l10n->t('Results to establish'),
			'exemptions' => $this->l10n->t('Exemption requests to decide'),
		];
		$answer['agenda'] = array_map(
			static fn (array $row): array => array_merge($row, ['item' => ($words[$row['key']] ?? $row['key'])]),
			(array)($answer['agenda'] ?? [])
		);

		return $answer;
	}//end withAgendaItems()

	/**
	 * The card of the user, described for Today, or null when it could not be read.
	 *
	 * @param IUser  $user The caller.
	 * @param string $view The view asked for.
	 *
	 * @return array<string, mixed>|null
	 */
	private function cardOf(IUser $user, string $view): ?array {
		$card = $this->firstToday->cardFor(user: $user, view: $view);
		if ($card === null) {
			return null;
		}

		return (new FirstTodayCard(l10n: $this->l10n))->describe(card: $card);
	}//end cardOf()

	/**
	 * Reads for the signed-in user in the view asked: 401 without a user, 503 when the read failed.
	 *
	 * @param callable(IUser, string): (array<string, mixed>|null) $read   The read.
	 * @param string                                               $failed The message of a failed read.
	 *
	 * @return JSONResponse
	 */
	private function answer(callable $read, string $failed): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => $this->l10n->t('Sign in to open this page.')], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$view = $this->request->getParam('view', '');
		if (is_string($view) === false) {
			$view = '';
		}

		$data = $read($user, $view);
		if ($data === null) {
			return new JSONResponse(data: ['error' => $failed], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse(data: $data);
	}//end answer()
}//end class
