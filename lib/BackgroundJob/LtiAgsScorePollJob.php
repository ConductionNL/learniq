<?php

/**
 * Learniq LTI AGS Score Poll Job
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Background job that pulls pending `nl.conduction.lti.ags.score.received`
 * CloudEvent messages from OpenConnector's `events-cloudevents` pull surface
 * for the learniq-owned `event_subscription`, and creates a concept
 * `GradeEntry` per score — mirroring the exact shape
 * `GradeRollupHandler::handleAssessmentResultGraded()` already produces for
 * `sourceKind=assessment-result`. See design.md D2 (pull, not push) and D4
 * (idempotency via `(ltiToolPlacementId, ltiAgsResultId)`).
 *
 * Cursor + subscription bookkeeping (design.md D2/task 4.1 — documented
 * choice): both are `IAppConfig` values, not a tracking OpenRegister object.
 * A cron-cursor is single-writer (only this job ever advances it) and has no
 * audit/query need of its own, so a config scalar is the simplest correct
 * choice — the same reasoning `DataExchangeRunHandler::OPENCONNECTOR_TOKEN_KEY`
 * already applies to its own single-writer config value.
 *   - `lti_ags_subscription_id` — the learniq-owned `event_subscription`
 *     UUID on OpenConnector (task 5.1 admin bootstrap). Empty = not yet
 *     bootstrapped; the job no-ops (not an error).
 *   - `lti_ags_pull_cursor` — the last-seen `event_message` UUID, advanced
 *     once per completed sweep.
 *
 * Auth note (deviation from design.md, documented — verified against
 * OpenConnector HEAD): design.md assumed this call could reuse the same
 * bearer-token-only shape as `DataExchangeRunHandler::callOpenConnector()`.
 * At HEAD, OpenConnector's `EventsController::pull()` requires an
 * authenticated Nextcloud user (`IUserSession::getUser()`) plus
 * `ActionAuthService::requireAction($user, 'event.pull')` group
 * authorization — there is no bearer/IAppConfig-token check on that route
 * (lib/Controller/EventsController.php:375-409 in the openconnector-dev
 * repo). A bare `Authorization: Bearer` header does not authenticate an NC
 * session. This job therefore sends HTTP Basic auth instead: a configured
 * NC username (`openconnector_api_user`, new config key — an app-password
 * grants a real session for that request) plus the SAME
 * `openconnector_api_token` value reused as the app-password, per task
 * 2.1/2.1's "do not add a second token" instruction (only a companion
 * username is added, not a second secret). The configured user must belong
 * to a group authorized for the `event.pull` action on OpenConnector.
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
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.1
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/specs/grading/spec.md#scenario-an-lti-ags-score-creates-a-traceable-concept-gradeentry
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/specs/grading/spec.md#scenario-a-redelivered-ags-message-does-not-create-a-duplicate-gradeentry
 */

declare(strict_types=1);

namespace OCA\Learniq\BackgroundJob;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\LtiAgsPullClientInterface;
use OCA\Learniq\Support\ObjectRow;
use OCA\Learniq\Support\SavesInSchema;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Polls OpenConnector for pending AGS score CloudEvents and bridges them into
 * concept GradeEntry rows.
 *
 * @psalm-api
 *
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.1
 */
class LtiAgsScorePollJob extends TimedJob {

	use SavesInSchema;

	/**
	 * Default sweep interval in seconds (5 minutes) — matches OpenConnector's
	 * own EventRetryJob cadence (design.md D2).
	 *
	 * @var integer
	 */
	private const DEFAULT_INTERVAL = 300;

	private const LEARNIQ_REGISTER = 'learniq';
	private const GRADE_ENTRY_SCHEMA = 'grade-entry';

	/**
	 * App-config key for the learniq-owned `event_subscription` UUID.
	 *
	 * @var string
	 */
	private const SUBSCRIPTION_ID_KEY = 'lti_ags_subscription_id';

	/**
	 * App-config key for the last-seen `event_message` cursor.
	 *
	 * @var string
	 */
	private const PULL_CURSOR_KEY = 'lti_ags_pull_cursor';

	/**
	 * Turns one OpenRegister result into a plain array.
	 *
	 * @var ObjectRow
	 */
	private readonly ObjectRow $objectRow;

	/**
	 * Turns a pulled message into the GradeEntry it asks for.
	 *
	 * @var LtiAgsGradeEntryResolver
	 */
	private readonly LtiAgsGradeEntryResolver $gradeEntries;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time Time factory for job scheduling.
	 * @param ObjectService $objectService OR object access service.
	 * @param LtiAgsPullClientInterface $pullClient OpenConnector AGS pull transport.
	 * @param IAppConfig $appConfig NC app config for subscription/cursor lookup.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ObjectService $objectService,
		private readonly LtiAgsPullClientInterface $pullClient,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);

		$this->setInterval(seconds: self::DEFAULT_INTERVAL);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(allow: false);
		$this->objectRow = new ObjectRow();
		$this->gradeEntries = new LtiAgsGradeEntryResolver(objectService: $objectService, logger: $logger);

	}//end __construct()

	/**
	 * Execute one pull sweep.
	 *
	 * A single poisoned message must never wedge the cron pipeline (task
	 * 4.6) — any exception while processing one message is caught and
	 * logged, never rethrown.
	 *
	 * @param mixed $argument Task arguments (not used).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.1
	 */
	#[\Override]
	public function run(mixed $argument): void {
		$subscriptionId = $this->appConfig->getValueString(app: AppIdentity::APP_ID, key: self::SUBSCRIPTION_ID_KEY, default: '');
		if ($subscriptionId === '') {
			// Not yet bootstrapped (task 5.1) — no-op, not an error.
			$this->logger->debug('[LtiAgsScorePollJob] No lti_ags_subscription_id configured; skipping sweep.');
			return;
		}

		$cursor = $this->appConfig->getValueString(app: AppIdentity::APP_ID, key: self::PULL_CURSOR_KEY, default: '');
		$pulled = $this->pullClient->pull(subscriptionId: $subscriptionId, cursor: $cursor);
		if ($pulled === null) {
			// Logged inside the pull client; one failed sweep does not wedge the cron schedule.
			return;
		}

		$messages = $pulled['messages'];
		$tally = $this->processMessages(messages: $messages);
		$this->storeCursor(newCursor: ($pulled['cursor'] ?? null));

		$this->logger->info(
			'[LtiAgsScorePollJob] Sweep complete. pulled={pulled}, created={created}, skipped={skipped}.',
			['pulled' => count($messages), 'created' => $tally['created'], 'skipped' => $tally['skipped']]
		);

	}//end run()

	/**
	 * Process each pulled message; a message that throws is logged and does not stop the sweep.
	 *
	 * @param iterable<mixed> $messages The pulled event_message rows.
	 *
	 * @return array{created:int,skipped:int} How many GradeEntries were created and how many messages skipped.
	 */
	private function processMessages(iterable $messages): array {
		$created = 0;
		$skipped = 0;
		foreach ($messages as $message) {
			try {
				$accepted = $this->processMessage(message: $this->toArray(row: $message));
				if ($accepted === true) {
					$created++;
				}

				if ($accepted === false) {
					$skipped++;
				}
			} catch (Throwable $exception) {
				// Task 4.6: one malformed message must not wedge the sweep.
				$this->logger->error(
					'[LtiAgsScorePollJob] Failed to process a pulled AGS message: {msg}',
					['msg' => $exception->getMessage()]
				);
			}
		}//end foreach

		return ['created' => $created, 'skipped' => $skipped];
	}//end processMessages()

	/**
	 * Remember the pull cursor the sweep ended on, when it gave a non-empty one.
	 *
	 * @param mixed $newCursor The cursor the pull returned.
	 *
	 * @return void
	 */
	private function storeCursor(mixed $newCursor): void {
		if (is_string($newCursor) === true && $newCursor !== '') {
			$this->appConfig->setValueString(app: AppIdentity::APP_ID, key: self::PULL_CURSOR_KEY, value: $newCursor);
		}
	}//end storeCursor()

	/**
	 * Process one pulled `event_message` row.
	 *
	 * Resolves the `LtiToolPlacement` by `openconnectorDeploymentId`, skips
	 * (logs, does not throw) an orphaned message whose deployment matches no
	 * placement (task 4.2), checks the `(ltiToolPlacementId, ltiAgsResultId)`
	 * idempotency pair (task 4.3), and creates the concept `GradeEntry`
	 * (task 4.4).
	 *
	 * @param array<string,mixed> $message The pulled event_message row.
	 *
	 * @return bool True when a GradeEntry was created; false when the message was skipped.
	 *
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.2
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.3
	 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.4
	 * @spec openspec/specs/course-management/spec.md#requirement-a-returned-grade-lands-on-the-placement-that-launched-it
	 */
	private function processMessage(array $message): bool {
		$entry = $this->gradeEntries->gradeEntryForMessage(message: $message);
		if ($entry === null) {
			return false;
		}

		// System context: the job runs without a user, as cron does, and a
		// GradeEntry may only be created by teaching staff. Which grade is
		// written is decided before this point (placement, line item,
		// learner), not by the caller's rights.
		$this->storeInSchemaAsSystem(
			object: $entry,
			register: self::LEARNIQ_REGISTER,
			schema: self::GRADE_ENTRY_SCHEMA
		);

		return true;
	}//end processMessage()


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
