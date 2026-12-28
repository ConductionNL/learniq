<?php

/**
 * Tests for EnrolmentReads: a learner's enrolments, final grades and the
 * names of their subjects.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\EnrolmentReads;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for EnrolmentReads.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\EnrolmentReads::class)]
class EnrolmentReadsTest extends TestCase {

	/**
	 * The logger the reads report to.
	 *
	 * @var CapturingLogger
	 */
	private CapturingLogger $logger;

	/**
	 * Reads over a store whose findAll and find either answer or throw.
	 *
	 * @param array<int, mixed>|null $rows The rows findAll answers; null throws.
	 *
	 * @return EnrolmentReads
	 */
	private function reads(?array $rows): EnrolmentReads {
		$objects = $this->createMock(ObjectService::class);
		if ($rows === null) {
			$objects->method('findAll')->willThrowException(new RuntimeException('store down'));
		} else {
			$objects->method('findAll')->willReturn($rows);
		}

		$objects->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options = null) {
				if ($id === 'c1') {
					return OrEntityFactory::make(['id' => 'c1', 'name' => '  Lassen  '], (string)$options?->schema);
				}

				throw new RuntimeException('gone');
			}
		);
		$this->logger = new CapturingLogger();

		return new EnrolmentReads(objectService: $objects, logger: $this->logger);
	}//end reads()

	/**
	 * The most recent active enrolment of the learner, with an id, is hers.
	 *
	 * @return void
	 */
	public function testActiveEnrolmentIsTheMostRecentActiveOne(): void {
		$reads = $this->reads(
			[
				['id' => 'e1', 'learnerRef' => 'l1', 'lifecycle' => 'active', 'inschrijvingDate' => '2024-08-01'],
				['id' => 'e2', 'learnerRef' => 'l1', 'lifecycle' => 'active', 'inschrijvingDate' => '2025-08-01'],
				['id' => 'e3', 'learnerRef' => 'l1', 'lifecycle' => 'completed', 'inschrijvingDate' => '2026-08-01'],
				['id' => 'e4', 'learnerRef' => 'other', 'lifecycle' => 'active', 'inschrijvingDate' => '2026-08-01'],
				['learnerRef' => 'l1', 'lifecycle' => 'active', 'inschrijvingDate' => '2026-09-01'],
			]
		);

		self::assertSame('e2', $reads->activeEnrolment('l1')['id']);
		self::assertNull($reads->activeEnrolment('  '));
		self::assertNull($reads->activeEnrolment('nobody'));
	}//end testActiveEnrolmentIsTheMostRecentActiveOne()

	/**
	 * Only numeric final grades of the learner count, entity rows included.
	 *
	 * @return void
	 */
	public function testFinalGradesKeepNumericValues(): void {
		$reads = $this->reads(
			[
				['id' => 'g1', 'learnerRef' => 'l1', 'value' => 7.5],
				OrEntityFactory::make(['id' => 'g2', 'learnerRef' => 'l1', 'value' => '6'], 'final-grade'),
				['id' => 'g3', 'learnerRef' => 'l1', 'value' => 'V'],
			]
		);

		self::assertSame(['g1', 'g2'], array_column($reads->finalGrades('l1'), 'id'));
	}//end testFinalGradesKeepNumericValues()

	/**
	 * A failing read is logged and reads as no rows.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedAndEmpty(): void {
		$reads = $this->reads(null);

		self::assertSame([], $reads->finalGrades('l1'));
		self::assertSame('Learniq: the final-grade rows of a learner could not be read', $this->logger->records[0]['message']);
		self::assertSame(['reason' => 'store down'], $this->logger->records[0]['context']);
	}//end testAFailingReadIsLoggedAndEmpty()

	/**
	 * A name is read and trimmed; an empty id reads nothing; a failing read is logged and ''.
	 *
	 * @return void
	 */
	public function testName(): void {
		$reads = $this->reads([]);

		self::assertSame('Lassen', $reads->name('course', 'c1'));
		self::assertSame('', $reads->name('course', ''));
		self::assertSame([], $this->logger->records);
		self::assertSame('', $reads->name('programme', 'p-gone'));
		self::assertSame('Learniq: the name of a programme could not be read', $this->logger->records[0]['message']);
		self::assertSame(['reason' => 'gone'], $this->logger->records[0]['context']);
	}//end testName()
}//end class
