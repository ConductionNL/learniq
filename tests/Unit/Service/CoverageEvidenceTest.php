<?php

/**
 * Learniq CoverageEvidence tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CoverageEvidence;
use OCA\Learniq\Service\ExternalTrainingService;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which learner and regulation pairs the stored evidence covers.
 *
 * @spec openspec/changes/archive/2026-06-15-external-training-recording/tasks.md
 */
#[CoversClass(\OCA\Learniq\Service\CoverageEvidence::class)]
class CoverageEvidenceTest extends TestCase {

	/**
	 * The key of a pair, as the compliance roll-up builds it.
	 *
	 * @param string $learner    The learner id.
	 * @param string $regulation The regulation slug.
	 *
	 * @return string
	 */
	private static function key(string $learner, string $regulation): string {
		return $learner . ExternalTrainingService::PAIR_SEPARATOR . $regulation;
	}//end key()

	/**
	 * An object service answering each schema with its own rows.
	 *
	 * @param array<string, list<array<string, mixed>>> $bySchema Rows per schema slug.
	 *
	 * @return ObjectService
	 */
	private function objects(array $bySchema): ObjectService {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $query) use ($bySchema): array {
				return $bySchema[$query['filters']['schema']] ?? [];
			}
		);

		return $objects;
	}//end objects()

	/**
	 * Signed attestations, open credentials and verified unexpired records each cover their pair.
	 *
	 * @return void
	 */
	public function testEveryKindOfValidEvidenceCoversItsPair(): void {
		$evidence = new CoverageEvidence(
			objectService: $this->objects(
				[
					'attestation'              => [['lifecycle' => 'signed', 'learnerId' => 'l1', 'regulationSlug' => 'r1']],
					'credential'               => [['lifecycle' => 'active', 'learnerId' => 'l2', 'regulationSlug' => 'r2', 'expiresAt' => '2099-01-01']],
					'external-training-record' => [['lifecycle' => 'verified', 'learnerId' => 'l3', 'regulationSlug' => 'r3', 'validUntil' => '2099-01-01']],
				]
			),
			expired: static fn (mixed $value): bool => false,
		);

		self::assertSame(
			[
				self::key('l1', 'r1') => true,
				self::key('l2', 'r2') => true,
				self::key('l3', 'r3') => true,
			],
			$evidence->coveredPairs()
		);
	}//end testEveryKindOfValidEvidenceCoversItsPair()

	/**
	 * Revoked, expired and past-date credentials and expired records cover nothing.
	 *
	 * @return void
	 */
	public function testRevokedOrExpiredEvidenceCoversNothing(): void {
		$evidence = new CoverageEvidence(
			objectService: $this->objects(
				[
					'credential'               => [
						['lifecycle' => 'revoked', 'learnerId' => 'l1', 'regulationSlug' => 'r1', 'expiresAt' => 'never'],
						['lifecycle' => 'expired', 'learnerId' => 'l2', 'regulationSlug' => 'r2', 'expiresAt' => 'never'],
						['lifecycle' => 'active', 'learnerId' => 'l3', 'regulationSlug' => 'r3', 'expiresAt' => 'past'],
					],
					'external-training-record' => [['lifecycle' => 'verified', 'learnerId' => 'l4', 'regulationSlug' => 'r4', 'validUntil' => 'past']],
				]
			),
			expired: static fn (mixed $value): bool => $value === 'past',
		);

		self::assertSame([], $evidence->coveredPairs());
	}//end testRevokedOrExpiredEvidenceCoversNothing()

	/**
	 * A row without a learner or without a regulation covers no pair.
	 *
	 * @return void
	 */
	public function testRowsMissingALearnerOrRegulationAreIgnored(): void {
		$evidence = new CoverageEvidence(
			objectService: $this->objects(
				[
					'attestation' => [
						['lifecycle' => 'signed', 'learnerId' => '', 'regulationSlug' => 'r1'],
						['lifecycle' => 'signed', 'learnerId' => 'l2'],
						['lifecycle' => 'signed', 'learnerId' => 'l3', 'regulationSlug' => 'r3'],
					],
				]
			),
			expired: static fn (mixed $value): bool => false,
		);

		self::assertSame([self::key('l3', 'r3') => true], $evidence->coveredPairs());
	}//end testRowsMissingALearnerOrRegulationAreIgnored()

	/**
	 * Credentials handed in are used as they are and the register's credentials are not read.
	 *
	 * @return void
	 */
	public function testSuppliedCredentialsAreNotReadAgain(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $query): array {
				self::assertNotSame('credential', $query['filters']['schema']);
				return [];
			}
		);

		$evidence = new CoverageEvidence(
			objectService: $objects,
			expired: static fn (mixed $value): bool => false,
			credentials: [['lifecycle' => 'active', 'learnerId' => 'l9', 'regulationSlug' => 'r9']],
		);

		self::assertSame([self::key('l9', 'r9') => true], $evidence->coveredPairs());
	}//end testSuppliedCredentialsAreNotReadAgain()

	/**
	 * A full page makes the read ask for the next page until one comes back short.
	 *
	 * @return void
	 */
	public function testReadsPageUntilAShortPageComesBack(): void {
		$full = [];
		for ($i = 0; $i < 500; $i++) {
			$full[] = ['lifecycle' => 'signed', 'learnerId' => 'l'.$i, 'regulationSlug' => 'r'];
		}

		$offsets = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $query) use ($full, &$offsets): array {
				if ($query['filters']['schema'] !== 'attestation') {
					return [];
				}

				$offsets[] = $query['offset'];
				return $query['offset'] === 0 ? $full : [['lifecycle' => 'signed', 'learnerId' => 'last', 'regulationSlug' => 'r']];
			}
		);

		$evidence = new CoverageEvidence(objectService: $objects, expired: static fn (mixed $value): bool => false, credentials: []);
		$pairs    = $evidence->coveredPairs();

		self::assertSame([0, 500], $offsets);
		self::assertCount(501, $pairs);
		self::assertArrayHasKey(self::key('last', 'r'), $pairs);
	}//end testReadsPageUntilAShortPageComesBack()
}//end class
