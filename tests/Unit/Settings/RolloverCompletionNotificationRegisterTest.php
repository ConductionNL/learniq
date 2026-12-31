<?php

/**
 * The school-year rollover plan's notification rules, read from the shipped
 * register: who is told when a plan completes or fails, and in which languages.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * school-year-rollover: the executor, and nobody else, is notified when a plan ends.
 */
class RolloverCompletionNotificationRegisterTest extends TestCase {
	/**
	 * The RolloverPlan schema as shipped.
	 *
	 * @var array<string, mixed>
	 */
	private array $schema = [];

	/**
	 * Read the shipped register.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$this->schema = $register['components']['schemas']['RolloverPlan'];
	}//end setUp()

	/**
	 * The rules of the plan, by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rules(): array {
		return $this->schema['x-openregister-notifications'];
	}//end rules()

	/**
	 * Both end states have exactly one rule each, and nothing else is announced.
	 *
	 * @return void
	 */
	public function testOnlyCompletedAndFailedAreAnnounced(): void {
		$this->assertSame(['rolloverCompleted', 'rolloverFailed'], array_keys($this->rules()));
	}//end testOnlyCompletedAndFailedAreAnnounced()

	/**
	 * The completed rule fires on the lifecycle's own complete transition, which ends in completed.
	 *
	 * @return void
	 */
	public function testTheCompletedRuleFiresWhenThePlanCompletes(): void {
		$rule = $this->rules()['rolloverCompleted'];
		$transitions = $this->schema['x-openregister-lifecycle']['transitions'];

		$this->assertTrue($rule['enabled']);
		$this->assertSame('transition', $rule['trigger']['type']);
		$this->assertSame('complete', $rule['trigger']['action']);
		$this->assertSame('completed', $transitions['complete']['to']);
	}//end testTheCompletedRuleFiresWhenThePlanCompletes()

	/**
	 * The failed rule fires on the lifecycle's own fail transition, which ends in failed.
	 *
	 * @return void
	 */
	public function testTheFailedRuleFiresWhenThePlanFails(): void {
		$rule = $this->rules()['rolloverFailed'];
		$transitions = $this->schema['x-openregister-lifecycle']['transitions'];

		$this->assertTrue($rule['enabled']);
		$this->assertSame('fail', $rule['trigger']['action']);
		$this->assertSame('failed', $transitions['fail']['to']);
	}//end testTheFailedRuleFiresWhenThePlanFails()

	/**
	 * The one recipient of each rule is the person who executed the plan; no learner is told.
	 *
	 * @return void
	 */
	public function testOnlyTheExecutorIsNotifiedAndThroughANextcloudNotification(): void {
		foreach ($this->rules() as $name => $rule) {
			$this->assertSame([['kind' => 'field', 'field' => 'executedBy']], $rule['recipients'], $name);
			$this->assertSame(['nc-notification'], $rule['channels'], $name);
		}

		$this->assertArrayHasKey('executedBy', $this->schema['properties']);
	}//end testOnlyTheExecutorIsNotifiedAndThroughANextcloudNotification()

	/**
	 * Each subject is written in Dutch and English and names the target school year.
	 *
	 * @return void
	 */
	public function testEverySubjectIsInDutchAndEnglishAndNamesTheYear(): void {
		foreach ($this->rules() as $name => $rule) {
			$this->assertSame(['nl', 'en'], array_keys($rule['subject']), $name);
			foreach ($rule['subject'] as $language => $text) {
				$this->assertStringContainsString('{{toAcademicYear}}', $text, $name . ' ' . $language);
			}
		}

		$this->assertArrayHasKey('toAcademicYear', $this->schema['properties']);
	}//end testEverySubjectIsInDutchAndEnglishAndNamesTheYear()
}//end class
