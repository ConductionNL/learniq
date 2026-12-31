<?php

/**
 * Learniq AttainmentEvidence unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/competency/spec.md#requirement-competencyattainment-is-a-declared-event-driven-per-learner-roll-up-never-a-timedjob
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\AttainmentEvidence;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The evidence of one roll-up holds what it is given, and a missing percentage or level is null.
 */
#[CoversClass(\OCA\Learniq\Service\AttainmentEvidence::class)]
class AttainmentEvidenceTest extends TestCase {

	/**
	 * Only the ids to append are required; the percentage and the level default to null.
	 *
	 * @return void
	 */
	public function testPercentAndLevelDefaultToNull(): void {
		$evidence = new AttainmentEvidence(append: ['assessmentIds' => 'a-1']);

		$this->assertSame(expected: ['assessmentIds' => 'a-1'], actual: $evidence->append);
		$this->assertNull(actual: $evidence->percent);
		$this->assertNull(actual: $evidence->levelId);
	}//end testPercentAndLevelDefaultToNull()

	/**
	 * A percentage and an already resolved level are kept as given.
	 *
	 * @return void
	 */
	public function testKeepsPercentAndResolvedLevel(): void {
		$evidence = new AttainmentEvidence(append: ['assessmentIds' => null], percent: 72.5, levelId: 'level-3');

		$this->assertSame(expected: ['assessmentIds' => null], actual: $evidence->append);
		$this->assertSame(expected: 72.5, actual: $evidence->percent);
		$this->assertSame(expected: 'level-3', actual: $evidence->levelId);
	}//end testKeepsPercentAndResolvedLevel()
}//end class
