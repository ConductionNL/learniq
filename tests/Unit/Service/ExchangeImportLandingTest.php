<?php

/**
 * Unit tests for ExchangeImportLanding when OpenRegister fails under one record.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-exchange/spec.md#requirement-records-integriq-hands-back-for-an-import-land-in-learniq
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ExchangeImportLanding;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A record whose write fails is rejected as a write failure; the job goes on.
 */
#[CoversClass(\OCA\Learniq\Service\ExchangeImportLanding::class)]
#[UsesClass(\OCA\Learniq\Service\ClassRosterSync::class)]
#[UsesClass(\OCA\Learniq\Service\SyncRows::class)]
class ExchangeImportLandingTest extends TestCase {

	/**
	 * A failing read under one record rejects it as IMPORT-WRITE-FAILED, without offending fields.
	 *
	 * @return void
	 */
	public function testAFailingWriteRejectsTheRecordAsAWriteFailure(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects(self::once())->method('findAll')->willThrowException(new RuntimeException('database gone'));
		$landing = new ExchangeImportLanding(objectService: $objects, time: $this->createMock(ITimeFactory::class));

		$result = $landing->land(
			target: 'lvs-results',
			jobId: 'job-1',
			scope: ['tenantId' => 't1'],
			records: [
				['recordId' => 'r1', 'data' => ['provider' => 'cito', 'instrument' => 'Rekenen', 'moment' => 'M6', 'learnerId' => 'pupil1']],
			]
		);

		self::assertSame(
			['accepted' => 0, 'rejected' => [['recordId' => 'r1', 'errorCode' => 'IMPORT-WRITE-FAILED', 'offendingFields' => []]]],
			$result
		);
	}//end testAFailingWriteRejectsTheRecordAsAWriteFailure()
}//end class
