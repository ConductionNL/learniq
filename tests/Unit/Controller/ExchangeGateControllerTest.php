<?php

/**
 * Tests for ExchangeGateController.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\ExchangeGateController;
use OCA\Learniq\Kernel\Contracts\ExchangeGateServiceInterface;
use OCA\Learniq\Service\ActionAuthService;
use OCA\Learniq\Service\CallerActions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ExchangeGateController.
 */
#[CoversClass(\OCA\Learniq\Controller\ExchangeGateController::class)]
class ExchangeGateControllerTest extends TestCase {

	private IUserSession&MockObject $session;

	private ActionAuthService&MockObject $auth;

	private ObjectService&MockObject $objects;

	private ExchangeGateServiceInterface&MockObject $gate;

	private ExchangeGateController $controller;

	/**
	 * Build the controller over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->session = $this->createMock(IUserSession::class);
		$this->auth = $this->createMock(ActionAuthService::class);
		$this->objects = $this->createMock(ObjectService::class);
		$this->gate = $this->createMock(ExchangeGateServiceInterface::class);
		$this->controller = new ExchangeGateController(
			$this->createMock(IRequest::class),
			new CallerActions($this->session, $this->auth),
			$this->objects,
			$this->gate,
		);
	}//end setUp()

	/**
	 * Without a session the caller is refused with 401.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsUnauthorised(): void {
		$this->session->method('getUser')->willReturn(null);

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller->show(jobId: 'j1')->getStatus());
	}//end testAnonymousCallerIsUnauthorised()

	/**
	 * A caller the action matrix refuses gets 403 and the job is never read.
	 *
	 * @return void
	 */
	public function testForbiddenCallerGetsForbidden(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->auth->method('requireAction')->willThrowException(new OCSForbiddenException('no gate'));
		$this->objects->expects(self::never())->method('find');

		$response = $this->controller->show(jobId: 'j1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['error' => 'no gate'], $response->getData());
	}//end testForbiddenCallerGetsForbidden()

	/**
	 * A job that does not exist is a 404.
	 *
	 * @return void
	 */
	public function testMissingJobIsNotFound(): void {
		$this->signedIn();
		$this->objects->method('find')->willReturn(null);
		$this->gate->expects(self::never())->method('evaluate');

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller->show(jobId: 'j1')->getStatus());
	}//end testMissingJobIsNotFound()

	/**
	 * A job that cannot be read is a 404, not a server error.
	 *
	 * @return void
	 */
	public function testUnreadableJobIsNotFound(): void {
		$this->signedIn();
		$this->objects->method('find')->willThrowException(new \RuntimeException('boom'));

		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller->show(jobId: 'j1')->getStatus());
	}//end testUnreadableJobIsNotFound()

	/**
	 * A job that belongs to another app is a 404 and is never evaluated.
	 *
	 * @return void
	 */
	public function testJobOfAnotherAppIsNotFound(): void {
		$this->signedIn();
		$this->objects->method('find')->willReturn($this->job(['ownerApp' => 'dossiq']));
		$this->gate->expects(self::never())->method('evaluate');

		$response = $this->controller->show(jobId: 'j1');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame(['error' => 'No exchange job of learniq with that id'], $response->getData());
	}//end testJobOfAnotherAppIsNotFound()

	/**
	 * A learniq job is evaluated with its own target, direction, owner and scope.
	 *
	 * @return void
	 */
	public function testOwnedJobIsEvaluatedAndTheDecisionReturned(): void {
		$this->signedIn();
		$this->objects->method('find')->willReturn($this->job([
			'ownerApp' => 'learniq',
			'exchangeTarget' => 'oso',
			'exchangeDirection' => 'export',
			'ownerRef' => 'user/teacher',
			'exchangeScope' => ['schema' => 'learner-profile'],
		]));
		$this->gate->expects(self::once())
			->method('evaluate')
			->with('j1', 'oso', 'export', 'user/teacher', ['schema' => 'learner-profile'])
			->willReturn(['decision' => 'hold', 'code' => 'review-pending', 'reason' => 'Parents must review', 'checkedAt' => '2027-01-01T00:00:00Z']);

		$response = $this->controller->show(jobId: 'j1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(
			['jobId' => 'j1', 'decision' => 'hold', 'code' => 'review-pending', 'reason' => 'Parents must review', 'checkedAt' => '2027-01-01T00:00:00Z'],
			$response->getData()
		);
	}//end testOwnedJobIsEvaluatedAndTheDecisionReturned()

	/**
	 * A job whose scope is not a list gets an empty scope, and missing fields become empty strings.
	 *
	 * @return void
	 */
	public function testMalformedScopeBecomesEmpty(): void {
		$this->signedIn();
		$this->objects->method('find')->willReturn($this->job(['ownerApp' => 'learniq', 'exchangeScope' => 'everything']));
		$this->gate->expects(self::once())
			->method('evaluate')
			->with('j2', '', '', '', [])
			->willReturn(['decision' => 'allow', 'code' => 'ok', 'reason' => '', 'checkedAt' => 'now']);

		self::assertSame('allow', $this->controller->show(jobId: 'j2')->getData()['decision']);
	}//end testMalformedScopeBecomesEmpty()

	/**
	 * Sign a user in.
	 *
	 * @return void
	 */
	private function signedIn(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
	}//end signedIn()

	/**
	 * An object entity serialising to the given job data.
	 *
	 * @param array<string,mixed> $data The job data.
	 *
	 * @return ObjectEntity
	 */
	private function job(array $data): ObjectEntity {
		$job = $this->createMock(ObjectEntity::class);
		$job->method('jsonSerialize')->willReturn($data);

		return $job;
	}//end job()
}//end class
