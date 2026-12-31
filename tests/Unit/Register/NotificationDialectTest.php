<?php

/**
 * Every notification rule in the register uses the verified engine dialect.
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
 * @spec openspec/specs/scholiq-notifications/spec.md#requirement-annotated-schemas-must-declare-notifications-in-the-verified-engine-dialect
 * @spec openspec/specs/scholiq-notifications/spec.md#requirement-field-recipients-must-resolve-to-nextcloud-user-ids-and-tenant-roles-must-map-to-groups
 * @spec openspec/specs/scholiq-notifications/spec.md#requirement-core-learner-events-must-emit-declarative-nc-notification-rules
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the notification rules to the keys, triggers, channels and recipients the engine reads.
 */
class NotificationDialectTest extends TestCase {

	private const TRIGGER_TYPES = ['created', 'updated', 'transition', 'scheduled', 'threshold', 'calculatedChange'];

	private const RECIPIENT_KINDS = ['field', 'groups', 'object-acl'];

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
	 * Every rule as "Schema.rule" => [schema, rule].
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function rules(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$found = [];
		foreach ($register['components']['schemas'] as $name => $schema) {
			foreach (($schema['x-openregister-notifications'] ?? []) as $ruleName => $rule) {
				if (is_array($rule) === true && isset($rule['trigger']) === true) {
					$found[$name . '.' . $ruleName] = [$schema, $rule];
				}
			}
		}

		return $found;
	}//end rules()

	/**
	 * The scan reads real rules, so an empty one cannot pass.
	 *
	 * @return void
	 */
	public function testTheScanFindsTheDeclaredRules(): void {
		self::assertGreaterThanOrEqual(60, count(self::rules()));
	}//end testTheScanFindsTheDeclaredRules()

	/**
	 * A rule uses a trigger type the engine knows and none of the legacy keys.
	 *
	 * @param array<string, mixed> $schema The schema holding the rule.
	 * @param array<string, mixed> $rule The rule.
	 *
	 * @return void
	 *
	 */
	#[DataProvider('ruleProvider')]
	public function testARuleUsesOnlyVerifiedKeys(array $schema, array $rule): void {
		self::assertContains($rule['trigger']['type'] ?? '', self::TRIGGER_TYPES);
		self::assertSame([], array_values(array_intersect(self::LEGACY_KEYS, array_keys($rule))));
		self::assertArrayNotHasKey('lifecycleEnter', $rule['trigger']);
		self::assertArrayNotHasKey('userPreferenceKey', $rule['trigger']);
		if (($rule['trigger']['type'] ?? '') === 'calculatedChange') {
			self::assertIsString($rule['trigger']['field'] ?? null);
			self::assertIsArray($rule['trigger']['condition'] ?? null);
		}
	}//end testARuleUsesOnlyVerifiedKeys()

	/**
	 * A rule has a Dutch and an English subject and says how it is delivered.
	 *
	 * @param array<string, mixed> $schema The schema holding the rule.
	 * @param array<string, mixed> $rule The rule.
	 *
	 * @return void
	 *
	 */
	#[DataProvider('ruleProvider')]
	public function testARuleCarriesBothLanguagesAndAChannel(array $schema, array $rule): void {
		self::assertNotSame('', trim((string)($rule['subject']['nl'] ?? '')));
		self::assertNotSame('', trim((string)($rule['subject']['en'] ?? '')));
		self::assertNotSame([], $rule['channels'] ?? []);
		self::assertNotSame([], array_filter($rule['channels'], static fn (mixed $channel): bool => $channel === 'nc-notification' || $channel === 'activity'));
	}//end testARuleCarriesBothLanguagesAndAChannel()

	/**
	 * A recipient is a field of the schema or a list of groups, never a tenant-role word.
	 *
	 * @param array<string, mixed> $schema The schema holding the rule.
	 * @param array<string, mixed> $rule The rule.
	 *
	 * @return void
	 *
	 */
	#[DataProvider('ruleProvider')]
	public function testARecipientIsAFieldOrGroups(array $schema, array $rule): void {
		self::assertNotSame([], $rule['recipients'] ?? []);
		foreach ($rule['recipients'] as $recipient) {
			self::assertContains($recipient['kind'] ?? '', self::RECIPIENT_KINDS);
			if ($recipient['kind'] === 'field') {
				self::assertNotSame('', (string)($recipient['field'] ?? ''));
				self::assertStringNotContainsString('@self', (string)$recipient['field']);
			}

			if ($recipient['kind'] === 'groups') {
				self::assertNotSame([], $recipient['groups'] ?? []);
			}
		}
	}//end testARecipientIsAFieldOrGroups()

	/**
	 * A credential issued reaches the learner through a declared rule on the credential.
	 *
	 * @return void
	 */
	public function testCredentialIssuanceNotifiesTheLearner(): void {
		$rule = self::rules()['Credential.issuedToLearner'][1];

		self::assertSame('created', $rule['trigger']['type']);
		self::assertContains('nc-notification', $rule['channels']);
		self::assertSame([['kind' => 'field', 'field' => 'learnerUserId']], $rule['recipients']);
	}//end testCredentialIssuanceNotifiesTheLearner()

	/**
	 * A credential rule that depends on days until expiry crosses a threshold instead of reading a flag.
	 *
	 * @return void
	 */
	public function testExpiryRulesCrossANumericThreshold(): void {
		$rule = self::rules()['Credential.expiringIn90Days'][1];

		self::assertSame('calculatedChange', $rule['trigger']['type']);
		self::assertSame('daysUntilExpiry', $rule['trigger']['field']);
		self::assertSame(['lte' => 90], $rule['trigger']['condition']);
		self::assertSame(['gt' => 90], $rule['trigger']['previously']);
	}//end testExpiryRulesCrossANumericThreshold()

	/**
	 * Provides every rule for the data-driven checks.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function ruleProvider(): array {
		return self::rules();
	}//end ruleProvider()
}//end class
