<?php

/**
 * Learniq SchedulingListenerRegistrar wallet-claim binding unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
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
 * @spec openspec/specs/certification/spec.md#requirement-recordwalletclaim-transition-syncs-wallet-claim-status-back-onto-the-credential
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\Registrar\SchedulingListenerRegistrar;
use OCA\Learniq\Listener\WalletOfferConcludedListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * The wallet-claim listener is bound only when the upstream event class exists.
 *
 * Runs in its own process: declaring the event class here would otherwise
 * leak into the golden registrar test, which pins the binding as absent.
 */
#[CoversClass(\OCA\Learniq\Listener\Registrar\SchedulingListenerRegistrar::class)]
class SchedulingListenerRegistrarWalletTest extends TestCase {

	/**
	 * With the upstream event class present, the listener is registered on it.
	 *
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testThePresentEventClassIsBound(): void {
		eval('namespace OCA\OpenConnector\Event; class WalletOfferConcludedEvent extends \OCP\EventDispatcher\Event {}');
		$pairs   = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$pairs): void {
				$pairs[] = $event . ' => ' . $listener;
			}
		);

		(new SchedulingListenerRegistrar())->register(context: $context);

		self::assertContains('OCA\OpenConnector\Event\WalletOfferConcludedEvent => ' . WalletOfferConcludedListener::class, $pairs);
	}//end testThePresentEventClassIsBound()
}//end class
