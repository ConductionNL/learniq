<?php

/**
 * The practical exam receiver answers only a verified external-assessor assertion.
 *
 * @category Tests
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
 * @spec openspec/specs/exam-board/spec.md#requirement-a-practical-exam-assessment-records-who-assessed-and-how-sure-the-school-is
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\PortalPracticalExamController;
use OCA\Learniq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Learniq\Kernel\Contracts\PortalExamSittingDocumentsInterface;
use OCA\Learniq\Kernel\Contracts\PortalPracticalExamAssessmentInterface;
use OCA\Learniq\Kernel\Contracts\PortalPracticalExamSigningInterface;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCA\Learniq\Controller\PortalStringParam;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use OCA\Learniq\Controller\PortalFormFields;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Controller\PortalPracticalExamController::class)]
#[UsesClass(\OCA\Learniq\Service\Portal\PortalOutcome::class)]
#[UsesTrait(PortalFormFields::class)]
#[UsesClass(PortalStringParam::class)]
class PortalPracticalExamControllerTest extends TestCase {

	private PortalAssertionVerifierInterface&MockObject $verifier;

	private PortalPracticalExamAssessmentInterface&MockObject $assessments;

	private PortalPracticalExamSigningInterface&MockObject $signing;

	private PortalExamSittingDocumentsInterface&MockObject $sittings;

	protected function setUp(): void {
		parent::setUp();
		$this->verifier = $this->createMock(PortalAssertionVerifierInterface::class);
		$this->assessments = $this->createMock(PortalPracticalExamAssessmentInterface::class);
		$this->signing = $this->createMock(PortalPracticalExamSigningInterface::class);
		$this->sittings = $this->createMock(PortalExamSittingDocumentsInterface::class);
	}

	/**
	 * @param array<string, mixed> $params The request parameters.
	 */
	private function controller(array $params): PortalPracticalExamController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('jwt');
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($params[$key] ?? $default));

		return new PortalPracticalExamController(request: $request, verifier: $this->verifier, assessments: $this->assessments, signing: $this->signing, sittings: $this->sittings);
	}

	public function testAnUnverifiedAssertionIsUnauthorisedAndReachesNothing(): void {
		$this->verifier->method('verify')->willReturn(null);
		$this->assessments->expects($this->never())->method('submit');
		$this->assessments->expects($this->never())->method('draft');

		self::assertSame(401, $this->controller(params: ['externalAssessorId' => 'ruud'])->submit()->getStatus());
		self::assertSame(401, $this->controller(params: ['externalAssessorId' => 'ruud'])->draft()->getStatus());

		$this->signing->expects($this->never())->method('sign');
		$this->sittings->expects($this->never())->method('sitting');
		self::assertSame(401, $this->controller(params: ['externalAssessorId' => 'ruud'])->sign(id: 'pa-1')->getStatus());
		self::assertSame(401, $this->controller(params: ['externalAssessorId' => 'ruud'])->sitting(id: 's-1')->getStatus());
	}

	public function testAnotherAudienceOrNoAssessorIsForbidden(): void {
		$this->assessments->expects($this->never())->method('submit');
		$this->verifier->method('verify')->willReturnOnConsecutiveCalls(['audience' => 'praktijkopleider', 'trust' => 'low'], ['audience' => 'external-assessor', 'trust' => 'low']);

		self::assertSame(403, $this->controller(params: ['externalAssessorId' => 'ruud'])->submit()->getStatus());
		self::assertSame(403, $this->controller(params: [])->submit()->getStatus());
	}

	public function testTheFormReachesTheServiceWithTheTrustAndOnlyItsFields(): void {
		$this->verifier->method('verify')->willReturn(['audience' => 'external-assessor', 'trust' => 'substantial']);
		$this->assessments->expects($this->once())->method('submit')
			->with('ruud', 'substantial', ['examSittingId' => 's-1', 'learnerRef' => 'daan', 'criteria' => [['score' => 3]], 'lifecycle' => 'draft'])
			->willReturn(new PortalOutcome(status: 201, body: ['assessmentId' => 'pa-1']));

		$response = $this->controller(
			params: ['externalAssessorId' => 'ruud', 'examSittingId' => 's-1', 'learnerRef' => 'daan', 'criteria' => [['score' => 3]], 'lifecycle' => 'draft', 'assuranceLevel' => 'high']
		)->submit();

		self::assertSame(201, $response->getStatus());
		self::assertSame(['assessmentId' => 'pa-1'], $response->getData());
	}

	public function testTheDraftIsAskedForThisAssessorCandidateAndSitting(): void {
		$this->verifier->method('verify')->willReturn(['audience' => 'external-assessor', 'trust' => 'low']);
		$this->assessments->expects($this->once())->method('draft')->with('ruud', 's-1', 'daan')
			->willReturn(new PortalOutcome(status: 200, body: ['draft' => null]));

		$response = $this->controller(params: ['externalAssessorId' => 'ruud', 'examSittingId' => 's-1', 'learnerRef' => 'daan'])->draft();

		self::assertSame(['draft' => null], $response->getData());
	}

	public function testASignatureIsAskedForThisAssessorWithHisTrust(): void {
		$this->verifier->method('verify')->willReturn(['audience' => 'external-assessor', 'trust' => 'substantial']);
		$this->signing->expects($this->once())->method('sign')->with('ruud', 'substantial', 'pa-1')
			->willReturn(new PortalOutcome(status: 201, body: ['signatureId' => 'sig-1', 'role' => 'second']));

		$response = $this->controller(params: ['externalAssessorId' => 'ruud', 'signerId' => 'somebody'])->sign(id: ' pa-1 ');

		self::assertSame(201, $response->getStatus());
		self::assertSame(['signatureId' => 'sig-1', 'role' => 'second'], $response->getData());
	}

	/**
	 * The signing action reaches the service with his candidate and sitting; another audience or no assertion does not.
	 *
	 * @return void
	 */
	public function testThePortalSignatureIsAskedForThisAssessorsCandidateAtTheSitting(): void {
		$this->verifier->method('verify')->willReturnOnConsecutiveCalls(
			['audience' => 'external-assessor', 'trust' => 'low'],
			['audience' => 'praktijkopleider', 'trust' => 'low'],
			null
		);
		$this->signing->expects($this->once())->method('signForCandidate')->with('ruud', 'low', 's-1', 'daan')
			->willReturn(new PortalOutcome(status: 201, body: ['signatureId' => 'sig-2', 'role' => 'first']));

		$params = ['externalAssessorId' => 'ruud', 'examSittingId' => 's-1', 'learnerRef' => 'daan', 'signerId' => 'somebody'];
		$signed = $this->controller(params: $params)->signCandidate();
		self::assertSame(expected: 201, actual: $signed->getStatus());
		self::assertSame(expected: ['signatureId' => 'sig-2', 'role' => 'first'], actual: $signed->getData());

		self::assertSame(expected: 403, actual: $this->controller(params: $params)->signCandidate()->getStatus());
		self::assertSame(expected: 401, actual: $this->controller(params: $params)->signCandidate()->getStatus());
	}//end testThePortalSignatureIsAskedForThisAssessorsCandidateAtTheSitting()

	public function testTheSittingIsAskedForThisAssessorAndAnotherAudienceGetsNothing(): void {
		$this->verifier->method('verify')->willReturnOnConsecutiveCalls(['audience' => 'external-assessor', 'trust' => 'low'], ['audience' => 'praktijkopleider', 'trust' => 'low']);
		$this->sittings->expects($this->once())->method('sitting')->with('ruud', 's-1')
			->willReturn(new PortalOutcome(status: 403, body: ['error' => 'not_assigned']));

		$refused = $this->controller(params: ['externalAssessorId' => 'ruud'])->sitting(id: 's-1');
		self::assertSame(403, $refused->getStatus());
		self::assertSame(['error' => 'not_assigned'], $refused->getData());
		self::assertSame(403, $this->controller(params: ['externalAssessorId' => 'ruud'])->sitting(id: 's-1')->getStatus());
	}
}
