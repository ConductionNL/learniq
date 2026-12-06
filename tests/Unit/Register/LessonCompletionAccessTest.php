<?php

/**
 * Learniq LessonCompletion access-rule test.
 *
 * A learner marks a text lesson complete, and a SCORM or cmi5 lesson records
 * its completion in the learner's own session. Both write a LessonCompletion
 * as the learner. The schema only let staff groups create and update one, so
 * a real learner got a 403 on both paths (decision 30 Nov 2026, option a):
 * create and update now also admit a signed-in user whose own id is the row's
 * learnerId, so a learner records only their own completion.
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
 * @spec openspec/specs/progress-tracking/spec.md#requirement-learners-can-self-report-completion-of-non-xapi-content
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the enforced write audience of LessonCompletion.
 */
class LessonCompletionAccessTest extends TestCase {

	private const OWN_ROW = ['group' => 'authenticated', 'match' => ['learnerId' => '$userId']];

	private const STAFF = ['instructors', 'hr', 'compliance-officers', 'team-leads'];

	/**
	 * The LessonCompletion schema as shipped.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas']['LessonCompletion'];
	}//end schema()

	/**
	 * A learner creates and updates only a completion that names them; staff keep their rights.
	 *
	 * @return void
	 */
	public function testALearnerWritesOnlyTheirOwnCompletion(): void {
		$authorization = ($this->schema()['authorization'] ?? []);

		$this->assertSame(expected: [...self::STAFF, self::OWN_ROW], actual: ($authorization['create'] ?? null));
		$this->assertSame(expected: [...self::STAFF, self::OWN_ROW], actual: ($authorization['update'] ?? null));
	}//end testALearnerWritesOnlyTheirOwnCompletion()

	/**
	 * No plain 'authenticated' grant: a signed-in user cannot write a completion for someone else,
	 * and nobody but an admin deletes one.
	 *
	 * @return void
	 */
	public function testNoUnscopedWriteAndNoDelete(): void {
		$authorization = ($this->schema()['authorization'] ?? []);

		$this->assertNotContains(needle: 'authenticated', haystack: $authorization['create']);
		$this->assertNotContains(needle: 'authenticated', haystack: $authorization['update']);
		$this->assertArrayNotHasKey(key: 'delete', array: $authorization);
	}//end testNoUnscopedWriteAndNoDelete()
}//end class
