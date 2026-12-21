<?php

/**
 * Learniq Course Evaluation Answer Service
 *
 * The learner side of a course evaluation, and the figures staff read back.
 * A learner sees their own open invitations and answers each once: the
 * answers are checked against the campaign questions, stored as a
 * CourseEvaluationResponse owned by the system (never by the learner), and
 * moved to `submitted` through the guarded `submit` transition (run as the
 * system with TransitionEngine::transitionAsSystem(), DECISIONS row 63), so
 * CourseEvaluationEligibilityGuard stays the only way in and
 * CourseEvaluationResponseSubmittedHandler marks the invitation answered.
 * Staff get the invitation count, the response count and the mean overall
 * score, and no mean while fewer than five people answered.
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
 * @spec openspec/specs/course-evaluation-answering/spec.md#requirement-learner-answers-an-evaluation
 * @spec openspec/specs/course-evaluation-answering/spec.md#requirement-campaign-results-for-staff
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\CourseEvaluationAnswerServiceInterface;
use OCA\Learniq\Support\SerialisedRow;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Throwable;

/**
 * Lists, answers and sums up course evaluation invitations.
 *
 * @spec openspec/specs/course-evaluation-answering/spec.md#requirement-learner-answers-an-evaluation
 */
class CourseEvaluationAnswerService implements CourseEvaluationAnswerServiceInterface {

	/**
	 * The register every evaluation object lives in.
	 */
	private const REGISTER = 'learniq';

	/**
	 * Fewer answers than this and the mean would point at people (design D2).
	 */
	public const MIN_RESPONSES_FOR_MEAN = 5;

	/**
	 * Upper bound for one campaign's invitations or responses in a read.
	 */
	private const READ_LIMIT = 5000;

	/**
	 * The reason CourseEvaluationEligibilityGuard gives when it refuses a submit.
	 */
	private const GUARD_DENIAL = 'You have no open invitation for this course evaluation.';

	/**
	 * The app that takes responsibility for the caller check on the submit.
	 */
	private const APP = 'learniq';

	/**
	 * The first OpenRegister release with TransitionEngine::transitionAsSystem() (#4327).
	 */
	public const MIN_OPENREGISTER = '2.1.36-unstable.20261005083254';

	/**
	 * What the learner reads when OpenRegister is too old to submit.
	 */
	private const OLD_OPENREGISTER = 'Answers cannot be submitted until OpenRegister is updated. Please tell your administrator.';

	/**
	 * Constructor.
	 *
	 * @param ObjectService                   $objectService    OpenRegister object access.
	 * @param TransitionEngine                $transitionEngine OpenRegister lifecycle engine, runs the guarded submit.
	 * @param CourseEvaluationResponseBuilder $builder          Checks the answers and builds the response object.
	 * @param LoggerInterface                 $logger           Records why a submit was refused.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly TransitionEngine $transitionEngine,
		private readonly CourseEvaluationResponseBuilder $builder,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The caller's invitations that can still be answered: not answered yet,
	 * the campaign open and its closing date not passed.
	 *
	 * @param string            $learnerId The caller's user id (from the session).
	 * @param DateTimeImmutable $now       The moment to judge closing dates by.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-a-learner-answers-an-invitation
	 */
	public function openInvitations(string $learnerId, DateTimeImmutable $now): array {
		if ($learnerId === '') {
			return [];
		}

		$rows = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::REGISTER,
					'schema' => 'evaluation-invitation',
					'learnerId' => $learnerId,
					// No `hasResponded => false` filter: OpenRegister binds it as
					// '' and PostgreSQL refuses that for a boolean (live pass D5).
					// The loop below skips answered invitations instead.
				],
				'limit' => self::READ_LIMIT,
			]
		);

		$open = [];
		foreach ($rows as $row) {
			$entry = $this->openEntry(invitation: self::toArray(value: $row), learnerId: $learnerId, now: $now);
			if ($entry !== null) {
				$open[] = $entry;
			}
		}

		usort($open, static fn (array $left, array $right): int => strcmp($left['closesAt'], $right['closesAt']));

		return $open;
	}//end openInvitations()

	/**
	 * The answerable entry of one invitation, or null when it is someone else's,
	 * already answered, or its campaign is missing or not open.
	 *
	 * @param array<string, mixed> $invitation The invitation.
	 * @param string               $learnerId  The caller's user id.
	 * @param DateTimeImmutable    $now        The moment to judge closing dates by.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-a-learner-answers-an-invitation
	 */
	private function openEntry(array $invitation, string $learnerId, DateTimeImmutable $now): ?array {
		if (($invitation['learnerId'] ?? null) !== $learnerId || ($invitation['hasResponded'] ?? false) === true) {
			return null;
		}

		$campaign = $this->read(schema: 'evaluation-campaign', id: (string)($invitation['campaignId'] ?? ''));
		if ($campaign === null || self::isOpen(campaign: $campaign, now: $now) === false) {
			return null;
		}

		return $this->entryOf(invitation: $invitation, campaign: $campaign);
	}//end openEntry()

	/**
	 * The answerable entry for an invitation and its open campaign.
	 *
	 * @param array<string, mixed> $invitation The invitation.
	 * @param array<string, mixed> $campaign   Its open campaign.
	 *
	 * @return array<string, mixed>
	 */
	private function entryOf(array $invitation, array $campaign): array {
		$course = $this->read(schema: 'course', id: (string)($invitation['courseId'] ?? ''));
		return [
			'invitationId' => (string)($invitation['id'] ?? ''),
			'campaignName' => (string)($campaign['name'] ?? ''),
			'courseName' => (string)($course['name'] ?? ''),
			'closesAt' => (string)($campaign['closesAt'] ?? ''),
			'instrumentKind' => (string)($campaign['instrumentKind'] ?? 'built-in'),
			'externalFormUrl' => ($campaign['externalFormUrl'] ?? null),
			'questions' => array_values((array)($campaign['questions'] ?? [])),
		];
	}//end entryOf()

	/**
	 * Store the caller's answers to one invitation and submit them.
	 *
	 * The answer is refused before anything is written when the invitation is
	 * not the caller's (404, so its existence is not confirmed), was already
	 * answered or its campaign is closed (409), or the answers do not fit the
	 * questions (422), or OpenRegister is too old to submit as the system
	 * (503). The response is stored without an owner, then submitted through
	 * the guarded transition, run as the system because no learner holds a
	 * right on response rows; the guard still judges the session user. A
	 * refused submit removes the draft again.
	 *
	 * @param string            $learnerId    The caller's user id (from the session).
	 * @param string            $invitationId The invitation being answered.
	 * @param array             $answers      Map of questionId to rating or text.
	 * @param DateTimeImmutable $now          The moment to judge closing dates by.
	 *
	 * @return array{status: int, error?: string, missing?: array<int, string>}
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-a-learner-answers-an-invitation
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-a-learner-cannot-answer-twice
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-an-uninvited-user-is-refused
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-anonymous-answers-cannot-be-linked
	 */
	public function answer(string $learnerId, string $invitationId, array $answers, DateTimeImmutable $now): array {
		$invitation = $this->read(schema: 'evaluation-invitation', id: $invitationId);
		$campaign = $this->read(schema: 'evaluation-campaign', id: (string)($invitation['campaignId'] ?? ''));
		$refusal = self::refusal(learnerId: $learnerId, invitation: $invitation, campaign: $campaign, now: $now);
		if ($refusal !== null) {
			return $refusal;
		}

		$checked = $this->builder->checkAnswers(questions: (array)($campaign['questions'] ?? []), given: $answers);
		if ($checked['missing'] !== []) {
			return ['status' => 422, 'error' => 'Answer every required question.', 'missing' => $checked['missing']];
		}

		// No learner holds a right on response rows (DECISIONS row 63), so the
		// submit can only run as the system. An OpenRegister from before #4327
		// cannot do that: refuse before writing, never fall back to a rule
		// that opens drafts to every signed-in user.
		if ($this->systemTransitionAvailable() === false) {
			$this->logger->error(
				'[CourseEvaluationAnswerService] Course evaluation answers cannot be submitted: this OpenRegister has no '
				. 'TransitionEngine::transitionAsSystem(). Update OpenRegister to {minimum} or later.',
				['minimum' => self::MIN_OPENREGISTER, 'invitationId' => $invitationId]
			);

			return ['status' => 503, 'error' => self::OLD_OPENREGISTER];
		}

		$response = $this->objectService->saveObject(
			object: $this->builder->responsePayload(invitation: $invitation, answers: $checked['answers']),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: 'course-evaluation-response'),
				actor: new SaveActor(unowned: true)
			),
			_rbac: false
		);
		$responseId = (string)($response->getUuid() ?? '');

		return $this->submitResponse(responseId: $responseId, invitationId: $invitationId);
	}//end answer()

	/**
	 * Submit the saved draft response as the system; a refused submit removes
	 * the draft again and is reported as a 403.
	 *
	 * @param string $responseId   The saved draft response.
	 * @param string $invitationId The invitation being answered, for the log.
	 *
	 * @return array{status: int, error?: string, missing?: array<int, string>}
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-a-learner-answers-an-invitation
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-a-learner-cannot-answer-twice
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-an-uninvited-user-is-refused
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-anonymous-answers-cannot-be-linked
	 */
	private function submitResponse(string $responseId, string $invitationId): array {
		try {
			$this->transitionEngine->transitionAsSystem(objectId: $responseId, action: 'submit', app: self::APP);
		} catch (Throwable $exception) {
			// Live pass D12: a refused submit was reported as "no open
			// invitation" whatever refused it, and nothing was logged, so a
			// permission error read exactly like the guard's denial.
			$this->logger->warning(
				'[CourseEvaluationAnswerService] The submit of an evaluation answer was refused; the draft is removed: {error}',
				['error' => $exception->getMessage(), 'exception' => $exception, 'invitationId' => $invitationId]
			);
			$this->objectService->deleteObject(
				new ObjectDeletion(uuid: $responseId, target: new ObjectFindTarget(register: self::REGISTER, schema: 'course-evaluation-response')),
				_rbac: false
			);
			$error = 'Your answer could not be submitted.';
			if (str_contains($exception->getMessage(), self::GUARD_DENIAL) === true) {
				$error = self::GUARD_DENIAL;
			}

			return ['status' => 403, 'error' => $error];
		}

		return ['status' => 201];
	}//end submitResponse()

	/**
	 * A campaign's figures for staff: invitations, responses and the mean
	 * overall score, the mean withheld under five responses.
	 *
	 * @param string $campaignId The campaign.
	 *
	 * @return array{invitationCount: int, responseCount: int, meanOverallScore: float|null, meanHidden: bool}|null Null for an unknown campaign.
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-small-groups-are-protected
	 */
	public function results(string $campaignId): ?array {
		if ($this->read(schema: 'evaluation-campaign', id: $campaignId) === null) {
			return null;
		}

		$invitations = $this->objectService->findAll(
			['filters' => ['register' => self::REGISTER, 'schema' => 'evaluation-invitation', 'campaignId' => $campaignId], 'limit' => self::READ_LIMIT]
		);
		$responses = $this->objectService->findAll(
			[
				'filters' => ['register' => self::REGISTER, 'schema' => 'course-evaluation-response', 'campaignId' => $campaignId, 'lifecycle' => 'submitted'],
				'limit' => self::READ_LIMIT,
			]
		);

		return $this->resultCounts(invitations: $invitations, responses: $responses);
	}//end results()

	/**
	 * The invitation and response counts and the mean overall score, hidden below
	 * the minimum number of responses.
	 *
	 * @param array<int,mixed> $invitations The campaign's invitations.
	 * @param array<int,mixed> $responses   Its submitted responses.
	 *
	 * @return array{invitationCount: int, responseCount: int, meanOverallScore: float|null, meanHidden: bool}
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-small-groups-are-protected
	 */
	private function resultCounts(array $invitations, array $responses): array {
		$scores = [];
		foreach ($responses as $row) {
			$score = (self::toArray(value: $row)['overallScore'] ?? null);
			if (is_numeric($score) === true) {
				$scores[] = (float)$score;
			}
		}

		$count = count($responses);
		$mean = null;
		if ($count >= self::MIN_RESPONSES_FOR_MEAN && $scores !== []) {
			$mean = round(array_sum($scores) / count($scores), 2);
		}

		return [
			'invitationCount' => count($invitations),
			'responseCount' => $count,
			'meanOverallScore' => $mean,
			'meanHidden' => $count < self::MIN_RESPONSES_FOR_MEAN,
		];
	}//end resultCounts()

	/**
	 * Why an answer is refused before anything is written, or null: not the
	 * caller's invitation (404), already answered or campaign closed (409),
	 * or a campaign answered in an external form (422).
	 *
	 * @param string            $learnerId  The caller.
	 * @param array|null        $invitation The invitation, or null.
	 * @param array|null        $campaign   Its campaign, or null.
	 * @param DateTimeImmutable $now        The moment to judge closing dates by.
	 *
	 * @return array{status: int, error: string}|null
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-an-uninvited-user-is-refused
	 */
	private static function refusal(string $learnerId, ?array $invitation, ?array $campaign, DateTimeImmutable $now): ?array {
		return (self::invitationRefusal(learnerId: $learnerId, invitation: $invitation) ?? self::campaignRefusal(campaign: $campaign, now: $now));
	}//end refusal()

	/**
	 * Why the invitation does not allow an answer: not the caller's (404) or already answered (409), or null.
	 *
	 * @param string     $learnerId  The caller.
	 * @param array|null $invitation The invitation, or null.
	 *
	 * @return array{status: int, error: string}|null
	 */
	private static function invitationRefusal(string $learnerId, ?array $invitation): ?array {
		if (self::isInvited(learnerId: $learnerId, invitation: $invitation) === false) {
			return ['status' => 404, 'error' => 'Invitation not found'];
		}

		if (($invitation['hasResponded'] ?? false) === true) {
			return ['status' => 409, 'error' => 'You already answered this evaluation.'];
		}

		return null;
	}//end invitationRefusal()

	/**
	 * Whether the invitation is the caller's own.
	 *
	 * @param string     $learnerId  The caller.
	 * @param array|null $invitation The invitation, or null.
	 *
	 * @return bool
	 */
	private static function isInvited(string $learnerId, ?array $invitation): bool {
		return ($invitation !== null && $learnerId !== '' && ($invitation['learnerId'] ?? null) === $learnerId);
	}//end isInvited()

	/**
	 * Whether there is no campaign or it no longer takes answers.
	 *
	 * @param array|null        $campaign The campaign, or null.
	 * @param DateTimeImmutable $now      The moment to judge closing dates by.
	 *
	 * @return bool
	 */
	private static function isClosed(?array $campaign, DateTimeImmutable $now): bool {
		return ($campaign === null || self::isOpen(campaign: $campaign, now: $now) === false);
	}//end isClosed()

	/**
	 * Why the campaign does not allow an answer: closed (409) or answered in an external form (422), or null.
	 *
	 * @param array|null        $campaign The campaign, or null.
	 * @param DateTimeImmutable $now      The moment to judge closing dates by.
	 *
	 * @return array{status: int, error: string}|null
	 */
	private static function campaignRefusal(?array $campaign, DateTimeImmutable $now): ?array {
		if (self::isClosed(campaign: $campaign, now: $now) === true) {
			return ['status' => 409, 'error' => 'This evaluation is closed.'];
		}

		if (($campaign['instrumentKind'] ?? 'built-in') !== 'built-in') {
			return ['status' => 422, 'error' => 'This evaluation is answered in an external form.'];
		}

		return null;
	}//end campaignRefusal()

	/**
	 * Whether OpenRegister can run a transition as the system (#4327).
	 *
	 * The OpenRegister constraint learniq declares still allows releases from
	 * before that method existed. Reflection, not method_exists(): the static
	 * analysers read the current OpenRegister and call the check redundant.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/course-evaluation-answering/spec.md#scenario-a-learner-answers-an-invitation
	 */
	protected function systemTransitionAvailable(): bool {
		return (new ReflectionClass($this->transitionEngine))->hasMethod('transitionAsSystem');
	}//end systemTransitionAvailable()

	/**
	 * Whether a campaign takes answers now.
	 *
	 * @param array             $campaign The campaign.
	 * @param DateTimeImmutable $now      The moment to judge by.
	 *
	 * @return bool
	 */
	private static function isOpen(array $campaign, DateTimeImmutable $now): bool {
		if (($campaign['lifecycle'] ?? '') !== 'open') {
			return false;
		}

		try {
			return new DateTimeImmutable((string)($campaign['closesAt'] ?? '')) > $now;
		} catch (Throwable) {
			return false;
		}
	}//end isOpen()

	/**
	 * Read one object as an array, or null when it is not there.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The object id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function read(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		try {
			$object = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: self::REGISTER, schema: $schema), _rbac: false);
		} catch (Throwable) {
			return null;
		}

		if ($object === null) {
			return null;
		}

		return self::toArray(value: $object);
	}//end read()

	/**
	 * Normalise an OpenRegister result to an array.
	 *
	 * @param mixed $value An entity or array.
	 *
	 * @return array<string, mixed>
	 */
	private static function toArray(mixed $value): array {
		return (new SerialisedRow())->asArray(object: $value);
	}//end toArray()
}//end class
