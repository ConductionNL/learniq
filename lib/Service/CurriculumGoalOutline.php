<?php

/**
 * Learniq Curriculum Goal Outline
 *
 * A framework's active goals in tree order, each with its text, its parent's text and whether it is a leaf.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

/**
 * A framework's active goals in tree order, each with its text, its parent's text and whether it is a leaf.
 *
 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
 */
class CurriculumGoalOutline {

	/**
	 * Constructor.
	 *
	 * @param CompetencyTree $tree The goal tree reader.
	 *
	 * @return void
	 */
	public function __construct(private readonly CompetencyTree $tree) {
	}//end __construct()

	/**
	 * The active goals in tree order, each with its text, its parent's text and whether it is a leaf.
	 *
	 * @param array<int, array<string, mixed>> $goals The framework's Competency rows.
	 *
	 * @return array<int, array{id: string, text: string, group: string, isLeaf: bool, parentId: string}>
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
	 */
	public function orderedGoals(array $goals): array {
		$tree    = $this->tree->build(goals: $goals);
		$ordered = [];
		$seen    = [];
		$stack   = array_map(static fn (string $id): array => ['id' => $id, 'parent' => ''], array_reverse((array) $tree['roots']));
		while ($stack !== []) {
			$step = array_pop($stack);
			if (isset($seen[$step['id']]) === true) {
				continue;
			}

			$seen[$step['id']] = true;
			$kids              = (array) ($tree['children'][$step['id']] ?? []);
			$goal              = (array) $tree['nodes'][$step['id']];
			$parentGoal        = [];
			if ($step['parent'] !== '') {
				$parentGoal = (array) $tree['nodes'][$step['parent']];
			}

			$group = '';
			if ($parentGoal !== []) {
				$group = $this->text(goal: $parentGoal);
			}

			$ordered[]         = [
				'id'       => $step['id'],
				'text'     => $this->text(goal: $goal),
				'group'    => $group,
				'isLeaf'   => $kids === [],
				'parentId' => $step['parent'],
			];
			foreach (array_reverse($kids) as $kid) {
				$stack[] = ['id' => (string) $kid, 'parent' => $step['id']];
			}
		}

		return $ordered;
	}//end orderedGoals()

	/**
	 * A goal's code and title as one text.
	 *
	 * @param array<string, mixed> $goal A Competency row.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
	 */
	public function text(array $goal): string {
		$parts = [(string) ($goal['code'] ?? ''), (string) ($goal['title'] ?? '')];

		return implode(separator: ' · ', array: array_filter($parts, static fn (string $part): bool => $part !== ''));
	}//end text()
}//end class
