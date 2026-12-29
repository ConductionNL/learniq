<?php

/**
 * Tests for ReissueDecision: who decided a reissue, and why.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ReissueDecision;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\ReissueDecision::class)]
class ReissueDecisionTest extends TestCase {

	/**
	 * The decision keeps the actor and the reason as given.
	 *
	 * @return void
	 */
	public function testTheDecisionKeepsTheActorAndTheReason(): void {
		$actor = $this->createMock(IUser::class);

		$decision = new ReissueDecision(actor: $actor, reason: 'The certificate text changed.');

		self::assertSame($actor, $decision->actor);
		self::assertSame('The certificate text changed.', $decision->reason);
	}//end testTheDecisionKeepsTheActorAndTheReason()
}//end class
