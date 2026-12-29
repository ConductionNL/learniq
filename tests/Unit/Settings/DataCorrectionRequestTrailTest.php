<?php

/**
 * A correction request keeps the trail an auditor reads: who asked, who decided, why, and the value before and after.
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
 *
 * @spec openspec/specs/governance-four-eyes/spec.md#requirement-audit-of-corrections
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The DataCorrectionRequest schema as the auditor's record of a correction.
 */
class DataCorrectionRequestTrailTest extends TestCase {

	/**
	 * The DataCorrectionRequest schema as shipped.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$register = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/learniq_register.json'), true);
		return $register['components']['schemas']['DataCorrectionRequest'];
	}//end schema()

	/**
	 * Every request states its reason and the value after; the requester, the approver and the value before have a field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-four-eyes/spec.md#scenario-an-auditor-reads-the-trail
	 */
	public function testARequestCarriesRequesterApproverReasonAndBothValues(): void {
		$schema = $this->schema();

		self::assertContains('reason', $schema['required']);
		self::assertContains('proposedValue', $schema['required']);
		foreach (['requestedBy', 'decidedBy', 'decidedAt', 'currentValue', 'proposedValue', 'reason'] as $field) {
			self::assertArrayHasKey($field, $schema['properties'], $field);
		}

		$stamps = array_column($schema['x-openregister-lifecycle']['transitions']['approve']['actions'], 'actionParameters');
		self::assertContains(['actorField' => 'decidedBy', 'timeField' => 'decidedAt'], $stamps);
	}//end testARequestCarriesRequesterApproverReasonAndBothValues()

	/**
	 * An applied correction stays readable: the schema never hard-deletes a request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-four-eyes/spec.md#scenario-an-auditor-reads-the-trail
	 */
	public function testAnAppliedRequestIsNeverHardDeleted(): void {
		$schema = $this->schema();

		self::assertFalse($schema['x-openregister']['hardDelete']);
		self::assertContains('applied', array_column($schema['x-openregister-lifecycle']['transitions'] ?? [], 'to'));
	}//end testAnAppliedRequestIsNeverHardDeleted()
}//end class
