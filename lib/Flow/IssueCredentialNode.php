<?php

/**
 * Learniq Issue Credential Node
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Flow node `learniq.issue-credential`: issues the linked manual credential of
 * each verified external-training record, for the person the run acts for.
 * The record's declared `sign` action runs it. The record is read again for
 * the person's tenant, as the route does, so another tenant's record reads as
 * absent. An existing credential is returned, not issued twice. Each item
 * leaves carrying its `credentialId`.
 *
 * @category Flow
 * @package  OCA\Learniq\Flow
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Flow;

use OCA\Learniq\Kernel\Contracts\CallerTenantResolverInterface;
use OCA\Learniq\Kernel\Contracts\TrainingCredentialIssuerInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use RuntimeException;

/**
 * Issues the credential of each verified record.
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */
class IssueCredentialNode implements ICallFlowNode {

	/**
	 * The node type.
	 */
	public const TYPE = 'learniq.issue-credential';

	/**
	 * Reads the flow items and the acting user.
	 *
	 * @var FlowSubject
	 */
	private readonly FlowSubject $subject;

	/**
	 * Constructor.
	 *
	 * @param TrainingCredentialIssuerInterface $issuer       Issues a verified record's credential.
	 * @param CallerTenantResolverInterface    $callerTenant Reads the record for the person's tenant.
	 * @param IUserSession                     $session      The person the run acts for.
	 * @param IL10N                            $l10n         Translations.
	 * @param IURLGenerator                    $urls         Builds the icon URL.
	 */
	public function __construct(
		private readonly TrainingCredentialIssuerInterface $issuer,
		private readonly CallerTenantResolverInterface $callerTenant,
		private readonly IUserSession $session,
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
	) {
		$this->subject = new FlowSubject();
	}//end __construct()

	/**
	 * The node type.
	 *
	 * @return string
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * The palette name.
	 *
	 * @return string
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Issue the credential of a training');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Sign and save the credential of a verified external training, and link it to the record.');
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/checkmark.svg');
	}//end getIcon()

	/**
	 * Available in admin and personal flows; a run acts for the person who started it.
	 *
	 * @param int $scope The workflow scope.
	 *
	 * @return bool
	 */
	#[\Override]
	public function isAvailableForScope(int $scope): bool {
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);
	}//end isAvailableForScope()

	/**
	 * The node takes no configuration.
	 *
	 * @param array $config The step's configuration.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface fixes the signature.
	 */
	#[\Override]
	public function validateConfig(array $config): void {
	}//end validateConfig()

	/**
	 * Issue each item's credential; each item leaves with its `credentialId`.
	 *
	 * @param FlowNodeCall $call The items.
	 *
	 * @return array The items, each carrying `credentialId`.
	 *
	 * @throws RuntimeException With the reason a credential was not issued.
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
	 */
	#[\Override]
	public function execute(FlowNodeCall $call): array {
		$user = $this->subject->actor(session: $this->session);
		$out  = [];

		foreach ($call->items as $item) {
			$out[] = $this->issuedItem(item: $item, user: $user);
		}

		return $out;
	}//end execute()

	/**
	 * Issue one item's credential and return the item carrying its `credentialId`.
	 *
	 * @param mixed $item The flow item.
	 * @param IUser $user The acting user.
	 *
	 * @return mixed The item, with `credentialId` on its record.
	 *
	 * @throws RuntimeException With the reason the credential was not issued.
	 */
	private function issuedItem(mixed $item, IUser $user): mixed {
		$record = $this->ownedRecord(item: $item, user: $user);
		$result = $this->issuer->issue(record: $record, issuedBy: $user->getUID());
		if ($result['status'] >= 300) {
			throw new RuntimeException((string)($result['body']['error'] ?? 'The credential could not be issued.'));
		}

		$json                 = $this->subject->record(item: $item);
		$json['credentialId'] = (string)$result['body']['credentialId'];
		if (is_array($item) === true && is_array($item['json'] ?? null) === true) {
			return array_merge($item, ['json' => $json]);
		}

		return $json;
	}//end issuedItem()

	/**
	 * The external training record an item names, owned by the acting user's tenant.
	 *
	 * @param mixed $item The flow item.
	 * @param IUser $user The acting user.
	 *
	 * @return array The record.
	 *
	 * @throws RuntimeException When the item names no record the user owns.
	 */
	private function ownedRecord(mixed $item, IUser $user): array {
		$recordId = $this->subject->idOf(record: $this->subject->record(item: $item));
		$record   = null;
		if ($recordId !== '') {
			$record = $this->callerTenant->findOwned(user: $user, id: $recordId, schema: 'external-training-record');
		}

		if ($record === null) {
			throw new RuntimeException('Record not found');
		}

		return $record;
	}//end ownedRecord()
}//end class
