<?php

/**
 * Learniq Portfolio Share Grant Handler
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dual-role class for the PortfolioShare schema's `grant` transition
 * (draft → active):
 *
 * 1. Lifecycle guard (`check()`, referenced from the `grant` transition's
 *    `requires:` in learniq_register.json): blocks the transition when
 *    `sharedBy` equals the resolved recipient identity for the share's
 *    `sharedWithKind` — a recipient must never be able to grant themselves
 *    access. `x-property-rbac`/`x-openregister-authorization` cannot express
 *    this cross-object "compare two fields on the same object" check (this
 *    codebase's RBAC `match` operator is `eq`-only against a fixed `$userId`,
 *    never a second property), so it is a PHP guard per ADR-031.
 * 2. IEventListener (`handle()`, registered against
 *    OCA\OpenRegister\Event\ObjectTransitionedEvent in
 *    OCA\Learniq\AppInfo\Application, mirroring
 *    WerkprocesGradeEmitHandler's event-listener shape): on
 *    PortfolioShare.active with `sharedWithKind: teacher`, resolves the NC
 *    file paths behind the shared portfolio's (or selected entries')
 *    `attachmentRef`s and calls `OCP\Share\IManager::createShare()` for a
 *    read-only Nextcloud Files share targeting `sharedWithTeacherId`. This
 *    reuses Nextcloud's own file-sharing mechanism — it does not duplicate
 *    file bytes or build a parallel access-control layer. For
 *    `sharedWithKind: praktijkopleider`/`external-assessor`, no NC Files
 *    call is made — visibility is served declaratively by
 *    `PortalContributionProvider` (portal-contribution's existing
 *    mechanism).
 *
 * ADR-031 legitimate exception: "Lifecycle guard — business rule that must
 * run before a state transition" (the self-grant check) AND "event-to-
 * object-write bridge" (the NC Files share creation) — both cannot be
 * expressed as schema declarations.
 *
 * @category Lifecycle
 * @package  OCA\Learniq\Lifecycle
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
 */

declare(strict_types=1);

namespace OCA\Learniq\Lifecycle;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Service\ObjectRowReader;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Constants;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Share\IManager;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;

/**
 * Guards + fulfils the PortfolioShare `grant` transition.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
 * @spec openspec/specs/eportfolio/spec.md#requirement-bpv-praktijkopleider-and-external-assessor-sharing-reuse-the-adr-046-portal-audience-mechanism
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The thirteenth collaborator is ListenerSchemaResolver,
 *                                                 which every transition listener needs to read the ids
 *                                                 OpenRegister sends; splitting the class for it would hide
 *                                                 the listener's one job across two files.
 */
class PortfolioShareGrantHandler implements IEventListener, LifecycleGuardInterface {

	/**
	 * Reason shown to the caller when the transition is refused.
	 *
	 * @var string
	 */
	private const DENIAL = 'This portfolio share is not complete or not allowed, so it can not be granted.';

	private const LEARNIQ_REGISTER = 'learniq';
	private const SHARE_SCHEMA = 'portfolio-share';
	private const PORTFOLIO_SCHEMA = 'portfolio';
	private const ENTRY_SCHEMA = 'portfolio-entry';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object access service.
	 * @param IManager $shareManager NC share manager for the teacher-kind NC Files share.
	 * @param IRootFolder $rootFolder NC root folder for resolving attachmentRef paths to Nodes.
	 * @param LoggerInterface $logger PSR logger.
	 * @param ListenerSchemaResolverInterface $schemas Resolves the transition event's register and schema ids to slugs.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly IManager $shareManager,
		private readonly IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
		private readonly ListenerSchemaResolverInterface $schemas,
	) {
	}//end __construct()

	/**
	 * Authorise or deny the transition this guard is named on (LifecycleGuardInterface).
	 *
	 * @param array<string,mixed> $object The object at its target state, transition inputs merged in.
	 * @param string $action The transition action being applied.
	 * @param string $userId The uid of the caller.
	 *
	 * @return GuardResult Allow, or deny with the reason shown to the caller.
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is LifecycleGuardInterface's.
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		if ($this->allows(share: $object) === true) {
			return GuardResult::allow();
		}

		return GuardResult::deny(self::DENIAL);
	}//end check()

	/**
	 * OR lifecycle guard entry-point — blocks self-grant.
	 *
	 * Called by OpenRegister's lifecycle engine before executing the `grant`
	 * transition on a PortfolioShare object.
	 *
	 * @param array<string,mixed> $share The object at its target state, transition inputs merged in.
	 *
	 * @return bool True to allow the transition; false blocks it (HTTP 422 from OR engine).
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
	 */
	private function allows(array $share): bool {
		$shareId = $share['id'] ?? ($share['uuid'] ?? '');
		$sharedBy = $share['sharedBy'] ?? '';
		$recipient = $this->resolveRecipientIdentity(share: $share);

		if ($recipient !== null && $recipient !== '' && $sharedBy !== '' && $sharedBy === $recipient) {
			$this->logger->info(
				'[PortfolioShareGrantHandler] PortfolioShare {id} names the same identity ({who}) as both '
				. 'sharedBy and the recipient; blocking grant.',
				['id' => $shareId, 'who' => $sharedBy]
			);
			return false;
		}

		return true;
	}//end allows()

	/**
	 * Handle an ObjectTransitionedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return;
		}

		if ($this->schemas->eventSchema(event: $event) !== self::SHARE_SCHEMA) {
			return;
		}

		if ($event->getTo() !== 'active') {
			return;
		}

		$share = $event->getObject()->jsonSerialize();

		if (($share['sharedWithKind'] ?? '') !== 'teacher') {
			// Praktijkopleider/external-assessor visibility is served declaratively
			// by PortalContributionProvider — no NC Files action here.
			return;
		}

		$this->createTeacherFileShare(share: $share);

	}//end handle()

	/**
	 * Resolve the recipient identity string for a PortfolioShare's sharedWithKind.
	 *
	 * @param array<string,mixed> $share The PortfolioShare data.
	 *
	 * @return string|null The recipient identity (an NC uid for teacher; a domain-object UUID for
	 *                     praktijkopleider/external-assessor), or null when unresolved.
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
	 */
	private function resolveRecipientIdentity(array $share): ?string {
		$kind = $share['sharedWithKind'] ?? '';

		if ($kind === 'teacher') {
			return $share['sharedWithTeacherId'] ?? null;
		}

		if ($kind === 'praktijkopleider') {
			return $share['sharedWithPracticalTrainerId'] ?? null;
		}

		if ($kind === 'external-assessor') {
			return $share['sharedWithExternalAssessorId'] ?? null;
		}

		return null;
	}//end resolveRecipientIdentity()

	/**
	 * Create a read-only NC Files share of the referenced attachments for the teacher recipient.
	 *
	 * @param array<string,mixed> $share The active PortfolioShare data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-granting-a-teacher-share-creates-a-native-nc-files-share
	 */
	private function createTeacherFileShare(array $share): void {
		if ($this->namesPortfolioAndTeacher(share: $share) === false) {
			return;
		}

		$ownerId = $this->portfolioOwner(share: $share);
		if ($ownerId === null) {
			return;
		}

		$this->shareEntriesWithTeacher(share: $share, ownerId: $ownerId);
	}//end createTeacherFileShare()

	/**
	 * Whether the share names both its portfolio and its teacher; logged when not.
	 *
	 * @param array<string,mixed> $share The PortfolioShare data array.
	 *
	 * @return bool
	 */
	private function namesPortfolioAndTeacher(array $share): bool {
		if (($share['portfolioId'] ?? '') === '' || ($share['sharedWithTeacherId'] ?? '') === '') {
			$this->logger->warning(
				'[PortfolioShareGrantHandler] PortfolioShare {id} missing portfolioId/sharedWithTeacherId — '
				. 'cannot create NC Files share.',
				['id' => self::shareId(share: $share)]
			);
			return false;
		}

		return true;
	}//end namesPortfolioAndTeacher()

	/**
	 * The learner who owns the shared portfolio, or null: logged when the
	 * portfolio can not be resolved, silent when it names no learner.
	 *
	 * @param array<string,mixed> $share The PortfolioShare data array.
	 *
	 * @return string|null
	 */
	private function portfolioOwner(array $share): ?string {
		$portfolio = $this->rows()->load(schema: self::PORTFOLIO_SCHEMA, id: $share['portfolioId']);
		if ($portfolio === null) {
			$this->logger->warning(
				'[PortfolioShareGrantHandler] PortfolioShare {id} references Portfolio {pid} which could not '
				. 'be resolved — cannot create NC Files share.',
				['id' => self::shareId(share: $share), 'pid' => $share['portfolioId']]
			);
			return null;
		}

		$ownerId = $portfolio['learnerId'] ?? '';
		if ($ownerId === '') {
			return null;
		}

		return (string)$ownerId;
	}//end portfolioOwner()

	/**
	 * Share the portfolio's file entries the share admits with the teacher,
	 * and log how many were shared.
	 *
	 * @param array<string,mixed> $share   The PortfolioShare data array.
	 * @param string              $ownerId The portfolio's learner.
	 *
	 * @return void
	 */
	private function shareEntriesWithTeacher(array $share, string $ownerId): void {
		$teacherId = $share['sharedWithTeacherId'];
		$shared = $this->shareEntryFiles(
			entries: $this->rows()->rows(schema: self::ENTRY_SCHEMA, filters: ['portfolioId' => $share['portfolioId']]),
			ownerId: $ownerId,
			teacherId: (string)$teacherId,
			entryIdFilter: ($share['entryIds'] ?? null)
		);

		$this->logger->info(
			'[PortfolioShareGrantHandler] PortfolioShare {id} granted — {n} file(s) shared with teacher {t}.',
			['id' => self::shareId(share: $share), 'n' => $shared, 't' => $teacherId]
		);
	}//end shareEntriesWithTeacher()

	/**
	 * The share's id, else its uuid, else ''.
	 *
	 * @param array<string,mixed> $share The PortfolioShare data array.
	 *
	 * @return mixed
	 */
	private static function shareId(array $share): mixed {
		return $share['id'] ?? ($share['uuid'] ?? '');
	}//end shareId()

	/**
	 * Share every eligible entry's attachment with the teacher.
	 *
	 * @param array<int,mixed> $entries The Portfolio's entries.
	 * @param string $ownerId The learner who owns the files.
	 * @param string $teacherId The teacher being granted access.
	 * @param mixed $entryIdFilter The share's entryIds restriction, when it has one.
	 *
	 * @return int How many files were shared.
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
	 */
	private function shareEntryFiles(array $entries, string $ownerId, string $teacherId, mixed $entryIdFilter): int {
		$shared = 0;

		foreach ($entries as $entryData) {
			if ($this->entryIsShareable(entryData: $entryData, entryIdFilter: $entryIdFilter) === false) {
				continue;
			}

			$attachmentRef = ($entryData['attachmentRef'] ?? '');
			if ($attachmentRef === '') {
				continue;
			}

			if ($this->shareAttachment(attachmentRef: $attachmentRef, parties: ['ownerId' => $ownerId, 'teacherId' => $teacherId]) === true) {
				$shared++;
			}
		}//end foreach

		return $shared;
	}//end shareEntryFiles()

	/**
	 * Whether one Portfolio entry falls inside this share's grant.
	 *
	 * Only file evidence can be shared through NC Files at all. An `entryIds`
	 * restriction narrows the grant further; an absent or empty one means the
	 * share covers every file entry.
	 *
	 * @param array<string,mixed> $entryData One PortfolioEntry.
	 * @param mixed $entryIdFilter The share's entryIds restriction, when it has one.
	 *
	 * @return bool True when this entry's file should be shared.
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-a-teacher-can-be-granted-a-read-only-share-via-native-nextcloud-files-sharing
	 */
	private function entryIsShareable(array $entryData, mixed $entryIdFilter): bool {
		if (($entryData['evidenceKind'] ?? '') !== 'file') {
			return false;
		}

		if (is_array($entryIdFilter) === false || empty($entryIdFilter) === true) {
			return true;
		}

		$entryId = ($entryData['id'] ?? ($entryData['uuid'] ?? ''));

		return in_array($entryId, $entryIdFilter, true);
	}//end entryIsShareable()

	/**
	 * Resolve one attachmentRef to an NC Node under the owner's home and create a
	 * read-only user share targeting the teacher. Best-effort — an unresolvable
	 * attachmentRef (already-deleted file, foreign OR attachment id shape) is
	 * logged and skipped rather than failing the whole grant.
	 *
	 * @param array{ownerId: string, teacherId: string} $parties       NC uids of the file owner (the portfolio's own
	 *                                                                learner) and of the recipient.
	 * @param string                                     $attachmentRef nc:files path (relative to the owner's home) or OR attachment id.
	 *
	 * @return bool True when a share was created (or already existed for this recipient).
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-granting-a-teacher-share-creates-a-native-nc-files-share
	 */
	private function shareAttachment(array $parties, string $attachmentRef): bool {
		$node = $this->attachmentNode(ownerId: $parties['ownerId'], attachmentRef: $attachmentRef);
		if ($node === null) {
			return false;
		}

		$existing = $this->shareManager->getSharesBy(userId: $parties['ownerId'], shareType: IShare::TYPE_USER, path: $node);
		foreach ($existing as $existingShare) {
			if ($existingShare->getSharedWith() === $parties['teacherId']) {
				// Already shared with this recipient — nothing to do.
				return true;
			}
		}

		return $this->createReadShare(parties: $parties, node: $node, attachmentRef: $attachmentRef);
	}//end shareAttachment()

	/**
	 * The file node of an attachment under the owner's home, or null when it cannot be found.
	 *
	 * @param string $ownerId       NC uid of the file owner.
	 * @param string $attachmentRef nc:files path relative to the owner's home.
	 *
	 * @return Node|null
	 */
	private function attachmentNode(string $ownerId, string $attachmentRef): ?Node {
		try {
			return $this->rootFolder->getUserFolder($ownerId)->get($attachmentRef);
		} catch (NotFoundException $e) {
			$this->logger->warning(
				'[PortfolioShareGrantHandler] Could not resolve attachmentRef "{ref}" under {owner}\'s home — '
				. 'skipping.',
				['ref' => $attachmentRef, 'owner' => $ownerId]
			);
			return null;
		}
	}//end attachmentNode()

	/**
	 * Create the read-only NC Files share of a node with the recipient; a failure is logged.
	 *
	 * @param array{ownerId: string, teacherId: string} $parties       NC uids of the file owner and of the recipient.
	 * @param Node                                       $node          The file to share.
	 * @param string                                     $attachmentRef The attachment reference, for the log.
	 *
	 * @return bool True when the share was created.
	 */
	private function createReadShare(array $parties, Node $node, string $attachmentRef): bool {
		try {
			$share = $this->shareManager->newShare();
			$share->setNode($node);
			$share->setShareType(IShare::TYPE_USER);
			$share->setSharedWith($parties['teacherId']);
			$share->setSharedBy($parties['ownerId']);
			$share->setPermissions(Constants::PERMISSION_READ);
			$this->shareManager->createShare($share);
			return true;
		} catch (\Exception $e) {
			$this->logger->warning(
				'[PortfolioShareGrantHandler] Failed to create NC Files share of "{ref}" with {teacher}: {msg}',
				['ref' => $attachmentRef, 'teacher' => $parties['teacherId'], 'msg' => $e->getMessage()]
			);
			return false;
		}
	}//end createReadShare()

	/**
	 * Reads Learniq rows as plain arrays.
	 *
	 * @return ObjectRowReader
	 */
	private function rows(): ObjectRowReader {
		return new ObjectRowReader(objectService: $this->objectService);
	}//end rows()
}//end class
