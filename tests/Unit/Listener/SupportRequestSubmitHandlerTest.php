<?php

/**
 * Learniq SupportRequestSubmitHandler unit tests.
 *
 * Since data-exchange-to-integriq a submitted SupportRequest asks integriq for
 * an swv exchange job, stamps its id on the request, and opens a pending
 * DossierReview the exchange gate waits for. No DataExchangeJob is written.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/data-exchange/spec.md#requirement-learniq-asks-integriq-to-carry-an-exchange
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Exception\IntegriqUnavailableException;
use OCA\Learniq\Listener\SupportRequestSubmitHandler;
use OCA\Learniq\Service\IntegriqExchangeClient;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for SupportRequestSubmitHandler.
 */
class SupportRequestSubmitHandlerTest extends TestCase {

	/**
	 * The logger the handler writes to.
	 */
	private CapturingLogger $logger;

	/**
	 * The `_rbac` argument of every saveObject() call, per schema.
	 *
	 * @var array<int, array{schema: string, rbac: bool}>
	 */
	private array $rbacWrites = [];

	/**
	 * Recorded saveObject() calls.
	 *
	 * @var array<int, array{schema: string, object: array<string, mixed>, uuid: mixed}>
	 */
	private array $saved = [];

	/**
	 * The integriq client double.
	 *
	 * @var IntegriqExchangeClient&MockObject
	 */
	private $integriq;

	/**
	 * Build the handler.
	 *
	 * @return SupportRequestSubmitHandler
	 */
	private function makeHandler(): SupportRequestSubmitHandler {
		$this->saved = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->rbacWrites[] = ['schema' => (string)$schema, 'rbac' => $_rbac];
				$data = ($object instanceof ObjectEntity) ? $object->jsonSerialize() : $object;
				$this->saved[] = ['schema' => (string)$schema, 'object' => $data, 'uuid' => $uuid];
				return OrEntityFactory::make($data, (string)$schema);
			}
		);

		$this->integriq = $this->createMock(IntegriqExchangeClient::class);
		$this->logger   = new CapturingLogger();
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('swv-kindkans');

		return new SupportRequestSubmitHandler($objectService, $this->integriq, $config, $this->logger, \OCA\Learniq\Tests\Support\TransitionScope::resolver());
	}//end makeHandler()

	/**
	 * A transition event for a support request.
	 *
	 * @param array<string, mixed> $request The request data.
	 * @param string               $to      The target state.
	 * @param string               $schema  The schema slug.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function event(array $request, string $to = 'submitted', string $schema = 'support-request'): ObjectTransitionedEvent {
		return new ObjectTransitionedEvent(object: OrEntityFactory::make($request, $schema), move: new TransitionMove(action: 'submit', from: 'draft', to: $to), scope: new RegisterSchemaRef(register: 'learniq', schema: $schema), actor: new TransitionActor(userId: 'coordinator-1'));
	}//end event()

	/**
	 * A submitted request asks integriq for the swv job, stamps it, and opens the review.
	 *
	 * @return void
	 */
	public function testASubmittedRequestAsksIntegriqAndOpensTheParentReview(): void {
		$handler = $this->makeHandler();
		$this->integriq->expects($this->once())->method('requestJob')->with(
			'swv',
			'export',
			'support-request/sr-1',
			['schema' => 'support-request', 'recordIds' => ['sr-1'], 'tenantId' => 't1', 'receiverId' => 'swv-kindkans'],
			'learniq-swv-export-zorgvraag',
			'coordinator-1'
		)->willReturn('job-5');

		$handler->handle($this->event(['id' => 'sr-1', 'learnerId' => 'pupil-1', 'raisedBy' => 'coordinator-1', 'tenant_id' => 't1']));

		self::assertCount(2, $this->saved);
		self::assertSame('support-request', $this->saved[0]['schema']);
		self::assertSame('job-5', $this->saved[0]['object']['dataExchangeJobId']);
		self::assertSame('sr-1', $this->saved[0]['uuid']);
		self::assertSame('dossier-review', $this->saved[1]['schema']);
		self::assertSame(
			['exchangeJobId' => 'job-5', 'target' => 'swv', 'learnerUserId' => 'pupil-1', 'status' => 'pending', 'tenant_id' => 't1'],
			$this->saved[1]['object']
		);
	}//end testASubmittedRequestAsksIntegriqAndOpensTheParentReview()

	/**
	 * A request without a raiser asks integriq on behalf of the system.
	 *
	 * @return void
	 */
	public function testARequestWithoutARaiserAsksAsTheSystem(): void {
		$handler = $this->makeHandler();
		$this->integriq->expects($this->once())->method('requestJob')->with(
			'swv',
			'export',
			'support-request/sr-2',
			['schema' => 'support-request', 'recordIds' => ['sr-2'], 'tenantId' => '', 'receiverId' => 'swv-kindkans'],
			'learniq-swv-export-zorgvraag',
			'system'
		)->willReturn('job-6');

		$handler->handle($this->event(['id' => 'sr-2', 'learnerId' => 'pupil-2']));

		self::assertCount(2, $this->saved);
		self::assertSame('job-6', $this->saved[0]['object']['dataExchangeJobId']);
	}//end testARequestWithoutARaiserAsksAsTheSystem()

	/**
	 * Integriq absent: no job id stored and no review opened, and nothing thrown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#scenario-integriq-is-absent
	 */
	public function testIntegriqIsAbsent(): void {
		$handler = $this->makeHandler();
		$this->integriq->method('requestJob')->willThrowException(new IntegriqUnavailableException('Integriq is not installed.'));

		$handler->handle($this->event(['id' => 'sr-1', 'learnerId' => 'pupil-1', 'tenant_id' => 't1']));

		self::assertSame([], $this->saved);
		self::assertCount(1, $this->logger->records, 'the failure is logged');
		self::assertSame('warning', $this->logger->records[0]['level']);
		self::assertSame('Integriq is not installed.', $this->logger->records[0]['context']['msg']);
	}//end testIntegriqIsAbsent()

	/**
	 * Other states, other schemas, other events and a request without a learner are left alone.
	 *
	 * @return void
	 */
	public function testIgnoresEverythingElse(): void {
		$handler = $this->makeHandler();
		$this->integriq->expects($this->never())->method('requestJob');

		$handler->handle(new Event());
		$handler->handle($this->event(['id' => 'sr-1', 'learnerId' => 'pupil-1'], 'routed-to-swv'));
		$handler->handle($this->event(['id' => 'sr-1', 'learnerId' => 'pupil-1'], 'submitted', 'learning-plan'));
		$handler->handle($this->event(['id' => 'sr-1']));

		self::assertSame([], $this->saved);
	}//end testIgnoresEverythingElse()

	/**
	 * Hr, compliance officers and team leads may submit a support request but not create a
	 * DossierReview, so the review is written as the system; the SupportRequest itself stays
	 * under the caller's rights.
	 *
	 * @return void
	 */
	public function testDossierReviewIsWrittenAsTheSystem(): void {
		$this->testASubmittedRequestAsksIntegriqAndOpensTheParentReview();

		$writes = array_values(array_filter($this->rbacWrites, static fn (array $w): bool => $w['schema'] === 'dossier-review'));
		self::assertNotEmpty($writes, 'no dossier-review write');
		foreach ($writes as $write) {
			self::assertFalse($write['rbac'], 'dossier-review is written with _rbac: false');
		}

		$writes = array_values(array_filter($this->rbacWrites, static fn (array $w): bool => $w['schema'] === 'support-request'));
		self::assertNotEmpty($writes, 'no support-request write');
		foreach ($writes as $write) {
			self::assertTrue($write['rbac'], 'support-request is written with _rbac: true');
		}
	}//end testDossierReviewIsWrittenAsTheSystem()
}//end class
