<?php

/**
 * Unit tests for a coordinator's action plan for a pupil.
 *
 * Asserts what `lib/Settings/learniq_register.json` declares for a LearningPlan
 * of kind `handelingsplan` and that the learner profile page in
 * `src/manifest.d/people.json` lists the learner's plans and opens each one.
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/learning-plan/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the register and the profile panel for a pupil's action plan.
 */
class LearningPlanActionPlanTest extends TestCase {

	/**
	 * Read and decode a JSON file of the app.
	 *
	 * @param string $path The path from the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function json(string $path): array {
		$raw = file_get_contents(filename: __DIR__ . '/../../../' . $path);
		$this->assertNotFalse(condition: $raw, message: $path . ' must be readable');
		$decoded = json_decode(json: $raw, associative: true);
		$this->assertIsArray(actual: $decoded, message: $path . ' must be valid JSON');

		return $decoded;

	}//end json()

	/**
	 * Find the first block with the given id anywhere in a decoded document.
	 *
	 * @param mixed  $node The node to search.
	 * @param string $id   The block id.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function block(mixed $node, string $id): ?array {
		if (is_array(value: $node) === false) {
			return null;
		}

		if (($node['id'] ?? null) === $id) {
			return $node;
		}

		foreach ($node as $child) {
			$found = self::block(node: $child, id: $id);
			if ($found !== null) {
				return $found;
			}
		}

		return null;

	}//end block()

	/**
	 * A plan of kind handelingsplan for a learner is stored as a draft, and
	 * names the learner and its coordinator.
	 *
	 * @return void
	 * @spec   openspec/specs/learning-plan/spec.md#scenario-a-coordinator-writes-an-action-plan-for-a-pupil
	 */
	public function testAnActionPlanIsADraftNamingLearnerAndCoordinator(): void {
		$plan = $this->json(path: 'lib/Settings/learniq_register.json')['components']['schemas']['LearningPlan'];

		$this->assertContains(needle: 'handelingsplan', haystack: $plan['properties']['kind']['enum']);
		$this->assertSame(expected: 'draft', actual: $plan['x-openregister-lifecycle']['initial']);
		foreach (['learnerId', 'kind', 'coordinatorId'] as $field) {
			$this->assertContains(needle: $field, haystack: $plan['required'], message: $field . ' is required');
		}

	}//end testAnActionPlanIsADraftNamingLearnerAndCoordinator()

	/**
	 * The learner profile page lists the learner's plans and a row opens the plan.
	 *
	 * @return void
	 */
	public function testThePupilsProfileListsThePlanAndOpensIt(): void {
		$panel = self::block(node: $this->json(path: 'src/manifest.d/people.json'), id: 'lprof-plans');

		$this->assertNotNull(actual: $panel, message: 'the learner profile has a learning plans panel');
		$this->assertSame(expected: 'object-list', actual: $panel['type']);
		$this->assertSame(expected: 'learning-plan', actual: $panel['content']['schema']);
		$this->assertArrayHasKey(key: 'learnerId', array: $panel['content']['filter']);
		$this->assertSame(expected: 'LearningPlanDetail', actual: $panel['content']['rowRoute']);

	}//end testThePupilsProfileListsThePlanAndOpensIt()
}//end class
