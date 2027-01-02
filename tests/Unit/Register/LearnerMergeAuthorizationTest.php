<?php

/**
 * Learniq learner merge authorization test.
 *
 * Merging two learner accounts moves every record of one to the other, so only
 * hr and compliance officers may make the move. The register declares that on
 * the transition, which OpenRegister enforces on save and, for the page, in the
 * list of available actions.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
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
 * @spec openspec/specs/learner-account-merge/spec.md#requirement-an-administrator-merges-a-duplicate-account-from-the-learners-page
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the merge transition is limited to hr and compliance-officers.
 */
class LearnerMergeAuthorizationTest extends TestCase {

	/**
	 * The shipped transitions of LearnerProfile.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function transitions(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas']['LearnerProfile']['x-openregister-lifecycle']['transitions'];
	}//end transitions()

	/**
	 * Only hr and compliance-officers may merge; an instructor is not on the list.
	 *
	 * @return void
	 */
	public function testOnlyHrAndComplianceOfficersMayMerge(): void {
		$authorization = ($this->transitions()['merge']['authorization'] ?? null);

		$this->assertSame(['hr', 'compliance-officers'], $authorization);
		$this->assertNotContains('instructors', $authorization);
	}//end testOnlyHrAndComplianceOfficersMayMerge()

	/**
	 * The page asks the server which moves it may offer, so the authorization applies to the buttons.
	 *
	 * @return void
	 */
	public function testTheLearnerPageListsItsActionsFromTheServer(): void {
		$manifest = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../src/manifest.d/people.json'),
			true
		);
		$found = null;
		foreach ($manifest['pages'] as $page) {
			if (($page['config']['schema'] ?? null) === 'learner-profile' && isset($page['config']['lifecycleActions']) === true) {
				$found = $page['config']['lifecycleActions'];
			}
		}

		$this->assertNotNull($found, 'The learner profile page declares lifecycleActions.');
		$this->assertTrue($found['autoFetch']);
		$this->assertSame('merge', $found['transitions'][0]['action']);
	}//end testTheLearnerPageListsItsActionsFromTheServer()
}//end class
