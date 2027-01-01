<?php

/**
 * The learner page offers the merge the way the learner-account-merge spec says.
 *
 * The page action is manifest configuration, so these tests read the
 * LearnerProfileDetail page and the learner-profile lifecycle and compare
 * them with the spec: one `merge` action for an active profile, a picker of
 * the other active profiles, a required `mergedInto`, no `delete`, and a
 * "Merged into" link on a merged profile.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/learner-account-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * The merge action and the "Merged into" row of the learner page.
 */
class LearnerMergePageActionTest extends TestCase {

	/**
	 * The `config` of the LearnerProfileDetail page.
	 *
	 * @return array<string, mixed>
	 */
	private function pageConfig(): array {
		$file  = __DIR__ . '/../../../src/manifest.d/people.json';
		$json  = json_decode((string)file_get_contents($file), true);
		$pages = array_filter((array)$json['pages'], static fn (array $page): bool => ($page['id'] ?? '') === 'LearnerProfileDetail');

		$this->assertCount(1, $pages, 'LearnerProfileDetail must be declared once');

		return (array)array_values($pages)[0]['config'];

	}//end pageConfig()

	/**
	 * The page offers exactly one transition, merge, and never delete.
	 *
	 * @return void
	 */
	public function testThePageOffersTheMergeAndNoDelete(): void {
		$transitions = (array)$this->pageConfig()['lifecycleActions']['transitions'];

		$this->assertCount(1, $transitions);
		$this->assertSame('active', $transitions[0]['from']);
		$this->assertSame('merged', $transitions[0]['to']);
		$this->assertSame('merge', $transitions[0]['action']);
		$this->assertSame('Merge into another account', $transitions[0]['label']);
		$this->assertNotEmpty($transitions[0]['confirm']);
		$this->assertSame([['field' => 'mergedInto', 'required' => true]], $transitions[0]['inputs']);

	}//end testThePageOffersTheMergeAndNoDelete()

	/**
	 * The picker lists active profiles and leaves out the one being merged.
	 *
	 * @return void
	 */
	public function testThePickerOffersOtherActiveProfilesOnly(): void {
		$inputs = (array)$this->pageConfig()['lifecycleActions']['inputs']['merge'];

		$this->assertCount(1, $inputs);
		$this->assertSame('mergedInto', $inputs[0]['field']);
		$this->assertSame(['lifecycle' => 'active'], $inputs[0]['picker']['filter']);
		$this->assertTrue($inputs[0]['picker']['excludeSelf']);

	}//end testThePickerOffersOtherActiveProfilesOnly()

	/**
	 * The register's merge transition is guarded and asks for the survivor.
	 *
	 * @return void
	 */
	public function testTheRegisterGuardsTheMergeTransition(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$schema   = $register['components']['schemas']['LearnerProfile'] ?? null;

		$this->assertIsArray($schema, 'the LearnerProfile schema must exist');

		$merge = $schema['x-openregister-lifecycle']['transitions']['merge'];
		$this->assertSame('OCA\\Learniq\\Lifecycle\\LearnerMergeGuard', $merge['requires']);
		$this->assertSame('merged', $merge['to']);
		$this->assertSame([['field' => 'mergedInto', 'required' => true]], $merge['inputs']);

	}//end testTheRegisterGuardsTheMergeTransition()

	/**
	 * The merge is an update of the profile, and only hr and compliance-officers may update it,
	 * so a user in `instructors` only is offered no merge.
	 *
	 * @spec openspec/specs/learner-account-merge/spec.md#scenario-a-teacher-does-not-see-the-action
	 *
	 * @return void
	 */
	public function testOnlyHrAndComplianceOfficersMayUpdateAProfile(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$schema   = $register['components']['schemas']['LearnerProfile'];

		$this->assertSame(['hr', 'compliance-officers'], $schema['authorization']['update']);
		$this->assertNotContains('instructors', $schema['authorization']['update']);
		$this->assertContains('instructors', $schema['authorization']['read']);

	}//end testOnlyHrAndComplianceOfficersMayUpdateAProfile()

	/**
	 * A merged profile shows "Merged into" as a link to the survivor.
	 *
	 * @return void
	 */
	public function testAMergedProfileLinksToTheSurvivor(): void {
		$row = $this->findRow(node: $this->pageConfig()['widgets']);

		$this->assertNotNull($row, 'a "Merged into" row must be declared');
		$this->assertSame('Merged into', $row['label']);
		$this->assertSame(['field' => 'lifecycle', 'op' => 'eq', 'value' => 'merged'], $row['when']);
		$this->assertSame('fullName', $row['resolve']['labelField']);
		$this->assertSame('LearnerProfileDetail', $row['route']['name']);
		$this->assertSame('@source.mergedInto', $row['route']['params']['id']);

	}//end testAMergedProfileLinksToTheSurvivor()

	/**
	 * The row that reads `mergedInto`, searched through the nested widgets.
	 *
	 * @param mixed $node The decoded manifest part.
	 *
	 * @return array<string, mixed>|null The row, or null when there is none.
	 */
	private function findRow(mixed $node): ?array {
		if (is_array($node) === false) {
			return null;
		}

		if (($node['path'] ?? '') === 'mergedInto') {
			return $node;
		}

		foreach ($node as $child) {
			$found = $this->findRow(node: $child);
			if ($found !== null) {
				return $found;
			}
		}

		return null;

	}//end findRow()
}//end class
