<?php

/**
 * Tests for TrainerSteps and TrainerStepTasks: a workplace trainer's open
 * steps as portal tasks (site-workplace-trainer-portal-design T5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Bpv
 *
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Bpv;

use OCA\Learniq\Bpv\TrainerStep;
use OCA\Learniq\Bpv\TrainerSteps;
use OCA\Learniq\Bpv\TrainerStepTasks;
use OCA\Learniq\Support\SerialisedRow;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskImport;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use OCA\OpenRegister\Service\Task\TaskTrigger;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Karin Smit trains Milan de Groot at Installatiebedrijf Van Dam.
 */
#[CoversClass(TrainerSteps::class)]
#[CoversClass(TrainerStepTasks::class)]
#[UsesClass(TrainerStep::class)]
#[UsesClass(SerialisedRow::class)]
final class TrainerStepTasksTest extends TestCase {

	private const PLACEMENT = 'ee030020-0000-4000-8000-000000000011';
	private const KARIN = 'ee030010-0000-4000-8000-000000000001';
	private const JOOST = 'ee030010-0000-4000-8000-000000000002';
	private const MILAN = 'ee030001-0000-4000-8000-000000000001';
	private const POK = 'ee030030-0000-4000-8000-000000000001';

	/**
	 * Rows by schema.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Tasks by key.
	 *
	 * @var array<string, array<int, Task>>
	 */
	private array $byKey = [];

	/**
	 * What was written to the task seam.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $writes = [];

	/**
	 * Whether the task seam throws.
	 *
	 * @var bool
	 */
	private bool $seamDown = false;

	/**
	 * Milan's placement with Karin, active, and their records.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rows = [
			'bpv-placement' => [[
				'id' => self::PLACEMENT,
				'learnerRef' => self::MILAN,
				'practicalTrainerId' => self::KARIN,
				'lifecycle' => 'active',
				'@self' => ['id' => self::PLACEMENT, 'organisation' => 'org-zuiddrecht'],
			]],
			'praktijkopleider' => [
				['id' => self::KARIN, 'givenName' => 'Karin', 'familyName' => 'Smit', 'portalSubjectRef' => 'subject-karin'],
				['id' => self::JOOST, 'givenName' => 'Joost', 'familyName' => 'Bos'],
			],
			'learner-profile' => [['id' => self::MILAN, 'givenName' => 'Milan', 'familyName' => 'de Groot']],
			'werkproces-assessment' => [],
			'praktijkovereenkomst' => [],
			'pok-signature' => [],
		];
		$this->byKey = [];
		$this->writes = [];
		$this->seamDown = false;
	}//end setUp()

	/**
	 * The step sync over the in-memory store and task seam.
	 *
	 * @return TrainerStepTasks
	 */
	private function tasks(): TrainerStepTasks {
		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(function (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
			self::assertFalse(condition: $_rbac);
			self::assertFalse(condition: $_multitenancy);
			$filters = $config['filters'];
			$rows = ($this->rows[$filters['schema']] ?? []);
			unset($filters['register'], $filters['schema']);

			return array_values(array_filter($rows, static function (array $row) use ($filters, $config): bool {
				if (isset($config['ids']) === true && in_array(($row['id'] ?? ''), $config['ids'], true) === false) {
					return false;
				}

				foreach ($filters as $key => $value) {
					if (($row[$key] ?? null) !== $value) {
						return false;
					}
				}

				return true;
			}));
		});

		$seam = $this->createMock(type: TaskServiceInterface::class);
		$seam->method('findByKey')->willReturnCallback(function (string $key): array {
			if ($this->seamDown === true) {
				throw new RuntimeException('task table gone');
			}

			return ($this->byKey[$key] ?? []);
		});
		$seam->method('importTask')->willReturnCallback(function (TaskImport $import): Task {
			$this->writes[] = ['verb' => 'import', 'data' => $import->data, 'actor' => $import->actor];
			$task = self::task('task-' . count($this->writes), 'active', (string)$import->data['assignee']);
			$this->byKey[(string)$import->data['taskKey']][] = $task;

			return $task;
		});
		$seam->method('completeWithAnswer')->willReturnCallback(function (string $uuid, TaskAnswer $answer, ?string $actor): Task {
			$this->writes[] = ['verb' => 'complete', 'uuid' => $uuid, 'outcome' => $answer->outcome, 'actor' => $actor];

			return self::task($uuid, 'completed');
		});
		$seam->method('terminateAsMoot')->willReturnCallback(function (string $uuid, TaskTrigger $trigger): Task {
			$this->writes[] = ['verb' => 'moot', 'uuid' => $uuid, 'source' => $trigger->source];

			return self::task($uuid, 'terminated');
		});

		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => 'nl:' . vsprintf($text, $parameters));
		$factory = $this->createMock(type: IFactory::class);
		$factory->method('findGenericLanguage')->willReturn('nl');
		$factory->method('get')->willReturn($l10n);

		return new TrainerStepTasks(objectService: $objects, tasks: $seam, l10nFactory: $factory, logger: new NullLogger());
	}//end tasks()

	/**
	 * A task built the way the real entity is: through its magic setters.
	 *
	 * @param string $uuid     The task uuid.
	 * @param string $state    The CMMN state.
	 * @param string $assignee Who performs it.
	 *
	 * @return Task
	 */
	private static function task(string $uuid, string $state, string $assignee = ''): Task {
		$task = new Task();
		$task->setUuid($uuid);
		$task->setState($state);
		$task->setAssignee($assignee);

		return $task;
	}//end task()

	/**
	 * The assessment key of a trainer on Milan's placement.
	 *
	 * @param string $trainer The trainer.
	 *
	 * @return string
	 */
	private static function assessmentKey(string $trainer = self::KARIN): string {
		return 'learniq:trainer-step:assessment:' . self::PLACEMENT . ':' . $trainer;
	}//end assessmentKey()

	/**
	 * An active placement without her assessment is a task for her portal
	 * account, about the placement, in the school's language.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-workplace-trainer-lands-on-what-is-waiting-for-her
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-an-assessment-to-write-is-a-task
	 */
	public function testAnAssessmentToWriteIsATask(): void {
		$this->tasks()->syncPlacement(self::PLACEMENT);

		self::assertCount(expectedCount: 1, haystack: $this->writes);
		$data = $this->writes[0]['data'];
		self::assertSame(expected: 'import', actual: $this->writes[0]['verb']);
		self::assertSame(expected: 'nl:Interim assessment of Milan de Groot', actual: $data['title']);
		self::assertSame(expected: 'party:subject-karin', actual: $data['assignee']);
		self::assertSame(expected: 'external', actual: $data['performerType']);
		self::assertSame(expected: 'active', actual: $data['state']);
		self::assertSame(expected: self::assessmentKey(), actual: $data['taskKey']);
		self::assertSame(expected: self::PLACEMENT, actual: $data['objectUuid']);
		self::assertSame(expected: 'learniq', actual: $data['appId']);
		self::assertSame(expected: 'org-zuiddrecht', actual: $data['organisation']);
		self::assertSame(expected: 'assessment', actual: $data['metadata']['trainerStep']);
	}//end testAnAssessmentToWriteIsATask()

	/**
	 * A step is raised once: a second sync, or a sync after she finished it,
	 * asks nothing again.
	 *
	 * @return void
	 */
	public function testAStepIsRaisedOnce(): void {
		$this->tasks()->syncPlacement(self::PLACEMENT);
		$this->tasks()->syncPlacement(self::PLACEMENT);
		self::assertCount(expectedCount: 1, haystack: $this->writes);

		$this->byKey[self::assessmentKey()] = [self::task('task-old', 'completed', 'party:subject-karin')];
		$this->writes = [];
		$this->tasks()->syncPlacement(self::PLACEMENT);
		self::assertSame(expected: [], actual: $this->writes);
	}//end testAStepIsRaisedOnce()

	/**
	 * Her submitted assessment completes the open task as her.
	 *
	 * @return void
	 */
	public function testHerSubmittedAssessmentCompletesTheTask(): void {
		$this->byKey[self::assessmentKey()] = [self::task('task-1', 'active', 'party:subject-karin')];
		$this->rows['werkproces-assessment'] = [
			['id' => 'a0', 'bpvPlacementId' => self::PLACEMENT, 'assessorId' => self::KARIN, 'lifecycle' => 'draft'],
		];

		$this->tasks()->syncPlacement(self::PLACEMENT);
		self::assertSame(expected: [], actual: $this->writes, message: 'a draft is not written yet');

		$this->rows['werkproces-assessment'][] = [
			'id'             => 'a1',
			'bpvPlacementId' => self::PLACEMENT,
			'assessorId'     => self::KARIN,
			'lifecycle'      => 'submitted',
		];
		$this->tasks()->syncPlacement(self::PLACEMENT);

		$completed = [['verb' => 'complete', 'uuid' => 'task-1', 'outcome' => 'done', 'actor' => 'party:subject-karin']];
		self::assertSame(expected: $completed, actual: $this->writes);
	}//end testHerSubmittedAssessmentCompletesTheTask()

	/**
	 * A placement that ended before she assessed closes the task as moot.
	 *
	 * @return void
	 */
	public function testAnEndedPlacementClosesTheTask(): void {
		$this->byKey[self::assessmentKey()] = [self::task('task-1', 'active', 'party:subject-karin')];
		$this->rows['bpv-placement'][0]['lifecycle'] = 'terminated';

		$this->tasks()->syncPlacement(self::PLACEMENT);

		self::assertSame(expected: [['verb' => 'moot', 'uuid' => 'task-1', 'source' => 'learniq']], actual: $this->writes);
	}//end testAnEndedPlacementClosesTheTask()

	/**
	 * An agreement waiting for her signature is a task, done once she signed
	 * that version; a new version asks again.
	 *
	 * @return void
	 */
	public function testAnAgreementToSignIsATaskUntilSheSigned(): void {
		$this->rows['werkproces-assessment'] = [
			['id' => 'a1', 'bpvPlacementId' => self::PLACEMENT, 'assessorId' => self::KARIN, 'lifecycle' => 'confirmed'],
		];
		$this->rows['praktijkovereenkomst'] = [
			['id' => self::POK, 'bpvPlacementId' => self::PLACEMENT, 'version' => 2, 'lifecycle' => 'pending-signatures'],
		];
		$this->rows['pok-signature'] = [
			['id' => 's1', 'subjectId' => self::POK, 'subjectVersion' => 1, 'signerRole' => 'praktijkopleider'],
			['id' => 's2', 'subjectId' => self::POK, 'subjectVersion' => 2, 'signerRole' => 'student'],
		];

		$this->tasks()->syncPlacement(self::PLACEMENT);

		self::assertCount(expectedCount: 1, haystack: $this->writes);
		self::assertSame(expected: 'nl:Sign the placement agreement of Milan de Groot', actual: $this->writes[0]['data']['title']);
		self::assertSame(expected: 'learniq:trainer-step:agreement:' . self::POK . ':v2:' . self::KARIN, actual: $this->writes[0]['data']['taskKey']);
		self::assertSame(expected: self::POK, actual: $this->writes[0]['data']['objectUuid']);

		$this->rows['pok-signature'][] = ['id' => 's3', 'subjectId' => self::POK, 'subjectVersion' => 2, 'signerRole' => 'praktijkopleider'];
		$this->writes = [];
		$this->tasks()->syncAgreement(self::POK);

		$completed = [['verb' => 'complete', 'uuid' => 'task-1', 'outcome' => 'done', 'actor' => 'party:subject-karin']];
		self::assertSame(expected: $completed, actual: $this->writes);
	}//end testAnAgreementToSignIsATaskUntilSheSigned()

	/**
	 * A trainer without a portal account gets no task; once it is
	 * remembered, syncing her placements raises it.
	 *
	 * @return void
	 */
	public function testWithoutAPortalAccountNothingIsRaisedUntilSheIsInvited(): void {
		unset($this->rows['praktijkopleider'][0]['portalSubjectRef']);
		$this->tasks()->syncPlacement(self::PLACEMENT);
		self::assertSame(expected: [], actual: $this->writes);

		$this->rows['praktijkopleider'][0]['portalSubjectRef'] = 'subject-karin';
		$this->tasks()->syncTrainer(self::KARIN);
		self::assertCount(expectedCount: 1, haystack: $this->writes);
		self::assertSame(expected: 'party:subject-karin', actual: $this->writes[0]['data']['assignee']);
	}//end testWithoutAPortalAccountNothingIsRaisedUntilSheIsInvited()

	/**
	 * When the placement changes trainer, the former trainer's open task is
	 * closed and the new trainer's is raised for her account.
	 *
	 * @return void
	 */
	public function testAnotherTrainerTakesOver(): void {
		$this->byKey[self::assessmentKey()] = [self::task('task-karin', 'active', 'party:subject-karin')];
		$this->rows['bpv-placement'][0]['practicalTrainerId'] = self::JOOST;
		$this->rows['praktijkopleider'][1]['portalSubjectRef'] = 'subject-joost';

		$this->tasks()->syncPlacement(self::PLACEMENT, self::KARIN);

		self::assertSame(expected: ['verb' => 'moot', 'uuid' => 'task-karin', 'source' => 'learniq'], actual: $this->writes[0]);
		self::assertSame(expected: 'party:subject-joost', actual: $this->writes[1]['data']['assignee']);
		self::assertSame(expected: self::assessmentKey(trainer: self::JOOST), actual: $this->writes[1]['data']['taskKey']);
	}//end testAnotherTrainerTakesOver()

	/**
	 * A student without a known name reads as "your student"; an unknown
	 * placement or agreement, and a seam that is down, write nothing and
	 * never throw.
	 *
	 * @return void
	 */
	public function testMissingRecordsAndADownSeamAreQuiet(): void {
		$this->rows['learner-profile'] = [];
		$this->tasks()->syncPlacement(self::PLACEMENT);
		self::assertSame(expected: 'nl:Interim assessment of nl:your student', actual: $this->writes[0]['data']['title']);

		$this->writes = [];
		$this->tasks()->syncPlacement('ghost');
		$this->tasks()->syncAgreement('ghost');
		$this->tasks()->syncTrainer('  ');
		self::assertSame(expected: [], actual: $this->writes);

		$this->byKey = [];
		$this->seamDown = true;
		$this->tasks()->syncPlacement(self::PLACEMENT);
		self::assertSame(expected: [], actual: $this->writes);
	}//end testMissingRecordsAndADownSeamAreQuiet()

	/**
	 * Steps are derived from the facts alone.
	 *
	 * @return void
	 */
	public function testTheStepsFollowTheFacts(): void {
		$steps = new TrainerSteps(trainerId: 't1');
		$placement = ['id' => 'p1', 'lifecycle' => 'confirmed'];

		$before = $steps->forPlacement(placement: $placement, written: []);
		$states = array_map(static fn (TrainerStep $step): string => $step->state, $before);
		self::assertSame(expected: [TrainerStep::MOOT], actual: $states, message: 'not active yet: nothing to assess');

		$someoneElse = $steps->forPlacement(
			placement: ['id' => 'p1', 'lifecycle' => 'active'],
						written: ['assessments' => [['assessorId' => 't2', 'lifecycle' => 'submitted']]]
		);
		self::assertSame(expected: TrainerStep::OPEN, actual: $someoneElse[0]->state, message: "another trainer's assessment is not hers");

		$draftAgreement = $steps->forPlacement(
			placement: $placement,
						written: ['agreements' => [['id' => 'k1', 'version' => 1, 'lifecycle' => 'draft']]]
		);
		self::assertSame(expected: TrainerStep::MOOT, actual: $draftAgreement[1]->state);
		self::assertSame(expected: 'k1', actual: $draftAgreement[1]->subject);

		$moot = $steps->mootFor(placement: $placement, agreements: [['id' => 'k1', 'version' => 1]]);
		self::assertSame(expected: [TrainerStep::MOOT, TrainerStep::MOOT], actual: array_map(static fn (TrainerStep $step): string => $step->state, $moot));
		self::assertSame(expected: 'learniq:trainer-step:agreement:k1:v1:t1', actual: $moot[1]->key);
	}//end testTheStepsFollowTheFacts()

	/**
	 * A placement whose trainer is cleared closes the former trainer's task
	 * and raises nothing; a placement without a uuid is not read at all.
	 *
	 * @return void
	 */
	public function testAClearedTrainerOnlyClosesTheFormerTask(): void {
		$this->byKey[self::assessmentKey()] = [self::task('task-karin', 'active', 'party:subject-karin')];
		$this->rows['bpv-placement'][0]['practicalTrainerId'] = '  ';

		$this->tasks()->syncPlacement(self::PLACEMENT, self::KARIN);
		self::assertSame(expected: [['verb' => 'moot', 'uuid' => 'task-karin', 'source' => 'learniq']], actual: $this->writes);

		$this->writes = [];
		$this->rows['bpv-placement'][] = ['practicalTrainerId' => self::KARIN, 'lifecycle' => 'active'];
		$this->tasks()->syncPlacement('');
		self::assertSame(expected: [], actual: $this->writes);
	}//end testAClearedTrainerOnlyClosesTheFormerTask()

	/**
	 * No signature is looked up for an agreement without a uuid, so one waiting
	 * for signatures stays a step to sign.
	 *
	 * @return void
	 */
	public function testAnAgreementWithoutAUuidHasNoSignatures(): void {
		$this->rows['werkproces-assessment'] = [
			['id' => 'a1', 'bpvPlacementId' => self::PLACEMENT, 'assessorId' => self::KARIN, 'lifecycle' => 'confirmed'],
		];
		$this->rows['praktijkovereenkomst'] = [
			['bpvPlacementId' => self::PLACEMENT, 'version' => 1, 'lifecycle' => 'pending-signatures'],
		];
		$this->rows['pok-signature'] = [
			['id' => 's1', 'subjectId' => '', 'subjectVersion' => 1, 'signerRole' => 'praktijkopleider'],
		];

		$this->tasks()->syncPlacement(self::PLACEMENT);

		self::assertCount(expectedCount: 1, haystack: $this->writes);
		self::assertSame(expected: 'learniq:trainer-step:agreement::v1:' . self::KARIN, actual: $this->writes[0]['data']['taskKey']);
	}//end testAnAgreementWithoutAUuidHasNoSignatures()
}//end class
