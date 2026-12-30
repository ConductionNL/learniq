<?php

/**
 * Tests for PortalValueLabels: the words a guardian or student sees for an enum value.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/changes/parent-portal-value-labels/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalValueLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PortalValueLabels::class)]
class PortalValueLabelsTest extends TestCase {

	/**
	 * Each label table with the schema and property whose enum it words.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<string, string>}>
	 */
	public static function labelTables(): array {
		return [
			'excuse status'         => ['ExcuseRequest', 'lifecycle', PortalValueLabels::EXCUSE_STATUS],
			'absence kind'          => ['ExcuseRequest', 'reasonKind', PortalValueLabels::ABSENCE_KIND],
			'leave status'          => ['LeaveRequest', 'lifecycle', PortalValueLabels::LEAVE_STATUS],
			'leave kind'            => ['LeaveRequest', 'kind', PortalValueLabels::LEAVE_KIND],
			'attendance status'     => ['AttendanceRecord', 'status', PortalValueLabels::ATTENDANCE_STATUS],
			'signup status'         => ['ConferenceSignup', 'lifecycle', PortalValueLabels::SIGNUP_STATUS],
			'slot status'           => ['ConferenceSlot', 'lifecycle', PortalValueLabels::SLOT_STATUS],
			'work process judgment' => ['WerkprocesAssessment', 'assessment', PortalValueLabels::WERKPROCES_ASSESSMENT],
			'hour week status'      => ['BpvHourWeek', 'lifecycle', PortalValueLabels::HOUR_WEEK_STATUS],
			'placement status'      => ['BpvPlacement', 'lifecycle', PortalValueLabels::PLACEMENT_STATUS],
			'self assessment'       => ['WerkprocesProgress', 'selfAssessment', PortalValueLabels::SELF_ASSESSMENT],
		];
	}//end labelTables()

	/**
	 * A value the register allows always has a label, and no label names a value the register dropped.
	 *
	 * @param string                $schema The register schema.
	 * @param string                $field  The enum property.
	 * @param array<string, string> $labels The label table.
	 *
	 * @return void
	 */
	#[DataProvider('labelTables')]
	public function testEveryEnumValueHasALabelAndNothingElse(string $schema, string $field, array $labels): void {
		$register = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/learniq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$enum     = array_values(array_filter(
			$register['components']['schemas'][$schema]['properties'][$field]['enum'],
			static fn ($value): bool => $value !== null
		));

		$keys = array_keys($labels);
		sort($keys);
		sort($enum);
		self::assertSame($enum, $keys);
	}//end testEveryEnumValueHasALabelAndNothingElse()

	/**
	 * A label is readable words: not empty, not the raw enum value, and not a Dutch slug.
	 *
	 * @param string                $schema The register schema.
	 * @param string                $field  The enum property.
	 * @param array<string, string> $labels The label table.
	 *
	 * @return void
	 */
	#[DataProvider('labelTables')]
	public function testEveryLabelIsReadableWords(string $schema, string $field, array $labels): void {
		self::assertNotSame([], $labels, $schema . '.' . $field);
		foreach ($labels as $value => $label) {
			self::assertNotSame('', trim($label), $schema . '.' . $field . ' ' . $value);
			self::assertNotSame($value, $label, $schema . '.' . $field . ' ' . $value . ' shows the raw value');
			self::assertSame(ucfirst($label), $label, $schema . '.' . $field . ' ' . $value . ' starts with a capital');
		}
	}//end testEveryLabelIsReadableWords()

	/**
	 * A corrected hour week is worded apart from an approved one, so a correction is never silent.
	 *
	 * @return void
	 */
	public function testACorrectedHourWeekReadsDifferentlyFromAnApprovedOne(): void {
		self::assertNotSame(
			PortalValueLabels::HOUR_WEEK_STATUS['approved'],
			PortalValueLabels::HOUR_WEEK_STATUS['corrected']
		);
		self::assertStringContainsString('correction', PortalValueLabels::HOUR_WEEK_STATUS['corrected']);
	}//end testACorrectedHourWeekReadsDifferentlyFromAnApprovedOne()
}//end class
