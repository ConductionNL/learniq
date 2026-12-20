<?php

/**
 * Learniq Subject Choice Validator
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * IEventListener for SubjectChoice lifecycle -> submitted (the OR
 * ObjectTransitionedEvent with register=learniq, schema=subject-choice,
 * to=submitted). Checks selectedElectiveCourseIds against the referenced
 * CurriculumPlan.electiveRules (minElectives/maxElectives,
 * mandatoryCombinations, mutuallyExclusive) and against the current
 * capacityByCourseId occupancy (counting sibling SubjectChoice rows in
 * approved/locked state for the same curriculumPlanId), then writes the
 * object directly to `validated` on success or `needs-revision` with a
 * populated validationErrors[] naming each unmet rule on failure.
 *
 * Modeled on ConferenceScheduleGenerator, not on a `requires` lifecycle
 * guard — design.md "Subject choice validation is a listener, not a
 * lifecycle guard": a guard can only block a transition, it cannot itself
 * decide between two legal destination states. Like
 * ConferenceScheduleGenerator writes ConferenceSignup.lifecycle directly to
 * `scheduled`/`waitlisted`, this listener writes SubjectChoice.lifecycle
 * directly to `validated`/`needs-revision` rather than driving a named
 * transition through TransitionEngine.
 *
 * ADR-031 legitimate exception: the rule set is a cross-object read (the
 * referenced CurriculumPlan plus every sibling SubjectChoice for capacity)
 * the pure per-object JSON-logic engine cannot express — the same rationale
 * BsaProgressEvaluator already established.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Validates a submitted SubjectChoice against its CurriculumPlan.electiveRules and sibling capacity.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
 */
class SubjectChoiceValidator implements IEventListener {

	private const LEARNIQ_REGISTER = 'learniq';
	private const SUBJECT_CHOICE_SCHEMA = 'subject-choice';
	private const CURRICULUM_PLAN_SCHEMA = 'curriculum-plan';

	/**
	 * Holds a minor's own choice until a linked guardian consents.
	 *
	 * @var GuardianConsentHold|null
	 */
	private readonly ?GuardianConsentHold $consentHold;

	/**
	 * Constructor.
	 *
	 * @param ObjectService                   $objectService OR object access service.
	 * @param LoggerInterface                 $logger        PSR logger.
	 * @param ListenerSchemaResolverInterface $schemas       Resolves the transition event's register and schema ids to slugs.
	 * @param GuardianConsentHold|null        $consentHold   Holds a minor's own choice until a linked guardian consents; null checks no consent.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
		private readonly ListenerSchemaResolverInterface $schemas,
		?GuardianConsentHold $consentHold=null,
	) {
		$this->consentHold = $consentHold;
	}//end __construct()

	/**
	 * Handle an ObjectTransitionedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#requirement-a-submitted-subject-choice-is-validated-against-the-plan-s-elective-rules-not-persisted-unchecked
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectUpdatedEvent) {
			$this->handleConsent(event: $event);
			return;
		}

		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		if ($this->schemas->eventRegister(event: $event) !== self::LEARNIQ_REGISTER) {
			return;
		}

		if ($this->schemas->eventSchema(event: $event) !== self::SUBJECT_CHOICE_SCHEMA || $event->getTo() !== 'submitted') {
			return;
		}

		$choice = $event->getObject()->jsonSerialize();
		if ($this->waitsForConsent(choice: $choice) === true) {
			return;
		}

		$this->validate(choice: $choice);

	}//end handle()

	/**
	 * A minor's submitted choice whose consent was just given is validated
	 * now, once the consent is a linked guardian's.
	 *
	 * @param ObjectUpdatedEvent $event The update of a SubjectChoice.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-the-guardian-consents
	 */
	private function handleConsent(ObjectUpdatedEvent $event): void {
		$entity = $event->getNewObject();
		// The guard slug is '' for another app's object.
		if ($this->consentHold === null || $this->schemas->guardSchemaSlug(entity: $entity) !== self::SUBJECT_CHOICE_SCHEMA) {
			return;
		}

		$choice = $entity->jsonSerialize();
		$old = ($event->getOldObject()?->jsonSerialize() ?? []);
		if (($choice['lifecycle'] ?? null) !== 'submitted' || ($choice['guardianConsentGiven'] ?? false) !== true
			|| ($old['guardianConsentGiven'] ?? false) === true
		) {
			return;
		}

		// An adult's choice was validated when it was submitted.
		if ($this->consentHold->isMinor(object: $choice) === false || $this->waitsForConsent(choice: $choice) === true) {
			return;
		}

		$this->validate(choice: $choice);
	}//end handleConsent()

	/**
	 * Whether a minor's choice still waits for a linked guardian's consent; logged when it does.
	 *
	 * @param array<string,mixed> $choice The SubjectChoice.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-15-year-old-submits-their-own-choice
	 */
	private function waitsForConsent(array $choice): bool {
		if ($this->consentHold === null || $this->consentHold->holds(object: $choice) === false) {
			return false;
		}

		$this->logger->info(
			'[SubjectChoiceValidator] SubjectChoice {id} waits for a guardian\'s consent.',
			['id' => (string)($choice['id'] ?? ($choice['uuid'] ?? ''))]
		);

		return true;
	}//end waitsForConsent()

	/**
	 * Validate a submitted SubjectChoice and write validated/needs-revision.
	 *
	 * @param array<string,mixed> $choice The submitted SubjectChoice property array.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-choice-satisfying-every-rule-validates
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-choice-violating-a-mandatory-combination-is-sent-back-for-revision
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-choice-exceeding-a-course-s-capacity-is-sent-back-for-revision
	 */
	private function validate(array $choice): void {
		$choiceId = (string)($choice['id'] ?? ($choice['uuid'] ?? ''));
		$curriculumPlanId = (string)($choice['curriculumPlanId'] ?? '');
		$tenantId = (string)($choice['tenant_id'] ?? '');

		$selected = $this->arrayOrEmpty(value: $choice['selectedElectiveCourseIds'] ?? []);

		if ($choiceId === '' || $curriculumPlanId === '') {
			$this->logger->warning('[SubjectChoiceValidator] SubjectChoice has no id or curriculumPlanId; skipping validation.');
			return;
		}

		$plan = $this->fetchPlan(curriculumPlanId: $curriculumPlanId);
		$rules = $this->arrayOrEmpty(value: $plan['electiveRules'] ?? null);

		$errors = $this->ruleErrors(
			rules: $rules,
			choice: [
				'selected' => $selected,
				'curriculumPlanId' => $curriculumPlanId,
				'tenantId' => $tenantId,
				'choiceId' => (string)$choiceId,
			]
		);

		$updated = $choice;
		$updated['lifecycle'] = 'needs-revision';
		$updated['validationErrors'] = $errors;

		if (count($errors) === 0) {
			$updated['lifecycle'] = 'validated';
			$updated['validationErrors'] = [];
		}

		$this->objectService->saveObject(
			object: $updated,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::SUBJECT_CHOICE_SCHEMA))
		);

		$this->logger->info(
			'[SubjectChoiceValidator] SubjectChoice {id} -> {result} ({count} error(s)).',
			['id' => $choiceId, 'result' => $updated['lifecycle'], 'count' => count($errors)]
		);

	}//end validate()

	/**
	 * Every elective-rule error of a choice: min/max, mandatory combinations, mutual exclusions and capacity.
	 *
	 * @param array<string,mixed>                                                                         $rules  electiveRules block.
	 * @param array{selected: array<int,mixed>, curriculumPlanId: string, tenantId: string, choiceId: string} $choice The selected courses and where they belong.
	 *
	 * @return string[]
	 */
	private function ruleErrors(array $rules, array $choice): array {
		$selected = $choice['selected'];

		return array_merge(
			$this->checkMinMax(rules: $rules, selected: $selected),
			$this->checkMandatoryCombinations(rules: $rules, selected: $selected),
			$this->checkMutuallyExclusive(rules: $rules, selected: $selected),
			$this->checkCapacity(rules: $rules, choice: $choice)
		);
	}//end ruleErrors()

	/**
	 * The value when it is an array, otherwise an empty array.
	 *
	 * @param mixed $value The value read from an object.
	 *
	 * @return array<mixed>
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-choice-exceeding-a-course-s-capacity-is-sent-back-for-revision
	 */
	private function arrayOrEmpty(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end arrayOrEmpty()

	/**
	 * MinElectives/maxElectives check.
	 *
	 * @param array<string,mixed> $rules electiveRules block.
	 * @param array<int,mixed> $selected selectedElectiveCourseIds.
	 *
	 * @return string[]
	 */
	private function checkMinMax(array $rules, array $selected): array {
		$errors = [];
		$count = count($selected);

		$min = $rules['minElectives'] ?? null;
		if (is_int($min) === true && $count < $min) {
			$errors[] = sprintf('At least %d elective(s) required (selected %d).', $min, $count);
		}

		$max = $rules['maxElectives'] ?? null;
		if (is_int($max) === true && $count > $max) {
			$errors[] = sprintf('At most %d elective(s) allowed (selected %d).', $max, $count);
		}

		return $errors;
	}//end checkMinMax()

	/**
	 * MandatoryCombinations check — every named combination must be selected in full.
	 *
	 * @param array<string,mixed> $rules electiveRules block.
	 * @param array<int,mixed> $selected selectedElectiveCourseIds.
	 *
	 * @return string[]
	 */
	private function checkMandatoryCombinations(array $rules, array $selected): array {
		$errors = [];
		$combinations = $rules['mandatoryCombinations'] ?? [];
		if (is_array($combinations) === false) {
			return $errors;
		}

		foreach ($combinations as $combination) {
			$error = self::combinationError(combination: $combination, selected: $selected);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}//end checkMandatoryCombinations()

	/**
	 * What one mandatory combination misses, or null when it is selected in full or is no combination.
	 *
	 * @param mixed            $combination The named combination.
	 * @param array<int,mixed> $selected    selectedElectiveCourseIds.
	 *
	 * @return string|null
	 */
	private static function combinationError(mixed $combination, array $selected): ?string {
		if (is_array($combination) === false || count($combination) === 0) {
			return null;
		}

		$missing = array_values(array_diff($combination, $selected));
		if (count($missing) > 0) {
			return sprintf('Mandatory combination not fully selected: missing %s.', implode(', ', $missing));
		}

		return null;
	}//end combinationError()

	/**
	 * MutuallyExclusive check — at most one course per named set.
	 *
	 * @param array<string,mixed> $rules electiveRules block.
	 * @param array<int,mixed> $selected selectedElectiveCourseIds.
	 *
	 * @return string[]
	 */
	private function checkMutuallyExclusive(array $rules, array $selected): array {
		$errors = [];
		$groups = $rules['mutuallyExclusive'] ?? [];
		if (is_array($groups) === false) {
			return $errors;
		}

		foreach ($groups as $group) {
			if (is_array($group) === false) {
				continue;
			}

			$chosen = array_values(array_intersect($group, $selected));
			if (count($chosen) > 1) {
				$errors[] = sprintf('Mutually exclusive courses selected together: %s.', implode(', ', $chosen));
			}
		}

		return $errors;
	}//end checkMutuallyExclusive()

	/**
	 * CapacityByCourseId check — counts sibling approved/locked SubjectChoice rows.
	 *
	 * @param array<string,mixed> $rules electiveRules block.
	 * @param array{selected: array<int,mixed>, curriculumPlanId: string, tenantId: string, choiceId: string} $choice The
	 *     selectedElectiveCourseIds, the governing CurriculumPlan UUID, the tenant and the SubjectChoice being validated (excluded from
	 *     occupancy).
	 *
	 * @return string[]
	 */
	private function checkCapacity(array $rules, array $choice): array {
		$selected = $choice['selected'];
		$errors = [];
		$capacityByCourseId = $rules['capacityByCourseId'] ?? null;
		if (is_array($capacityByCourseId) === false || count($capacityByCourseId) === 0) {
			return $errors;
		}

		$siblings = (new OccupyingSubjectChoices(objectService: $this->objectService))->forChoice(choice: $choice);
		foreach (self::selectedLimits(capacityByCourseId: $capacityByCourseId, selected: $selected) as $courseId => $limit) {
			if ($this->countOccupied(siblings: $siblings, courseId: (string)$courseId) >= $limit) {
				$errors[] = sprintf('Capacity reached for course %s (limit %d).', $courseId, $limit);
			}
		}

		return $errors;
	}//end checkCapacity()

	/**
	 * The whole-number limits of the selected courses, in the rules' order.
	 *
	 * @param array<mixed,mixed> $capacityByCourseId The capacity rule.
	 * @param array<int,mixed>   $selected           selectedElectiveCourseIds.
	 *
	 * @return array<mixed,int>
	 */
	private static function selectedLimits(array $capacityByCourseId, array $selected): array {
		$limits = [];
		foreach ($capacityByCourseId as $courseId => $limit) {
			if (in_array($courseId, $selected, true) === true && is_int($limit) === true) {
				$limits[$courseId] = $limit;
			}
		}

		return $limits;
	}//end selectedLimits()

	/**
	 * Count how many sibling SubjectChoice rows already occupy a seat on `$courseId`.
	 *
	 * @param array<int,array<string,mixed>> $siblings Sibling rows in an occupying lifecycle state.
	 * @param string $courseId The elective course UUID to count occupancy for.
	 *
	 * @return int
	 */
	private function countOccupied(array $siblings, string $courseId): int {
		$occupied = 0;

		foreach ($siblings as $sibling) {
			$siblingSelected = $sibling['selectedElectiveCourseIds'] ?? [];
			if (is_array($siblingSelected) === true && in_array($courseId, $siblingSelected, true) === true) {
				$occupied++;
			}
		}

		return $occupied;
	}//end countOccupied()

	/**
	 * Fetch the referenced CurriculumPlan, normalised to a plain array.
	 *
	 * @param string $curriculumPlanId CurriculumPlan UUID.
	 *
	 * @return array<string,mixed>|null
	 */
	private function fetchPlan(string $curriculumPlanId): ?array {
		$plan = $this->objectService->find(
			id: $curriculumPlanId,
			options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::CURRICULUM_PLAN_SCHEMA)
		);

		if ($plan === null) {
			return null;
		}

		return $plan->jsonSerialize();
	}//end fetchPlan()
}//end class
