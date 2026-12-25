<?php

/**
 * The flow nodes the declared `publish` and `sign` actions run, and their registration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Flow;

use OCA\Learniq\Exception\SharingBlockedException;
use OCA\Learniq\Flow\IssueCredentialNode;
use OCA\Learniq\Flow\StorePackageNode;
use OCA\Learniq\Kernel\Contracts\CallerTenantResolverInterface;
use OCA\Learniq\Kernel\Contracts\CourseShareExportServiceInterface;
use OCA\Learniq\Kernel\Contracts\CourseStorePublisherInterface;
use OCA\Learniq\Listener\LearniqFlowNodeListener;
use OCA\Learniq\Service\CourseStore\CourseStorePublication;
use OCA\Learniq\Kernel\Contracts\TrainingCredentialIssuerInterface;
use OCA\OpenRegister\Exception\FlowStepRefusedException;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * StorePackageNode, IssueCredentialNode and LearniqFlowNodeListener.
 */
class PublishAndSignNodesTest extends TestCase {

	/**
	 * A session for a signed-in person, or nobody.
	 *
	 * @param bool $signedIn Whether a person is signed in.
	 *
	 * @return IUserSession
	 */
	private function session(bool $signedIn=true): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('docent-07');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);

		return $session;
	}//end session()

	/**
	 * A store node over a real publication with the given publisher and gate.
	 *
	 * @param CourseStorePublisherInterface     $publisher The publisher double.
	 * @param CourseShareExportServiceInterface $gate      The sharing gate double.
	 * @param bool                              $signedIn  Whether a person is signed in.
	 *
	 * @return StorePackageNode
	 */
	private function storeNode(CourseStorePublisherInterface $publisher, CourseShareExportServiceInterface $gate, bool $signedIn=true): StorePackageNode {
		return new StorePackageNode(
			new CourseStorePublication($publisher, $gate, new NullLogger()),
			$this->session(signedIn: $signedIn),
			$this->createMock(IL10N::class),
			$this->createMock(IURLGenerator::class)
		);
	}//end storeNode()

	/**
	 * A publisher that is configured, supported and allows the person.
	 *
	 * @param string $outcome What publish() answers.
	 *
	 * @return CourseStorePublisherInterface
	 */
	private function openPublisher(string $outcome=CourseStorePublisherInterface::OUTCOME_OK): CourseStorePublisherInterface {
		$publisher = $this->createMock(CourseStorePublisherInterface::class);
		$publisher->method('isConfigured')->willReturn(true);
		$publisher->method('supportsPublish')->willReturn(true);
		$publisher->method('mayPublish')->willReturn(true);
		$publisher->method('publish')->willReturn(['outcome' => $outcome, 'slug' => 'course-x']);

		return $publisher;
	}//end openPublisher()

	/**
	 * The course from `@self.id` and the confirmations from the inputs reach the gate; the items pass on.
	 *
	 * @return void
	 */
	public function testStoreNodePublishesTheItemsCourseWithTheInputs(): void {
		$gate = $this->createMock(CourseShareExportServiceInterface::class);
		$gate->expects(self::once())->method('buildPackage')->with(
			'course-1',
			'docent-07',
			true,
			true,
			CourseShareExportServiceInterface::PURPOSE_STORE
		)->willReturn(['package']);

		$items = [['json' => ['title' => 'Rekenen', '@self' => ['id' => 'course-1']]]];
		$out   = $this->storeNode($this->openPublisher(), $gate)->execute(
			new FlowNodeCall(items: $items, context: ['inputs' => ['noPupilData' => true, 'rightsCleared' => 'true']])
		);

		self::assertSame($items, $out);
	}//end testStoreNodePublishesTheItemsCourseWithTheInputs()

	/**
	 * Each refusal fails the step with its reason, and a refused plane builds no package.
	 *
	 * @return void
	 */
	public function testStoreNodeFailsTheStepWithTheReason(): void {
		$call = new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'course-1']]]]);

		$unconfigured = $this->createMock(CourseStorePublisherInterface::class);
		$unconfigured->method('isConfigured')->willReturn(false);
		$gate = $this->createMock(CourseShareExportServiceInterface::class);
		$gate->expects(self::never())->method('buildPackage');
		$this->assertFails(fn () => $this->storeNode($unconfigured, $gate)->execute($call), 'No course store is configured.');

		$forbidden = $this->createMock(CourseStorePublisherInterface::class);
		$forbidden->method('isConfigured')->willReturn(true);
		$forbidden->method('supportsPublish')->willReturn(true);
		$forbidden->method('mayPublish')->willReturn(false);
		$this->assertFails(fn () => $this->storeNode($forbidden, $gate)->execute($call), 'You may not publish to the course store.');

		$blocking = $this->createMock(CourseShareExportServiceInterface::class);
		$blocking->method('buildPackage')->willThrowException(
			new SharingBlockedException([['code' => 'pupil-work', 'id' => 'a1', 'name' => 'Toets 1']])
		);
		$this->assertFails(fn () => $this->storeNode($this->openPublisher(), $blocking)->execute($call), 'This course may not leave the school yet. (Toets 1)');

		$okGate = $this->createMock(CourseShareExportServiceInterface::class);
		$okGate->method('buildPackage')->willReturn(['package']);
		$this->assertFails(
			fn () => $this->storeNode($this->openPublisher(CourseStorePublisherInterface::OUTCOME_RATE_LIMITED), $okGate)->execute($call),
			'The course store did not take the course (rate_limited).'
		);

		$this->assertFails(fn () => $this->storeNode($this->openPublisher(), $okGate, false)->execute($call), 'This step runs for a signed-in person only.');
	}//end testStoreNodeFailsTheStepWithTheReason()

	/**
	 * A refusal hands its outcome to OpenRegister as details, a sharing refusal also its blockers; nobody signed in carries none.
	 *
	 * @return void
	 */
	public function testStoreNodeHandsTheBlockersOnAsDetails(): void {
		$call     = new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'course-1']]]]);
		$blockers = [
			['code' => 'pupil-work', 'id' => 'a1', 'name' => 'Toets 1'],
			['code' => 'rights-not-confirmed', 'id' => 'course-1', 'name' => 'Rekenen'],
		];
		$blocking = $this->createMock(originalClassName: CourseShareExportServiceInterface::class);
		$blocking->method('buildPackage')->willThrowException(new SharingBlockedException(blockers: $blockers));

		try {
			$this->storeNode(publisher: $this->openPublisher(), gate: $blocking)->execute(call: $call);
			self::fail(message: 'Expected the step to refuse.');
		} catch (FlowStepRefusedException $e) {
			self::assertSame(expected: 'This course may not leave the school yet. (Toets 1, Rekenen)', actual: $e->getMessage());
			self::assertSame(expected: ['outcome' => StorePackageNode::SHARING_BLOCKED, 'blockers' => $blockers], actual: $e->getDetails());
		}

		$unconfigured = $this->createMock(originalClassName: CourseStorePublisherInterface::class);
		$unconfigured->method('isConfigured')->willReturn(false);
		try {
			$this->storeNode(publisher: $unconfigured, gate: $blocking)->execute(call: $call);
			self::fail(message: 'Expected the step to refuse.');
		} catch (FlowStepRefusedException $e) {
			self::assertSame(expected: 'No course store is configured.', actual: $e->getMessage());
			self::assertSame(expected: ['outcome' => CourseStorePublisherInterface::OUTCOME_NOT_CONFIGURED], actual: $e->getDetails());
		}

		$okGate = $this->createMock(originalClassName: CourseShareExportServiceInterface::class);
		$okGate->method('buildPackage')->willReturn(['package']);
		$busy = $this->openPublisher(outcome: CourseStorePublisherInterface::OUTCOME_RATE_LIMITED);
		try {
			$this->storeNode(publisher: $busy, gate: $okGate)->execute(call: $call);
			self::fail(message: 'Expected the step to refuse.');
		} catch (FlowStepRefusedException $e) {
			self::assertSame(expected: ['outcome' => CourseStorePublisherInterface::OUTCOME_RATE_LIMITED], actual: $e->getDetails());
		}

		try {
			$this->storeNode(publisher: $this->openPublisher(), gate: $okGate, signedIn: false)->execute(call: $call);
			self::fail(message: 'Expected the step to fail.');
		} catch (RuntimeException $e) {
			self::assertNotInstanceOf(expected: FlowStepRefusedException::class, actual: $e);
		}
	}//end testStoreNodeHandsTheBlockersOnAsDetails()

	/**
	 * The record is read for the person's tenant, issued once, and the item leaves with its credentialId.
	 *
	 * @return void
	 */
	public function testIssueNodeIssuesAndCarriesTheCredentialId(): void {
		$tenant = $this->createMock(CallerTenantResolverInterface::class);
		$tenant->method('findOwned')->willReturnCallback(
			static fn (IUser $user, string $id, string $schema): ?array => match ($id) {
				'rec-1' => ['id' => 'rec-1', 'lifecycle' => 'verified', 'credentialId' => ''],
				'rec-2' => ['id' => 'rec-2', 'lifecycle' => 'verified', 'credentialId' => 'cred-9'],
				'rec-3' => ['id' => 'rec-3', 'lifecycle' => 'submitted'],
				default => null,
			}
		);
		$issuer = $this->createMock(TrainingCredentialIssuerInterface::class);
		$issuer->method('issue')->willReturnCallback(
			static fn (array $record, string $issuedBy): array => match ($record['id']) {
				'rec-1' => ['status' => 201, 'body' => ['credentialId' => 'cred-new']],
				'rec-2' => ['status' => 200, 'body' => ['credentialId' => 'cred-9']],
				default => ['status' => 409, 'body' => ['error' => 'Credential can only be issued for a verified record']],
			}
		);
		$node = new IssueCredentialNode($issuer, $tenant, $this->session(), $this->createMock(IL10N::class), $this->createMock(IURLGenerator::class));

		$out = $node->execute(new FlowNodeCall(items: [
			['json' => ['@self' => ['id' => 'rec-1']]],
			['json' => ['@self' => ['id' => 'rec-2']]],
		]));
		self::assertSame('cred-new', $out[0]['json']['credentialId']);
		self::assertSame('cred-9', $out[1]['json']['credentialId'], 'an existing credential is returned, not issued twice');

		$this->assertFails(fn () => $node->execute(new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'rec-3']]]])), 'Credential can only be issued for a verified record');
		$this->assertFails(fn () => $node->execute(new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'other-tenant']]]])), 'Record not found');
	}//end testIssueNodeIssuesAndCarriesTheCredentialId()

	/**
	 * A bare item (no `json`) is read by its own id or uuid and leaves bare;
	 * an item without an id, or that is no record at all, is not found.
	 *
	 * @return void
	 */
	public function testIssueNodeReadsABareItemByItsOwnId(): void {
		$tenant = $this->createMock(CallerTenantResolverInterface::class);
		$tenant->expects(self::exactly(2))->method('findOwned')->willReturnCallback(
			static fn (IUser $user, string $id, string $schema): ?array => ['id' => $id, 'schema' => $schema]
		);
		$issuer = $this->createMock(TrainingCredentialIssuerInterface::class);
		$issuer->method('issue')->willReturnCallback(
			static fn (array $record, string $issuedBy): array => ['status' => 201, 'body' => ['credentialId' => 'cred-' . $record['id'] . '-' . $issuedBy]]
		);
		$node = new IssueCredentialNode($issuer, $tenant, $this->session(), $this->createMock(IL10N::class), $this->createMock(IURLGenerator::class));

		$out = $node->execute(new FlowNodeCall(items: [['id' => 'rec-1', 'title' => 'BHV'], ['uuid' => 'rec-2']]));

		self::assertSame(
			[
				['id' => 'rec-1', 'title' => 'BHV', 'credentialId' => 'cred-rec-1-docent-07'],
				['uuid' => 'rec-2', 'credentialId' => 'cred-rec-2-docent-07'],
			],
			$out
		);
		$this->assertFails(fn () => $node->execute(new FlowNodeCall(items: [['title' => 'no id']])), 'Record not found');
		$this->assertFails(fn () => $node->execute(new FlowNodeCall(items: ['not-a-record'])), 'Record not found');
	}//end testIssueNodeReadsABareItemByItsOwnId()

	/**
	 * The issue node's palette entry: type, translated name and description, icon and scopes.
	 *
	 * @return void
	 */
	public function testIssueNodeDescribesItselfInThePalette(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL: ' . $text);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects(self::once())->method('imagePath')->with('core', 'actions/checkmark.svg')->willReturn('/core/img/actions/checkmark.svg');
		$node = new IssueCredentialNode(
			$this->createMock(TrainingCredentialIssuerInterface::class),
			$this->createMock(CallerTenantResolverInterface::class),
			$this->session(),
			$l10n,
			$urls
		);

		self::assertSame('learniq.issue-credential', $node->getId());
		self::assertSame('NL: Issue the credential of a training', $node->getDisplayName());
		self::assertSame('NL: Sign and save the credential of a verified external training, and link it to the record.', $node->getDescription());
		self::assertSame('/core/img/actions/checkmark.svg', $node->getIcon());
		self::assertTrue($node->isAvailableForScope(IManager::SCOPE_ADMIN));
		self::assertTrue($node->isAvailableForScope(IManager::SCOPE_USER));
		self::assertFalse($node->isAvailableForScope(99));
		$node->validateConfig(['anything' => true]);
	}//end testIssueNodeDescribesItselfInThePalette()

	/**
	 * Both nodes are registered; one that cannot be built is logged and skipped.
	 *
	 * @return void
	 */
	public function testTheListenerRegistersTheNodesAndSkipsABrokenOne(): void {
		$store     = $this->storeNode($this->openPublisher(), $this->createMock(CourseShareExportServiceInterface::class));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $class): object => $class === StorePackageNode::class ? $store : throw new RuntimeException('no signing service')
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		// OpenRegister's event hands each node to its registry: record what reaches it.
		$registered = [];
		$registry   = $this->createMock(FlowNodeRegistry::class);
		$registry->method('register')->willReturnCallback(
			static function (IFlowNode $node) use (&$registered): void {
				$registered[] = $node;
			}
		);
		$event = new RegisterFlowNodesEvent($registry);
		(new LearniqFlowNodeListener($container, $logger))->handle($event);

		self::assertSame(LearniqFlowNodeListener::EVENT, RegisterFlowNodesEvent::class);
		self::assertSame([$store], $registered);
		self::assertSame('learniq.store-package', $registered[0]->getId());
		self::assertSame([StorePackageNode::class, IssueCredentialNode::class], LearniqFlowNodeListener::NODES);

		$untouched = $this->createMock(ContainerInterface::class);
		$untouched->expects(self::never())->method('get');
		(new LearniqFlowNodeListener($untouched, $this->createMock(LoggerInterface::class)))->handle(new \OCP\EventDispatcher\Event());
	}//end testTheListenerRegistersTheNodesAndSkipsABrokenOne()

	/**
	 * Assert a call throws a RuntimeException with exactly this message.
	 *
	 * @param callable $call    The call.
	 * @param string   $message The expected message.
	 *
	 * @return void
	 */
	private function assertFails(callable $call, string $message): void {
		try {
			$call();
		} catch (RuntimeException $e) {
			self::assertSame($message, $e->getMessage());
			return;
		}

		self::fail('Expected the step to fail with: ' . $message);
	}//end assertFails()
}//end class
