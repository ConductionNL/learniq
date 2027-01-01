<?php
/**
 * Learniq LifecycleWriteListenerRegistrar tests
 *
 * The self-loop transition writers (wallet offer, report card PDF, municipality
 * feedback) are all subscribed to the object transitioned event.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-offertowallet-transition-pushes-an-issued-credential-to-the-eudi-wallet
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\CredentialWalletTransitionListener;
use OCA\Learniq\Listener\MunicipalityFeedbackStampListener;
use OCA\Learniq\Listener\Registrar\LifecycleWriteListenerRegistrar;
use OCA\Learniq\Listener\ReportCardPdfTransitionListener;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the self-loop transition writers' registrar.
 */
class LifecycleWriteListenerRegistrarTest extends TestCase {

	/**
	 * Run the registrar and return every event listener pair it registered, in order.
	 *
	 * @return list<array{0: string, 1: string}> The event and listener class names.
	 */
	private function registrations(): array {
		$calls = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$calls): void {
				$calls[] = [$event, $listener];
			}
		);

		(new LifecycleWriteListenerRegistrar())->register($context);

		return $calls;
	}//end registrations()

	/**
	 * The three transition writers are registered, each once, on the transitioned event, in order.
	 *
	 * @return void
	 */
	public function testEveryTransitionWriterIsRegisteredOnceOnTheTransitionedEvent(): void {
		$this->assertSame(
			[
				[ObjectTransitionedEvent::class, CredentialWalletTransitionListener::class],
				[ObjectTransitionedEvent::class, ReportCardPdfTransitionListener::class],
				[ObjectTransitionedEvent::class, MunicipalityFeedbackStampListener::class],
			],
			$this->registrations()
		);
	}//end testEveryTransitionWriterIsRegisteredOnceOnTheTransitionedEvent()

	/**
	 * Registering with a fresh context gives the same listeners: the registrar holds no state.
	 *
	 * @return void
	 */
	public function testRegistrationIsRepeatable(): void {
		$this->assertSame($this->registrations(), $this->registrations());
	}//end testRegistrationIsRepeatable()
}//end class
