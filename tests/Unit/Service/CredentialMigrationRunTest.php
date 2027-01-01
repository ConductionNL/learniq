<?php

/**
 * Unit tests for CredentialMigrationRun.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-credentials-migrate-with-validity/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\CredentialMigrationRun;
use OCA\Learniq\Service\ExternalTrainingLearnerMatch;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * One run: the check of every row, the write on commit, the summary and the run id.
 */
#[CoversClass(\OCA\Learniq\Service\CredentialMigrationRun::class)]
#[UsesClass(\OCA\Learniq\Service\CredentialMigrationRow::class)]
#[UsesClass(\OCA\Learniq\Service\CredentialMigrationLookup::class)]
#[UsesClass(\OCA\Learniq\Support\ResultArrays::class)]
#[UsesClass(\OCA\Learniq\Support\RowId::class)]
final class CredentialMigrationRunTest extends TestCase {

	private const TENANT = 'tenant-1';

	/**
	 * Credentials already stored.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $credentials = [];

	/**
	 * What saveObject() was given: the object, the register and the schema.
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string|null, 2: string|null}>
	 */
	private array $saved = [];

	/**
	 * Whether saveObject() throws.
	 *
	 * @var boolean
	 */
	private bool $saveFails = false;

	/**
	 * A clean row for the known learner and course.
	 *
	 * @param array<string, mixed> $override Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(array $override=[]): array {
		return $override + [
			'learner' => 'p-100',
			'course' => 'VCA',
			'legacyNumber' => 'OLD-1',
			'legacyIssuer' => 'Oude LMS',
			'issuedAt' => '2024-03-01',
			'expiresAt' => '2027-03-01',
		];
	}//end row()

	/**
	 * The run's settings.
	 *
	 * @param boolean $commit Whether it writes.
	 *
	 * @return array{tenantId: string, by: string, commit: bool, at: DateTimeImmutable}
	 */
	private static function settings(bool $commit): array {
		return ['tenantId' => self::TENANT, 'by' => 'hr-1', 'commit' => $commit, 'at' => new DateTimeImmutable('2026-11-13T10:00:00+00:00')];
	}//end settings()

	/**
	 * A summary: the count of each outcome, of rows without an end date, and of all rows.
	 *
	 * @param int $ready          Ready rows.
	 * @param int $created        Created rows.
	 * @param int $skipped        Skipped rows.
	 * @param int $failed         Failed rows.
	 * @param int $withoutEndDate Ready or created rows without an end date.
	 * @param int $total          All rows.
	 *
	 * @return array<string, int>
	 */
	private static function summary(int $ready, int $created, int $skipped, int $failed, int $withoutEndDate, int $total): array {
		return [
			'ready' => $ready,
			'created' => $created,
			'skipped' => $skipped,
			'failed' => $failed,
			'withoutEndDate' => $withoutEndDate,
			'total' => $total,
		];
	}//end summary()

	/**
	 * A preview checks a clean row as ready, writes nothing, has no run id and keeps the record out of the report.
	 *
	 * @return void
	 */
	public function testAPreviewReportsAReadyRowAndWritesNothing(): void {
		$result = $this->migration()->migrate(rows: [self::row()], run: self::settings(commit: false));

		$this->assertSame(
			expected: [
				'commit' => false,
				'runId' => null,
				'summary' => ['ready' => 1, 'created' => 0, 'skipped' => 0, 'failed' => 0, 'withoutEndDate' => 0, 'total' => 1],
				'rows' => [['status' => 'ready', 'reason' => null, 'learner' => 'p-100', 'expiresAt' => '2027-03-01T00:00:00+00:00', 'row' => 1]],
			],
			actual: $result
		);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testAPreviewReportsAReadyRowAndWritesNothing()

	/**
	 * A commit writes the record with the run's moment, author and id into the credential schema.
	 *
	 * @return void
	 */
	public function testACommitWritesTheRecordWithTheRunStamp(): void {
		$result = $this->migration()->migrate(rows: [self::row()], run: self::settings(commit: true));

		$this->assertTrue(condition: $result['commit']);
		$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f]{32}$/', string: (string)$result['runId']);
		$this->assertSame(
			expected: [
				'status' => 'created',
				'reason' => null,
				'learner' => 'p-100',
				'expiresAt' => '2027-03-01T00:00:00+00:00',
				'row' => 1,
				'credentialId' => 'cred-1',
			],
			actual: $result['rows'][0]
		);
		$this->assertSame(expected: self::summary(ready: 0, created: 1, skipped: 0, failed: 0, withoutEndDate: 0, total: 1), actual: $result['summary']);
		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		[$object, $register, $schema] = $this->saved[0];
		$this->assertSame(expected: ['learniq', 'credential'], actual: [$register, $schema]);
		$this->assertSame(
			expected: [
				'learnerId' => 'learner-uuid',
				'courseId' => 'course-vca',
				'regulationSlug' => 'vca',
				'kind' => 'certificate',
				'issuedAt' => '2024-03-01T00:00:00+00:00',
				'expiresAt' => '2027-03-01T00:00:00+00:00',
				'source' => 'migrated',
				'legacyNumber' => 'OLD-1',
				'legacyIssuer' => 'Oude LMS',
				'tenant_id' => self::TENANT,
				'learnerUserId' => 'jan',
				'migratedAt' => '2026-11-13T10:00:00+00:00',
				'migratedBy' => 'hr-1',
				'migrationRunId' => $result['runId'],
			],
			actual: $object
		);
	}//end testACommitWritesTheRecordWithTheRunStamp()

	/**
	 * A clean file of three rows previews as three ready rows with nothing stored, and a commit then stores all three.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-a-clean-file
	 */
	public function testACleanFileOfThreeRowsPreviewsReadyThenIsTakenOver(): void {
		$rows = [
			self::row(override: ['legacyNumber' => 'OLD-1']),
			self::row(override: ['legacyNumber' => 'OLD-2']),
			self::row(override: ['legacyNumber' => 'OLD-3']),
		];

		$preview = $this->migration()->migrate(rows: $rows, run: self::settings(commit: false));

		$this->assertSame(expected: ['ready', 'ready', 'ready'], actual: array_column($preview['rows'], 'status'));
		$this->assertSame(expected: 3, actual: $preview['summary']['ready']);
		$this->assertSame(expected: [], actual: $this->saved);

		$result = $this->migration()->migrate(rows: $rows, run: self::settings(commit: true));

		$this->assertSame(expected: ['created', 'created', 'created'], actual: array_column($result['rows'], 'status'));
		$this->assertCount(expectedCount: 3, haystack: $this->saved);
		$this->assertSame(
			expected: ['OLD-1', 'OLD-2', 'OLD-3'],
			actual: array_map(callback: static fn (array $call): string => $call[0]['legacyNumber'], array: $this->saved)
		);
		$this->assertSame(
			expected: ['migrated', 'migrated', 'migrated'],
			actual: array_map(callback: static fn (array $call): string => $call[0]['source'], array: $this->saved)
		);
	}//end testACleanFileOfThreeRowsPreviewsReadyThenIsTakenOver()

	/**
	 * A row of a learner nobody has is refused with its reason, and the other rows of the file are still written on confirm.
	 *
	 * @return void
	 */
	public function testARowWithAnUnknownLearnerIsRefusedAndTheOthersAreStillWritten(): void {
		$rows = [
			self::row(override: ['legacyNumber' => 'OLD-1']),
			self::row(override: ['learner' => 'nobody@example.test', 'legacyNumber' => 'OLD-2']),
			self::row(override: ['legacyNumber' => 'OLD-3']),
		];

		$preview = $this->migration()->migrate(rows: $rows, run: self::settings(commit: false));

		$this->assertSame(expected: ['ready', 'unmatched', 'ready'], actual: array_column($preview['rows'], 'status'));
		$this->assertSame(
			expected: 'No learner in your organisation has this reference.',
			actual: $preview['rows'][1]['reason']
		);

		$result = $this->migration()->migrate(rows: $rows, run: self::settings(commit: true));

		$this->assertSame(expected: ['created', 'unmatched', 'created'], actual: array_column($result['rows'], 'status'));
		$this->assertSame(
			expected: ['OLD-1', 'OLD-3'],
			actual: array_map(callback: static fn (array $call): string => $call[0]['legacyNumber'], array: $this->saved)
		);
	}//end testARowWithAnUnknownLearnerIsRefusedAndTheOthersAreStillWritten()

	/**
	 * A row that is not an array is read as an empty row; unknown learners and targets are unmatched; none is written.
	 *
	 * @return void
	 */
	public function testUnreadableAndUnmatchedRowsAreSkippedAndNotWritten(): void {
		$result = $this->migration()->migrate(
			rows: ['not a row', self::row(override: ['learner' => 'nobody']), self::row(override: ['course' => 'NOPE'])],
			run: self::settings(commit: true)
		);

		$this->assertSame(expected: ['invalid', 'unmatched', 'unmatched'], actual: array_column($result['rows'], 'status'));
		$this->assertSame(
			expected: [
				'The learner is missing.',
				'No learner in your organisation has this reference.',
				'No course with this code and no regulation with this slug in your organisation.',
			],
			actual: array_column($result['rows'], 'reason')
		);
		$this->assertSame(expected: [1, 2, 3], actual: array_column($result['rows'], 'row'));
		$this->assertSame(expected: self::summary(ready: 0, created: 0, skipped: 3, failed: 0, withoutEndDate: 0, total: 3), actual: $result['summary']);
		$this->assertNull(actual: $result['runId']);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testUnreadableAndUnmatchedRowsAreSkippedAndNotWritten()

	/**
	 * An earlier migration and a row repeating an earlier row of the run are duplicates and are not written.
	 *
	 * @return void
	 */
	public function testEarlierMigrationsAndRepeatedRowsAreDuplicates(): void {
		$this->credentials[] = [
			'id' => 'old',
			'learnerId' => 'learner-uuid',
			'courseId' => 'course-vca',
			'legacyNumber' => 'OLD-1',
			'source' => 'migrated',
			'tenant_id' => self::TENANT,
		];
		$fresh = self::row(override: ['legacyNumber' => 'NEW-1']);

		$preview = $this->migration()->migrate(rows: [self::row(), $fresh, $fresh], run: self::settings(commit: false));

		$this->assertSame(expected: ['duplicate', 'ready', 'duplicate'], actual: array_column($preview['rows'], 'status'));
		$this->assertSame(expected: 'This certificate was migrated before.', actual: $preview['rows'][0]['reason']);
		$this->assertSame(expected: 'The same learner, course and old number are on row 2.', actual: $preview['rows'][2]['reason']);
		$this->assertSame(expected: 2, actual: $preview['summary']['skipped']);

		$result = $this->migration()->migrate(rows: [self::row(), $fresh, $fresh], run: self::settings(commit: true));

		$this->assertSame(expected: ['duplicate', 'created', 'duplicate'], actual: array_column($result['rows'], 'status'));
		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(expected: 'NEW-1', actual: $this->saved[0][0]['legacyNumber']);
	}//end testEarlierMigrationsAndRepeatedRowsAreDuplicates()

	/**
	 * A file that was already taken over shows every row as already present on a second upload and writes nothing new.
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-the-same-file-twice
	 *
	 * @return void
	 */
	public function testTheSameFileTwiceWritesNothingNew(): void {
		$rows = [
			self::row(override: ['legacyNumber' => 'OLD-1']),
			self::row(override: ['legacyNumber' => 'OLD-2']),
			self::row(override: ['legacyNumber' => 'OLD-3']),
		];

		$first = $this->migration()->migrate(rows: $rows, run: self::settings(commit: true));
		$this->assertSame(expected: ['created', 'created', 'created'], actual: array_column($first['rows'], 'status'));
		$this->assertCount(expectedCount: 3, haystack: $this->saved);

		$preview = $this->migration()->migrate(rows: $rows, run: self::settings(commit: false));
		$this->assertSame(expected: ['duplicate', 'duplicate', 'duplicate'], actual: array_column($preview['rows'], 'status'));
		$this->assertSame(expected: 'This certificate was migrated before.', actual: $preview['rows'][0]['reason']);
		$this->assertSame(expected: 0, actual: $preview['summary']['ready']);

		$second = $this->migration()->migrate(rows: $rows, run: self::settings(commit: true));
		$this->assertSame(expected: ['duplicate', 'duplicate', 'duplicate'], actual: array_column($second['rows'], 'status'));
		$this->assertSame(expected: 0, actual: $second['summary']['created']);
		$this->assertSame(expected: 3, actual: $second['summary']['skipped']);
		$this->assertCount(expectedCount: 3, haystack: $this->saved);
	}//end testTheSameFileTwiceWritesNothingNew()

	/**
	 * Ready and created rows without an end date are counted; a skipped row without one is not.
	 *
	 * @return void
	 */
	public function testRowsWithoutAnEndDateAreCountedOnlyWhenTheyGoIn(): void {
		$open = self::row(override: ['expiresAt' => '']);
		$rows = [$open, self::row(override: ['legacyNumber' => 'OLD-2']), self::row(override: ['expiresAt' => '', 'learner' => 'nobody'])];

		$preview = $this->migration()->migrate(rows: $rows, run: self::settings(commit: false));
		$commit  = $this->migration()->migrate(rows: $rows, run: self::settings(commit: true));

		$this->assertSame(expected: self::summary(ready: 2, created: 0, skipped: 1, failed: 0, withoutEndDate: 1, total: 3), actual: $preview['summary']);
		$this->assertSame(expected: self::summary(ready: 0, created: 2, skipped: 1, failed: 0, withoutEndDate: 1, total: 3), actual: $commit['summary']);
		$this->assertNull(actual: $commit['rows'][0]['expiresAt']);
	}//end testRowsWithoutAnEndDateAreCountedOnlyWhenTheyGoIn()

	/**
	 * A failed save is a failed row, logged with the tenant and row, and a run without a created row has no id.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsAFailedRowAndLogged(): void {
		$this->saveFails = true;
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Learniq: a migrated certificate could not be saved',
			['tenant' => self::TENANT, 'row' => 1, 'exception' => 'down']
		);

		$result = $this->migration(logger: $logger)->migrate(rows: [self::row()], run: self::settings(commit: true));

		$this->assertSame(expected: 'failed', actual: $result['rows'][0]['status']);
		$this->assertSame(expected: 'The certificate could not be saved.', actual: $result['rows'][0]['reason']);
		$this->assertArrayNotHasKey(key: 'credentialId', array: $result['rows'][0]);
		$this->assertSame(expected: self::summary(ready: 0, created: 0, skipped: 0, failed: 1, withoutEndDate: 0, total: 1), actual: $result['summary']);
		$this->assertNull(actual: $result['runId']);
	}//end testAFailedSaveIsAFailedRowAndLogged()

	/**
	 * The run over a fake store and learner match.
	 *
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return CredentialMigrationRun
	 */
	private function migration(?LoggerInterface $logger=null): CredentialMigrationRun {
		$match = $this->createMock(type: ExternalTrainingLearnerMatch::class);
		$match->method('match')->willReturnCallback(
			static function (string $reference, string $tenantId): array {
				if ($reference === 'p-100' && $tenantId === self::TENANT) {
					return ['id' => 'learner-uuid', 'userId' => 'jan', 'reason' => null];
				}

				return ['id' => null, 'userId' => null, 'reason' => 'No learner in your organisation has this reference.'];
			}
		);

		$objects = $this->createMock(type: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$filters = $config['filters'];
				$rows    = match ($filters['schema']) {
					'course' => [['id' => 'course-vca', 'code' => 'VCA', 'regulationSlug' => 'vca', 'tenant_id' => self::TENANT]],
					'credential' => array_merge($this->credentials, array_column($this->saved, 0)),
					default => [],
				};
				unset($filters['schema'], $filters['register']);
				return array_values(
					array_filter(
						$rows,
						static fn (array $row): bool => array_intersect_assoc($filters, $row) === $filters
					)
				);
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				if ($this->saveFails === true) {
					throw new RuntimeException('down');
				}

				$this->saved[] = [$object, $options->target->register, $options->target->schema];
				$entity        = new ObjectEntity();
				$entity->setUuid('cred-' . count($this->saved));
				$entity->setObject($object);
				return $entity;
			}
		);

		return new CredentialMigrationRun(
			objectService: $objects,
			learnerMatch: $match,
			logger: ($logger ?? $this->createMock(type: LoggerInterface::class))
		);
	}//end migration()
}//end class
