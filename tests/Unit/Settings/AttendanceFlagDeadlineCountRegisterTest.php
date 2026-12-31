<?php

/**
 * Learniq attendance flag deadline count tests.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use OCA\Learniq\Tests\Support\RegisterSchemaPayloads;
use PHPUnit\Framework\TestCase;

/**
 * What the AttendanceFlag schema declares for its reporting deadline and its intervention log.
 *
 * The count itself is computed by OpenRegister, so these tests hold the declaration the engine runs.
 */
class AttendanceFlagDeadlineCountRegisterTest extends TestCase {
	use RegisterSchemaPayloads;

	/**
	 * The school-day count counts distinct days that carry a scheduled session, from the flag's window end.
	 *
	 * A closure week schedules no session, so it adds no day to the count.
	 *
	 * @return void
	 * @spec   openspec/specs/attendance/spec.md#scenario-deadline-countdown-skips-a-vacation-week
	 */
	public function testTheCountOnlyHoldsDaysWithAScheduledSession(): void {
		$schema = self::shippedSchema(slug: 'attendance-flag');
		$count  = $schema['x-openregister-aggregations']['schoolDaysSinceFlag'];

		$this->assertSame('session', $count['from']);
		$this->assertSame('count_distinct', $count['metric']);
		$this->assertSame('sessionDayBucket', $count['field']);
		$this->assertSame(['gte' => '@self.windowEnd'], $count['where']['startsAt']);
		$this->assertSame('@self.tenant_id', $count['where']['tenant_id']);
	}//end testTheCountOnlyHoldsDaysWithAScheduledSession()

	/**
	 * The overdue signal reads the school-day count against five and leaves reported and resolved flags alone.
	 *
	 * @return void
	 */
	public function testTheOverdueSignalReadsFiveSchoolDays(): void {
		$schema = self::shippedSchema(slug: 'attendance-flag');
		$rule   = $schema['x-openregister-calculations']['reportOverdue']['expression']['and'];

		$this->assertSame(['gte' => [['prop' => 'schoolDaysSinceFlag'], 5]], $rule[0]);
		$this->assertSame(['ne' => [['prop' => 'lifecycle'], 'reported']], $rule[1]);
		$this->assertSame(['ne' => [['prop' => 'lifecycle'], 'resolved']], $rule[2]);
	}//end testTheOverdueSignalReadsFiveSchoolDays()

	/**
	 * An intervention carries its author, its time and its note, and the flag is not append-only.
	 *
	 * An addition is a new audited version of the flag, kept by the audit trail.
	 *
	 * @return void
	 * @spec   openspec/specs/attendance/spec.md#scenario-a-mentors-intervention-is-recorded-on-the-flag
	 */
	public function testAnInterventionCarriesItsAuthorAndTime(): void {
		$schema = self::shippedSchema(slug: 'attendance-flag');
		$item   = $schema['properties']['interventions']['items'];

		$this->assertSame('array', $schema['properties']['interventions']['type']);
		$this->assertEqualsCanonicalizing(['recordedBy', 'recordedAt', 'note'], $item['required']);
		$this->assertSame('date-time', $item['properties']['recordedAt']['format']);
		$this->assertNotTrue($schema['x-openregister']['appendOnly'] ?? false);
	}//end testAnInterventionCarriesItsAuthorAndTime()
}//end class
