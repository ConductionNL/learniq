<?php

/**
 * Learniq credential expiry tiers test.
 *
 * A credential's expiry is announced at 90, 60 and 30 days to the learner, the
 * learner's manager and the compliance officers. The three tiers are declared
 * calculated-change notices on Credential, delivered by OpenRegister; the
 * manager reaches the notice through a materialised property read from the
 * learner's profile.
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
 *
 * @spec openspec/specs/certification/spec.md#requirement-detect-expiries-on-a-daily-schedule
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Asserts the Credential expiry tiers and the manager property they read.
 */
class CredentialExpiryTiersTest extends TestCase {

	/**
	 * The Credential schema as shipped.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas']['Credential'];
	}//end schema()

	/**
	 * The tiers: rule name and the number of days before expiry it fires at.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function tiers(): array {
		return [
			'90 days' => ['expiringIn90Days', 90],
			'60 days' => ['expiringIn60Days', 60],
			'30 days' => ['expiringSoon', 30],
		];
	}//end tiers()

	/**
	 * Each tier fires once, on the day the days left cross its boundary.
	 *
	 * @param string $name The rule's name.
	 * @param int    $days The boundary in days.
	 *
	 * @return void
	 */
	#[DataProvider('tiers')]
	public function testEachTierFiresWhenTheDaysLeftCrossItsBoundary(string $name, int $days): void {
		$rule = $this->schema()['x-openregister-notifications'][$name];

		self::assertSame('calculatedChange', $rule['trigger']['type']);
		self::assertSame('daysUntilExpiry', $rule['trigger']['field']);
		self::assertSame(['lte' => $days], $rule['trigger']['condition']);
		self::assertSame(['gt' => $days], $rule['trigger']['previously']);
		self::assertTrue($rule['enabled']);
	}//end testEachTierFiresWhenTheDaysLeftCrossItsBoundary()

	/**
	 * Each tier reaches the learner, the learner's manager and the compliance officers.
	 *
	 * @param string $name The rule's name.
	 * @param int    $days The boundary in days (unused here, the recipients are the same for every tier).
	 *
	 * @return void
	 */
	#[DataProvider('tiers')]
	public function testEachTierReachesTheLearnerTheManagerAndTheComplianceOfficers(string $name, int $days): void {
		$rule = $this->schema()['x-openregister-notifications'][$name];

		self::assertGreaterThan(0, $days);
		self::assertSame(
			[
				['kind' => 'field', 'field' => 'learnerUserId'],
				['kind' => 'field', 'field' => 'learnerManagerUserId'],
				['kind' => 'groups', 'groups' => ['compliance-officers']],
			],
			$rule['recipients']
		);
		self::assertSame(['nc-notification'], $rule['channels']);
		self::assertStringContainsString((string)$days, $rule['subject']['en']);
		self::assertStringContainsString((string)$days, $rule['subject']['nl']);
	}//end testEachTierReachesTheLearnerTheManagerAndTheComplianceOfficers()

	/**
	 * The manager is read from the learner's profile into a stored, read-only property.
	 *
	 * A notification recipient reads a field of the object itself, so the manager
	 * must be a property of the credential; it follows the learner reference.
	 *
	 * @return void
	 */
	public function testTheManagerIsReadFromTheLearnersProfile(): void {
		$schema = $this->schema();

		self::assertSame(
			['schema' => 'learner-profile', 'mode' => 'relatedObject', 'field' => 'learnerId'],
			$schema['x-openregister-references']['learner']
		);

		$calculation = $schema['x-openregister-calculations']['learnerManagerUserId'];
		self::assertSame(['prop' => '@ref.learner.managerId'], $calculation['expression']);
		self::assertTrue($calculation['materialise']);

		$property = $schema['properties']['learnerManagerUserId'];
		self::assertSame('string', $property['type']);
		self::assertTrue($property['readOnly']);
		self::assertTrue($property['nullable']);
	}//end testTheManagerIsReadFromTheLearnersProfile()

	/**
	 * The reference names a schema the register carries, and the profile holds a manager id.
	 *
	 * @return void
	 */
	public function testTheReferencedProfileSchemaHoldsTheManagerId(): void {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		$profiles = array_values(array_filter(
			$register['components']['schemas'],
			static fn (array $schema): bool => (($schema['slug'] ?? '') === 'learner-profile')
		));

		self::assertCount(1, $profiles);
		self::assertSame('string', $profiles[0]['properties']['managerId']['type']);
	}//end testTheReferencedProfileSchemaHoldsTheManagerId()
}//end class
