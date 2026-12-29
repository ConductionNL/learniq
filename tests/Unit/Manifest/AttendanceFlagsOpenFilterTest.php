<?php

/**
 * The attendance flags list can be filtered on open flags.
 *
 * The AttendanceFlags index page declares one quick filter per lifecycle
 * state. Its "Open" filter selects `lifecycle = open`, a state the flag's own
 * lifecycle starts in, so choosing it lists only the open flags and leaves out
 * those in handling, reported or resolved.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Manifest
 *
 * @author    Conduction Development Team <info@conduction.nl>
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

namespace OCA\Learniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Pins the quick filters of the attendance flags list to the flag's lifecycle.
 */
class AttendanceFlagsOpenFilterTest extends TestCase {

	/**
	 * Decode a shipped JSON file.
	 *
	 * @param string $path The path from the app root
	 *
	 * @return array<string, mixed>
	 */
	private static function json(string $path): array {
		return json_decode(
			json: (string)file_get_contents(filename: __DIR__ . '/../../../' . $path),
			associative: true,
			flags: JSON_THROW_ON_ERROR
		);
	}//end json()

	/**
	 * The quick filters of the AttendanceFlags index page, by label.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function quickFilters(): array {
		$filters = [];
		foreach (self::json(path: 'src/manifest.d/people.json')['pages'] as $page) {
			if (($page['id'] ?? '') !== 'AttendanceFlags') {
				continue;
			}

			foreach ($page['config']['quickFilters'] as $filter) {
				$filters[$filter['label']] = $filter['filter'];
			}
		}

		return $filters;
	}//end quickFilters()

	/**
	 * The Open filter selects the open lifecycle state, and no other state does.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#scenario-filter-on-open-flags
	 */
	public function testFilterOnOpenFlags(): void {
		$filters = self::quickFilters();

		self::assertSame(['lifecycle' => 'open'], $filters['Open']);
		self::assertSame([], $filters['All'], 'The unfiltered list shows every flag.');
		foreach (['In handling' => 'in-handling', 'Reported' => 'reported', 'Resolved' => 'resolved'] as $label => $state) {
			self::assertSame(['lifecycle' => $state], $filters[$label], $label);
		}
	}//end testFilterOnOpenFlags()

	/**
	 * Every state a quick filter names is a state the flag can be in.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#scenario-filter-on-open-flags
	 */
	public function testEveryFilteredStateIsAStateOfTheFlag(): void {
		$lifecycle = self::json(path: 'lib/Settings/learniq_register.json')['components']['schemas']['AttendanceFlag']['x-openregister-lifecycle'];
		$states = [$lifecycle['initial']];
		foreach ($lifecycle['transitions'] as $transition) {
			$states[] = $transition['to'];
		}

		foreach (self::quickFilters() as $label => $filter) {
			if ($filter !== []) {
				self::assertContains($filter['lifecycle'], $states, $label);
			}
		}
	}//end testEveryFilteredStateIsAStateOfTheFlag()
}//end class
