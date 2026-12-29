<?php

/**
 * Learniq AdmissionPanelReads tests.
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

use OCA\Learniq\Service\AdmissionPanelReads;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The panel's reads: one object, and the advice given on one application.
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-review-panel-decides-an-application-together
 */
#[CoversClass(\OCA\Learniq\Service\AdmissionPanelReads::class)]
class AdmissionPanelReadsTest extends TestCase {

	/**
	 * An empty id is absent and the register is never asked.
	 *
	 * @return void
	 */
	public function testObjectWithEmptyIdIsNullWithoutARead(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('find');

		$reads = new AdmissionPanelReads($objects, $this->createMock(LoggerInterface::class));

		self::assertNull($reads->object('application', ''));
	}//end testObjectWithEmptyIdIsNullWithoutARead()

	/**
	 * A found object comes back as its serialised data.
	 *
	 * @return void
	 */
	public function testObjectReturnsTheSerialisedRow(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('find')
			->willReturn(OrEntityFactory::make(['id' => 'a-1', 'name' => 'Application'], 'application'));

		$row = (new AdmissionPanelReads($objects, $this->createMock(LoggerInterface::class)))->object('application', 'a-1');

		self::assertIsArray($row);
		self::assertSame('a-1', $row['id']);
		self::assertSame('Application', $row['name']);
	}//end testObjectReturnsTheSerialisedRow()

	/**
	 * An object that cannot be read counts as absent and the failure is logged.
	 *
	 * @return void
	 */
	public function testObjectThatCannotBeReadIsNullAndLogged(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with($this->stringContains('application a-1 not readable: boom'));

		self::assertNull((new AdmissionPanelReads($objects, $logger))->object('application', 'a-1'));
	}//end testObjectThatCannotBeReadIsNullAndLogged()

	/**
	 * No application means no advice and no read.
	 *
	 * @return void
	 */
	public function testAdviceOnEmptyApplicationIsEmptyWithoutARead(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('findAll');

		self::assertSame([], (new AdmissionPanelReads($objects, $this->createMock(LoggerInterface::class)))->adviceOn(''));
	}//end testAdviceOnEmptyApplicationIsEmptyWithoutARead()

	/**
	 * Only advice rows of the asked application are kept, re-indexed from zero.
	 *
	 * @return void
	 */
	public function testAdviceOnKeepsOnlyRowsOfThatApplication(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('findAll')
			->with(['filters' => ['applicationId' => 'app-1', 'register' => 'learniq', 'schema' => 'admission-advice'], 'limit' => 500])
			->willReturn(
				[
					['id' => 'x', 'applicationId' => 'other'],
					['id' => 'y', 'applicationId' => 'app-1'],
					['id' => 'z'],
					['id' => 'w', 'applicationId' => 'app-1'],
				]
			);

		$advice = (new AdmissionPanelReads($objects, $this->createMock(LoggerInterface::class)))->adviceOn('app-1');

		self::assertSame([['id' => 'y', 'applicationId' => 'app-1'], ['id' => 'w', 'applicationId' => 'app-1']], $advice);
	}//end testAdviceOnKeepsOnlyRowsOfThatApplication()
}//end class
