<?php

/**
 * Learniq Store Package Node
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Flow node `learniq.store-package`: publishes each item's course to the
 * course store for the person the run acts for, with the confirmations
 * `noPupilData` and `rightsCleared` from the action's inputs. The course's
 * declared `publish` action runs it. Anything but a published course fails
 * the step with its reason.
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

use OCA\Learniq\Kernel\Contracts\CourseStorePublisherInterface;
use OCA\Learniq\Kernel\Contracts\CourseStorePublicationInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use RuntimeException;

/**
 * Publishes the course of each item to the store.
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */
class StorePackageNode implements ICallFlowNode {

	/**
	 * The node type.
	 */
	public const TYPE = 'learniq.store-package';

	/**
	 * OpenRegister's refusal with details (openregister action-refusal-carries-details); absent on older releases.
	 */
	private const REFUSAL = 'OCA\\OpenRegister\\Exception\\FlowStepRefusedException';

	/**
	 * The refusal's outcome when the sharing gate stopped the course.
	 */
	public const SHARING_BLOCKED = 'sharing_blocked';

	/**
	 * Reads the flow items and the acting user.
	 *
	 * @var FlowSubject
	 */
	private readonly FlowSubject $subject;

	/**
	 * Constructor.
	 *
	 * @param CourseStorePublicationInterface $publication One course to the store for one person.
	 * @param IUserSession           $session     The person the run acts for.
	 * @param IL10N                  $l10n        Translations.
	 * @param IURLGenerator          $urls        Builds the icon URL.
	 */
	public function __construct(
		private readonly CourseStorePublicationInterface $publication,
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
		return $this->l10n->t('Publish a course to the store');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Share the course in the course store, after the sharing checks, with the publisher\'s two confirmations.');
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/upload.svg');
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
	 * Publish each item's course; an item that is not published fails the step.
	 *
	 * @param FlowNodeCall $call The items, and the action's inputs in the context.
	 *
	 * @return array The items, unchanged.
	 *
	 * @throws RuntimeException With the reason a course was not published.
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
	 */
	#[\Override]
	public function execute(FlowNodeCall $call): array {
		$user = $this->subject->actor(session: $this->session);
		$inputs  = (array)($call->context['inputs'] ?? []);

		foreach ($call->items as $item) {
			$courseId = $this->subject->idOf(record: $this->subject->record(item: $item));
			if ($courseId === '') {
				throw new RuntimeException('The item names no course.');
			}

			$result = $this->publication->publish(
				user: $user,
				courseId: $courseId,
				noPupilData: filter_var(($inputs['noPupilData'] ?? false), FILTER_VALIDATE_BOOLEAN),
				rightsCleared: filter_var(($inputs['rightsCleared'] ?? false), FILTER_VALIDATE_BOOLEAN)
			);
			if (($result['body']['outcome'] ?? null) !== CourseStorePublisherInterface::OUTCOME_OK) {
				throw $this->refusal(body: $result['body']);
			}
		}

		return $call->items;
	}//end execute()

	/**
	 * The step's failure: with the outcome and the sharing blockers as details where OpenRegister takes them.
	 *
	 * An OpenRegister that knows `FlowStepRefusedException` answers the action's
	 * 422 with `details.outcome` (the store outcome, or `sharing_blocked`) and,
	 * for a sharing refusal, `details.blockers`, so the export page can say why
	 * in the user's language; an older one gets the same sentence as before.
	 *
	 * @param array<string, mixed> $body The publication's answer.
	 *
	 * @return RuntimeException The failure.
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
	 */
	private function refusal(array $body): RuntimeException {
		$reason = $this->reason(body: $body);
		if (class_exists(self::REFUSAL) === false) {
			return new RuntimeException($reason);
		}

		$blockers = array_values(array_filter((array)($body['blockers'] ?? []), 'is_array'));
		$details  = ['outcome' => (string)($body['outcome'] ?? '')];
		if ($blockers !== []) {
			$details['outcome']  = self::SHARING_BLOCKED;
			$details['blockers'] = $blockers;
		}

		$refusal = self::REFUSAL;
		return new $refusal($reason, $details);
	}//end refusal()

	/**
	 * Why a course was not published, in words.
	 *
	 * @param array<string, mixed> $body The publication's answer.
	 *
	 * @return string
	 */
	private function reason(array $body): string {
		if (is_string($body['error'] ?? null) === true && $body['error'] !== '') {
			$names = $this->blockerNames(body: $body);
			if ($names === []) {
				return $body['error'];
			}

			return $body['error'] . ' (' . implode(', ', $names) . ')';
		}

		return $this->outcomeReason(outcome: ($body['outcome'] ?? null));
	}//end reason()

	/**
	 * The names of what stops a course from being shared: blockers are `{code, id, name}`.
	 *
	 * @param array<string, mixed> $body The publication's answer.
	 *
	 * @return array<int, string>
	 */
	private function blockerNames(array $body): array {
		$names = [];
		foreach ((array)($body['blockers'] ?? []) as $blocker) {
			if (is_array($blocker) === true && is_string($blocker['name'] ?? null) === true && $blocker['name'] !== '') {
				$names[] = $blocker['name'];
			}
		}

		return $names;
	}//end blockerNames()

	/**
	 * The words for a publication outcome.
	 *
	 * @param mixed $outcome The outcome code.
	 *
	 * @return string
	 */
	private function outcomeReason(mixed $outcome): string {
		return match ($outcome) {
			CourseStorePublisherInterface::OUTCOME_NOT_CONFIGURED => 'No course store is configured.',
			CourseStorePublisherInterface::OUTCOME_NOT_SUPPORTED => 'This OpenRegister cannot publish to the course store.',
			CourseStorePublisherInterface::OUTCOME_FORBIDDEN => 'You may not publish to the course store.',
			default => 'The course store did not take the course (' . (string)($outcome ?? 'unknown') . ').',
		};
	}//end outcomeReason()
}//end class
