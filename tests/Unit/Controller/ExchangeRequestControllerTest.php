<?php

/**
 * Tests for ExchangeRequestController.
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

use OCA\Learniq\Controller\ExchangeRequestController;
use OCA\Learniq\Exception\ExchangeRequestRefusedException;
use OCA\Learniq\Exception\IntegriqUnavailableException;
use OCA\Learniq\Kernel\Contracts\IntegriqExchangeClientInterface;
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
 * Tests for ExchangeRequestController.
 */
#[CoversClass(\OCA\Learniq\Controller\ExchangeRequestController::class)]
class ExchangeRequestControllerTest extends TestCase {

	private IRequest&MockObject $request;

	private IUserSession&MockObject $session;

	private ActionAuthService&MockObject $auth;

	private IntegriqExchangeClientInterface&MockObject $integriq;

	private ObjectService&MockObject $objects;

	private ExchangeRequestController $controller;

	/**
	 * Build the controller over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->auth = $this->createMock(ActionAuthService::class);
		$this->integriq = $this->createMock(IntegriqExchangeClientInterface::class);
		$this->objects = $this->createMock(ObjectService::class);
		$this->controller = new ExchangeRequestController(
			$this->request,
			new CallerActions($this->session, $this->auth),
			$this->integriq,
			$this->objects,
		);
	}//end setUp()

	/**
	 * Without a session the caller is refused with 401.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsUnauthorised(): void {
		$this->session->method('getUser')->willReturn(null);

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller->create()->getStatus());
	}//end testAnonymousCallerIsUnauthorised()

	/**
	 * A caller the action matrix refuses gets 403 with the refusal's message.
	 *
	 * @return void
	 */
	public function testForbiddenCallerGetsForbidden(): void {
		$this->session->method('getUser')->willReturn($this->user('teacher'));
		$this->auth->method('requireAction')->willThrowException(new OCSForbiddenException('no exchange'));
		$this->integriq->expects(self::never())->method('requestJob');

		$response = $this->controller->create();

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['error' => 'no exchange'], $response->getData());
	}//end testForbiddenCallerGetsForbidden()

	/**
	 * An unknown or missing target is a 400 and no job is requested.
	 *
	 * @return void
	 */
	public function testUnknownTargetIsBadRequest(): void {
		$this->session->method('getUser')->willReturn($this->user('teacher'));
		$this->params(['target' => 'nowhere']);
		$this->integriq->expects(self::never())->method('requestJob');

		$response = $this->controller->create();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(['error' => 'Unknown or missing target'], $response->getData());
	}//end testUnknownTargetIsBadRequest()

	/**
	 * A learner export filters the learner profile by Nextcloud user and carries the cohort.
	 *
	 * @return void
	 */
	public function testExportIsScopedToTheLearnerAndCohort(): void {
		$this->session->method('getUser')->willReturn($this->user('teacher'));
		$this->params(['target' => 'uwlr', 'learnerId' => ' pupil-1 ', 'cohortId' => 'c-9']);
		$this->integriq->expects(self::once())
			->method('requestJob')
			->with(
				'uwlr',
				'export',
				'user/teacher',
				['schema' => 'learner-profile', 'filters' => ['ncUserId' => 'pupil-1'], 'cohortId' => 'c-9'],
				'learniq-uwlr-export-pupil',
				'teacher',
				'Export uwlr'
			)
			->willReturn('job-1');
		$this->objects->expects(self::never())->method('saveObject');

		$response = $this->controller->create();

		self::assertSame(Http::STATUS_CREATED, $response->getStatus());
		self::assertSame(['jobId' => 'job-1'], $response->getData());
	}//end testExportIsScopedToTheLearnerAndCohort()

	/**
	 * A non-profile target filters by learnerId, and an export without a learner is unfiltered.
	 *
	 * @return void
	 */
	public function testNonProfileTargetFiltersByLearnerId(): void {
		$this->session->method('getUser')->willReturn($this->user('teacher'));
		$this->params(['target' => 'leerplicht', 'learnerId' => 'pupil-2']);
		$this->integriq->expects(self::once())
			->method('requestJob')
			->with(
				'leerplicht',
				self::anything(),
				self::anything(),
				['schema' => 'attendance-flag', 'filters' => ['learnerId' => 'pupil-2']],
				'learniq-leerplicht-export-melding',
				self::anything(),
				self::anything()
			)
			->willReturn('job-2');

		self::assertSame(Http::STATUS_CREATED, $this->controller->create()->getStatus());
	}//end testNonProfileTargetFiltersByLearnerId()

	/**
	 * A reviewed target for a learner opens a pending dossier review for the job.
	 *
	 * @return void
	 */
	public function testReviewedTargetOpensADossierReview(): void {
		$this->session->method('getUser')->willReturn($this->user('teacher'));
		$this->params(['target' => 'oso', 'learnerId' => 'pupil-1']);
		$this->integriq->method('requestJob')->willReturn('job-3');
		$this->objects->expects(self::once())
			->method('saveObject')
			->with(
				['exchangeJobId' => 'job-3', 'target' => 'oso', 'learnerUserId' => 'pupil-1', 'status' => 'pending'],
				self::anything()
			)
			->willReturn($this->createMock(ObjectEntity::class));

		$response = $this->controller->create();

		self::assertSame(Http::STATUS_CREATED, $response->getStatus());
		self::assertSame(['jobId' => 'job-3'], $response->getData());
	}//end testReviewedTargetOpensADossierReview()

	/**
	 * When the review cannot be saved the caller still learns the job id, with a 500.
	 *
	 * @return void
	 */
	public function testFailedReviewSaveIsServerErrorWithTheJobId(): void {
		$this->session->method('getUser')->willReturn($this->user('teacher'));
		$this->params(['target' => 'swv', 'learnerId' => 'pupil-1']);
		$this->integriq->method('requestJob')->willReturn('job-4');
		$this->objects->method('saveObject')->willThrowException(new \Exception('db down'));

		$response = $this->controller->create();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame('job-4', $response->getData()['jobId']);
	}//end testFailedReviewSaveIsServerErrorWithTheJobId()

	/**
	 * An unreachable Integriq is a 503 with its message.
	 *
	 * @return void
	 */
	public function testUnavailableIntegriqIsServiceUnavailable(): void {
		$this->session->method('getUser')->willReturn($this->user('teacher'));
		$this->params(['target' => 'hr']);
		$this->integriq->method('requestJob')->willThrowException(new IntegriqUnavailableException('integriq is down'));

		$response = $this->controller->create();

		self::assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		self::assertSame(['error' => 'integriq is down'], $response->getData());
	}//end testUnavailableIntegriqIsServiceUnavailable()

	/**
	 * A refusal from Integriq is a 409 carrying its code and reason.
	 *
	 * @return void
	 */
	public function testRefusedRequestIsConflict(): void {
		$this->session->method('getUser')->willReturn($this->user('teacher'));
		$this->params(['target' => 'hr']);
		$this->integriq->method('requestJob')->willThrowException(new ExchangeRequestRefusedException('no-consent', 'Consent missing'));

		$response = $this->controller->create();

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame(['code' => 'no-consent', 'reason' => 'Consent missing'], $response->getData());
	}//end testRefusedRequestIsConflict()

	/**
	 * A user mock with the given uid.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * Make the request return the given parameters, and the default for the rest.
	 *
	 * @param array<string,string> $params The request parameters.
	 *
	 * @return void
	 */
	private function params(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
	}//end params()
}//end class
