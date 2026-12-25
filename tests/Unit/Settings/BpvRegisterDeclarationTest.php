<?php

/**
 * Unit tests for the BPV schemas the register declares.
 *
 * Asserts the lifecycles, relations, calculations and the append-only signature
 * record that `lib/Settings/learniq_register.json` declares for the BPV domain,
 * the file OpenRegister reads to store and enforce them.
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
 *
 * @spec openspec/specs/bpv/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies what the register declares for the BPV objects.
 */
class BpvRegisterDeclarationTest extends TestCase {

	/**
	 * The schemas of the register.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas;

	/**
	 * Load the register once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$decoded = json_decode($raw, true);
		$this->assertIsArray($decoded, 'learniq_register.json must be valid JSON');
		$this->schemas = $decoded['components']['schemas'];

	}//end setUp()

	/**
	 * Return one schema, failing when the register does not declare it.
	 *
	 * @param string $name Schema name.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function schema(string $name): array {
		$this->assertArrayHasKey($name, $this->schemas, "the register MUST declare $name");

		return $this->schemas[$name];
	}//end schema()

	/**
	 * Every BPV object is a schema with its own lifecycle, relations and calculations.
	 *
	 * @return void
	 * @spec   openspec/specs/bpv/spec.md#scenario-bpv-objects-persisted-in-openregister
	 */
	public function testEveryBpvObjectIsDeclaredWithItsLifecycleRelationsAndCalculations(): void {
		$lifecycleStart = [
			'BpvPlacement'         => 'proposed',
			'Praktijkovereenkomst' => 'draft',
			'WerkprocesAssessment' => 'draft',
			'BpvVisitReport'       => 'draft',
		];
		foreach ($lifecycleStart as $name => $initial) {
			$lifecycle = $this->schema($name)['x-openregister-lifecycle'] ?? null;
			$this->assertIsArray($lifecycle, "$name MUST declare a lifecycle");
			$this->assertSame($initial, $lifecycle['initial'], "$name starts in $initial");
			$this->assertNotEmpty($lifecycle['transitions'], "$name MUST declare its transitions");
			$this->assertTrue($this->schema($name)['x-openregister']['active'], "$name is stored");
		}

		$relations = [
			'Praktijkovereenkomst' => ['bpvPlacementId' => 'BpvPlacement'],
			'PokSignature'         => ['subjectId' => 'Praktijkovereenkomst'],
			'WerkprocesAssessment' => ['bpvPlacementId' => 'BpvPlacement'],
			'BpvVisitReport'       => ['bpvPlacementId' => 'BpvPlacement'],
		];
		foreach ($relations as $name => $refs) {
			foreach ($refs as $property => $target) {
				$this->assertSame(
					$target,
					$this->schema($name)['properties'][$property]['$ref'] ?? null,
					"$name.$property MUST reference $target by \$ref"
				);
			}
		}

		$this->assertArrayHasKey('isFullySigned', $this->schema('Praktijkovereenkomst')['x-openregister-calculations']);
		$this->assertArrayHasKey('nextVisitDue', $this->schema('BpvVisitReport')['x-openregister-calculations']);
	}//end testEveryBpvObjectIsDeclaredWithItsLifecycleRelationsAndCalculations()

	/**
	 * A signature is an append-only record of one role on one version of the agreement.
	 *
	 * @return void
	 * @spec   openspec/specs/bpv/spec.md#scenario-a-pok-version-requires-all-three-roles-signed
	 */
	public function testASignatureIsAppendOnlyAndNamesItsVersionAndRole(): void {
		$signature = $this->schema('PokSignature');

		$this->assertTrue($signature['appendOnly'], 'signatures are immutable audit evidence');
		foreach (['subjectId', 'subjectVersion', 'signerId', 'signerRole', 'signedAt'] as $field) {
			$this->assertContains($field, $signature['required'], "$field MUST be required");
		}
		$this->assertSame('integer', $signature['properties']['subjectVersion']['type']);
		$this->assertSame(
			['student', 'school', 'praktijkopleider', 'parent'],
			$signature['properties']['signerRole']['enum']
		);

		// One count per required role, each on the agreement's own version.
		$counts = $this->schema('Praktijkovereenkomst')['x-openregister-aggregate-refs'];
		foreach (['student' => 'studentSignatureCount', 'school' => 'schoolSignatureCount', 'praktijkopleider' => 'praktijkopleiderSignatureCount'] as $role => $count) {
			$this->assertSame('pok-signature', $counts[$count]['schema']);
			$this->assertSame($role, $counts[$count]['filters']['signerRole']);
			$this->assertSame('@self.version', $counts[$count]['filters']['subjectVersion']);
		}
	}//end testASignatureIsAppendOnlyAndNamesItsVersionAndRole()

	/**
	 * The agreement flags that a parent also signs, and a parent is a signer role.
	 *
	 * @return void
	 * @spec   openspec/specs/bpv/spec.md#scenario-a-parent-signs-a-minors-agreement
	 */
	public function testAParentSignatureIsRecordedUnderTheParentRole(): void {
		$counts = $this->schema('Praktijkovereenkomst')['x-openregister-aggregate-refs'];
		$this->assertSame('parent', $counts['parentSignatureCount']['filters']['signerRole']);
		$this->assertSame('@self.version', $counts['parentSignatureCount']['filters']['subjectVersion']);
		$this->assertContains('parent', $this->schema('PokSignature')['properties']['signerRole']['enum']);
		$this->assertArrayHasKey('parentSignatureRequired', $this->schema('Praktijkovereenkomst')['properties']);
	}//end testAParentSignatureIsRecordedUnderTheParentRole()

	/**
	 * A visit report names its learner, and the next visit falls due 60 days later.
	 *
	 * @return void
	 * @spec   openspec/specs/bpv/spec.md#scenario-a-visit-report-is-linked-to-the-dossier-and-a-reminder-fires-on-cadence
	 */
	public function testAVisitReportIsLinkedToTheLearnerAndRemindsTheCoachOnCadence(): void {
		$report = $this->schema('BpvVisitReport');

		$this->assertSame('LearnerProfile', $report['properties']['learnerRef']['$ref']);
		$this->assertSame(['finalize'], array_keys($report['x-openregister-lifecycle']['transitions']));

		$expression = $report['x-openregister-calculations']['nextVisitDue']['expression']['dateAdd'];
		$this->assertSame(['prop' => 'visitDate'], $expression['date']);
		$this->assertSame(60, $expression['amount']);
		$this->assertSame('days', $expression['unit']);

		$reminder = $report['x-openregister-notifications']['visitDueReminder'];
		$this->assertTrue($reminder['enabled']);
		$this->assertSame('scheduled', $reminder['trigger']['type']);
		$this->assertSame('olderThan', $reminder['trigger']['filter']['nextVisitDue']['operator']);
		$this->assertSame([['kind' => 'field', 'field' => 'schoolCoachId']], $reminder['recipients']);
		$this->assertSame(['nc-notification'], $reminder['channels']);
	}//end testAVisitReportIsLinkedToTheLearnerAndRemindsTheCoachOnCadence()
}//end class
