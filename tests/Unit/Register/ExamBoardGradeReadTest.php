<?php

/**
 * An exam-board member reads the grade their case concerns.
 *
 * GradeEntry and FinalGrade declare an `x-property-rbac.read` block whose
 * `anyOf` names the `examboard` role beside admin and the learner's own
 * entry, so a board member handling an ExemptionCase or FraudCase reads the
 * grade it is about.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/grading/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * Pins the examboard read clause on GradeEntry and FinalGrade.
 */
class ExamBoardGradeReadTest extends TestCase {

	/**
	 * The shipped register.
	 *
	 * @return array<string, mixed>
	 */
	private static function register(): array {
		return json_decode(
			json: (string)file_get_contents(filename: __DIR__ . '/../../../lib/Settings/learniq_register.json'),
			associative: true
		);
	}//end register()

	/**
	 * Both grade schemas grant read to the examboard role, next to admin and
	 * the learner's own entry, and to nobody else by role.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grading/spec.md#scenario-an-exam-board-member-reads-a-grade-tied-to-their-case
	 */
	public function testAnExamBoardMemberReadsAGradeTiedToTheirCase(): void {
		$register = self::register();

		foreach (['GradeEntry', 'FinalGrade'] as $schema) {
			$anyOf = $register['components']['schemas'][$schema]['x-property-rbac']['read']['anyOf'] ?? [];
			$roles = array_values(array_filter(array_column($anyOf, 'role')));
			sort($roles);

			self::assertSame(['admin', 'examboard'], $roles, $schema);
			self::assertContains(['match' => ['field' => 'learnerId', 'operator' => 'eq', 'value' => '$userId']], $anyOf, $schema . ' keeps the learner\'s own read');
		}
	}//end testAnExamBoardMemberReadsAGradeTiedToTheirCase()
}//end class
