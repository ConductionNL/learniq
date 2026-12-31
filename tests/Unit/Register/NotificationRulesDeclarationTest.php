<?php

/**
 * Learniq notification rules declaration test.
 *
 * Learniq only declares its notifications as x-openregister-notifications
 * rules in the register; OpenRegister renders and delivers them. These tests
 * read the shipped register and pin the declarations the scholiq-notifications
 * scenarios describe: the verified dialect, the learner and group recipients,
 * the grade rule that waits for its visibility moment and the absence of any
 * imperative notification code in the app.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Asserts the notification rules the register declares.
 */
class NotificationRulesDeclarationTest extends TestCase {

	/**
	 * The legacy rule keys the verified dialect does not allow.
	 *
	 * @var array<int, string>
	 */
	private const LEGACY_KEYS = [
		'channel',
		'recipient',
		'recipientField',
		'recipientFromTenantRole',
		'lifecycleEnter',
		'userPreferenceKey',
		'idempotencyKey',
		'alsoDispatchLifecycle',
		'event',
		'template',
	];

	/**
	 * The notification rules of one schema, keyed by rule name.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rules(string $schema): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return ($register['components']['schemas'][$schema]['x-openregister-notifications'] ?? []);
	}//end rules()

	/**
	 * Every rule of every schema, as "Schema.rule" => rule.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function allRules(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);
		$all      = [];
		foreach ($register['components']['schemas'] as $schema => $definition) {
			foreach (($definition['x-openregister-notifications'] ?? []) as $name => $rule) {
				$all[$schema.'.'.$name] = $rule;
			}
		}

		return $all;
	}//end allRules()

	/**
	 * Credential issuance is declared for the learner on the nc-notification channel.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scholiq-notifications/spec.md#scenario-credential-issuance-notifies-the-learner
	 */
	public function testCredentialIssuanceIsDeclaredForTheLearner(): void {
		$rule = $this->rules('Credential')['issuedToLearner'];

		$this->assertTrue($rule['enabled']);
		$this->assertSame(['nc-notification'], $rule['channels']);
		$this->assertSame([['kind' => 'field', 'field' => 'learnerUserId']], $rule['recipients']);
		$this->assertNotEmpty($rule['subject']['en']);
	}//end testCredentialIssuanceIsDeclaredForTheLearner()

	/**
	 * No class of the app creates a Nextcloud notification itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scholiq-notifications/spec.md#scenario-credential-issuance-notifies-the-learner
	 */
	public function testNoAppClassCreatesANotificationImperatively(): void {
		$offenders = [];
		$files     = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../../lib'));
		foreach ($files as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			if (str_contains((string)file_get_contents($file->getPathname()), 'createNotification(') === true) {
				$offenders[] = $file->getFilename();
			}
		}

		$this->assertSame([], $offenders);
	}//end testNoAppClassCreatesANotificationImperatively()

	/**
	 * A grade reaches the learner only once its visibility moment has passed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scholiq-notifications/spec.md#scenario-grade-availability-notifies-the-learner-only-once-visible
	 */
	public function testAGradeNotifiesOnlyOnceItIsVisible(): void {
		$rule = $this->rules('GradeEntry')['gradePublished'];

		$this->assertSame('scheduled', $rule['trigger']['type']);
		$this->assertSame('published', $rule['trigger']['filter']['lifecycle']);
		$this->assertSame(
			['operator' => 'olderThan', 'value' => 'PT0S'],
			$rule['trigger']['filter']['visibleFrom']
		);
		$this->assertSame([['kind' => 'field', 'field' => 'learnerId']], $rule['recipients']);
	}//end testAGradeNotifiesOnlyOnceItIsVisible()

	/**
	 * The expiry warning is a numeric threshold crossing, not a boolean flag.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scholiq-notifications/spec.md#scenario-legacy-boolean-expiry-flag-reworked-into-a-numeric-calculatedchange
	 */
	public function testTheExpiryWarningIsANumericThresholdCrossing(): void {
		$trigger = $this->rules('Credential')['expiringSoon']['trigger'];

		$this->assertSame('calculatedChange', $trigger['type']);
		$this->assertSame('daysUntilExpiry', $trigger['field']);
		$this->assertSame(['lte' => 30], $trigger['condition']);
		$this->assertSame(['gt' => 30], $trigger['previously']);
		$this->assertArrayNotHasKey('calculated', $trigger);
	}//end testTheExpiryWarningIsANumericThresholdCrossing()

	/**
	 * A role that was a tenant role is a groups recipient.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scholiq-notifications/spec.md#scenario-tenant-role-recipient-becomes-a-groups-recipient
	 */
	public function testATenantRoleRecipientIsAGroupsRecipient(): void {
		$rule = $this->rules('Regulation')['published'];

		$this->assertSame([['kind' => 'groups', 'groups' => ['compliance-officers']]], $rule['recipients']);
		$this->assertArrayNotHasKey('recipientFromTenantRole', $rule);
	}//end testATenantRoleRecipientIsAGroupsRecipient()

	/**
	 * The rule that watched a non-numeric field change is not declared.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scholiq-notifications/spec.md#scenario-non-numeric-field-change-rule-is-held-pending-the-engine-change
	 */
	public function testTheNonNumericFieldChangeRuleIsNotDeclared(): void {
		$this->assertArrayNotHasKey('officerAlertOnCoverageDrop', $this->rules('Regulation'));
		$this->assertSame(['published'], array_keys($this->rules('Regulation')));
	}//end testTheNonNumericFieldChangeRuleIsNotDeclared()

	/**
	 * An attendance flag notification is on unless the user turns it off.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scholiq-notifications/spec.md#scenario-default-on-delivery
	 */
	public function testAnAttendanceFlagNotificationIsOnByDefault(): void {
		$rule = $this->rules('AttendanceFlag')['flagRaised'];

		$this->assertTrue($rule['enabled']);
		$this->assertSame('created', $rule['trigger']['type']);
		$this->assertContains(['kind' => 'field', 'field' => 'learnerId'], $rule['recipients']);
		$this->assertContains(['kind' => 'field', 'field' => 'mentorId'], $rule['recipients']);
		$this->assertArrayNotHasKey('userPreferenceKey', $rule);
	}//end testAnAttendanceFlagNotificationIsOnByDefault()

	/**
	 * No rule uses a legacy key and every rule carries a Dutch and an English subject.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/scholiq-notifications/spec.md#requirement-annotated-schemas-must-declare-notifications-in-the-verified-engine-dialect
	 */
	public function testEveryRuleUsesTheVerifiedDialect(): void {
		$problems = [];
		foreach ($this->allRules() as $name => $rule) {
			foreach (self::LEGACY_KEYS as $key) {
				if (array_key_exists($key, $rule) === true) {
					$problems[] = $name.' has the legacy key '.$key;
				}
			}

			if (in_array($rule['trigger']['type'] ?? '', ['created', 'updated', 'transition', 'scheduled', 'threshold', 'calculatedChange'], true) === false) {
				$problems[] = $name.' has an unknown trigger type';
			}

			if (empty($rule['subject']['nl']) === true || empty($rule['subject']['en']) === true) {
				$problems[] = $name.' lacks a nl or en subject';
			}

			if (array_key_exists('lifecycleEnter', ($rule['trigger'] ?? [])) === true) {
				$problems[] = $name.' still uses trigger.lifecycleEnter';
			}
		}

		$this->assertSame([], $problems);
	}//end testEveryRuleUsesTheVerifiedDialect()
}//end class
