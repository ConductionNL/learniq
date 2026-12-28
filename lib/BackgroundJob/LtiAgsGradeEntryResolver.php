<?php

/**
 * Learniq LTI AGS grade-entry resolver
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Turns one pulled `nl.conduction.lti.ags.score.received` message into the
 * concept GradeEntry it asks for: it reads the CloudEvent data, resolves the
 * LtiToolPlacement that launched the activity, skips a redelivered result,
 * and rescales the score. LtiAgsScorePollJob pulls the messages and stores
 * what this class returns.
 *
 * @category Cron
 * @package  OCA\Learniq\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.2
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.3
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.4
 */

declare(strict_types=1);

namespace OCA\Learniq\BackgroundJob;

use OCA\Learniq\Support\ObjectRow;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves a pulled AGS score message into a concept GradeEntry, or skips it.
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-returned-grade-lands-on-the-placement-that-launched-it
 */
class LtiAgsGradeEntryResolver {

	private const LEARNIQ_REGISTER = 'learniq';
	private const PLACEMENT_SCHEMA = 'lti-tool-placement';
	private const GRADE_ENTRY_SCHEMA = 'grade-entry';
	private const GRADE_SCALE_SCHEMA = 'grade-scale';

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService Reads placements, grade entries and grade scales.
	 * @param LoggerInterface $logger        Logs why a message is skipped.
	 * @param ObjectRow       $objectRow     Normalises ObjectService rows to plain arrays.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
		private readonly ObjectRow $objectRow = new ObjectRow(),
	) {
	}//end __construct()

	/**
	 * The GradeEntry a pulled message asks for, or null (logged where it
	 * matters) when the message is skipped.
	 *
	 * Skipped are: a message without an id, one without CloudEvent data, and
	 * an orphaned message whose deployment matches no placement (task 4.2).
	 *
	 * @param array<string,mixed> $message The pulled event_message row.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.2
	 * @spec openspec/specs/course-management/spec.md#requirement-a-returned-grade-lands-on-the-placement-that-launched-it
	 */
	public function gradeEntryForMessage(array $message): ?array {
		$resultId = $this->resultIdOf(message: $message);
		if ($resultId === '') {
			return null;
		}

		$data = $this->cloudEventData(message: $message, resultId: $resultId);
		if ($data === null) {
			return null;
		}

		$resolved = $this->resolvePlacementForMessage(data: $data, resultId: $resultId);
		if ($resolved === null) {
			return null;
		}

		return $this->gradeEntryForPlacement(result: ['data' => $data, 'resultId' => $resultId], resolved: $resolved);
	}//end gradeEntryForMessage()

	/**
	 * The AGS result id of a pulled message, or '' (logged) when it has none.
	 *
	 * @param array<string,mixed> $message The pulled event_message row.
	 *
	 * @return string
	 */
	private function resultIdOf(array $message): string {
		$resultId = (string)($message['id'] ?? ($message['uuid'] ?? ''));
		if ($resultId === '') {
			$this->logger->warning('[LtiAgsScorePollJob] Pulled message has no id/uuid — cannot dedupe, skipping.');
		}

		return $resultId;
	}//end resultIdOf()

	/**
	 * The GradeEntry for a message whose placement is known, or null when it
	 * was already recorded (task 4.3), has no passback target or no score.
	 *
	 * @param array{data: array<string,mixed>, resultId: string}         $result   The message's CloudEvent data and the AGS result id.
	 * @param array{placement: array<string,mixed>, placementId: string} $resolved The placement and its id.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.3
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.4
	 */
	private function gradeEntryForPlacement(array $result, array $resolved): ?array {
		if ($this->gradeEntryAlreadyExists(placementId: $resolved['placementId'], resultId: $result['resultId']) === true) {
			// Task 4.3 / design.md D4: redelivery — do not create a duplicate.
			return null;
		}

		$found = $this->targetAndScore(result: $result, resolved: $resolved);
		if ($found === null) {
			return null;
		}

		[$placement, $placeId, $resultId] = [$resolved['placement'], $resolved['placementId'], $result['resultId']];

		return $this->gradeEntryFor(score: $found['score'], target: $found['target'], placement: $placement, placementId: $placeId, resultId: $resultId);
	}//end gradeEntryForPlacement()

	/**
	 * The passback target and the score of a message, or null when it has no
	 * target or no score.
	 *
	 * @param array{data: array<string,mixed>, resultId: string}         $result   The message's CloudEvent data and the AGS result id.
	 * @param array{placement: array<string,mixed>, placementId: string} $resolved The placement and its id.
	 *
	 * @return array{target: mixed, score: mixed}|null
	 */
	private function targetAndScore(array $result, array $resolved): ?array {
		$target = $this->passbackTarget(placement: $resolved['placement'], placementId: $resolved['placementId'], resultId: $result['resultId']);
		if ($target === null) {
			return null;
		}

		$score = $this->extractScore(data: $result['data'], resultId: $result['resultId']);
		if ($score === null) {
			return null;
		}

		return ['target' => $target, 'score' => $score];
	}//end targetAndScore()

	/**
	 * The CloudEvent `data` of a pulled message, or null (logged) when it carries none.
	 *
	 * The message payload is integriq's whole CloudEvent (the `event` object's
	 * serialisation, see integriq EventService::createEventMessage()); the
	 * score, deployment and line item are its `data`.
	 *
	 * @param array<string,mixed> $message  The pulled event_message row.
	 * @param string              $resultId The AGS result id, for the log line.
	 *
	 * @return array<string,mixed>|null
	 */
	private function cloudEventData(array $message, string $resultId): ?array {
		$envelope = $message['payload'] ?? null;
		$data     = null;
		if (is_array($envelope) === true) {
			$data = $envelope['data'] ?? null;
		}

		if (is_array($data) === false) {
			$this->logger->warning('[LtiAgsScorePollJob] Message {id} carries no CloudEvent data — skipping.', ['id' => $resultId]);
			return null;
		}

		return $data;
	}//end cloudEventData()

	/**
	 * The curriculum plan and component a placement passes grades back to, or null (logged) when it lacks either.
	 *
	 * A GradeEntry needs a curriculum plan AND a component within it; a
	 * placement carrying only one of the two has nothing to write to.
	 *
	 * @param array<string,mixed> $placement   The LtiToolPlacement.
	 * @param string              $placementId The placement id, for the log line.
	 * @param string              $resultId    The AGS result id, for the log line.
	 *
	 * @return array{planId: mixed, componentId: mixed}|null
	 */
	private function passbackTarget(array $placement, string $placementId, string $resultId): ?array {
		$componentId = ($placement['gradeEntryComponentId'] ?? null);
		$planId = ($placement['curriculumPlanId'] ?? null);
		if (in_array($componentId, [null, ''], true) === true || in_array($planId, [null, ''], true) === true) {
			$this->logger->info(
				'[LtiAgsScorePollJob] Placement {pid} is not configured for grade passback — skipping message {id}.',
				['pid' => $placementId, 'id' => $resultId]
			);
			return null;
		}

		return ['planId' => $planId, 'componentId' => $componentId];
	}//end passbackTarget()

	/**
	 * The concept GradeEntry for one returned score.
	 *
	 * @param array<string,mixed>                        $score       The extracted score (learnerId, scoreGiven, scoreMaximum).
	 * @param array{planId: mixed, componentId: mixed} $target      The placement's plan and component.
	 * @param array<string,mixed>                        $placement   The LtiToolPlacement.
	 * @param string                                     $placementId The placement id.
	 * @param string                                     $resultId    The AGS result id.
	 *
	 * @return array<string,mixed>
	 */
	private function gradeEntryFor(array $score, array $target, array $placement, string $placementId, string $resultId): array {
		$scaleId = (string)($placement['gradeScaleId'] ?? '');

		return [
			'learnerId' => $score['learnerId'],
			'curriculumPlanId' => $target['planId'],
			'componentId' => $target['componentId'],
			'sourceKind' => 'lti-ags',
			'ltiToolPlacementId' => $placementId,
			'ltiAgsResultId' => $resultId,
			'value' => $this->normaliseScore(
				scoreGiven: $score['scoreGiven'],
				args: [
					'scoreMaximum' => $score['scoreMaximum'],
					'gradeScaleId' => $scaleId,
				]
			),
			'gradeScaleId' => $scaleId,
			'grader' => 'lti-ags',
			'gradedAt' => date(DATE_ATOM),
			'tenant_id' => (string)($placement['tenant_id'] ?? ''),
			'lifecycle' => 'concept',
		];
	}//end gradeEntryFor()

	/**
	 * Resolve the LtiToolPlacement an AGS message belongs to.
	 *
	 * Task 4.2: an orphaned subscription message (e.g. a placement deleted
	 * while the score was already in flight) is logged and skipped, not
	 * treated as an error.
	 *
	 * @param array<string,mixed> $data The CloudEvent data of the message.
	 * @param string $resultId The AGS result id, for the log lines.
	 *
	 * @return array{placement: array<string,mixed>, placementId: string}|null The placement, or null when unresolvable.
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.2
	 */
	private function resolvePlacementForMessage(array $data, string $resultId): ?array {
		$deploymentUuid = (string)($data['deploymentUuid'] ?? '');
		if ($deploymentUuid === '') {
			$this->logger->warning('[LtiAgsScorePollJob] Message {id} has no deploymentUuid — skipping.', ['id' => $resultId]);
			return null;
		}

		// Integriq sets the line item to the placement id, so two placements on
		// one deployment are told apart; the deployment lookup is the fallback.
		$placement = $this->resolvePlacementByLineItem(lineItemId: (string)($data['lineItemId'] ?? ''), deploymentUuid: $deploymentUuid);
		if ($placement === null) {
			$placement = $this->resolvePlacementByDeployment(deploymentUuid: $deploymentUuid);
		}

		if ($placement === null) {
			$this->logger->info(
				'[LtiAgsScorePollJob] No LtiToolPlacement for deployment {dep} (message {id}) — skipping (orphan).',
				['dep' => $deploymentUuid, 'id' => $resultId]
			);
			return null;
		}

		$placementId = (string)($placement['id'] ?? ($placement['uuid'] ?? ''));
		if ($placementId === '') {
			$this->logger->warning('[LtiAgsScorePollJob] Resolved placement has no id — skipping message {id}.', ['id' => $resultId]);
			return null;
		}

		return [
			'placement' => $placement,
			'placementId' => $placementId,
		];

	}//end resolvePlacementForMessage()

	/**
	 * Extract the learner and score values an AGS message must carry.
	 *
	 * A message without both a userId and a scoreGiven cannot produce a
	 * GradeEntry, so it is skipped rather than written with a guessed value.
	 *
	 * @param array<string,mixed> $data The CloudEvent data of the message.
	 * @param string $resultId The AGS result id, for the log line.
	 *
	 * @return array{learnerId: string, scoreGiven: float, scoreMaximum: float|null}|null The score, or null when insufficient.
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.2
	 */
	private function extractScore(array $data, string $resultId): ?array {
		$score = [];
		if (is_array($data['score'] ?? null) === true) {
			$score = $data['score'];
		}

		$learnerId = (string)($score['userId'] ?? '');
		$scoreGiven = ($score['scoreGiven'] ?? null);

		if ($learnerId === '' || $scoreGiven === null) {
			$this->logger->info(
				'[LtiAgsScorePollJob] AGS score for message {id} has no userId/scoreGiven — insufficient data, skipping.',
				['id' => $resultId]
			);
			return null;
		}

		$scoreMaximum = null;
		if (isset($score['scoreMaximum']) === true) {
			$scoreMaximum = (float)$score['scoreMaximum'];
		}

		return [
			'learnerId' => $learnerId,
			'scoreGiven' => (float)$scoreGiven,
			'scoreMaximum' => $scoreMaximum,
		];

	}//end extractScore()

	/**
	 * Resolve the placement a score's line item names, when it belongs to the
	 * score's deployment. A line item naming a placement on another deployment
	 * is ignored, so one tool's score cannot land on another tool's placement.
	 *
	 * @param string $lineItemId     The score's line item (integriq sets it to the placement id).
	 * @param string $deploymentUuid The score's deployment.
	 *
	 * @return array<string,mixed>|null The placement, or null.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-returned-grade-lands-on-the-placement-that-launched-it
	 */
	private function resolvePlacementByLineItem(string $lineItemId, string $deploymentUuid): ?array {
		if ($lineItemId === '') {
			return null;
		}

		try {
			$object = $this->objectService->find(
				id: $lineItemId,
				options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::PLACEMENT_SCHEMA),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable) {
			return null;
		}

		if ($object === null) {
			return null;
		}

		$placement = $this->toArray(row: $object);
		if ((string)($placement['openconnectorDeploymentId'] ?? '') !== $deploymentUuid) {
			return null;
		}

		return $placement;
	}//end resolvePlacementByLineItem()

	/**
	 * Resolve an `LtiToolPlacement` by `openconnectorDeploymentId`.
	 *
	 * @param string $deploymentUuid The OpenConnector lti_deployment UUID.
	 *
	 * @return array<string,mixed>|null The placement data, or null if not found.
	 */
	private function resolvePlacementByDeployment(string $deploymentUuid): ?array {
		$results = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::PLACEMENT_SCHEMA,
					'openconnectorDeploymentId' => $deploymentUuid,
				],
				'limit' => 1,
			],
			// System context: see processMessage().
			_rbac: false,
			_multitenancy: false
		);

		if (empty($results) === true) {
			return null;
		}

		return $this->toArray(row: $results[0]);
	}//end resolvePlacementByDeployment()

	/**
	 * Check whether a GradeEntry already exists for the (placement, resultId) pair.
	 *
	 * @param string $placementId The LtiToolPlacement UUID.
	 * @param string $resultId The AGS resultId / CloudEvent message id.
	 *
	 * @return bool True when a matching GradeEntry already exists.
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.3
	 */
	private function gradeEntryAlreadyExists(string $placementId, string $resultId): bool {
		$results = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::GRADE_ENTRY_SCHEMA,
					'ltiToolPlacementId' => $placementId,
					'ltiAgsResultId' => $resultId,
				],
				'limit' => 1,
			],
			// System context: a duplicate the caller cannot see is still a duplicate.
			_rbac: false,
			_multitenancy: false
		);

		return (empty($results) === false);
	}//end gradeEntryAlreadyExists()

	/**
	 * Normalise an AGS score onto the target GradeScale's [min, max] range.
	 *
	 * Falls back to the raw `scoreGiven` when the scale cannot be resolved,
	 * is not a continuous numeric/percentage scale, or `scoreMaximum` is
	 * absent/zero — the concept lifecycle's teacher-review gate (grading
	 * spec's soft-publish model) is the fail-safe for an unnormalised value,
	 * never a blocked import.
	 *
	 * @param float $scoreGiven The raw AGS scoreGiven value.
	 * @param array{scoreMaximum: float|null, gradeScaleId: string} $args The scoreMaximum, gradeScaleId.
	 *
	 * @return float The normalised value to store on the GradeEntry.
	 */
	private function normaliseScore(float $scoreGiven, array $args): float {
		$scoreMaximum = $args['scoreMaximum'];
		$gradeScaleId = $args['gradeScaleId'];

		if ($scoreMaximum === null || $scoreMaximum <= 0.0 || $gradeScaleId === '') {
			return $scoreGiven;
		}

		// System context: see processMessage(). Without it a user-less run was
		// refused ("User 'Anonymous' does not have permission to 'read' objects
		// in schema 'GradeScale'") and no grade was written.
		$scale = $this->objectService->find(
			id: $gradeScaleId,
			options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: self::GRADE_SCALE_SCHEMA),
			_rbac: false,
			_multitenancy: false
		);
		if ($scale === null) {
			return $scoreGiven;
		}

		return (new AgsScoreRescaler())->rescale(
			scoreGiven: $scoreGiven,
			scoreMaximum: $scoreMaximum,
			scaleData: $this->toArray(row: $scale)
		);
	}//end normaliseScore()

	/**
	 * Normalise an ObjectService row (entity or array) to a plain array.
	 *
	 * @param mixed $row The row returned by ObjectService.
	 *
	 * @return array<string,mixed> The serialized object data.
	 */
	private function toArray(mixed $row): array {
		return $this->objectRow->asArray(object: $row);
	}//end toArray()
}//end class
