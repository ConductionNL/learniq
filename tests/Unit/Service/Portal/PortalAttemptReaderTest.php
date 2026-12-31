<?php

/**
 * The reads of a portal attempt: one row by uuid, or the pupil's rows, always through the
 * learniq register with the pupil's own filters.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/assessment/spec.md#requirement-a-portal-attempt-follows-every-test-rule-inside-the-endpoints
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use JsonSerializable;
use OCA\Learniq\Service\Portal\PortalAttemptReader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Tests the portal attempt reads.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-a-portal-attempt-follows-every-test-rule-inside-the-endpoints
 */
#[CoversClass(PortalAttemptReader::class)]
class PortalAttemptReaderTest extends TestCase {

	/**
	 * The options of the last find() call.
	 *
	 * @var ObjectFindOptions|null
	 */
	private ?ObjectFindOptions $options = null;

	/**
	 * The config of the last findAll() call.
	 *
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * A reader over a store that answers the given find result and list rows.
	 *
	 * @param ObjectEntity|null $found The object find() answers; null makes it throw DoesNotExist.
	 * @param array<int, mixed>     $rows  What findAll() answers.
	 *
	 * @return PortalAttemptReader
	 */
	private function reader(?ObjectEntity $found=null, array $rows=[]): PortalAttemptReader {
		$objects = $this->createStub(type: ObjectService::class);
		$objects->method(constraint: 'find')->willReturnCallback(
			callback: function (mixed ...$arguments) use ($found): ObjectEntity {
				$this->options = ($arguments['options'] ?? $arguments[1] ?? null);
				if ($found === null) {
					throw new DoesNotExistException('gone');
				}

				return $found;
			}
		);
		$objects->method(constraint: 'findAll')->willReturnCallback(
			callback: function (mixed ...$arguments) use ($rows): array {
				$this->config = ($arguments['config'] ?? $arguments[0] ?? []);
				return $rows;
			}
		);

		return new PortalAttemptReader(objectService: $objects);
	}//end reader()

	/**
	 * A store entity that serialises to the given row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = $this->createStub(type: ObjectEntity::class);
		$entity->method(constraint: 'jsonSerialize')->willReturn(value: $row);

		return $entity;
	}//end entity()

	/**
	 * A stored object that serialises to the given row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return JsonSerializable
	 */
	private static function stored(array $row): JsonSerializable {
		return new class ($row) implements JsonSerializable {

			/**
			 * @param array<string, mixed> $row The row.
			 */
			public function __construct(private readonly array $row) {
			}//end __construct()

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->row;
			}//end jsonSerialize()
		};
	}//end stored()

	/**
	 * Each single read asks the learniq register for its own schema, raw.
	 *
	 * @return void
	 */
	public function testEachSingleReadAsksItsOwnSchemaRaw(): void {
		$reads = [
			'exam'       => 'exam',
			'attempt'    => 'assessment-result',
			'item'       => 'item',
			'gradeEntry' => 'grade-entry',
		];
		foreach ($reads as $method => $schema) {
			$reader = $this->reader(found: $this->entity(row: ['id' => 'x1', 'for' => $method]));

			$this->assertSame(expected: ['id' => 'x1', 'for' => $method], actual: $reader->$method('x1'), message: $method);
			$this->assertSame(expected: 'learniq', actual: $this->options?->register, message: $method);
			$this->assertSame(expected: $schema, actual: $this->options?->schema, message: $method);
			$this->assertFalse(condition: $this->options?->render, message: $method);
		}
	}//end testEachSingleReadAsksItsOwnSchemaRaw()

	/**
	 * A missing object and an empty id both read as null, and an empty id reads nothing.
	 *
	 * @return void
	 */
	public function testAMissingObjectOrAnEmptyIdIsNull(): void {
		$this->assertNull(actual: $this->reader()->exam('missing'));
		$this->assertNotNull(actual: $this->options);

		$this->options = null;
		$this->assertNull(actual: $this->reader()->attempt(''));
		$this->assertNull(actual: $this->options);
	}//end testAMissingObjectOrAnEmptyIdIsNull()

	/**
	 * The list reads filter by the pupil (or the course or cohort) inside the learniq register.
	 *
	 * @return void
	 */
	public function testTheListReadsFilterByThePupil(): void {
		$reader = $this->reader();
		$cases  = [
			['attemptsFor', ['exam-1', 'pupil-1'], 'assessment-result', ['assessmentId' => 'exam-1', 'learnerId' => 'pupil-1']],
			['enrolments', ['pupil-1'], 'enrolment', ['learnerId' => 'pupil-1']],
			['publishedExams', ['courseId', 'c-1'], 'exam', ['courseId' => 'c-1', 'lifecycle' => 'published']],
			['publishedExams', ['cohortId', 'k-1'], 'exam', ['cohortId' => 'k-1', 'lifecycle' => 'published']],
			['accommodations', ['pupil-1'], 'exam-accommodation', ['learnerId' => 'pupil-1', 'accommodationKind' => 'extra-time-percentage']],
		];
		foreach ($cases as [$method, $arguments, $schema, $filters]) {
			$reader->$method(...$arguments);

			$this->assertSame(
				expected: ['filters' => (['register' => 'learniq', 'schema' => $schema] + $filters), 'limit' => 100],
				actual: $this->config,
				message: $method
			);
		}
	}//end testTheListReadsFilterByThePupil()

	/**
	 * A list keeps array rows and serialised objects and drops anything else.
	 *
	 * @return void
	 */
	public function testAListKeepsRowsAndSerialisedObjectsOnly(): void {
		$reader = $this->reader(rows: [['id' => 'a'], self::stored(row: ['id' => 'b']), 'text', 7, new stdClass()]);

		$this->assertSame(expected: [['id' => 'a'], ['id' => 'b']], actual: $reader->enrolments('pupil-1'));
	}//end testAListKeepsRowsAndSerialisedObjectsOnly()
}//end class
