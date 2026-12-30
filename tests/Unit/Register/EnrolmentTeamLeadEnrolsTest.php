<?php

/**
 * Learniq enrolment rules for a team lead who enrols one employee.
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
 * @spec openspec/specs/enrolment/spec.md#scenario-a-team-lead-enrols-one-employee
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * A team lead may create an Enrolment that names the learner and the course,
 * it starts pending, and the learner may read it.
 */
class EnrolmentTeamLeadEnrolsTest extends TestCase {

	/**
	 * The Enrolment schema of the shipped register.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return ($register['components']['schemas']['Enrolment'] ?? []);
	}//end schema()

	/**
	 * Team leads are among the groups that may create an enrolment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-team-lead-enrols-one-employee
	 */
	public function testATeamLeadMayCreateAnEnrolment(): void {
		$this->assertContains(
			needle: 'team-leads',
			haystack: ($this->schema()['authorization']['create'] ?? [])
		);
	}//end testATeamLeadMayCreateAnEnrolment()

	/**
	 * An enrolment must name its learner and its course, and a new one is pending.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-team-lead-enrols-one-employee
	 */
	public function testAnEnrolmentNamesLearnerAndCourseAndStartsPending(): void {
		$schema = $this->schema();

		$this->assertContains(needle: 'learnerId', haystack: ($schema['required'] ?? []));
		$this->assertContains(needle: 'courseId', haystack: ($schema['required'] ?? []));
		$this->assertSame(expected: 'pending', actual: ($schema['x-openregister-lifecycle']['initial'] ?? null));
		$this->assertSame(expected: 'pending', actual: ($schema['properties']['lifecycle']['default'] ?? null));
	}//end testAnEnrolmentNamesLearnerAndCourseAndStartsPending()

	/**
	 * The learner reads the enrolments that name them, so the course shows on their page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-team-lead-enrols-one-employee
	 */
	public function testTheLearnerReadsTheirOwnEnrolment(): void {
		$this->assertContains(
			needle: ['group' => 'authenticated', 'match' => ['learnerId' => '$userId']],
			haystack: ($this->schema()['authorization']['read'] ?? [])
		);
	}//end testTheLearnerReadsTheirOwnEnrolment()
}//end class
