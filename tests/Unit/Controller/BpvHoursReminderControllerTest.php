<?php

/**
 * Tests for BpvHoursReminderController and the trainer's reminder notice.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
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
 *
 * @spec openspec/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\BpvHoursReminderController;
use OCA\Learniq\Portal\TrainerSitePages;
use OCA\Learniq\Service\Today\BpvHoursReminder;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The button reminds for the signed-in coach only, and the trainer's portal answers the change.
 */
class BpvHoursReminderControllerTest extends TestCase {

	/**
	 * The controller over a reminder that answers this result.
	 *
	 * @param array<string, int>|null $result   What the reminder answers, or null when it must not be called.
	 * @param bool                    $signedIn Whether a user is signed in.
	 * @param mixed                   $company  The `company` parameter.
	 *
	 * @return BpvHoursReminderController
	 */
	private function controller(?array $result, bool $signedIn=true, mixed $company='Van Dijk Machinebouw'): BpvHoursReminderController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturn($company);
		$user = $this->createMock(originalClassName: IUser::class);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		if ($signedIn === true) {
			$session = $this->createMock(originalClassName: IUserSession::class);
			$session->method('getUser')->willReturn($user);
		}
		$reminders = $this->createMock(originalClassName: BpvHoursReminder::class);
		if ($result === null) {
			$reminders->expects(self::never())->method('remind');
		} else {
			$reminders->expects(self::once())->method('remind')->with($user, 'Van Dijk Machinebouw')->willReturn($result);
		}

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);

		return new BpvHoursReminderController(request: $request, reminders: $reminders, userSession: $session, l10n: $l10n);
	}//end controller()

	/**
	 * A reminder sent answers what was reminded, with the coach's message.
	 *
	 * @return void
	 */
	public function testTheCoachRemindsTheCompany(): void {
		$response = $this->controller(result: ['status' => 200, 'reminded' => 2, 'skipped' => 1])->remind();

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(
			expected: ['reminded' => 2, 'skipped' => 1, 'message' => 'The company has been reminded of the waiting hours.'],
			actual: $response->getData()
		);
	}//end testTheCoachRemindsTheCompany()

	/**
	 * A company reminded less than a day ago says so.
	 *
	 * @return void
	 */
	public function testARecentReminderSaysSo(): void {
		$data = $this->controller(result: ['status' => 200, 'reminded' => 0, 'skipped' => 1])->remind()->getData();

		self::assertSame(expected: 'This company was reminded less than a day ago.', actual: $data['message']);
	}//end testARecentReminderSaysSo()

	/**
	 * Signed out answers 401, no company 400, nothing waiting 404 and a failure 503.
	 *
	 * @return void
	 */
	public function testTheRefusals(): void {
		$signedOut = $this->controller(result: null, signedIn: false)->remind();
		$noCompany = $this->controller(result: null, company: '  ')->remind();
		$nothing = $this->controller(result: ['status' => 404, 'reminded' => 0, 'skipped' => 0])->remind();
		$failed = $this->controller(result: ['status' => 503, 'reminded' => 0, 'skipped' => 0])->remind();

		self::assertSame(
			expected: [401, 400, 404, 503],
			actual: [$signedOut->getStatus(), $noCompany->getStatus(), $nothing->getStatus(), $failed->getStatus()]
		);
	}//end testTheRefusals()

	/**
	 * The trainer's portal notices `hoursReminder` turning to `sent` on a placement she supervises.
	 *
	 * @return void
	 */
	public function testTheTrainersPortalAnswersTheReminder(): void {
		$contribution = (new TrainerSitePages())->contribution();
		$placements = array_values(array_filter($contribution['collections'], static fn (array $c): bool => $c['id'] === 'poBpvPlacements'))[0];
		$rule = $contribution['notifications'][0];

		self::assertSame(expected: 'poBpvPlacements', actual: $rule['collection']);
		self::assertSame(expected: ['field' => 'hoursReminder', 'operator' => 'changed'], actual: $rule['on']);
		self::assertSame(expected: ['field' => 'practicalTrainerId', 'claim' => 'practicalTrainerId'], actual: $rule['recipients']);
		self::assertSame(expected: [BpvHoursReminder::SENT], actual: array_keys($rule['messages']));
		self::assertContains(needle: 'hoursReminder', haystack: $placements['fields']);
		self::assertContains(needle: 'trainingCompanyName', haystack: $placements['fields']);
	}//end testTheTrainersPortalAnswersTheReminder()
}//end class
