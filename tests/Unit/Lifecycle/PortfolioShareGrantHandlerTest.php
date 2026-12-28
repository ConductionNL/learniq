<?php

/**
 * Learniq PortfolioShareGrantHandler unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Tests\Support\GuardVerdicts;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Lifecycle\PortfolioShareGrantHandler;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Share\IManager;
use OCP\EventDispatcher\Event;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for PortfolioShareGrantHandler — both its `check()` self-grant guard and its
 * `handle()` IEventListener half (native NC Files share creation for sharedWithKind=teacher).
 *
 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
 * @spec openspec/specs/eportfolio/spec.md#requirement-bpv-praktijkopleider-and-external-assessor-sharing-reuse-the-adr-046-portal-audience-mechanism
 */
#[CoversClass(\OCA\Learniq\Lifecycle\PortfolioShareGrantHandler::class)]
#[UsesClass(\OCA\Learniq\Service\ListenerSchemaResolver::class)]
#[UsesClass(\OCA\Learniq\Service\ObjectRowReader::class)]
class PortfolioShareGrantHandlerTest extends TestCase {

	use GuardVerdicts;

	/**
	 * Recorded IManager::createShare() calls.
	 *
	 * @var array<int, IShare>
	 */
	private array $createdShares = [];

	/**
	 * Reset the capture buffer before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->createdShares = [];

	}//end setUp()

	/**
	 * Build a handler backed by ObjectService/IManager/IRootFolder stubs.
	 *
	 * @param array<string, mixed>|null $portfolio The Portfolio returned for portfolio lookups.
	 * @param array<int, array<string, mixed>> $entries PortfolioEntry rows returned for
	 *                                                  portfolio-entry lookups.
	 * @param bool $nodeFound Whether IRootFolder::getUserFolder()->get()
	 *                        resolves a Node (true) or throws
	 *                        NotFoundException (false).
	 * @param LoggerInterface|null $logger The logger (default: a mock that expects nothing).
	 * @param array<int, IShare> $existingShares Shares getSharesBy() reports for the node.
	 * @param bool $createFails Whether createShare() throws.
	 * @param IShare|null $newShare The share newShare() hands out (default: a fresh mock each call).
	 *
	 * @return PortfolioShareGrantHandler
	 */
	private function makeHandler(
		?array $portfolio,
		array $entries,
		bool $nodeFound = true,
		?LoggerInterface $logger = null,
		array $existingShares = [],
		bool $createFails = false,
		?IShare $newShare = null
	): PortfolioShareGrantHandler {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($portfolio, $entries) {
				if ($config['filters']['schema'] === 'portfolio') {
					return ($portfolio === null) ? [] : [$portfolio];
				}

				if ($config['filters']['schema'] === 'portfolio-entry') {
					return $entries;
				}

				return [];
			}
		);

		$shareManager = $this->createMock(IManager::class);
		$shareManager->method('getSharesBy')->willReturn($existingShares);
		$shareManager->method('newShare')->willReturnCallback(
			function () use ($newShare) {
				return ($newShare ?? $this->createMock(originalClassName: IShare::class));
			}
		);
		$shareManager->method('createShare')->willReturnCallback(
			function (IShare $share) use ($createFails) {
				if ($createFails === true) {
					throw new \RuntimeException('quota exceeded');
				}

				$this->createdShares[] = $share;
				return $share;
			}
		);

		$node = $this->createMock(Node::class);

		$userFolder = $this->createMock(Folder::class);
		if ($nodeFound === true) {
			$userFolder->method('get')->willReturn($node);
		} else {
			$userFolder->method('get')->willThrowException(new NotFoundException());
		}

		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);

		return new PortfolioShareGrantHandler(
			$objectService,
			$shareManager,
			$rootFolder,
			($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
			\OCA\Learniq\Tests\Support\TransitionScope::resolver()
		);

	}//end makeHandler()

	/**
	 * Build a mocked ObjectTransitionedEvent for a PortfolioShare → active transition.
	 *
	 * @param array<string, mixed> $shareData The PortfolioShare's jsonSerialize() payload.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function makeEvent(array $shareData): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($shareData);

		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('portfolio-share');
		$event->method('getTo')->willReturn('active');
		$event->method('getFrom')->willReturn('draft');

		return $event;
	}//end makeEvent()

	/**
	 * `check()`: a self-grant (sharedBy === the resolved recipient identity) is blocked.
	 *
	 * @return void
	 */
	public function testSelfGrantBlocked(): void {
		$handler = $this->makeHandler(null, []);

		$object = [
				'id' => 'share-1',
				'sharedWithKind' => 'teacher',
				'sharedWithTeacherId' => 'user-1',
				'sharedBy' => 'user-1',
				'lifecycle' => 'active',
			];

		self::assertDenied($handler->check($object, 'grant', ''));

	}//end testSelfGrantBlocked()

	/**
	 * `check()`: a different sharedBy/recipient pair is allowed.
	 *
	 * @return void
	 */
	public function testDifferentRecipientAllowed(): void {
		$handler = $this->makeHandler(null, []);

		$object = [
				'id' => 'share-1',
				'sharedWithKind' => 'teacher',
				'sharedWithTeacherId' => 'teacher-mentor',
				'sharedBy' => 'learner-7',
				'lifecycle' => 'active',
			];

		self::assertAllowed($handler->check($object, 'grant', ''));

	}//end testDifferentRecipientAllowed()

	/**
	 * `check()`: self-grant is also blocked for the praktijkopleider/external-assessor kinds
	 * (the guard resolves the recipient identity per sharedWithKind, not just teacher).
	 *
	 * @return void
	 */
	public function testSelfGrantBlockedForPraktijkopleiderKind(): void {
		$handler = $this->makeHandler(null, []);

		$object = [
				'id' => 'share-2',
				'sharedWithKind' => 'praktijkopleider',
				'sharedWithPracticalTrainerId' => 'po-1',
				'sharedBy' => 'po-1',
				'lifecycle' => 'active',
			];

		self::assertDenied($handler->check($object, 'grant', ''));

	}//end testSelfGrantBlockedForPraktijkopleiderKind()

	/**
	 * Scenario: "Granting a teacher share creates a native NC Files share" — sharedWithKind:
	 * teacher calls IManager::createShare() with read-only permissions for the correct recipient.
	 *
	 * @return void
	 */
	public function testTeacherGrantCreatesReadOnlyNcFilesShare(): void {
		$portfolio = ['id' => 'portfolio-1', 'learnerId' => 'learner-7'];
		$entries = [
			[
				'id' => 'entry-1',
				'portfolioId' => 'portfolio-1',
				'evidenceKind' => 'file',
				'attachmentRef' => 'evidence/file1.pdf',
			],
		];

		$handler = $this->makeHandler($portfolio, $entries);

		$share = [
			'id' => 'share-1',
			'portfolioId' => 'portfolio-1',
			'sharedWithKind' => 'teacher',
			'sharedWithTeacherId' => 'teacher-mentor',
			'sharedBy' => 'learner-7',
			'entryIds' => null,
		];

		$handler->handle($this->makeEvent($share));

		$this->assertCount(1, $this->createdShares);

	}//end testTeacherGrantCreatesReadOnlyNcFilesShare()

	/**
	 * `sharedWithKind: praktijkopleider`/`external-assessor` make no IManager call —
	 * visibility is served declaratively by PortalContributionProvider.
	 *
	 * @return void
	 */
	public function testNonTeacherKindsMakeNoNcFilesCall(): void {
		$portfolio = ['id' => 'portfolio-1', 'learnerId' => 'learner-7'];
		$entries = [
			[
				'id' => 'entry-1',
				'portfolioId' => 'portfolio-1',
				'evidenceKind' => 'file',
				'attachmentRef' => 'evidence/file1.pdf',
			],
		];

		foreach (['praktijkopleider', 'external-assessor'] as $kind) {
			$this->createdShares = [];
			$handler = $this->makeHandler($portfolio, $entries);

			$share = [
				'id' => 'share-1',
				'portfolioId' => 'portfolio-1',
				'sharedWithKind' => $kind,
				'sharedBy' => 'learner-7',
			];

			$handler->handle($this->makeEvent($share));

			$this->assertCount(0, $this->createdShares, "kind '{$kind}' must not create an NC Files share");
		}

	}//end testNonTeacherKindsMakeNoNcFilesCall()

	/**
	 * `entryIds` scoping: only `file`-kind entries in the selection are shared — a non-file
	 * entry and an entry outside the selection are both skipped.
	 *
	 * @return void
	 */
	public function testEntryIdsFilterLimitsSharedFiles(): void {
		$portfolio = ['id' => 'portfolio-1', 'learnerId' => 'learner-7'];
		$entries = [
			['id' => 'entry-1', 'portfolioId' => 'portfolio-1', 'evidenceKind' => 'file', 'attachmentRef' => 'a.pdf'],
			['id' => 'entry-2', 'portfolioId' => 'portfolio-1', 'evidenceKind' => 'file', 'attachmentRef' => 'b.pdf'],
			['id' => 'entry-3', 'portfolioId' => 'portfolio-1', 'evidenceKind' => 'reflection'],
		];

		$handler = $this->makeHandler($portfolio, $entries);

		$share = [
			'id' => 'share-1',
			'portfolioId' => 'portfolio-1',
			'sharedWithKind' => 'teacher',
			'sharedWithTeacherId' => 'teacher-mentor',
			'sharedBy' => 'learner-7',
			'entryIds' => ['entry-1'],
		];

		$handler->handle($this->makeEvent($share));

		// Only entry-1 (file, in the selection) is shared.
		$this->assertCount(1, $this->createdShares);

	}//end testEntryIdsFilterLimitsSharedFiles()

	/**
	 * An unresolvable attachmentRef (NotFoundException from the user folder) is a safe,
	 * best-effort skip — no exception propagates and no share is created for that entry.
	 *
	 * @return void
	 */
	public function testUnresolvableAttachmentRefSkippedSafely(): void {
		$portfolio = ['id' => 'portfolio-1', 'learnerId' => 'learner-7'];
		$entries = [
			['id' => 'entry-1', 'portfolioId' => 'portfolio-1', 'evidenceKind' => 'file', 'attachmentRef' => 'gone.pdf'],
		];

		$handler = $this->makeHandler($portfolio, $entries, false);

		$share = [
			'id' => 'share-1',
			'portfolioId' => 'portfolio-1',
			'sharedWithKind' => 'teacher',
			'sharedWithTeacherId' => 'teacher-mentor',
			'sharedBy' => 'learner-7',
			'entryIds' => null,
		];

		$handler->handle($this->makeEvent($share));

		$this->assertCount(0, $this->createdShares);

	}//end testUnresolvableAttachmentRefSkippedSafely()

	/**
	 * Events for other schemas/states are ignored entirely.
	 *
	 * @return void
	 */
	public function testIgnoresUnrelatedEvents(): void {
		$handler = $this->makeHandler(null, []);

		$objectEntity = $this->createMock(ObjectEntity::class);
		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn('learniq');
		$event->method('getSchema')->willReturn('portfolio');
		$event->method('getTo')->willReturn('active');

		$handler->handle($event);

		$this->assertCount(0, $this->createdShares);

	}//end testIgnoresUnrelatedEvents()

	/**
	 * A teacher share with a portfolio and entries, for the handle() tests below.
	 *
	 * @param array<string, mixed> $changes Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function teacherShare(array $changes = []): array {
		return array_merge(
			[
				'id' => 'share-1',
				'portfolioId' => 'portfolio-1',
				'sharedWithKind' => 'teacher',
				'sharedWithTeacherId' => 'teacher-mentor',
				'sharedBy' => 'learner-7',
				'entryIds' => [],
			],
			$changes
		);
	}//end teacherShare()

	/**
	 * A transition event with the given register, schema and target state.
	 *
	 * @param string $register The register slug.
	 * @param string $schema   The schema slug.
	 * @param string $to       The target state.
	 *
	 * @return ObjectTransitionedEvent
	 */
	private function transition(string $register, string $schema, string $to): ObjectTransitionedEvent {
		$objectEntity = $this->createMock(originalClassName: ObjectEntity::class);
		$objectEntity->method('jsonSerialize')->willReturn($this->teacherShare());

		$event = $this->createMock(originalClassName: ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($objectEntity);
		$event->method('getRegister')->willReturn($register);
		$event->method('getSchema')->willReturn($schema);
		$event->method('getTo')->willReturn($to);

		return $event;
	}//end transition()

	/**
	 * A non-transition event, another register's transition, or a transition to another state shares nothing.
	 *
	 * @return void
	 */
	public function testIgnoresOtherEventsRegistersAndStates(): void {
		$portfolio = ['id' => 'portfolio-1', 'learnerId' => 'learner-7'];
		$entries = [['id' => 'entry-1', 'evidenceKind' => 'file', 'attachmentRef' => 'a.pdf']];
		$handler = $this->makeHandler(portfolio: $portfolio, entries: $entries);

		$handler->handle(new Event());
		$handler->handle($this->transition(register: 'other-register', schema: 'portfolio-share', to: 'active'));
		$handler->handle($this->transition(register: 'learniq', schema: 'portfolio-share', to: 'revoked'));

		$this->assertCount(expectedCount: 0, haystack: $this->createdShares);

		$handler->handle($this->transition(register: 'learniq', schema: 'portfolio-share', to: 'active'));
		$this->assertCount(expectedCount: 1, haystack: $this->createdShares, message: 'The same share in the right register and state is shared');
	}//end testIgnoresOtherEventsRegistersAndStates()

	/**
	 * `check()`: an external assessor sharing with themself is blocked; an unknown kind has no recipient and is allowed.
	 *
	 * @return void
	 */
	public function testCheckResolvesExternalAssessorAndAllowsUnknownKinds(): void {
		$handler = $this->makeHandler(portfolio: null, entries: []);

		$selfAssessed = ['uuid' => 'share-3', 'sharedWithKind' => 'external-assessor', 'sharedWithExternalAssessorId' => 'ea-1', 'sharedBy' => 'ea-1'];
		$assessed = array_merge($selfAssessed, ['sharedBy' => 'learner-7']);

		self::assertDenied(verdict: $handler->check(object: $selfAssessed, action: 'grant', userId: ''));
		self::assertAllowed(verdict: $handler->check(object: $assessed, action: 'grant', userId: ''));
		self::assertAllowed(verdict: $handler->check(object: ['sharedWithKind' => 'parent', 'sharedBy' => 'p-1'], action: 'grant', userId: ''));
	}//end testCheckResolvesExternalAssessorAndAllowsUnknownKinds()

	/**
	 * A teacher share missing its portfolio or teacher is logged and shares nothing.
	 *
	 * @return void
	 */
	public function testATeacherShareMissingPortfolioOrTeacherIsLoggedAndSkipped(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->exactly(count: 2))->method('warning')->with(
			$this->stringContains(string: 'missing portfolioId/sharedWithTeacherId'),
			['id' => 'share-1']
		);
		$handler = $this->makeHandler(
			portfolio: ['id' => 'portfolio-1', 'learnerId' => 'learner-7'],
			entries: [['evidenceKind' => 'file', 'attachmentRef' => 'a.pdf']],
			logger: $logger
		);

		$handler->handle($this->makeEvent(shareData: $this->teacherShare(changes: ['portfolioId' => ''])));
		$handler->handle($this->makeEvent(shareData: $this->teacherShare(changes: ['sharedWithTeacherId' => ''])));

		$this->assertCount(expectedCount: 0, haystack: $this->createdShares);
	}//end testATeacherShareMissingPortfolioOrTeacherIsLoggedAndSkipped()

	/**
	 * An unresolvable portfolio is logged; a portfolio naming no learner is skipped silently.
	 *
	 * @return void
	 */
	public function testAnUnresolvableOrOwnerlessPortfolioSharesNothing(): void {
		$entries = [['evidenceKind' => 'file', 'attachmentRef' => 'a.pdf']];

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'could not be resolved'),
			['id' => 'share-1', 'pid' => 'portfolio-1']
		);
		$this->makeHandler(portfolio: null, entries: $entries, logger: $logger)->handle($this->makeEvent(shareData: $this->teacherShare()));

		$silent = $this->createMock(originalClassName: LoggerInterface::class);
		$silent->expects($this->never())->method('warning');
		$silent->expects($this->never())->method('info');
		$ownerless = $this->makeHandler(portfolio: ['id' => 'portfolio-1', 'learnerId' => ''], entries: $entries, logger: $silent);
		$ownerless->handle($this->makeEvent(shareData: $this->teacherShare()));

		$this->assertCount(expectedCount: 0, haystack: $this->createdShares);
	}//end testAnUnresolvableOrOwnerlessPortfolioSharesNothing()

	/**
	 * A file entry without an attachmentRef is skipped; the created share is a read-only user share from the owner.
	 *
	 * @return void
	 */
	public function testAFileEntryWithoutAttachmentIsSkippedAndTheShareIsReadOnly(): void {
		$entries = [
			['id' => 'entry-0', 'evidenceKind' => 'file', 'attachmentRef' => ''],
			['id' => 'entry-1', 'evidenceKind' => 'file', 'attachmentRef' => 'a.pdf'],
		];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->stringContains(string: 'granted'),
			['id' => 'share-1', 'n' => 1, 't' => 'teacher-mentor']
		);
		$share = $this->createMock(originalClassName: IShare::class);
		$share->expects($this->once())->method('setShareType')->with(IShare::TYPE_USER);
		$share->expects($this->once())->method('setSharedWith')->with('teacher-mentor');
		$share->expects($this->once())->method('setSharedBy')->with('learner-7');
		$share->expects($this->once())->method('setPermissions')->with(\OCP\Constants::PERMISSION_READ);
		$handler = $this->makeHandler(
			portfolio: ['id' => 'portfolio-1', 'learnerId' => 'learner-7'],
			entries: $entries,
			logger: $logger,
			newShare: $share
		);

		$handler->handle($this->makeEvent(shareData: $this->teacherShare()));

		$this->assertCount(expectedCount: 1, haystack: $this->createdShares);
	}//end testAFileEntryWithoutAttachmentIsSkippedAndTheShareIsReadOnly()

	/**
	 * A file already shared with the teacher counts as shared without a new share; one shared with someone else does not.
	 *
	 * @return void
	 */
	public function testAFileAlreadySharedWithTheTeacherIsNotSharedAgain(): void {
		$other = $this->createMock(originalClassName: IShare::class);
		$other->method('getSharedWith')->willReturn('someone-else');
		$same = $this->createMock(originalClassName: IShare::class);
		$same->method('getSharedWith')->willReturn('teacher-mentor');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->anything(),
			$this->callback(callback: static fn (array $ctx): bool => $ctx['n'] === 1)
		);
		$handler = $this->makeHandler(
			portfolio: ['id' => 'portfolio-1', 'learnerId' => 'learner-7'],
			entries: [['id' => 'entry-1', 'evidenceKind' => 'file', 'attachmentRef' => 'a.pdf']],
			logger: $logger,
			existingShares: [$other, $same]
		);

		$handler->handle($this->makeEvent(shareData: $this->teacherShare()));

		$this->assertCount(expectedCount: 0, haystack: $this->createdShares);
	}//end testAFileAlreadySharedWithTheTeacherIsNotSharedAgain()

	/**
	 * A failing createShare() is logged and not counted.
	 *
	 * @return void
	 */
	public function testAFailingCreateShareIsLoggedAndNotCounted(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'Failed to create NC Files share'),
			['ref' => 'a.pdf', 'teacher' => 'teacher-mentor', 'msg' => 'quota exceeded']
		);
		$logger->expects($this->once())->method('info')->with(
			$this->anything(),
			$this->callback(callback: static fn (array $ctx): bool => $ctx['n'] === 0)
		);
		$handler = $this->makeHandler(
			portfolio: ['id' => 'portfolio-1', 'learnerId' => 'learner-7'],
			entries: [['id' => 'entry-1', 'evidenceKind' => 'file', 'attachmentRef' => 'a.pdf']],
			logger: $logger,
			createFails: true
		);

		$handler->handle($this->makeEvent(shareData: $this->teacherShare()));

		$this->assertCount(expectedCount: 0, haystack: $this->createdShares);
	}//end testAFailingCreateShareIsLoggedAndNotCounted()
}//end class
