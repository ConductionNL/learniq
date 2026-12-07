<?php

/**
 * Learniq's own conformance record, as shipped in the register.
 *
 * own-conformance-record-passes-wcag-aa task 3.1: the register ships one
 * published statement for learniq itself and a result for every WCAG 2.1 A
 * and AA criterion, each `pass` or `not-applicable`, with its method,
 * evidence reference and date, drawn from the audit of 1.1 and 1.2.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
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
 * @spec openspec/changes/own-conformance-record-passes-wcag-aa/specs/accessibility-evidence/spec.md#requirement-learniqs-own-conformance-record-shows-every-wcag-21-a-and-aa-criterion-as-passing
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use OCA\Learniq\Service\Accessibility\ConformanceEvidence;
use OCA\Learniq\Service\Accessibility\WcagCriteriaCatalogue;
use OCA\Learniq\Service\CsvCellSanitizer;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * The shipped statement and its fifty results.
 */
class OwnConformanceRecordTest extends TestCase {

	/**
	 * The shipped objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function shipped(string $schema): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$rows = [];
		foreach (($register['components']['objects'] ?? []) as $row) {
			if (($row['@self']['schema'] ?? null) === $schema) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end shipped()

	/**
	 * Every A and AA criterion has a result, none fail or untested, each with method, evidence and date.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/own-conformance-record-passes-wcag-aa/specs/accessibility-evidence/spec.md#scenario-a-procurement-officer-reads-learniqs-conformance
	 */
	public function testEveryCriterionPassesWithItsEvidence(): void {
		$statements = self::shipped(schema: 'accessibility-statement');
		self::assertCount(1, $statements);
		$statement = $statements[0];
		self::assertSame('published', $statement['lifecycle']);
		self::assertSame('fully-compliant', $statement['status']);
		self::assertNotEmpty($statement['evaluationMethod']);
		self::assertNotEmpty($statement['evaluationDate']);
		self::assertNotEmpty($statement['researchReportUrl']);

		$results = self::shipped(schema: 'accessibility-criterion-result');
		foreach ($results as $result) {
			self::assertSame($statement['@self']['id'], $result['accessibilityStatementId'], $result['wcagCriterion']);
		}

		$evidence = (new ConformanceEvidence($this->createMock(ObjectService::class), new WcagCriteriaCatalogue(), new CsvCellSanitizer()))
			->build(statement: ['id' => $statement['@self']['id']] + $statement, records: $results, limitations: []);

		self::assertSame(50, $evidence['summary']['total']);
		self::assertCount(50, $results, 'one result per criterion, no duplicates');
		self::assertSame(0, $evidence['summary']['fail']);
		self::assertSame(0, $evidence['summary']['not-tested']);
		foreach ($evidence['criteria'] as $row) {
			self::assertContains($row['result'], ['pass', 'not-applicable'], $row['criterion']);
			self::assertNotEmpty($row['method'], $row['criterion'] . ' method');
			self::assertStringStartsWith('https://', (string)$row['evidenceReference'], $row['criterion'] . ' evidence');
			self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string)$row['testedOn'], $row['criterion'] . ' date');
		}
	}//end testEveryCriterionPassesWithItsEvidence()

	/**
	 * The audit's not-applicable criteria are the only ones that are not a pass.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/own-conformance-record-passes-wcag-aa/specs/accessibility-evidence/spec.md#scenario-a-procurement-officer-reads-learniqs-conformance
	 */
	public function testOnlyTheAuditsNotApplicableCriteriaAreNotAPass(): void {
		$notApplicable = [];
		foreach (self::shipped(schema: 'accessibility-criterion-result') as $result) {
			if ($result['result'] !== 'pass') {
				$notApplicable[] = $result['wcagCriterion'];
			}
		}

		self::assertSame(['1.2.4', '1.3.5', '2.1.4', '2.5.4'], $notApplicable);
	}//end testOnlyTheAuditsNotApplicableCriteriaAreNotAPass()
}//end class
