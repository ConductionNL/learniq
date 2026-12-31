<?php
/**
 * Learniq OnboardingListenerRegistrar tests
 *
 * A new Word or PowerPoint file in the lesson folder is detected, and every
 * learniq pre-write listener runs behind one router per write event.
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
 * @spec openspec/specs/course-management/spec.md#requirement-a-new-word-or-powerpoint-file-in-the-folder-is-detected-and-the-teacher-is-notified-and-nothing-is-read
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\LessonOnboardingFileListener;
use OCA\Learniq\Listener\PreWriteListenerRouter;
use OCA\Learniq\Listener\Registrar\OnboardingListenerRegistrar;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeRenamedEvent;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the lesson onboarding registrar.
 */
class OnboardingListenerRegistrarTest extends TestCase {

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

		(new OnboardingListenerRegistrar())->register($context);

		return $calls;
	}//end registrations()

	/**
	 * A file created or moved into the folder reaches the onboarding listener.
	 *
	 * @return void
	 */
	public function testNewAndMovedFilesReachTheOnboardingListener(): void {
		$calls = $this->registrations();

		$this->assertContains([NodeCreatedEvent::class, LessonOnboardingFileListener::class], $calls);
		$this->assertContains([NodeRenamedEvent::class, LessonOnboardingFileListener::class], $calls);
	}//end testNewAndMovedFilesReachTheOnboardingListener()

	/**
	 * Both object write events go to the one pre-write router, and the router is registered last.
	 *
	 * @return void
	 */
	public function testPreWriteRouterIsRegisteredLastForBothWriteEvents(): void {
		$calls = $this->registrations();

		$this->assertGreaterThan(4, count($calls), 'The chained registrars add their own listeners.');
		$this->assertSame(
			[
				[ObjectCreatingEvent::class, PreWriteListenerRouter::class],
				[ObjectUpdatingEvent::class, PreWriteListenerRouter::class],
			],
			array_slice($calls, -2)
		);
	}//end testPreWriteRouterIsRegisteredLastForBothWriteEvents()

	/**
	 * Registering twice with fresh contexts gives the same listeners: the registrar holds no state.
	 *
	 * @return void
	 */
	public function testRegistrationIsRepeatable(): void {
		$this->assertSame($this->registrations(), $this->registrations());
	}//end testRegistrationIsRepeatable()
}//end class
