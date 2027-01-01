<?php

/**
 * ItemAnalysis: one item's statistics per assessment, its distractor counts as chart rows and an assessment's reliability.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Analytics
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Analytics;

/**
 * Shapes item-statistics and assessment-reliability rows into the item analysis answer.
 *
 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
 */
final class ItemAnalysis {

	/**
	 * The statistics rows of one item, one per assessment, in a stable order.
	 *
	 * @param array<int,array<string,mixed>> $statistics Every item-statistics row the caller may read.
	 * @param string                         $itemId     The item to keep.
	 *
	 * @return array<int,array<string,mixed>> assessmentId, sampleSize, pValue, itemTotalCorrelation, insufficientData.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
	 */
	public function statisticsOf(array $statistics, string $itemId): array {
		$rows = array_map(self::statisticRow(...), self::rowsOf(statistics: $statistics, itemId: $itemId));
		usort($rows, static fn (array $a, array $b): int => strcmp($a['assessmentId'], $b['assessmentId']));
		return $rows;
	}//end statisticsOf()

	/**
	 * The distractor counts of one item as chart rows: one per assessment and answer option.
	 *
	 * With an assessment named only that assessment's options are returned. Without one, rows of
	 * several assessments carry the assessment in their option label, so two assessments' option A
	 * stay two distinguishable bars instead of two bars with the same label.
	 *
	 * @param array<int,array<string,mixed>> $statistics Every item-statistics row the caller may read.
	 * @param array{itemId: string, assessmentId?: string} $scope The item to keep and the assessment to keep, '' or absent for every assessment.
	 *
	 * @return array<int,array<string,int|string>> assessmentId, option, highGroup, lowGroup.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
	 */
	public function distractorsOf(array $statistics, array $scope): array {
		$assessmentId = (string)($scope['assessmentId'] ?? '');
		$kept         = [];
		foreach (self::rowsOf(statistics: $statistics, itemId: $scope['itemId']) as $row) {
			$inScope = ($assessmentId === '' || (string)($row['assessmentId'] ?? '') === $assessmentId);
			if ($inScope === true && (bool)($row['insufficientData'] ?? false) === false) {
				$kept[] = $row;
			}
		}

		$labelled = count(array_unique(array_map(static fn (array $row): string => (string)($row['assessmentId'] ?? ''), $kept))) > 1;
		$rows     = array_map(static fn (array $row): array => self::optionRows(row: $row, withAssessment: $labelled), $kept);

		return array_merge(...$rows);
	}//end distractorsOf()

	/**
	 * The reliability of one assessment, or null when none was computed or none was asked for.
	 *
	 * @param array<int,array<string,mixed>> $reliabilities Every assessment-reliability row the caller may read.
	 * @param string                         $assessmentId  The assessment, '' for none.
	 *
	 * @return array<string,mixed>|null cronbachAlpha, sampleSize, itemCount, insufficientData, minSampleSize.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
	 */
	public function reliabilityOf(array $reliabilities, string $assessmentId): ?array {
		foreach ($reliabilities as $row) {
			if ($assessmentId !== '' && (string)($row['assessmentId'] ?? '') === $assessmentId) {
				return self::reliabilityRow(row: $row);
			}
		}

		return null;
	}//end reliabilityOf()

	/**
	 * The rows that belong to one item.
	 *
	 * @param array<int,array<string,mixed>> $statistics Item-statistics rows.
	 * @param string                         $itemId     The item to keep.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function rowsOf(array $statistics, string $itemId): array {
		return array_values(array_filter($statistics, static fn (array $row): bool => (string)($row['itemId'] ?? '') === $itemId));
	}//end rowsOf()

	/**
	 * One statistics row in the answer's shape.
	 *
	 * @param array<string,mixed> $row An item-statistics row.
	 *
	 * @return array<string,mixed>
	 */
	private static function statisticRow(array $row): array {
		return [
			'assessmentId'         => (string)($row['assessmentId'] ?? ''),
			'sampleSize'           => (int)($row['sampleSize'] ?? 0),
			'pValue'               => self::number(value: ($row['pValue'] ?? null)),
			'itemTotalCorrelation' => self::number(value: ($row['itemTotalCorrelation'] ?? null)),
			'insufficientData'     => (bool)($row['insufficientData'] ?? false),
		];
	}//end statisticRow()

	/**
	 * The chart rows of one statistics row's answer options.
	 *
	 * @param array<string,mixed> $row            An item-statistics row.
	 * @param bool                $withAssessment Whether the option label names the assessment.
	 *
	 * @return array<int,array<string,int|string>>
	 */
	private static function optionRows(array $row, bool $withAssessment): array {
		$assessment = (string)($row['assessmentId'] ?? '');
		$prefix     = self::labelPrefix(assessment: $assessment, withAssessment: $withAssessment);

		return array_values(
			array_map(
				static fn (array $option): array => [
					'assessmentId' => $assessment,
					'option'       => $prefix.(string)($option['optionId'] ?? ''),
					'highGroup'    => (int)($option['selectedByHighGroup'] ?? 0),
					'lowGroup'     => (int)($option['selectedByLowGroup'] ?? 0),
				],
				array_filter((array)($row['distractorAnalysis'] ?? []), 'is_array')
			)
		);
	}//end optionRows()

	/**
	 * The assessment prefix of an option label, empty when the chart shows one assessment.
	 *
	 * @param string $assessment     The assessment id.
	 * @param bool   $withAssessment Whether the label names the assessment.
	 *
	 * @return string
	 */
	private static function labelPrefix(string $assessment, bool $withAssessment): string {
		if ($withAssessment === false) {
			return '';
		}

		return $assessment.': ';
	}//end labelPrefix()

	/**
	 * One reliability row in the answer's shape.
	 *
	 * @param array<string,mixed> $row An assessment-reliability row.
	 *
	 * @return array<string,mixed>
	 */
	private static function reliabilityRow(array $row): array {
		return [
			'cronbachAlpha'    => self::number(value: ($row['cronbachAlpha'] ?? null)),
			'sampleSize'       => (int)($row['sampleSize'] ?? 0),
			'itemCount'        => (int)($row['itemCount'] ?? 0),
			'insufficientData' => (bool)($row['insufficientData'] ?? false),
			'minSampleSize'    => (int)($row['reliabilityMinSampleSize'] ?? 30),
		];
	}//end reliabilityRow()

	/**
	 * A figure rounded to two decimals, or null when there is none.
	 *
	 * @param mixed $value The stored figure.
	 *
	 * @return float|null
	 */
	private static function number(mixed $value): ?float {
		if (is_numeric($value) === false) {
			return null;
		}

		return round((float)$value, 2);
	}//end number()
}//end class
