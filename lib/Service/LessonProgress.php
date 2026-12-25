<?php

/**
 * Learniq Lesson Progress
 *
 * The deferred half of LessonProgressHandler (gate 61, ADR-078): upserts a
 * LessonCompletion for a resolvable completed or passed xAPI statement, with
 * no mandatoryTraining or last-lesson gate. Moved unchanged from the handler;
 * the completion time is the moment the statement was queued.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\LessonProgressInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;

/**
 * Records that a lesson was completed.
 *
 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
 */
class LessonProgress implements LessonProgressInterface {

	private const LEARNIQ_REGISTER = 'learniq';
	private const LESSON_SCHEMA = 'lesson';
	private const LESSON_COMPLETION_SCHEMA = 'lesson-completion';
	private const ENROLMENT_SCHEMA = 'enrolment';

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService OR object service used to query/write objects.
	 * @param LoggerInterface $logger        PSR logger.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Upsert the LessonCompletion for one completed or passed statement.
	 *
	 * @param array<string, mixed> $statement   The XapiStatement as saved.
	 * @param string               $completedAt When it was queued, ISO 8601.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-xapi-completion-statements-are-wired-into-per-lesson-completion-not-duplicated
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
	 */
	#[\Override]
	public function record(array $statement, string $completedAt): void {
		$verbId = (string)($statement['verb']['id'] ?? '');
		if (in_array($verbId, XapiEnrolmentCompletion::COMPLETION_VERBS, true) === false) {
			return;
		}

		$found = $this->completionFor(statement: $statement);
		if ($found === null) {
			return;
		}

		$this->upsertLessonCompletion(completion: $found + self::statementFields(statement: $statement, completedAt: $completedAt));
	}//end record()

	/**
	 * Who completed which lesson of which course, in which enrolment; null when
	 * the lesson, its course or a verified learner cannot be resolved.
	 *
	 * @param array<string, mixed> $statement The XapiStatement as saved.
	 *
	 * @return array<string, mixed>|null learnerId, lessonId, courseId and enrolmentId.
	 */
	private function completionFor(array $statement): ?array {
		$tenantId = (string)($statement['tenant_id'] ?? '');
		$lesson   = $this->lessonRefs(statement: $statement, tenantId: $tenantId);
		if ($lesson === null) {
			return null;
		}

		$learnerId = $this->resolveVerifiedLearnerId(payload: $statement);
		if ($learnerId === null) {
			return null;
		}

		$enrolmentId = $this->resolveActiveEnrolmentId(learnerId: $learnerId, courseId: $lesson['courseId'], tenantId: $tenantId);
		return ['learnerId' => $learnerId] + $lesson + ['enrolmentId' => $enrolmentId];
	}//end completionFor()

	/**
	 * The resolved lesson's id and course id, or null when either is missing.
	 *
	 * @param array<string, mixed> $statement The XapiStatement as saved.
	 * @param string               $tenantId  Tenant scope for the lookup.
	 *
	 * @return array<string, mixed>|null lessonId and courseId.
	 */
	private function lessonRefs(array $statement, string $tenantId): ?array {
		$lesson = $this->resolveLesson(payload: $statement, tenantId: $tenantId);
		if ($lesson === null) {
			// No resolvable Lesson: skipped without error, exactly like the
			// enrolment completion skips an unresolvable object id.
			return null;
		}

		$lessonId = $lesson['id'] ?? ($lesson['uuid'] ?? null);
		$courseId = $lesson['courseId'] ?? null;
		if ($lessonId === null || $courseId === null) {
			return null;
		}

		return ['lessonId' => $lessonId, 'courseId' => $courseId];
	}//end lessonRefs()

	/**
	 * The completion fields the statement itself carries.
	 *
	 * @param array<string, mixed> $statement   The XapiStatement as saved.
	 * @param string               $completedAt When it was queued, ISO 8601.
	 *
	 * @return array<string, mixed> source, verb, score, completedAt and tenant_id.
	 */
	private static function statementFields(array $statement, string $completedAt): array {
		return [
			'source' => 'xapi',
			'verb' => (string)($statement['verb']['id'] ?? ''),
			'score' => self::scaledScore(statement: $statement),
			'completedAt' => $completedAt,
			'tenant_id' => (string)($statement['tenant_id'] ?? ''),
		];
	}//end statementFields()

	/**
	 * The statement's result.score.scaled as a float; a whole number becomes a float and any other type is a TypeError.
	 *
	 * @param array<string, mixed> $statement The XapiStatement as saved.
	 *
	 * @return float|null
	 */
	private static function scaledScore(array $statement): ?float {
		return ($statement['result']['score']['scaled'] ?? null);
	}//end scaledScore()

	/**
	 * The resolved Lesson's id as a string; any other type is a TypeError.
	 *
	 * @param string $id The Lesson row's id or uuid.
	 *
	 * @return string
	 */
	private static function lessonKey(string $id): string {
		return $id;
	}//end lessonKey()

	/**
	 * Resolve the learner identity this statement may act on.
	 *
	 * C6: identity comes ONLY from the server-trusted `verified_actor_id` field
	 * — the same trust boundary XapiCompletionHandler enforces.
	 * `payload.actor.*` is NEVER read, because it is user-controlled.
	 *
	 * @param array<string,mixed> $payload The xAPI statement payload.
	 *
	 * @return string|null The verified learner id, or null when the statement carries none.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-scholiq/tasks.md#task-19
	 */
	private function resolveVerifiedLearnerId(array $payload): ?string {
		$learnerId = (string)($payload['verified_actor_id'] ?? '');
		if ($learnerId === '') {
			$this->logger->warning(
				'[LessonProgress] xAPI statement missing verified_actor_id; skipping. '
				. 'Ensure the xAPI ingest controller stamps this field on authenticated saves.'
			);
			return null;
		}

		return $learnerId;
	}//end resolveVerifiedLearnerId()

	/**
	 * Resolve the Lesson the statement belongs to.
	 *
	 * The ingest stamps `lessonId` from the launch context; the xAPI object IRI
	 * is not a Lesson property, so a lookup on it can never match (#1116).
	 *
	 * @param array<string, mixed> $payload The XapiStatement payload.
	 * @param string $tenantId Tenant scope for the lookup.
	 *
	 * @return array<string, mixed>|null
	 */
	private function resolveLesson(array $payload, string $tenantId): ?array {
		$lessonId = (string)($payload['lessonId'] ?? '');
		if ($lessonId === '') {
			return null;
		}

		return self::firstRow(rows: $this->findLesson(lessonId: $lessonId, tenantId: $tenantId));
	}//end resolveLesson()

	/**
	 * The Lesson rows with this id in the tenant, at most one.
	 *
	 * @param string $lessonId The Lesson id the ingest stamped.
	 * @param string $tenantId Tenant scope for the lookup, or '' for none.
	 *
	 * @return array<int, mixed>
	 */
	private function findLesson(string $lessonId, string $tenantId): array {
		return $this->objectService->findAll(
			[
				'ids' => [$lessonId],
				'filters' => array_merge(
					self::tenantFilter(tenantId: $tenantId),
					[
						'register' => self::LEARNIQ_REGISTER,
						'schema' => self::LESSON_SCHEMA,
					]
				),
				'limit' => 1,
			]
		);
	}//end findLesson()

	/**
	 * The tenant filter, or none for an empty tenant.
	 *
	 * @param string $tenantId Tenant scope, or ''.
	 *
	 * @return array<string, string>
	 */
	private static function tenantFilter(string $tenantId): array {
		if ($tenantId !== '') {
			return ['tenant_id' => $tenantId];
		}

		return [];
	}//end tenantFilter()

	/**
	 * The first row as an array, or null when there is none.
	 *
	 * @param array<int, mixed> $rows Rows or entities.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function firstRow(array $rows): ?array {
		if (empty($rows) === true) {
			return null;
		}

		$row = $rows[0];
		if (is_array($row) === false) {
			$row = $row->jsonSerialize();
		}

		return $row;
	}//end firstRow()

	/**
	 * Resolve the learner's current Enrolment id for this Course: the active
	 * one, otherwise a pending one (a completion made before the enrolment is
	 * activated still belongs to it), otherwise null.
	 *
	 * @param string $learnerId NC user ID of the learner.
	 * @param string $courseId UUID of the Course.
	 * @param string $tenantId Tenant scope for the lookup.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-a-lesson-completion-belongs-to-one-enrolment
	 */
	private function resolveActiveEnrolmentId(string $learnerId, string $courseId, string $tenantId): ?string {
		foreach (['active', 'pending'] as $lifecycle) {
			$filters = [
				'learnerId' => $learnerId,
				'courseId' => $courseId,
				'lifecycle' => $lifecycle,
			];
			if ($tenantId !== '') {
				$filters['tenant_id'] = $tenantId;
			}

			$enrolments = $this->objectService->findAll(
				[
					'filters' => array_merge(
						$filters,
						[
							'register' => self::LEARNIQ_REGISTER,
							'schema' => self::ENROLMENT_SCHEMA,
						]
					),
					'limit' => 1,
				]
			);

			if (empty($enrolments) === false) {
				$enrolment = $enrolments[0];
				if (is_array($enrolment) === false) {
					$enrolment = $enrolment->jsonSerialize();
				}

				return $enrolment['id'] ?? ($enrolment['uuid'] ?? null);
			}
		}//end foreach

		return null;
	}//end resolveActiveEnrolmentId()

	/**
	 * Create or update the LessonCompletion for (enrolmentId, lessonId).
	 *
	 * A duplicate completion statement within the same enrolment updates that
	 * enrolment's row rather than duplicating it. A completion in a later
	 * enrolment (a retake, a re-enrolment, a recertification) adds a new row
	 * and leaves the earlier enrolment's row, and its enrolmentId, untouched
	 * (learniq#945). Rows are matched in PHP rather than with an enrolmentId
	 * filter, so a legacy row without an enrolment is matched only by a
	 * completion that also has none.
	 *
	 * @param array<string, mixed> $completion The completion's fields: learnerId (NC user ID), lessonId,
	 *                                         courseId, enrolmentId (the current Enrolment or null), source,
	 *                                         verb (xAPI IRI), score (scaled or null), completedAt and tenant_id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-a-lesson-completion-belongs-to-one-enrolment
	 */
	private function upsertLessonCompletion(array $completion): void {
		$existing = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::LESSON_COMPLETION_SCHEMA,
					'learnerId' => $completion['learnerId'],
					'lessonId' => self::lessonKey(id: $completion['lessonId']),
				],
			]
		);

		$existingData = null;
		foreach ($existing as $row) {
			if (is_array($row) === false) {
				$row = $row->jsonSerialize();
			}

			if ((string)($row['enrolmentId'] ?? '') === (string)($completion['enrolmentId'] ?? '')) {
				$existingData = $row;
				break;
			}
		}

		$data = array_merge($existingData ?? [], $completion);

		$this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::LESSON_COMPLETION_SCHEMA))
		);

	}//end upsertLessonCompletion()
}//end class
