<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/exam-board/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The shipped FraudCase and ExemptionCase schemas: a fraud case can be filed
 * before its grade exists, and a decision notifies the people it is about.
 */
class ExamBoardCaseRegisterTest extends TestCase {

	/**
	 * One schema of the shipped register.
	 *
	 * @param string $name The schema name.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(string $name): array {
		$register = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/learniq_register.json'), true);

		return $register['components']['schemas'][$name];
	}//end schema()

	/**
	 * A fraud case about a submission needs no grade entry: the grade link is
	 * optional and nullable, and the source kind and submission are what it
	 * is filed on. Nothing makes the link read-only, so it can be set later.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/exam-board/spec.md#scenario-a-fraud-case-is-filed-before-any-gradeentry-exists
	 */
	public function testAFraudCaseIsFiledBeforeAnyGradeEntryExists(): void {
		$schema = self::schema(name: 'FraudCase');
		$link = $schema['properties']['contestedGradeEntryId'];

		self::assertNotContains(needle: 'contestedGradeEntryId', haystack: $schema['required']);
		self::assertTrue($link['nullable']);
		self::assertSame(expected: 'GradeEntry', actual: $link['$ref']);
		self::assertArrayNotHasKey('readOnly', $link);
		self::assertArrayNotHasKey('immutable', $link);

		self::assertContains(needle: 'sourceKind', haystack: $schema['required']);
		self::assertContains(needle: 'assignment-submission', haystack: $schema['properties']['sourceKind']['enum']);
		self::assertSame(expected: 'Submission', actual: $schema['properties']['submissionId']['$ref']);
		self::assertContains(needle: 'instructors', haystack: $schema['authorization']['create']);
		self::assertContains(needle: 'instructors', haystack: $schema['authorization']['update']);
	}//end testAFraudCaseIsFiledBeforeAnyGradeEntryExists()

	/**
	 * A granted or rejected exemption notifies the learner who asked; a
	 * decided fraud case notifies the accused learner and the reporter.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/exam-board/spec.md#scenario-affected-parties-are-notified-of-a-decision
	 */
	public function testAffectedPartiesAreNotifiedOfADecision(): void {
		$exemption = self::schema(name: 'ExemptionCase');
		$fraud = self::schema(name: 'FraudCase');

		$expected = [
			[$exemption, 'grant', [['kind' => 'field', 'field' => 'learnerUserId']]],
			[$exemption, 'reject', [['kind' => 'field', 'field' => 'learnerUserId']]],
			[$fraud, 'decide', [['kind' => 'field', 'field' => 'accusedLearnerUserId'], ['kind' => 'field', 'field' => 'reporterId']]],
		];
		foreach ($expected as [$schema, $action, $recipients]) {
			$rules = array_values(
				array_filter(
					$schema['x-openregister-notifications'],
					static fn (array $rule): bool => ($rule['trigger']['type'] ?? '') === 'transition' && ($rule['trigger']['action'] ?? '') === $action
				)
			);

			self::assertCount(1, $rules, $action);
			self::assertTrue($rules[0]['enabled'], $action);
			self::assertSame(expected: $recipients, actual: $rules[0]['recipients'], message: $action);
			self::assertArrayHasKey($action, $schema['x-openregister-lifecycle']['transitions'], $action);
		}

		self::assertSame(expected: 'decided', actual: $fraud['x-openregister-lifecycle']['transitions']['decide']['to']);
		self::assertSame(expected: 'granted', actual: $exemption['x-openregister-lifecycle']['transitions']['grant']['to']);
		self::assertSame(expected: 'rejected', actual: $exemption['x-openregister-lifecycle']['transitions']['reject']['to']);
	}//end testAffectedPartiesAreNotifiedOfADecision()

	/**
	 * A new exemption request or fraud case notifies every member of the
	 * compliance-officers group, which is the exam board in this app.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/exam-board/spec.md#scenario-exam-board-members-are-notified-of-a-new-case
	 */
	public function testExamBoardIsNotifiedOfANewCase(): void {
		foreach (['ExemptionCase', 'FraudCase'] as $name) {
			$rules = array_values(
				array_filter(
					self::schema(name: $name)['x-openregister-notifications'],
					static fn (array $rule): bool => ($rule['trigger']['type'] ?? '') === 'created'
				)
			);

			self::assertCount(expectedCount: 1, haystack: $rules, message: $name);
			self::assertTrue(condition: $rules[0]['enabled'], message: $name);
			self::assertContains(needle: 'nc-notification', haystack: $rules[0]['channels'], message: $name);
			self::assertSame(
				expected: [['kind' => 'groups', 'groups' => ['compliance-officers']]],
				actual: $rules[0]['recipients'],
				message: $name
			);
		}
	}//end testExamBoardIsNotifiedOfANewCase()
}//end class
