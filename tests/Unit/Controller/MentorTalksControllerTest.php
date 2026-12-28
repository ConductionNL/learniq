<?php

/**
 * Unit tests for MentorTalksController: the mentor talks card and its reminder (board vaartveld/LqRoleB).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentor-reminds-the-pupils-who-chose-no-time-yet
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\MentorTalksController;
use OCA\Learniq\Service\Today\MentorTalksService;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MentorTalksController.
 */
#[CoversClass(\OCA\Learniq\Controller\MentorTalksController::class)]
class MentorTalksControllerTest extends TestCase {

	/**
	 * A controller over a service mock.
	 *
	 * @param array<string, mixed>|null $card     What talksFor() answers.
	 * @param array<string, int>|null   $result   What remind() answers.
	 * @param bool                      $signedIn Whether a user is signed in.
	 * @param array<string, mixed>|null $school   What schoolFor() answers.
	 *
	 * @return MentorTalksController
	 */
	private function controller(?array $card=null, ?array $result=null, bool $signedIn=true, ?array $school=null): MentorTalksController {
		$user    = $this->createMock(originalClassName: IUser::class);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$signedInUser = null;
		if ($signedIn === true) {
			$signedInUser = $user;
		}

		$session->method('getUser')->willReturn($signedInUser);
		$talks = $this->createMock(originalClassName: MentorTalksService::class);
		$talks->method('talksFor')->willReturn($card);
		$talks->method('schoolFor')->with($user, self::isInstanceOf(className: IL10N::class))->willReturn($school);
		$talks->method('remind')->willReturn(($result ?? ['status' => 503, 'reminded' => 0, 'skipped' => 0]));

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);
		$l10n->method('n')->willReturnCallback(
			static fn (string $singular, string $plural, int $count): string => str_replace(search: '%n', replace: (string)$count, subject: $plural)
		);

		return new MentorTalksController(
			request: $this->createMock(originalClassName: IRequest::class),
			talks: $talks,
			userSession: $session,
			l10n: $l10n
		);
	}//end controller()

	/**
	 * The card is answered as the service reads it; a failed read is 503 and no user 401.
	 *
	 * @return void
	 */
	public function testTheCard(): void {
		$card = ['groups' => [], 'line' => '0 of 0 planned', 'canRemind' => false];

		self::assertSame(expected: $card, actual: $this->controller(card: $card)->index()->getData());
		self::assertSame(expected: 503, actual: $this->controller()->index()->getStatus());
		self::assertSame(expected: 401, actual: $this->controller(card: $card, signedIn: false)->index()->getStatus());
	}//end testTheCard()

	/**
	 * The school card is answered as the service reads it; a failed read is 503 with its own message, and no user 401.
	 *
	 * @return void
	 */
	public function testTheSchoolCard(): void {
		$card = ['rows' => [['group' => '3HV-B']], 'planned' => 7, 'total' => 10, 'days' => '13 en 15 oktober', 'closing' => ''];

		$answered = $this->controller(school: $card)->school();
		self::assertSame(expected: [200, $card], actual: [$answered->getStatus(), $answered->getData()]);

		$failed = $this->controller()->school();
		self::assertSame(
			expected: [503, ['error' => 'The mentor talks over the school could not be read. Try again.']],
			actual: [$failed->getStatus(), $failed->getData()]
		);

		$signedOut = $this->controller(signedIn: false, school: $card)->school();
		self::assertSame(
			expected: [401, ['error' => 'Sign in to open this page.']],
			actual: [$signedOut->getStatus(), $signedOut->getData()]
		);
	}//end testTheSchoolCard()

	/**
	 * The reminder says how many were reminded, or that they were reminded recently.
	 *
	 * @return void
	 */
	public function testTheReminder(): void {
		$sent   = $this->controller(result: ['status' => 200, 'reminded' => 11, 'skipped' => 0])->remind()->getData();
		$recent = $this->controller(result: ['status' => 200, 'reminded' => 0, 'skipped' => 11])->remind()->getData();

		self::assertSame(expected: ['reminded' => 11, 'skipped' => 0, 'message' => '11 pupils have been reminded to choose a time.'], actual: $sent);
		self::assertSame(expected: 'These pupils were reminded less than a day ago.', actual: $recent['message']);
	}//end testTheReminder()

	/**
	 * Signed out, nobody waiting, a failed write.
	 *
	 * @return void
	 */
	public function testTheRefusals(): void {
		self::assertSame(
			expected: [401, 404, 503],
			actual: [
				$this->controller(signedIn: false)->remind()->getStatus(),
				$this->controller(result: ['status' => 404, 'reminded' => 0, 'skipped' => 0])->remind()->getStatus(),
				$this->controller(result: ['status' => 503, 'reminded' => 0, 'skipped' => 0])->remind()->getStatus(),
			]
		);
	}//end testTheRefusals()
}//end class
