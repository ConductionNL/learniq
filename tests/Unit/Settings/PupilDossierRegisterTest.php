<?php

/**
 * Unit tests for the pupil dossier incident declarations in the register.
 *
 * Verifies that BehaviourIncident and FirstAidIncident carry their follow-up history and the
 * open, in handling, resolved lifecycle, and that DossierNote and FirstAidIncident are read
 * through a closed list of groups plus the author or reporter, never by every signed-in user.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the pupil dossier register declarations.
 */
class PupilDossierRegisterTest extends TestCase {

	/**
	 * Decoded register schemas.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas;

	/**
	 * Load the register schemas once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$path          = __DIR__ . '/../../../lib/Settings/learniq_register.json';
		$config        = json_decode((string)file_get_contents($path), true);
		$this->schemas = $config['components']['schemas'];

	}//end setUp()

	/**
	 * The incident schemas that keep a follow-up history and resolve.
	 *
	 * @return array<string, array{string}>
	 */
	public static function incidentSchemas(): array {
		return [
			'BehaviourIncident' => ['BehaviourIncident'],
			'FirstAidIncident'  => ['FirstAidIncident'],
		];
	}//end incidentSchemas()

	/**
	 * An incident starts open, moves to in handling, and resolves from either open state.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-a-behaviour-incident-tracks-follow-up-to-resolution
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-a-first-aid-incident-tracks-follow-up-to-resolution
	 */
	#[DataProvider('incidentSchemas')]
	public function testAnIncidentKeepsItsFollowUpAndResolves(string $schema): void {
		$declared  = $this->schemas[$schema];
		$lifecycle = $declared['x-openregister-lifecycle'];

		self::assertSame(expected: 'lifecycle', actual: $lifecycle['property']);
		self::assertSame(expected: 'open', actual: $lifecycle['initial']);
		self::assertSame(expected: ['from' => 'open', 'to' => 'in-handling'], actual: $lifecycle['transitions']['startHandling']);
		self::assertSame(expected: ['open', 'in-handling'], actual: $lifecycle['transitions']['resolve']['from']);
		self::assertSame(expected: 'resolved', actual: $lifecycle['transitions']['resolve']['to']);
		self::assertSame(expected: 'array', actual: $declared['properties']['followUpActions']['type']);
		self::assertArrayHasKey(key: 'resolution', array: $declared['properties']);
		self::assertFalse(condition: $declared['x-openregister']['hardDelete']);

	}//end testAnIncidentKeepsItsFollowUpAndResolves()

	/**
	 * A dossier note and a first-aid incident are readable by admin, mentor, coordinator and the author or reporter, and nobody else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-a-user-outside-the-enforced-floor-cannot-read-a-dossiernote-at-all
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-only-admin-mentor-coordinator-or-the-reporting-staff-member-can-read-an-incident
	 */
	public function testNotesAndFirstAidIncidentsAreReadFailClosed(): void {
		foreach (['DossierNote' => 'authorId', 'FirstAidIncident' => 'reportedBy'] as $schema => $ownerField) {
			$read = $this->schemas[$schema]['x-property-rbac']['read'];

			self::assertSame(expected: ['anyOf'], actual: array_keys($read), message: $schema);
			self::assertSame(
				expected: [
					['role' => 'admin'],
					['role' => 'mentor'],
					['role' => 'coordinator'],
					['match' => ['field' => $ownerField, 'operator' => 'eq', 'value' => '$userId']],
				],
				actual: $read['anyOf'],
				message: $schema . ' is read by someone it should not be'
			);
		}

	}//end testNotesAndFirstAidIncidentsAreReadFailClosed()
}//end class
