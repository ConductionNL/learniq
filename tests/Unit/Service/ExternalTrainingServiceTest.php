<?php

/**
 * Learniq ExternalTrainingService unit tests.
 *
 * Covers the compliance coverage predicate across all three evidence classes
 * (signed Attestation, valid Credential, verified unexpired external record),
 * the expiry behaviour, bulk classroom-session entry, and the manual-credential
 * payload builder.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Service\ExternalTrainingService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for ExternalTrainingService.
 */
class ExternalTrainingServiceTest extends TestCase {
	/**
	 * Evaluation instant used across coverage tests.
	 */
	private const NOW = '2026-06-15T12:00:00Z';

	/**
	 * Build a service whose ObjectService::findAll responds based on the schema
	 * in the query, using the provided per-schema result map.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $bySchema Map of
	 *                                                               schema slug => rows returned for that schema.
	 *
	 * @return ExternalTrainingService
	 */
	private function serviceReturning(array $bySchema): ExternalTrainingService {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $query) use ($bySchema): array {
				$schema = $query['filters']['schema'] ?? '';
				return $bySchema[$schema] ?? [];
			}
		);

		return new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));
	}//end serviceReturning()

	/**
	 * A signed attestation alone covers the learner.
	 *
	 * @return void
	 */
	public function testSignedAttestationCovers(): void {
		$svc = $this->serviceReturning([
			'attestation' => [['lifecycle' => 'signed']],
		]);
		$now = new DateTimeImmutable(self::NOW);

		$this->assertTrue($svc->isLearnerCovered('learner-1', 'NIS2', $now));
		$this->assertSame('attestation', $svc->coveringEvidenceClass('learner-1', 'NIS2', $now));
	}//end testSignedAttestationCovers()

	/**
	 * A valid (unexpired) credential covers the learner.
	 *
	 * @return void
	 */
	public function testValidCredentialCovers(): void {
		$svc = $this->serviceReturning([
			'credential' => [['lifecycle' => 'issued', 'expiresAt' => '2027-01-01T00:00:00Z']],
		]);
		$now = new DateTimeImmutable(self::NOW);

		$this->assertTrue($svc->isLearnerCovered('learner-1', 'NIS2', $now));
		$this->assertSame('credential', $svc->coveringEvidenceClass('learner-1', 'NIS2', $now));
	}//end testValidCredentialCovers()

	/**
	 * An expired credential does NOT cover the learner.
	 *
	 * @return void
	 */
	public function testExpiredCredentialDoesNotCover(): void {
		$svc = $this->serviceReturning([
			'credential' => [['lifecycle' => 'issued', 'expiresAt' => '2025-01-01T00:00:00Z']],
		]);
		$now = new DateTimeImmutable(self::NOW);

		$this->assertFalse($svc->isLearnerCovered('learner-1', 'NIS2', $now));
		$this->assertNull($svc->coveringEvidenceClass('learner-1', 'NIS2', $now));
	}//end testExpiredCredentialDoesNotCover()

	/**
	 * A verified, unexpired external record covers the learner.
	 *
	 * @return void
	 * @spec   openspec/specs/compliance-audit/spec.md#scenario-verified-classroom-training-turns-coverage-green
	 * @spec   openspec/specs/external-training-recording/spec.md#scenario-a-second-officer-verifies-a-learners-certificate
	 */
	public function testVerifiedExternalRecordCovers(): void {
		$svc = $this->serviceReturning([
			'external-training-record' => [['lifecycle' => 'verified', 'validUntil' => '2027-03-10T00:00:00Z']],
		]);
		$now = new DateTimeImmutable(self::NOW);

		$this->assertTrue($svc->isLearnerCovered('learner-1', 'NIS2', $now));
		$this->assertSame('external-training', $svc->coveringEvidenceClass('learner-1', 'NIS2', $now));
	}//end testVerifiedExternalRecordCovers()

	/**
	 * A verified external record with no validUntil never expires → covers.
	 *
	 * @return void
	 */
	public function testVerifiedExternalRecordWithoutExpiryCovers(): void {
		$svc = $this->serviceReturning([
			'external-training-record' => [['lifecycle' => 'verified']],
		]);
		$now = new DateTimeImmutable(self::NOW);

		$this->assertTrue($svc->isLearnerCovered('learner-1', 'NIS2', $now));
	}//end testVerifiedExternalRecordWithoutExpiryCovers()

	/**
	 * An expired external record does NOT cover the learner.
	 *
	 * @return void
	 * @spec   openspec/specs/compliance-audit/spec.md#scenario-expired-external-validity-drops-coverage
	 */
	public function testExpiredExternalRecordDoesNotCover(): void {
		$svc = $this->serviceReturning([
			'external-training-record' => [['lifecycle' => 'verified', 'validUntil' => '2026-03-10T00:00:00Z']],
		]);
		$now = new DateTimeImmutable(self::NOW);

		$this->assertFalse($svc->isLearnerCovered('learner-1', 'NIS2', $now));
	}//end testExpiredExternalRecordDoesNotCover()

	/**
	 * A submitted (unverified) external record does NOT cover the learner —
	 * the filter only matches `verified` records, so an unverified one is never
	 * returned by the query and thus never counts.
	 *
	 * @return void
	 */
	public function testUnverifiedExternalRecordDoesNotCover(): void {
		// The query filters lifecycle=verified, so an unverified record is not
		// returned; modelling that here as an empty result set.
		$svc = $this->serviceReturning([
			'external-training-record' => [],
		]);
		$now = new DateTimeImmutable(self::NOW);

		$this->assertFalse($svc->isLearnerCovered('learner-1', 'NIS2', $now));
	}//end testUnverifiedExternalRecordDoesNotCover()

	/**
	 * No evidence at all → not covered, null evidence class.
	 *
	 * @return void
	 */
	public function testNoEvidenceNotCovered(): void {
		$svc = $this->serviceReturning([]);
		$now = new DateTimeImmutable(self::NOW);

		$this->assertFalse($svc->isLearnerCovered('learner-1', 'NIS2', $now));
		$this->assertNull($svc->coveringEvidenceClass('learner-1', 'NIS2', $now));
	}//end testNoEvidenceNotCovered()

	/**
	 * Empty inputs are never covered.
	 *
	 * @return void
	 */
	public function testEmptyInputsNotCovered(): void {
		$svc = $this->serviceReturning([]);

		$this->assertFalse($svc->isLearnerCovered('', 'NIS2'));
		$this->assertFalse($svc->isLearnerCovered('learner-1', ''));
	}//end testEmptyInputsNotCovered()

	/**
	 * Bulk entry creates one record per unique learner sharing one batchId.
	 *
	 * @return void
	 * @spec   openspec/specs/external-training-recording/spec.md#scenario-classroom-session-recorded-for-the-whole-board
	 */
	public function testBulkRecordCreatesOnePerLearnerWithSharedBatch(): void {
		$saved = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->exactly(2))
			->method('saveObject')
			->willReturnCallback(
				static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved) {
					$extend = $options->extend ?? [];
					$register = $options->target->register;
					$schema = $options->target->schema;
					$saved[] = $object;
					return OrEntityFactory::make($object, (string)$schema, (string)$register);
				}
			);

		$svc = new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));

		$batchId = $svc->bulkRecord(
			['learner-1', 'learner-2', 'learner-1'],
			[
				'title' => 'NIS2 classroom session',
				'provider' => 'SecureBoard',
				'kind' => 'classroom',
				'completedAt' => '2026-06-10T10:00:00Z',
				'regulationSlug' => 'NIS2',
				'submittedBy' => 'officer-1',
				'tenant_id' => 'tenant-a',
			]
		);

		$this->assertNotSame('', $batchId);
		$this->assertCount(2, $saved, 'duplicate learner ids are de-duplicated');
		$this->assertSame($batchId, $saved[0]['batchId']);
		$this->assertSame($batchId, $saved[1]['batchId']);
		$this->assertArrayNotHasKey('lifecycle', $saved[0], 'lifecycle is left for OR to default to submitted');
		$this->assertSame('NIS2', $saved[0]['regulationSlug']);
	}//end testBulkRecordCreatesOnePerLearnerWithSharedBatch()

	/**
	 * Bulk entry refuses (returns empty batch, no saves) on a missing required field.
	 *
	 * @return void
	 */
	public function testBulkRecordRefusesWithoutRequiredFields(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('saveObject');

		$svc = new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));

		$batchId = $svc->bulkRecord(
			['learner-1'],
			['title' => 'x', 'provider' => 'y'] // missing completedAt/submittedBy/tenant_id
		);

		$this->assertSame('', $batchId);
	}//end testBulkRecordRefusesWithoutRequiredFields()

	/**
	 * The manual-credential payload maps validUntil → expiresAt, uses source manual and kind certificate.
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#5-tests-and-retirement
	 * @return void
	 */
	public function testBuildManualCredentialPayload(): void {
		$svc = $this->serviceReturning([]);

		$payload = $svc->buildManualCredentialPayload(
			[
				'learnerId' => 'learner-1',
				'completedAt' => '2026-06-10T10:00:00Z',
				'validUntil' => '2027-06-10T10:00:00Z',
				'regulationSlug' => 'NIS2',
				'tenant_id' => 'tenant-a',
			],
			'officer-1'
		);

		$this->assertSame('learner-1', $payload['learnerId']);
		$this->assertSame('manual', $payload['source']);
		$this->assertSame(expected: 'certificate', actual: $payload['kind'], message: 'a kind the Credential schema allows');
		$this->assertSame('2027-06-10T10:00:00Z', $payload['expiresAt'], 'validUntil maps to expiresAt');
		$this->assertSame('2026-06-10T10:00:00Z', $payload['issuedAt']);
		$this->assertSame('NIS2', $payload['regulationSlug']);
	}//end testBuildManualCredentialPayload()

	/**
	 * The manual credential names the record's LearnerProfile uuid and carries
	 * that profile's Nextcloud user id as learnerUserId.
	 *
	 * @return void
	 */
	public function testTheManualCredentialCarriesTheProfilesUserId(): void {
		$profileId = '3c9e1f2a-4b5d-4e6f-8a7b-0c1d2e3f4a5b';
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			static fn (int|string $id, ?ObjectFindOptions $options = null) => (($options?->schema) === 'learner-profile' && $id === $profileId)
				? OrEntityFactory::make(['id' => $profileId, 'ncUserId' => 'r.devries'], 'learner-profile')
				: null
		);
		$svc = new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));

		$payload = $svc->buildManualCredentialPayload(['learnerId' => $profileId, 'completedAt' => '2026-06-10T10:00:00Z', 'tenant_id' => 'tenant-a'], 'officer-1');

		$this->assertSame($profileId, $payload['learnerId']);
		$this->assertSame('r.devries', $payload['learnerUserId']);
	}//end testTheManualCredentialCarriesTheProfilesUserId()

	/**
	 * A revoked or expired credential, and one whose expiry cannot be read,
	 * do not cover; an unreadable external-record expiry does not either.
	 *
	 * @return void
	 */
	public function testRevokedExpiredAndUnreadableExpiriesDoNotCover(): void {
		$now = new DateTimeImmutable(self::NOW);
		$svc = $this->serviceReturning(
			[
				'credential' => [
					['lifecycle' => 'revoked', 'expiresAt' => '2030-01-01T00:00:00Z'],
					OrEntityFactory::make(['lifecycle' => 'expired'], 'credential'),
					['lifecycle' => 'issued', 'expiresAt' => 'not a date'],
				],
				'external-training-record' => [['lifecycle' => 'verified', 'validUntil' => 'also not a date']],
			]
		);

		$this->assertFalse($svc->isLearnerCovered('learner-1', 'NIS2', $now));
		$this->assertNull($svc->coveringEvidenceClass('learner-1', 'NIS2', $now));

		$valid = $this->serviceReturning(
			['credential' => [['lifecycle' => 'revoked'], ['lifecycle' => 'issued', 'expiresAt' => '2030-01-01T00:00:00Z']]]
		);
		$this->assertSame('credential', $valid->coveringEvidenceClass('learner-1', 'NIS2', $now), 'a revoked row is skipped, not decisive');
	}//end testRevokedExpiredAndUnreadableExpiriesDoNotCover()

	/**
	 * Bulk entry without any learner creates nothing; the optional validity and
	 * evidence note are copied when given.
	 *
	 * @return void
	 */
	public function testBulkRecordWithoutLearnersAndWithOptionalFields(): void {
		$saved = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved) {
				$saved[] = $object;
				return OrEntityFactory::make($object, (string)$options->target->schema);
			}
		);
		$svc    = new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));
		$shared = [
			'title' => 'BHV',
			'provider' => 'Rode Kruis',
			'completedAt' => '2026-06-10T10:00:00Z',
			'submittedBy' => 'officer-1',
			'tenant_id' => 'tenant-a',
			'validUntil' => '2027-06-10',
			'evidenceNote' => 'Presentielijst',
		];

		$this->assertSame('', $svc->bulkRecord(['', ''], $shared));
		$this->assertSame([], $saved);

		$this->assertNotSame('', $svc->bulkRecord(['learner-1'], $shared));
		$this->assertSame('2027-06-10', $saved[0]['validUntil']);
		$this->assertSame('Presentielijst', $saved[0]['evidenceNote']);
		$this->assertArrayNotHasKey('regulationSlug', $saved[0]);
	}//end testBulkRecordWithoutLearnersAndWithOptionalFields()

	/**
	 * A record without a learner reads no profile and carries no user id.
	 *
	 * @return void
	 */
	public function testAManualCredentialWithoutALearnerReadsNoProfile(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('find');
		$svc = new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));

		$payload = $svc->buildManualCredentialPayload(['completedAt' => '2026-06-10T10:00:00Z'], 'officer-1');
		$this->assertSame('', $payload['learnerId']);
		$this->assertNull($payload['learnerUserId']);
	}//end testAManualCredentialWithoutALearnerReadsNoProfile()
	/**
	 * Coverage asks only for verified records of this learner and regulation, so a submitted one never counts.
	 *
	 * @return void
	 * @spec   openspec/specs/external-training-recording/spec.md#scenario-a-submitted-record-does-not-count-yet
	 */
	public function testCoverageQueriesOnlyVerifiedExternalRecords(): void {
		$queries = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $query) use (&$queries): array {
				$queries[] = $query['filters'];
				return [];
			}
		);
		$svc = new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));

		self::assertFalse($svc->isLearnerCovered('anna', 'NIS2', new DateTimeImmutable(self::NOW)));

		$external = array_values(array_filter($queries, static fn (array $f): bool => ($f['regulationSlug'] ?? null) === 'NIS2' && ($f['lifecycle'] ?? null) === 'verified'));
		self::assertNotSame([], $external, 'the external-record lookup must filter lifecycle=verified');
		self::assertSame('anna', $external[0]['learnerId']);
	}//end testCoverageQueriesOnlyVerifiedExternalRecords()

	/**
	 * coveredPairs() applies isLearnerCovered()'s rules to one read per schema.
	 *
	 * @return void
	 */
	public function testCoveredPairsAppliesTheCoverageRulesToOneReadPerSchema(): void {
		$reads = [];
		$rows  = [
			'attestation' => [
				['learnerId' => 'ann', 'regulationSlug' => 'NIS2', 'lifecycle' => 'signed'],
				['learnerId' => 'ann', 'regulationSlug' => 'BHV', 'lifecycle' => 'draft'],
			],
			'credential' => [
				['learnerId' => 'bob', 'regulationSlug' => 'NIS2', 'lifecycle' => 'issued', 'expiresAt' => '2027-01-01T00:00:00Z'],
				['learnerId' => 'cas', 'regulationSlug' => 'NIS2', 'lifecycle' => 'issued', 'expiresAt' => '2025-01-01T00:00:00Z'],
				['learnerId' => 'dee', 'regulationSlug' => 'NIS2', 'lifecycle' => 'revoked'],
				['learnerId' => 'eva', 'regulationSlug' => 'NIS2', 'lifecycle' => 'issued', 'expiresAt' => 'not a date'],
				['learnerId' => '', 'regulationSlug' => 'NIS2', 'lifecycle' => 'issued'],
				['learnerId' => 'fay', 'regulationSlug' => '', 'lifecycle' => 'issued'],
			],
			'external-training-record' => [
				['learnerId' => 'gus', 'regulationSlug' => 'VCA', 'lifecycle' => 'verified'],
				['learnerId' => 'hal', 'regulationSlug' => 'VCA', 'lifecycle' => 'verified', 'validUntil' => '2026-01-01T00:00:00Z'],
			],
		];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $query) use ($rows, &$reads): array {
				$reads[] = $query['filters'];
				return array_slice(($rows[$query['filters']['schema']] ?? []), (int)$query['offset'], (int)$query['limit']);
			}
		);
		$svc = new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));

		$pairs = $svc->coveredPairs(new DateTimeImmutable(self::NOW));

		self::assertSame(
			[ExternalTrainingService::pairKey('ann', 'NIS2'), ExternalTrainingService::pairKey('bob', 'NIS2'), ExternalTrainingService::pairKey('gus', 'VCA')],
			array_keys($pairs)
		);
		self::assertSame(['attestation', 'credential', 'external-training-record'], array_column($reads, 'schema'));
		self::assertSame('signed', $reads[0]['lifecycle']);
		self::assertSame('verified', $reads[2]['lifecycle']);
	}//end testCoveredPairsAppliesTheCoverageRulesToOneReadPerSchema()

	/**
	 * coveredPairs() reads past the store's 500-row page.
	 *
	 * @return void
	 */
	public function testCoveredPairsReadsEveryPage(): void {
		$credentials = [];
		for ($i = 0; $i < 501; $i++) {
			$credentials[] = ['learnerId' => 'l-' . $i, 'regulationSlug' => 'NIS2', 'lifecycle' => 'issued'];
		}

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $query): array => ($query['filters']['schema'] === 'credential') ? array_slice($credentials, (int)$query['offset'], (int)$query['limit']) : []
		);
		$svc = new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));

		$pairs = $svc->coveredPairs(new DateTimeImmutable(self::NOW));

		self::assertCount(501, $pairs);
		self::assertArrayHasKey(ExternalTrainingService::pairKey('l-500', 'NIS2'), $pairs);
	}//end testCoveredPairsReadsEveryPage()
	/**
	 * Handed-in credentials are used as they are: the credential schema is not read again,
	 * and the same rules apply to them.
	 *
	 * @return void
	 */
	public function testCoveredPairsUsesHandedInCredentialsWithoutReadingThem(): void {
		$reads         = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $query) use (&$reads): array {
				$reads[] = $query['filters']['schema'];
				return [];
			}
		);
		$svc = new ExternalTrainingService($objectService, $this->createMock(LoggerInterface::class));

		$pairs = $svc->coveredPairs(
			new DateTimeImmutable(self::NOW),
			[
				['learnerId' => 'bob', 'regulationSlug' => 'NIS2', 'lifecycle' => 'issued', 'expiresAt' => '2027-01-01T00:00:00Z'],
				['learnerId' => 'cas', 'regulationSlug' => 'NIS2', 'lifecycle' => 'issued', 'expiresAt' => '2025-01-01T00:00:00Z'],
				['learnerId' => 'dee', 'regulationSlug' => 'NIS2', 'lifecycle' => 'revoked'],
			]
		);

		self::assertSame([ExternalTrainingService::pairKey('bob', 'NIS2')], array_keys($pairs));
		self::assertSame(['attestation', 'external-training-record'], $reads);
	}//end testCoveredPairsUsesHandedInCredentialsWithoutReadingThem()
}//end class
