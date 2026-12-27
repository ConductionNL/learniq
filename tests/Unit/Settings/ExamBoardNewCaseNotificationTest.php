<?php

/**
 * A new exemption request or fraud case tells the exam board (exam-board spec).
 *
 * The notice is declared on each schema as an `x-openregister-notifications`
 * rule that fires when the case is created. These tests read the shipped
 * register, so a rule that is switched off, fires on another trigger or
 * reaches another group fails them.
 *
 * @category Test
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
 * @spec openspec/specs/exam-board/spec.md#scenario-exam-board-members-are-notified-of-a-new-case
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use OCA\Learniq\Service\DashboardRoleService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The notice a new case sends to the exam board.
 */
class ExamBoardNewCaseNotificationTest extends TestCase {

	/**
	 * The two case schemas and the rule each declares for a new case.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function newCaseRules(): array {
		return [
			'an exemption request' => ['ExemptionCase', 'submittedForAssessment'],
			'a fraud case'         => ['FraudCase', 'reported'],
		];

	}//end newCaseRules()

	/**
	 * Creating the case notifies the exam board group, in the app's notification channel.
	 *
	 * @param string $schema The schema name.
	 * @param string $rule   The rule that fires on creation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/exam-board/spec.md#scenario-exam-board-members-are-notified-of-a-new-case
	 */
	#[DataProvider('newCaseRules')]
	public function testANewCaseNotifiesTheExamBoard(string $schema, string $rule): void {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);
		$declared = $register['components']['schemas'][$schema]['x-openregister-notifications'][$rule];

		self::assertSame('created', $declared['trigger']['type']);
		self::assertTrue($declared['enabled']);
		self::assertSame(['nc-notification'], $declared['channels']);
		self::assertSame(
			[['kind' => 'groups', 'groups' => [DashboardRoleService::EXAM_BOARD_GROUP]]],
			$declared['recipients'],
			'the whole exam board, and nobody else, is told'
		);
		self::assertNotEmpty($declared['subject']['en']);
		self::assertNotEmpty($declared['subject']['nl']);

	}//end testANewCaseNotifiesTheExamBoard()

}//end class
