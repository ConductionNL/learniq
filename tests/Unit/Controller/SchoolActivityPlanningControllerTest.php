<?php

/**
 * Tests for SchoolActivityPlanningController.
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
 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\CallerActionCheck;
use OCA\Learniq\Controller\SchoolActivityPlanningController;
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
 * Tests for the create, close and supervisors endpoints.
 */
class SchoolActivityPlanningControllerTest extends TestCase {

	/**
	 * Every planning call: [method, arguments].
	 *
	 * @var array<int, array{0: string, 1: array<int, mixed>}>
	 */
	private array $planned = [];

	/**
	 * The controller with its doubles.
	 *
	 * @param bool                 $signedIn Whether a user is signed in.
	 * @param bool                 $allowed  Whether activity.manage is granted.
	 * @param array<string, mixed> $body     The request body.
	 *
	 * @return SchoolActivityPlanningController
	 */
	private function controller(
		bool $signedIn = true,
		bool $allowed = true,
		array $body = ['title' => 'Schaakclub', 'capacity' => 20]
	): SchoolActivityPlanningController {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('juf-a');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		if ($signedIn === true) {
			$session = $this->createMock(originalClassName: IUserSession::class);
			$session->method('getUser')->willReturn($user);
		}

		$auth = $this->createMock(originalClassName: ActionAuthService::class);
		$call = $auth->method('requireAction')->with($user, SchoolActivityPlanningController::ACTION);
		if ($allowed === false) {
			$call->willThrowException(new OCSForbiddenException('Not allowed.'));
		}

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($body);

		return new SchoolActivityPlanningController(
			request: $request,
			userSession: $session,
			check: new CallerActionCheck(userSession: $session, actionAuth: $auth),
			planning: $this->planning()
		);
	}//end controller()

	/**
	 * A planning double that records each call and answers per activity id.
	 *
	 * @return SchoolActivityPlanningInterface
	 */
	private function planning(): SchoolActivityPlanningInterface {
		$planning = $this->createMock(originalClassName: SchoolActivityPlanningInterface::class);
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
				return match ($id) {
					'act-1' => ['id' => 'act-1', 'status' => 'closed'],
					'act-gone' => ['error' => SchoolActivityStaffInterface::REASON_UNAVAILABLE],
					default => ['error' => SchoolActivityStaffInterface::REASON_NOT_FOUND],
				};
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
	 * Creating saves the body as a draft authored by the session user.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 *
	 * @return void
	 */
	public function testCreateIsAuthoredByTheSessionUser(): void {
		$response = $this->controller()->create();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: ['id' => 'act-9', 'status' => 'draft', 'authorRef' => 'juf-a'], actual: $response->getData());
		self::assertSame(expected: ['create', [['title' => 'Schaakclub', 'capacity' => 20], 'juf-a']], actual: $this->planned[0]);
	}//end testCreateIsAuthoredByTheSessionUser()

	/**
	 * A refused draft answers 400 `invalid_activity`.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 *
	 * @return void
	 */
	public function testAnInvalidDraftIs400(): void {
		$response = $this->controller(body: ['title' => 'Schaakclub', 'capacity' => 0])->create();

		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'invalid_activity'], actual: $response->getData());
	}//end testAnInvalidDraftIs400()

	/**
	 * Closing answers the closed activity, 404 when unknown, 502 when unavailable.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-close-an-activity-for-sign-up
	 *
	 * @return void
	 */
	public function testCloseAnswers(): void {
		$controller = $this->controller();

		self::assertSame(expected: ['id' => 'act-1', 'status' => 'closed'], actual: $controller->close(id: 'act-1')->getData());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $controller->close(id: 'nope')->getStatus());
		self::assertSame(expected: Http::STATUS_BAD_GATEWAY, actual: $controller->close(id: 'act-gone')->getStatus());
	}//end testCloseAnswers()

	/**
	 * Supervisors are handed on and the answer names how many were promoted.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 *
	 * @return void
	 */
	public function testSupervisorsAreHandedOn(): void {
		$response = $this->controller()->supervisors(id: 'act-1', supervisorRefs: ['juf-a', 'meester-b', 'juf-c']);

		self::assertSame(expected: 2, actual: $response->getData()['promoted']);
		self::assertSame(expected: ['setSupervisors', ['act-1', ['juf-a', 'meester-b', 'juf-c']]], actual: $this->planned[0]);
	}//end testSupervisorsAreHandedOn()

	/**
	 * Without activity.manage every endpoint answers 403, signed out 401, and nothing is planned.
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 *
	 * @return void
	 */
	public function testOnlyStaffMayPlan(): void {
		$controller = $this->controller(allowed: false);

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->create()->getStatus());
		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->close(id: 'act-1')->getStatus());
		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->supervisors(id: 'act-1', supervisorRefs: ['juf-a'])->getStatus());
		self::assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(signedIn: false)->create()->getStatus());
		self::assertSame(expected: [], actual: $this->planned);
	}//end testOnlyStaffMayPlan()
}//end class
