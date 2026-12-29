<?php

/**
 * Unit tests for the AnswersTodayRead trait: 401 without a user, 503 on a failed read, else the data.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-lessons-cancelled-today-per-teacher
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\AnswersTodayRead;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The shared read answer of the today pages.
 */
class AnswersTodayReadTest extends TestCase {

	/**
	 * Build a host of the trait for a session user and a request view.
	 *
	 * @param IUser|null $user The signed-in user.
	 * @param mixed      $view The `view` request parameter.
	 *
	 * @return object The host, with a public `run` method.
	 */
	private function host(?IUser $user, mixed $view): object {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn($view);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new class ($session, $request, $l10n) {
			use AnswersTodayRead;

			public function __construct(
				private IUserSession $userSession,
				private IRequest $request,
				private IL10N $l10n,
			) {
			}

			public function run(callable $read, string $failed): JSONResponse {
				return $this->answer($read, $failed);
			}
		};
	}

	/**
	 * Without a signed-in user the answer is 401 and the read never runs.
	 *
	 * @return void
	 */
	public function testNoUserAnswers401WithoutReading(): void {
		$called = false;
		$response = $this->host(null, 'week')->run(function () use (&$called) {
			$called = true;
			return [];
		}, 'failed');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Sign in to open this page.'], $response->getData());
		$this->assertFalse($called);
	}

	/**
	 * A failed read answers 503 with the caller's message.
	 *
	 * @return void
	 */
	public function testFailedReadAnswers503(): void {
		$response = $this->host($this->createMock(IUser::class), 'week')->run(fn () => null, 'Could not read');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['error' => 'Could not read'], $response->getData());
	}

	/**
	 * A read gets the user and the requested view, and its data is the answer.
	 *
	 * @return void
	 */
	public function testReadReceivesUserAndView(): void {
		$user = $this->createMock(IUser::class);
		$seen = [];
		$response = $this->host($user, 'week')->run(function (IUser $u, string $view) use (&$seen) {
			$seen = [$u, $view];
			return ['rows' => [1, 2]];
		}, 'failed');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['rows' => [1, 2]], $response->getData());
		$this->assertSame([$user, 'week'], $seen);
	}

	/**
	 * A view that is not a string reads as the empty view.
	 *
	 * @return void
	 */
	public function testNonStringViewReadsAsEmpty(): void {
		$seen = null;
		$this->host($this->createMock(IUser::class), ['x'])->run(function (IUser $u, string $view) use (&$seen) {
			$seen = $view;
			return [];
		}, 'failed');

		$this->assertSame('', $seen);
	}
}//end class
