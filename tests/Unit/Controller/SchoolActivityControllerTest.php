<?php

/**
 * SchoolActivityController: staff-only behind activity.manage, and each
 * refusal answered with its status.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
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
 * @spec openspec/changes/school-activities-staff-side/specs/school-activities/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\SchoolActivityController;
use OCA\Learniq\Kernel\Contracts\SchoolActivityPlanningInterface;
use OCA\Learniq\Kernel\Contracts\SchoolActivityStaffInterface;
use OCA\Learniq\Service\ActionAuthService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Who may call, and how the staff side's answers come back.
 */
class SchoolActivityControllerTest extends TestCase {

	/**
	 * Every mark call's arguments.
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $marks = [];

	/**
	 * Every planning call: [method, arguments].
	 *
	 * @var array<int, array{0: string, 1: array<int, mixed>}>
	 */
	private array $planned = [];

	/**
	 * The controller with its doubles.
	 *
	 * @param bool $signedIn Whether a user is signed in.
	 * @param bool $allowed  Whether activity.manage is granted.
	 *
	 * @return SchoolActivityController
	 */
	private function controller(bool $signedIn = true, bool $allowed = true): SchoolActivityController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('juf-a');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn ? $user : null);

		$auth = $this->createMock(ActionAuthService::class);
		$call = $auth->method('requireAction')->with($user, SchoolActivityController::ACTION);
		if ($allowed === false) {
			$call->willThrowException(new OCSForbiddenException('Not allowed.'));
		}

		$staff = $this->createMock(SchoolActivityStaffInterface::class);
		$staff->method('board')->willReturn([['id' => 'act-1', 'places' => 16]]);
		$staff->method('open')->willReturnCallback(
			static fn (string $id): array => match ($id) {
				'act-1' => ['id' => 'act-1', 'status' => 'open'],
				'act-2' => ['error' => SchoolActivityStaffInterface::REASON_NO_PLACES],
				default => ['error' => SchoolActivityStaffInterface::REASON_NOT_FOUND],
			}
		);
		$staff->method('roster')->willReturn(['error' => SchoolActivityStaffInterface::REASON_UNAVAILABLE]);
		$staff->method('mark')->willReturnCallback(
			function (string $activityId, string $sessionId, string $childRef, string $status, string $markedByRef): array {
				$this->marks[] = [$activityId, $sessionId, $childRef, $status, $markedByRef];
				if ($childRef === 'kind-3') {
					return ['error' => SchoolActivityStaffInterface::REASON_NOT_CONFIRMED];
				}

				return ['id' => 'att-1', 'status' => $status];
			}
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['title' => 'Schaakclub', 'capacity' => 20]);

		return new SchoolActivityController($request, $session, $auth, $staff, $this->planning());
	}//end controller()

	/**
	 * A planning double that records each call and answers per activity id.
	 *
	 * @return SchoolActivityPlanningInterface
	 */
	private function planning(): SchoolActivityPlanningInterface {
		$planning = $this->createMock(SchoolActivityPlanningInterface::class);
		$planning->method('create')->willReturnCallback(
			function (array $params, string $authorRef): array {
				$this->planned[] = ['create', [$params, $authorRef]];
				if (($params['capacity'] ?? 0) < 1) {
					return ['error' => SchoolActivityPlanningInterface::REASON_INVALID_ACTIVITY];
				}

				return ['id' => 'act-9', 'status' => 'draft', 'authorRef' => $authorRef];
			}
		);
		$planning->method('close')->willReturnCallback(
			function (string $id): array {
				$this->planned[] = ['close', [$id]];
				if ($id !== 'act-1') {
					return ['error' => SchoolActivityStaffInterface::REASON_NOT_FOUND];
				}

				return ['id' => 'act-1', 'status' => 'closed'];
			}
		);
		$planning->method('setSupervisors')->willReturnCallback(
			function (string $id, array $refs): array {
				$this->planned[] = ['setSupervisors', [$id, $refs]];
				return ['activity' => ['id' => $id, 'supervisorRefs' => $refs], 'promoted' => 2];
			}
		);

		return $planning;
	}//end planning()

	/**
	 * Staff read the board.
	 *
	 * @return void
	 */
	public function testStaffReadTheBoard(): void {
		$response = $this->controller()->index();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['results' => [['id' => 'act-1', 'places' => 16]]], $response->getData());
	}//end testStaffReadTheBoard()

	/**
	 * Nobody signed in gets 401; without activity.manage, 403 and no write.
	 *
	 * @return void
	 */
	public function testOnlyStaffMayCall(): void {
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(signedIn: false)->index()->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(allowed: false)->open('act-1')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller(allowed: false)->attendance('act-1', 'week-3', 'kind-1', 'present')->getStatus());
		self::assertSame([], $this->marks);
	}//end testOnlyStaffMayCall()

	/**
	 * Opening answers the activity, 422 `no_places`, or 404.
	 *
	 * @return void
	 */
	public function testOpenAnswers(): void {
		$controller = $this->controller();

		self::assertSame(['id' => 'act-1', 'status' => 'open'], $controller->open('act-1')->getData());
		$refused = $controller->open('act-2');
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $refused->getStatus());
		self::assertSame(['error' => 'no_places'], $refused->getData());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->open('nope')->getStatus());
		self::assertSame(Http::STATUS_BAD_GATEWAY, $controller->roster('act-1')->getStatus());
	}//end testOpenAnswers()

	/**
	 * The marker is the session user; a waitlisted child is 422 `not_confirmed`.
	 *
	 * @return void
	 */
	public function testAttendanceIsMarkedAsTheSessionUser(): void {
		$controller = $this->controller();

		self::assertSame(['id' => 'att-1', 'status' => 'present'], $controller->attendance('act-1', 'week-3', 'kind-1', 'present')->getData());
		self::assertSame(['act-1', 'week-3', 'kind-1', 'present', 'juf-a'], $this->marks[0]);
		$refused = $controller->attendance('act-1', 'week-3', 'kind-3', 'present');
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $refused->getStatus());
		self::assertSame(['error' => 'not_confirmed'], $refused->getData());
	}//end testAttendanceIsMarkedAsTheSessionUser()

	/**
	 * Creating saves the body as a draft authored by the session user.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 *
	 * @return void
	 */
	public function testCreateIsAuthoredByTheSessionUser(): void {
		$response = $this->controller()->create();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['id' => 'act-9', 'status' => 'draft', 'authorRef' => 'juf-a'], $response->getData());
		self::assertSame(['create', [['title' => 'Schaakclub', 'capacity' => 20], 'juf-a']], $this->planned[0]);
	}//end testCreateIsAuthoredByTheSessionUser()

	/**
	 * A refused draft answers 400 `invalid_activity`.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 *
	 * @return void
	 */
	public function testAnInvalidDraftIs400(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['title' => 'Schaakclub', 'capacity' => 0]);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('juf-a');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$controller = new SchoolActivityController(
			$request,
			$session,
			$this->createMock(ActionAuthService::class),
			$this->createMock(SchoolActivityStaffInterface::class),
			$this->planning()
		);

		$response = $controller->create();
		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'invalid_activity'], $response->getData());
	}//end testAnInvalidDraftIs400()

	/**
	 * Closing answers the closed activity, or 404.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-close-an-activity-for-sign-up
	 *
	 * @return void
	 */
	public function testCloseAnswers(): void {
		$controller = $this->controller();

		self::assertSame(['id' => 'act-1', 'status' => 'closed'], $controller->close('act-1')->getData());
		self::assertSame(Http::STATUS_NOT_FOUND, $controller->close('nope')->getStatus());
	}//end testCloseAnswers()

	/**
	 * Supervisors are handed on and the answer names how many were promoted.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 *
	 * @return void
	 */
	public function testSupervisorsAreHandedOn(): void {
		$response = $this->controller()->supervisors('act-1', ['juf-a', 'meester-b', 'juf-c']);

		self::assertSame(2, $response->getData()['promoted']);
		self::assertSame(['setSupervisors', ['act-1', ['juf-a', 'meester-b', 'juf-c']]], $this->planned[0]);
	}//end testSupervisorsAreHandedOn()

	/**
	 * Without activity.manage, create, close and supervisors answer 403 and plan nothing.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 *
	 * @return void
	 */
	public function testOnlyStaffMayPlan(): void {
		$controller = $this->controller(allowed: false);

		self::assertSame(Http::STATUS_FORBIDDEN, $controller->create()->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->close('act-1')->getStatus());
		self::assertSame(Http::STATUS_FORBIDDEN, $controller->supervisors('act-1', ['juf-a'])->getStatus());
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(signedIn: false)->create()->getStatus());
		self::assertSame([], $this->planned);
	}//end testOnlyStaffMayPlan()
}//end class
