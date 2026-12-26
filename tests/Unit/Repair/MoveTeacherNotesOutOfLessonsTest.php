<?php

/**
 * Unit tests for MoveTeacherNotesOutOfLessons: teacher notes leave the lesson body for their own store.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://learniq.nl
 *
 * @spec openspec/specs/course-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Repair;

use OCA\Learniq\Repair\MoveTeacherNotesOutOfLessons;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\Learniq\Repair\MoveTeacherNotesOutOfLessons
 */
class MoveTeacherNotesOutOfLessonsTest extends TestCase {

	/**
	 * Objects the step saved, as [schema, object].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * A lesson with blocks A, a note N and B.
	 *
	 * @return array<string, mixed> The stored lesson.
	 */
	private static function lesson(): array {
		return [
			'id' => 'lesson-1',
			'tenant_id' => 'school-1',
			'title' => 'Breuken',
			'blocks' => [
				['blockId' => 'A', 'order' => 1, 'type' => 'text', 'text' => 'Uitleg'],
				['blockId' => 'N', 'order' => 2, 'type' => 'teacherNote', 'text' => 'Let op de noemer'],
				['blockId' => 'B', 'order' => 3, 'type' => 'text', 'text' => 'Oefening'],
			],
		];
	}//end lesson()

	/**
	 * The step over a register holding these lessons and notes.
	 *
	 * @param array<int, array<string, mixed>> $lessons      The stored lessons.
	 * @param array<int, array<string, mixed>> $notes        The stored notes.
	 * @param bool                             $lessonFails  Whether saving a lesson fails.
	 *
	 * @return MoveTeacherNotesOutOfLessons
	 */
	private function step(array $lessons, array $notes=[], bool $lessonFails=false): MoveTeacherNotesOutOfLessons {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($lessons, $notes): array {
				if ($config['filters']['schema'] === 'lesson') {
					return $lessons;
				}

				return $notes;
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options) use ($lessonFails): ObjectEntity {
				$schema = $options->target->schema;
				if ($schema === 'lesson' && $lessonFails === true) {
					throw new \RuntimeException('save refused');
				}

				$this->saved[] = [$schema, $object];
				return new ObjectEntity();
			}
		);

		return new MoveTeacherNotesOutOfLessons(
			objectService: $objects,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end step()

	/**
	 * Scenario: An imported lesson from before this change.
	 *
	 * @return void
	 */
	public function testALessonWithANoteKeepsItsLearnerBlocksAndGainsANote(): void {
		$this->step(lessons: [self::lesson()])->run($this->createMock(originalClassName: IOutput::class));

		self::assertCount(2, $this->saved);
		[$noteSchema, $note] = $this->saved[0];
		self::assertSame('lesson-teacher-note', $noteSchema);
		self::assertSame('N', $note['blockId']);
		self::assertSame('A', $note['afterBlockId']);
		self::assertSame(0, $note['position']);
		self::assertSame('Let op de noemer', $note['text']);
		self::assertSame('lesson-1', $note['lessonId']);
		self::assertSame('school-1', $note['tenant_id']);

		[$lessonSchema, $lesson] = $this->saved[1];
		self::assertSame('lesson', $lessonSchema);
		self::assertSame(['A', 'B'], array_column($lesson['blocks'], 'blockId'));
		self::assertSame('Breuken', $lesson['title']);
	}//end testALessonWithANoteKeepsItsLearnerBlocksAndGainsANote()

	/**
	 * Scenario: The upgrade runs again after a partial failure.
	 *
	 * @return void
	 */
	public function testARerunAfterAPartialFailureCreatesNoSecondNote(): void {
		$existing = [['blockId' => 'N', 'lessonId' => 'lesson-1']];
		$this->step(lessons: [self::lesson()], notes: $existing)->run($this->createMock(originalClassName: IOutput::class));

		self::assertSame(['lesson'], array_column($this->saved, 0), 'only the lesson is saved, no second note');
		self::assertSame(['A', 'B'], array_column($this->saved[0][1]['blocks'], 'blockId'));
	}//end testARerunAfterAPartialFailureCreatesNoSecondNote()

	/**
	 * A lesson that cannot be saved keeps its note blocks, so the next run can retry.
	 *
	 * @return void
	 */
	public function testALessonThatCannotBeSavedKeepsItsNoteBlocksForTheNextRun(): void {
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects(self::once())->method('info')->with(self::stringContains('1 note(s) moved, 1 lesson(s) left'));

		$this->step(lessons: [self::lesson()], lessonFails: true)->run($output);

		self::assertSame(['lesson-teacher-note'], array_column($this->saved, 0));
	}//end testALessonThatCannotBeSavedKeepsItsNoteBlocksForTheNextRun()

	/**
	 * A lesson without a note block is not saved at all.
	 *
	 * @return void
	 */
	public function testALessonWithoutNotesIsLeftAlone(): void {
		$plain = self::lesson();
		$plain['blocks'] = [['blockId' => 'A', 'order' => 1, 'type' => 'text', 'text' => 'Uitleg']];

		$this->step(lessons: [$plain])->run($this->createMock(originalClassName: IOutput::class));

		self::assertSame([], $this->saved);
	}//end testALessonWithoutNotesIsLeftAlone()
}//end class
