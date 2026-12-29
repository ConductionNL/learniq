<?php

/**
 * The safeguarding registrar has no pairs of its own and registers the
 * four-eyes correction and sign-in listeners it chains, each once, in order.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\CorrectionAppliedHandler;
use OCA\Learniq\Listener\Registrar\GovernanceListenerRegistrar;
use OCA\Learniq\Listener\Registrar\SafeguardingListenerRegistrar;
use OCA\Learniq\Listener\SsoProfileFillListener;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\User\Events\UserLoggedInEvent;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SafeguardingListenerRegistrar.
 */
class SafeguardingListenerRegistrarTest extends TestCase {

	/**
	 * Record every listener registration a registrar makes.
	 *
	 * @param callable(IRegistrationContext):void $register Runs the registrar against the context.
	 *
	 * @return list<array{0:string,1:string}> Event and listener class pairs, in order.
	 */
	private function recordRegistrations(callable $register): array {
		$pairs = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$pairs): void {
				$pairs[] = [$event, $listener];
			}
		);
		$context->expects($this->never())->method('registerService');
		$context->expects($this->never())->method('registerMiddleware');

		$register($context);
		return $pairs;
	}//end recordRegistrations()

	/**
	 * It registers the corrections listener and the sign-in profile fill, each once, in that order.
	 *
	 * @return void
	 */
	public function testRegistersTheChainedGovernanceListenersInOrder(): void {
		$pairs = $this->recordRegistrations(
			register: static function (IRegistrationContext $context): void {
				(new SafeguardingListenerRegistrar())->register(context: $context);
			}
		);

		$this->assertSame(
			expected: [
				[ObjectTransitionedEvent::class, CorrectionAppliedHandler::class],
				[UserLoggedInEvent::class, SsoProfileFillListener::class],
			],
			actual: $pairs
		);
	}//end testRegistersTheChainedGovernanceListenersInOrder()

	/**
	 * It adds nothing beyond what the governance registrar registers on its own.
	 *
	 * @return void
	 */
	public function testAddsNothingBeyondTheGovernanceRegistrar(): void {
		$safeguarding = $this->recordRegistrations(
			register: static function (IRegistrationContext $context): void {
				(new SafeguardingListenerRegistrar())->register(context: $context);
			}
		);
		$governance = $this->recordRegistrations(
			register: static function (IRegistrationContext $context): void {
				(new GovernanceListenerRegistrar())->register(context: $context);
			}
		);

		$this->assertSame(expected: $governance, actual: $safeguarding);
	}//end testAddsNothingBeyondTheGovernanceRegistrar()
}//end class
