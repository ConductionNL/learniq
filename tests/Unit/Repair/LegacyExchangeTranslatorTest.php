<?php

/**
 * Tests for LegacyExchangeTranslator: the old exchange rows in integriq's
 * request shapes.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Repair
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
 * @spec openspec/specs/data-exchange/spec.md#requirement-existing-exchange-rows-are-moved-to-integriq-or-archived
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Repair;

use OCA\Learniq\Repair\LegacyExchangeTranslator;
use PHPUnit\Framework\TestCase;

/**
 * Slugs, rules, scope and owner reference of the old rows.
 */
class LegacyExchangeTranslatorTest extends TestCase {

	/**
	 * A seeded profile keeps the shared slug; a customised one gets its own.
	 *
	 * @return void
	 */
	public function testSlugs(): void {
		$translator = new LegacyExchangeTranslator();

		$this->assertSame('learniq-oso-export-dossier', $translator->slugOf(['name' => 'OSO transfer dossier']));
		$this->assertSame('learniq-custom-our-hr-sync-2026', $translator->slugOf(['name' => 'Our HR sync (2026)']));
	}//end testSlugs()

	/**
	 * Export rules read target from learniq, import rules the other way, and the BSN never moves.
	 *
	 * @return void
	 */
	public function testRules(): void {
		$translator = new LegacyExchangeTranslator();
		$fields = [
			['scholiqField' => 'familyName', 'targetField' => 'achternaam'],
			['scholiqField' => 'bsnEncrypted', 'targetField' => 'bsn'],
			['scholiqField' => '', 'targetField' => 'leeg'],
		];

		$this->assertSame(['achternaam' => 'familyName'], $translator->rulesOf(['direction' => 'export', 'fieldMappings' => $fields]));
		$this->assertSame(['familyName' => 'achternaam'], $translator->rulesOf(['direction' => 'import', 'fieldMappings' => $fields]));
	}//end testRules()

	/**
	 * The scope carries the tenant and a checked teldatum; the owner is the flag when there was one.
	 *
	 * @return void
	 */
	public function testScopeAndOwner(): void {
		$translator = new LegacyExchangeTranslator();

		$scope = $translator->scopeOf(['scope' => ['schema' => 'enrolment'], 'tenant_id' => 't1', 'requiresTeldatumCheck' => true, 'teldatumCheckDate' => '2026-10-01']);
		$this->assertSame(['schema' => 'enrolment', 'tenantId' => 't1', 'teldatumDate' => '2026-10-01'], $scope);
		$this->assertSame(['tenantId' => ''], $translator->scopeOf(['scope' => 'broken']));

		$this->assertSame('attendance-flag/flag-1', $translator->ownerRefOf(['originFlagId' => 'flag-1'], 'old-1'));
		$this->assertSame('data-exchange-job/old-1', $translator->ownerRefOf([], 'old-1'));
	}//end testScopeAndOwner()

	/**
	 * The history carries the job's counts and only its own rejections, keyed by their source id.
	 *
	 * @return void
	 */
	public function testHistoryOf(): void {
		$translator = new LegacyExchangeTranslator();
		$job = [
			'lifecycle' => 'completed',
			'requestedAt' => '2026-01-01T08:00:00Z',
			'startedAt' => '2026-01-01T08:01:00Z',
			'finishedAt' => '2026-01-01T08:02:00Z',
			'connectorRunId' => 'run-9',
			'errorMessage' => 'partial',
			'result' => ['recordsProcessed' => '5', 'recordsAccepted' => 4, 'recordsRejected' => 1, 'artefactRef' => 'file-1'],
		];
		$rejections = [
			[
				'dataExchangeJobId' => 'old-1',
				'sourceKind' => 'enrolment',
				'enrolmentId' => 'enr-7',
				'errorCode' => 'E42',
				'offendingFields' => ['startDate'],
				'status' => 'waived',
				'detectedAt' => 'd',
				'correctedBy' => 'cb',
				'correctedAt' => 'ca',
				'waivedBy' => 'wb',
				'waivedAt' => 'wa',
				'waiveReason' => 'wr',
				'correctionDeadlineAt' => 'dl',
			],
			['dataExchangeJobId' => 'other-job', 'sourceKind' => 'enrolment', 'enrolmentId' => 'enr-8'],
			['dataExchangeJobId' => 'old-1', 'sourceKind' => 'unknown-kind'],
		];

		$history = $translator->historyOf($job, 'old-1', $rejections);

		$this->assertSame(
			[
				'legacyId' => 'old-1',
				'status' => 'completed',
				'requestedAt' => '2026-01-01T08:00:00Z',
				'startedAt' => '2026-01-01T08:01:00Z',
				'finishedAt' => '2026-01-01T08:02:00Z',
				'result' => ['recordsProcessed' => 5, 'recordsAccepted' => 4, 'recordsRejected' => 1, 'runId' => 'run-9', 'artefactRef' => 'file-1'],
				'errorMessage' => 'partial',
				'rejections' => [
					[
						'recordId' => 'enr-7',
						'sourceKind' => 'enrolment',
						'errorCode' => 'E42',
						'offendingFields' => ['startDate'],
						'status' => 'waived',
						'detectedAt' => 'd',
						'correctedBy' => 'cb',
						'correctedAt' => 'ca',
						'waivedBy' => 'wb',
						'waivedAt' => 'wa',
						'waiveReason' => 'wr',
						'correctionDeadlineAt' => 'dl',
					],
					[
						'recordId' => '',
						'sourceKind' => 'unknown-kind',
						'errorCode' => '',
						'offendingFields' => [],
						'status' => 'open',
						'detectedAt' => null,
						'correctedBy' => null,
						'correctedAt' => null,
						'waivedBy' => null,
						'waivedAt' => null,
						'waiveReason' => null,
						'correctionDeadlineAt' => null,
					],
				],
			],
			$history
		);
	}//end testHistoryOf()

	/**
	 * A job without a result array has no counts, and empty fields default.
	 *
	 * @return void
	 */
	public function testHistoryOfWithoutResult(): void {
		$translator = new LegacyExchangeTranslator();

		$history = $translator->historyOf(['result' => 'not-an-array'], 'old-2', []);

		$this->assertSame(
			[
				'legacyId' => 'old-2',
				'status' => '',
				'requestedAt' => null,
				'startedAt' => null,
				'finishedAt' => null,
				'result' => null,
				'errorMessage' => null,
				'rejections' => [],
			],
			$history
		);
	}//end testHistoryOfWithoutResult()
}//end class
