<?php

/**
 * Unit tests for InitializeActions: the action-matrix seed step runs where the steps around it need it.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/architecture/adr-023-action-authorization.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Repair;

use OCA\Learniq\Repair\InitializeActions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

#[CoversClass(\OCA\Learniq\Repair\InitializeActions::class)]
class InitializeActionsTest extends TestCase {

	/**
	 * The repair step names as appinfo/info.xml lists them for one phase, in order.
	 *
	 * @param string $phase The phase element, such as `install` or `post-migration`.
	 *
	 * @return string[] The step class names.
	 */
	private function steps(string $phase): array {
		$info = new SimpleXMLElement((string) file_get_contents(__DIR__.'/../../../appinfo/info.xml'));

		$steps = [];
		foreach ($info->{'repair-steps'}->{$phase}->step as $step) {
			$steps[] = trim((string) $step);
		}

		return $steps;
	}//end steps()

	/**
	 * A fresh install seeds the matrix, after the settings that import the register.
	 *
	 * @return void
	 */
	public function testAFreshInstallSeedsTheMatrixAfterTheSettings(): void {
		$install = $this->steps(phase: 'install');

		self::assertContains(needle: InitializeActions::class, haystack: $install);
		self::assertGreaterThan(
			expected: array_search('OCA\Learniq\Repair\InitializeSettings', $install, true),
			actual: array_search(InitializeActions::class, $install, true)
		);
	}//end testAFreshInstallSeedsTheMatrixAfterTheSettings()

	/**
	 * An upgrade seeds the matrix once, before the steps that change rows in it.
	 *
	 * @return void
	 */
	public function testAnUpgradeSeedsTheMatrixBeforeTheStepsThatChangeIt(): void {
		$upgrade = $this->steps(phase: 'post-migration');
		$seed    = array_search(InitializeActions::class, $upgrade, true);

		self::assertIsInt(actual: $seed);
		self::assertSame(expected: 1, actual: count(array_keys($upgrade, InitializeActions::class, true)));
		self::assertGreaterThan(expected: $seed, actual: array_search('OCA\Learniq\Repair\ApplyStoreRightsDefaults', $upgrade, true));
		self::assertGreaterThan(expected: $seed, actual: array_search('OCA\Learniq\Repair\RenameStaleActionGroups', $upgrade, true));
	}//end testAnUpgradeSeedsTheMatrixBeforeTheStepsThatChangeIt()
}//end class
