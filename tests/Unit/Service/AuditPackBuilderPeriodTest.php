<?php

/**
 * Learniq AuditPackBuilder period validation test.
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
 * @spec openspec/specs/compliance-audit/spec.md#requirement-export-audit-ready-zip-per-regulation-and-date-range
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Learniq\Service\AuditEntryAttribution;
use OCA\Learniq\Service\AuditPackBuilder;
use OCA\Learniq\Service\AuditPeriodReader;
use OCA\Learniq\Service\CallerTenantResolver;
use OCA\Learniq\Service\CsvCellSanitizer;
use OCA\Learniq\Service\ExternalTrainingCsvBuilder;
use OCA\Learniq\Service\FrozenAttestationLines;
use OCA\Learniq\Service\VerwerkingsregisterCsvBuilder;
use OCA\OpenRegister\Service\AuditHashService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An export period is valid only when both of its bounds parse.
 */
#[CoversClass(\OCA\Learniq\Service\AuditPackBuilder::class)]
class AuditPackBuilderPeriodTest extends TestCase {

	/**
	 * Build the service around a period reader whose bounds parse as given.
	 *
	 * @param bool $fromParses Whether the lower bound parses.
	 * @param bool $toParses   Whether the upper bound parses.
	 *
	 * @return AuditPackBuilder
	 */
	private function builder(bool $fromParses, bool $toParses): AuditPackBuilder {
		$reader = $this->createMock(AuditPeriodReader::class);
		$reader->method('parseBound')->willReturnCallback(
			static function (string $value, bool $endOfDay) use ($fromParses, $toParses): ?DateTimeImmutable {
				$parses = $toParses;
				if ($endOfDay === false) {
					$parses = $fromParses;
				}

				return ($parses === true) ? new DateTimeImmutable($value) : null;
			}
		);

		return new AuditPackBuilder(
			$reader,
			$this->createMock(AuditHashService::class),
			$this->createMock(CallerTenantResolver::class),
			new CsvCellSanitizer(),
			$this->createMock(VerwerkingsregisterCsvBuilder::class),
			$this->createMock(ExternalTrainingCsvBuilder::class),
			$this->createMock(AuditEntryAttribution::class),
			$this->createMock(FrozenAttestationLines::class)
		);
	}//end builder()

	/**
	 * A period with two readable bounds is accepted.
	 *
	 * @return void
	 */
	public function testPeriodWithBothBoundsReadableIsValid(): void {
		$this->assertTrue($this->builder(true, true)->isPeriod('2026-10-01', '2026-10-31'));
	}//end testPeriodWithBothBoundsReadableIsValid()

	/**
	 * An unreadable lower bound rejects the period.
	 *
	 * @return void
	 */
	public function testUnreadableLowerBoundIsInvalid(): void {
		$this->assertFalse($this->builder(false, true)->isPeriod('nonsense', '2026-10-31'));
	}//end testUnreadableLowerBoundIsInvalid()

	/**
	 * An unreadable upper bound rejects the period.
	 *
	 * @return void
	 */
	public function testUnreadableUpperBoundIsInvalid(): void {
		$this->assertFalse($this->builder(true, false)->isPeriod('2026-10-01', 'nonsense'));
	}//end testUnreadableUpperBoundIsInvalid()

	/**
	 * With the real reader, a calendar date and an unparseable text are told apart.
	 *
	 * @return void
	 */
	public function testRealReaderAcceptsDatesAndRejectsText(): void {
		$reader  = new AuditPeriodReader($this->createMock(\OCA\OpenRegister\Db\AuditTrailMapper::class));
		$builder = new AuditPackBuilder(
			$reader,
			$this->createMock(AuditHashService::class),
			$this->createMock(CallerTenantResolver::class),
			new CsvCellSanitizer(),
			$this->createMock(VerwerkingsregisterCsvBuilder::class),
			$this->createMock(ExternalTrainingCsvBuilder::class),
			$this->createMock(AuditEntryAttribution::class),
			$this->createMock(FrozenAttestationLines::class)
		);

		$this->assertTrue($builder->isPeriod('2026-10-01', '2026-10-31'));
		$this->assertFalse($builder->isPeriod('not a date', '2026-10-31'));
		$this->assertFalse($builder->isPeriod('2026-10-01', 'not a date'));
	}//end testRealReaderAcceptsDatesAndRejectsText()
}//end class
