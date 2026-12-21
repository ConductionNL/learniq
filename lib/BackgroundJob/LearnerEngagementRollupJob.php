<?php

/**
 * Deferred LearnerEngagement roll-up and streak-milestone award.
 *
 * @category BackgroundJob
 * @package  OCA\Learniq\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/engagement/spec.md#scenario-a-learner-sees-their-own-points-and-level-regardless-of-leaderboard-opt-out
 */

declare(strict_types=1);

namespace OCA\Learniq\BackgroundJob;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\PointEngagementEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Recomputes `LearnerEngagement` and awards streak milestones out of band.
 *
 * WHY THIS EXISTS. `LearnerEngagementRollupHandler` did all of this INSIDE the
 * PointAward write that triggered it — a read, an evaluation, a
 * `saveObject()`, then an UNBOUNDED `findAll()` over every active
 * streak-milestone PointRule plus a further `saveObject()` per crossed
 * milestone. ADR-078 makes post-`*ed` work async by default; gate-61 named
 * that unbounded read on the write path specifically.
 *
 * The unbounded read has not become bounded — it has stopped being paid per
 * write. Reading every active rule once per queued chunk is a different
 * proposition from reading them on every point a learner earns.
 *
 * @psalm-suppress UnusedClass Enqueued by ListenerDeferralService at request
 *  shutdown, never constructed by name.
 */
class LearnerEngagementRollupJob extends ForwardedJob {

	private const LEARNIQ_REGISTER = 'learniq';
	private const LEARNER_ENGAGEMENT_SCHEMA = 'learner-engagement';
	private const POINT_RULE_SCHEMA = 'point-rule';
	private const POINT_AWARD_SCHEMA = 'point-award';
	private const STREAK_MILESTONE_KIND = 'streak-milestone';

	/**
	 * @param ActorForwarding $forwarding Clock, session, user manager and tenant context.
	 * @param LoggerInterface         $logger        Logger; the base declares it protected.
	 * @param ObjectService           $objectService OR object access.
	 * @param PointEngagementEvaluatorInterface $evaluator    Points/level/streak calculation engine.
	 * @param ITimeFactory            $timeFactory   Clock for the written timestamps.
	 */
	public function __construct(
		ActorForwarding $forwarding,
		LoggerInterface $logger,
		private readonly ObjectService $objectService,
		private readonly PointEngagementEvaluatorInterface $evaluator,
		private readonly ITimeFactory $timeFactory,
	) {
		parent::__construct(forwarding: $forwarding, logger: $logger);
	}//end __construct()

	/**
	 * Roll up each deferred learner, and award any newly crossed milestone.
	 *
	 * @param DeferredListenerContext $context The buffered entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-a-learner-sees-their-own-points-and-level-regardless-of-leaderboard-opt-out
	 */
	#[\Override]
	protected function runDeferred(DeferredListenerContext $context): void {
		foreach ($context->getEntries() as $entry) {
			$learnerId = (string)($entry['learnerId'] ?? '');
			if ($learnerId === '') {
				continue;
			}

			$tenantId = (string)($entry['tenantId'] ?? '');
			$sourceKind = (string)($entry['sourceKind'] ?? '');

			try {
				$this->rollUp(sourceKind: $sourceKind, learner: ['learnerId' => $learnerId, 'tenantId' => $tenantId]);
			} catch (\Throwable $e) {
				$this->logger->warning(
					message: '[LearnerEngagementRollupJob] Roll-up failed for entry',
					context: [
						'file' => __FILE__,
						'line' => __LINE__,
						'learnerId' => $learnerId,
						'error' => $e->getMessage(),
					]
				);
			}
		}//end foreach

	}//end runDeferred()

	/**
	 * Recompute one learner's engagement row, then check milestones.
	 *
	 * @param array{learnerId: string, tenantId: string} $learner    The learner and the tenant.
	 * @param string                                     $sourceKind The award kind that triggered this.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-a-learner-sees-their-own-points-and-level-regardless-of-leaderboard-opt-out
	 */
	private function rollUp(array $learner, string $sourceKind): void {
		$learnerId = $learner['learnerId'];
		$tenantId = $learner['tenantId'];
		$existing = $this->findExistingEngagement(learnerId: $learnerId, tenantId: $tenantId);
		$previousStreak = (int)($existing['currentStreakDays'] ?? 0);

		$result = $this->evaluator->evaluate(learnerId: $learnerId, tenantId: $tenantId);

		$recomputed = [
			'learnerId' => $learnerId,
			'totalPoints' => $result['totalPoints'],
			'levelId' => $result['levelId'],
			'currentStreakDays' => $result['currentStreakDays'],
			'longestStreakDays' => $result['longestStreakDays'],
			'lastActivityDate' => $result['lastActivityDate'],
			'lastRecomputedAt' => DateTimeImmutable::createFromMutable($this->timeFactory->getDateTime())->format(\DATE_ATOM),
			'tenant_id' => $tenantId,
		];
		$data = array_merge($existing ?? [], $recomputed);

		$target = new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::LEARNER_ENGAGEMENT_SCHEMA);
		$this->objectService->saveObject(object: $data, options: new ObjectSaveOptions(target: $target));

		if ($sourceKind === self::STREAK_MILESTONE_KIND) {
			// Recursion guard, unchanged: a milestone bonus award's own roll-up
			// must not re-check streak milestones. Deferring preserves it
			// because `sourceKind` travels in the entry — and the dedupe key
			// keeps a milestone entry distinct from an ordinary one, so
			// coalescing can never drop the check the ordinary award was owed.
			return;
		}

		$this->checkStreakMilestones(learnerId: $learnerId, tenantId: $tenantId, previousStreak: $previousStreak, newStreak: $result['currentStreakDays']);

	}//end rollUp()

	/**
	 * The learner's existing engagement row, or null.
	 *
	 * @param string $learnerId The learner.
	 * @param string $tenantId  The tenant.
	 *
	 * @return array<string, mixed>|null The row, or null when the learner has none yet.
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-a-learner-sees-their-own-points-and-level-regardless-of-leaderboard-opt-out
	 */
	private function findExistingEngagement(string $learnerId, string $tenantId): ?array {
		$existing = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::LEARNER_ENGAGEMENT_SCHEMA,
					'learnerId' => $learnerId,
					'tenant_id' => $tenantId,
				],
				'limit' => 1,
			]
		);

		if (empty($existing) === true) {
			return null;
		}

		$row = $existing[0];
		if (is_array($row) === false) {
			$row = $row->jsonSerialize();
		}

		return $row;

	}//end findExistingEngagement()

	/**
	 * Award any streak milestone the learner has newly crossed.
	 *
	 * @param string $learnerId      The learner.
	 * @param string $tenantId       The tenant.
	 * @param int    $previousStreak The streak before this roll-up.
	 * @param int    $newStreak      The streak after it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-a-learner-sees-their-own-points-and-level-regardless-of-leaderboard-opt-out
	 */
	private function checkStreakMilestones(string $learnerId, string $tenantId, int $previousStreak, int $newStreak): void {
		if ($newStreak <= $previousStreak) {
			// No forward progress -- nothing can have been newly crossed.
			return;
		}

		$filters = ['register' => self::LEARNIQ_REGISTER, 'schema' => self::POINT_RULE_SCHEMA, 'kind' => self::STREAK_MILESTONE_KIND];
		$rules = $this->objectService->findAll(['filters' => $filters + ['lifecycle' => 'active', 'tenant_id' => $tenantId]]);

		foreach ($rules as $rule) {
			if (is_array($rule) === false) {
				$rule = $rule->jsonSerialize();
			}

			$ruleId = $this->crossedMilestoneRuleId(rule: $rule, streak: ['previous' => $previousStreak, 'new' => $newStreak]);
			if ($ruleId !== null) {
				$this->awardMilestone(rule: $rule, ruleId: $ruleId, learner: ['learnerId' => $learnerId, 'tenantId' => $tenantId]);
			}
		}

	}//end checkStreakMilestones()

	/**
	 * Save the PointAward of one crossed streak milestone.
	 *
	 * @param array<string, mixed>                       $rule    The milestone PointRule.
	 * @param string                                     $ruleId  Its id.
	 * @param array{learnerId: string, tenantId: string} $learner The learner and the tenant.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-a-learner-sees-their-own-points-and-level-regardless-of-leaderboard-opt-out
	 */
	private function awardMilestone(array $rule, string $ruleId, array $learner): void {
		$award = [
			'learnerId' => $learner['learnerId'],
			'pointRuleId' => $ruleId,
			'points' => (float)($rule['points'] ?? 0),
			'sourceKind' => self::STREAK_MILESTONE_KIND,
			'sourceObjectId' => null,
			'awardedAt' => DateTimeImmutable::createFromMutable($this->timeFactory->getDateTime())->format(\DATE_ATOM),
			'tenant_id' => $learner['tenantId'],
		];
		$target = new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::POINT_AWARD_SCHEMA);
		$this->objectService->saveObject(object: $award, options: new ObjectSaveOptions(target: $target));

	}//end awardMilestone()

	/**
	 * The id of a streak-milestone rule the streak just crossed, or null when it did not
	 * cross it (or the rule has no milestone or id).
	 *
	 * @param array<string, mixed> $rule   The PointRule.
	 * @param array<string, int>   $streak previous and new streak length.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-a-learner-sees-their-own-points-and-level-regardless-of-leaderboard-opt-out
	 */
	private function crossedMilestoneRuleId(array $rule, array $streak): mixed {
		$milestoneDays = $rule['milestoneDays'] ?? null;
		if ($milestoneDays === null) {
			return null;
		}

		$milestoneDays = (int)$milestoneDays;
		if ($streak['previous'] >= $milestoneDays || $streak['new'] < $milestoneDays) {
			return null;
		}

		return $rule['id'] ?? ($rule['uuid'] ?? null);
	}//end crossedMilestoneRuleId()
}//end class
