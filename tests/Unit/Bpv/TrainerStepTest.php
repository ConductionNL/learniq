<?php

/**
 * Tests for TrainerStep: one step a workplace trainer still has to take.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Bpv
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Bpv;

use OCA\Learniq\Bpv\TrainerStep;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TrainerStep.
 */
#[CoversClass(\OCA\Learniq\Bpv\TrainerStep::class)]
class TrainerStepTest extends TestCase {

	/**
	 * A step carries its kind, key, state and subject; the subject is empty
	 * unless given.
	 *
	 * @return void
	 */
	public function testAStepCarriesWhatItIsAbout(): void {
		$step  = new TrainerStep(kind: TrainerStep::ASSESSMENT, key: 'pl-1:B1-K1', state: TrainerStep::OPEN, subject: 'Milan de Boer');
		$plain = new TrainerStep(kind: TrainerStep::AGREEMENT, key: 'pok-1', state: TrainerStep::DONE);

		self::assertSame(['assessment', 'pl-1:B1-K1', 'open', 'Milan de Boer'], [$step->kind, $step->key, $step->state, $step->subject]);
		self::assertSame(['agreement', 'pok-1', 'done', ''], [$plain->kind, $plain->key, $plain->state, $plain->subject]);
	}//end testAStepCarriesWhatItIsAbout()
}//end class
