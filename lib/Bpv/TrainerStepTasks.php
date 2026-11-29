<?php

/**
 * Learniq Trainer Step Tasks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A workplace trainer's open steps are portal tasks (design "Open steps"):
 * when a step opens (a placement goes active without her assessment, an
 * agreement waits for her signature) learniq raises an OpenRegister task for
 * her portal account, `party:<subjectRef>`, which portaliq lists first on
 * `/mijn`; when she took the step learniq completes it as her, and when it is
 * no longer asked of her it is closed as moot. Each step has a stable task
 * key, so it is raised once.
 *
 * A trainer without a remembered portal account (`portalSubjectRef`, written
 * when she is invited) gets no task; her next save after the invitation
 * raises it.
 *
 * @category Bpv
 * @package  OCA\Learniq\Bpv
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/site-workplace-trainer-portal-design/tasks.md#task-T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Bpv;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Support\SerialisedRow;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskImport;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCA\OpenRegister\Service\Task\TaskTrigger;
use OCP\IL10N;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Raises, completes and closes a trainer's portal tasks for one placement.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The task seam's value objects
 * (TaskImport, TaskAnswer, TaskTrigger, Task) are the contract itself.
 *
 * @spec openspec/changes/site-workplace-trainer-portal-design/tasks.md#task-T5
 */
class TrainerStepTasks {

	/**
	 * The register.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The party prefix OpenRegister compares, whole, to a portal subject.
	 */
	private const PARTY_PREFIX = 'party:';

	/**
	 * Works out the steps.
	 *
	 * @var TrainerSteps
	 */
	private readonly TrainerSteps $steps;

	/**
	 * Constructor.
	 *
	 * @param ObjectService        $objectService Reads the placement and what was written about it.
	 * @param TaskServiceInterface $tasks         OpenRegister's task lifecycle.
	 * @param IFactory             $l10nFactory   The instance's language for the task texts.
	 * @param LoggerInterface      $logger        Reports a step that could not be written.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly TaskServiceInterface $tasks,
		private readonly IFactory $l10nFactory,
		private readonly LoggerInterface $logger,
	) {
		$this->steps = new TrainerSteps();
	}//end __construct()

	/**
	 * Bring the trainer tasks of one placement in line with its facts; a
	 * former trainer's open tasks are closed.
	 *
	 * @param string $placementId     The placement uuid.
	 * @param string $formerTrainerId The trainer before this write, when it changed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
	 */
	public function syncPlacement(string $placementId, string $formerTrainerId=''): void {
		$placement = $this->one(schema: 'bpv-placement', id: $placementId);
		if ($placement === null) {
			return;
		}

		$agreements = $this->rows(schema: 'praktijkovereenkomst', filters: ['bpvPlacementId' => $placementId]);
		$trainerId  = trim((string)($placement['practicalTrainerId'] ?? ''));
		$formerTrainerId = trim($formerTrainerId);
		if ($formerTrainerId !== '' && $formerTrainerId !== $trainerId) {
			$this->apply(steps: $this->steps->mootFor(placement: $placement, trainerId: $formerTrainerId, agreements: $agreements), context: []);
		}

		if ($trainerId === '') {
			return;
		}

		$steps = $this->steps->forPlacement(
			placement: $placement,
			trainerId: $trainerId,
			written: [
				'assessments' => $this->rows(schema: 'werkproces-assessment', filters: ['bpvPlacementId' => $placementId]),
				'agreements'  => $agreements,
				'signatures'  => $this->signaturesOf(agreements: $agreements),
			]
		);
		$this->apply(steps: $steps, context: $this->context(placement: $placement, trainerId: $trainerId));
	}//end syncPlacement()

	/**
	 * Sync the placement an agreement belongs to.
	 *
	 * @param string $agreementId The agreement uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/tasks.md#task-T5
	 */
	public function syncAgreement(string $agreementId): void {
		$agreement   = $this->one(schema: 'praktijkovereenkomst', id: $agreementId);
		$placementId = trim((string)($agreement['bpvPlacementId'] ?? ''));
		if ($placementId !== '') {
			$this->syncPlacement(placementId: $placementId);
		}
	}//end syncAgreement()

	/**
	 * Sync every placement of a trainer, as when her portal account is first
	 * remembered.
	 *
	 * @param string $trainerId The trainer uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/site-workplace-trainer-portal-design/tasks.md#task-T5
	 */
	public function syncTrainer(string $trainerId): void {
		$trainerId = trim($trainerId);
		if ($trainerId === '') {
			return;
		}

		foreach ($this->rows(schema: 'bpv-placement', filters: ['practicalTrainerId' => $trainerId]) as $placement) {
			$placementId = self::idOf(row: $placement);
			if ($placementId !== '') {
				$this->syncPlacement(placementId: $placementId);
			}
		}
	}//end syncTrainer()

	/**
	 * What a raised task needs to know: her portal party, the student's name
	 * and the placement's organisation.
	 *
	 * @param array<string, mixed> $placement The placement row.
	 * @param string               $trainerId The trainer.
	 *
	 * @return array{party: string, learner: string, organisation: string}
	 */
	private function context(array $placement, string $trainerId): array {
		$trainer    = $this->one(schema: 'praktijkopleider', id: $trainerId);
		$subjectRef = trim((string)($trainer['portalSubjectRef'] ?? ''));
		$party      = '';
		if ($subjectRef !== '') {
			$party = self::PARTY_PREFIX . $subjectRef;
		}

		$learner = $this->one(schema: 'learner-profile', id: trim((string)($placement['learnerRef'] ?? '')));
		$name    = trim(((string)($learner['givenName'] ?? '')) . ' ' . ((string)($learner['familyName'] ?? '')));

		return [
			'party' => $party,
			'learner' => $name,
			'organisation' => trim((string)($placement['@self']['organisation'] ?? '')),
		];
	}//end context()

	/**
	 * Write each step onto its task; a step that fails is logged and the
	 * others still go.
	 *
	 * @param array<int, TrainerStep> $steps   The steps.
	 * @param array<string, string>   $context The raise context; empty raises nothing.
	 *
	 * @return void
	 */
	private function apply(array $steps, array $context): void {
		foreach ($steps as $step) {
			try {
				$this->applyOne(step: $step, context: $context);
			} catch (Throwable $exception) {
				$this->logger->warning(
					'[TrainerStepTasks] Could not write trainer step {key}: {msg}',
					['key' => $step->key, 'msg' => $exception->getMessage()]
				);
			}
		}
	}//end apply()

	/**
	 * Raise an open step once, complete a done one, close a moot one.
	 *
	 * @param TrainerStep           $step    The step.
	 * @param array<string, string> $context The raise context.
	 *
	 * @return void
	 */
	private function applyOne(TrainerStep $step, array $context): void {
		$existing = $this->tasks->findByKey(key: $step->key);
		$open     = self::openOf(tasks: $existing);

		if ($step->state === TrainerStep::OPEN) {
			// A task once raised counts as raised, done or not: never ask twice.
			if ($existing === [] && ($context['party'] ?? '') !== '') {
				$this->tasks->importTask(import: new TaskImport(data: $this->taskData(step: $step, context: $context), actor: null));
			}

			return;
		}

		if ($open === null) {
			return;
		}

		if ($step->state === TrainerStep::DONE) {
			$this->tasks->completeWithAnswer(uuid: (string)$open->getUuid(), answer: new TaskAnswer(outcome: 'done'), actor: $open->getAssignee());
			return;
		}

		$this->tasks->terminateAsMoot(
			uuid: (string)$open->getUuid(),
			trigger: new TaskTrigger(source: AppIdentity::APP_ID, reason: 'The step is no longer asked of this trainer.')
		);
	}//end applyOne()

	/**
	 * The fields of a new trainer task: external, assigned to her party,
	 * about the placement or the agreement.
	 *
	 * @param TrainerStep           $step    The step.
	 * @param array<string, string> $context The raise context.
	 *
	 * @return array<string, mixed>
	 */
	private function taskData(TrainerStep $step, array $context): array {
		$l10n = $this->l10n();
		$name = ($context['learner'] ?? '');
		if ($name === '') {
			$name = $l10n->t('your student');
		}

		$title       = $l10n->t('Interim assessment of %s', [$name]);
		$description = $l10n->t('Assess the work processes of this placement.');
		if ($step->kind === TrainerStep::AGREEMENT) {
			$title       = $l10n->t('Sign the placement agreement of %s', [$name]);
			$description = $l10n->t('The placement agreement waits for your signature.');
		}

		$data = [
			'title' => $title,
			'description' => $description,
			'state' => 'active',
			'performerType' => 'external',
			'priority' => 'normal',
			'assignee' => $context['party'],
			'appId' => AppIdentity::APP_ID,
			'taskKey' => $step->key,
			'objectUuid' => $step->subject,
			'metadata' => ['trainerStep' => $step->kind, 'partyReference' => $context['party']],
		];
		if (($context['organisation'] ?? '') !== '') {
			$data['organisation'] = $context['organisation'];
		}

		return $data;
	}//end taskData()

	/**
	 * The instance's language: the task is read by the trainer on the portal,
	 * never in the language of whoever's write raised it.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		return $this->l10nFactory->get(AppIdentity::APP_ID, $this->l10nFactory->findGenericLanguage(AppIdentity::APP_ID));
	}//end l10n()

	/**
	 * The signatures on these agreements.
	 *
	 * @param array<int, array<string, mixed>> $agreements The agreements.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function signaturesOf(array $agreements): array {
		$signatures = [];
		foreach ($agreements as $agreement) {
			$agreementId = self::idOf(row: $agreement);
			if ($agreementId === '') {
				continue;
			}

			$signatures = array_merge($signatures, $this->rows(schema: 'pok-signature', filters: ['subjectId' => $agreementId]));
		}

		return $signatures;
	}//end signaturesOf()

	/**
	 * One row by uuid, or null.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function one(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		foreach ($this->read(config: ['filters' => ['register' => self::REGISTER, 'schema' => $schema], 'ids' => [$id], 'limit' => 1]) as $row) {
			if (self::idOf(row: $row) === $id) {
				return $row;
			}
		}

		return null;
	}//end one()

	/**
	 * The rows of a schema matching these filters.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Field filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, array $filters): array {
		return $this->read(config: ['filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters), 'limit' => 500]);
	}//end rows()

	/**
	 * Read objects as rows, outside the caller's access rules: the step is
	 * the school's fact, whoever's write moved it.
	 *
	 * @param array<string, mixed> $config The findAll config.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function read(array $config): array {
		$rows = [];
		foreach ($this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false) as $object) {
			$row = (new SerialisedRow())->asArray(object: $object);
			if ($row !== []) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end read()

	/**
	 * The first open task, or null.
	 *
	 * @param array<int, Task> $tasks The tasks of one key.
	 *
	 * @return Task|null
	 */
	private static function openOf(array $tasks): ?Task {
		foreach ($tasks as $task) {
			if ($task->isInTerminalState() === false) {
				return $task;
			}
		}

		return null;
	}//end openOf()

	/**
	 * A row's uuid: `id`, else `@self.id`, else `uuid`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private static function idOf(array $row): string {
		return trim((string)($row['id'] ?? ($row['@self']['id'] ?? ($row['uuid'] ?? ''))));
	}//end idOf()
}//end class
